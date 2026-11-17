<?php
namespace Itinerarios;

use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\ItemRepresentation;

/**
 * Calcula el recorrido de un itinerario a partir de sus paradas y de los puntos de
 * Mapping de cada una. Lo usan la API y, más adelante, el bloque de página y la
 * exportación GeoJSON.
 */
class Route
{
    /** Radio medio de la Tierra en metros (IUGG). */
    const EARTH_RADIUS = 6371008.8;

    /** @var ApiManager */
    private $api;

    public function __construct(ApiManager $api)
    {
        $this->api = $api;
    }

    /**
     * Las paradas son los valores de itinerario:stop en su orden. Omeka ya filtra
     * los ítems privados que el usuario no puede ver, así que el recorrido nunca
     * expone paradas privadas.
     */
    public function forItinerary(ItemRepresentation $itinerary)
    {
        $stops = [];
        $straightLine = 0;
        $withoutLocation = 0;
        $previous = null;
        foreach ($itinerary->value('itinerario:stop', ['all' => true]) as $value) {
            $item = $value->valueResource();
            if (!$item instanceof ItemRepresentation) {
                continue;
            }
            $point = $this->point($item);
            $leg = null;
            if ($point && $previous) {
                $leg = (int) round($this->distance($previous, $point));
                $straightLine += $leg;
            }
            if ($point) {
                $previous = $point;
            } else {
                $withoutLocation++;
            }
            $stops[] = [
                'order' => count($stops) + 1,
                'o:item' => $item->getReference(),
                'o:title' => $item->displayTitle(),
                'note' => $this->note($value),
                'latitude' => $point ? $point[1] : null,
                'longitude' => $point ? $point[0] : null,
                'distance_from_previous' => $leg,
            ];
        }

        return [
            'stops' => $stops,
            'stops_without_location' => $withoutLocation,
            'straight_line_distance' => $straightLine,
            'estimated_distance' => $this->text($itinerary, 'itinerario:estimatedDistance'),
            'estimated_duration' => $this->text($itinerary, 'itinerario:estimatedDuration'),
            'travel_mode' => $this->text($itinerary, 'itinerario:travelMode'),
        ];
    }

    /**
     * Primer punto de Mapping del ítem, como [longitud, latitud].
     */
    public function point(ItemRepresentation $item)
    {
        $features = $this->api->search('mapping_features', ['item_id' => $item->id()])->getContent();
        foreach ($features as $feature) {
            if (strtolower($feature->geographyType()) === 'point') {
                return array_map('floatval', $feature->geographyCoordinates());
            }
        }
        return null;
    }

    /**
     * Distancia en metros entre dos puntos [longitud, latitud] (fórmula del semiverseno).
     */
    public function distance(array $from, array $to)
    {
        [$lng1, $lat1] = array_map('deg2rad', $from);
        [$lng2, $lat2] = array_map('deg2rad', $to);
        $h = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lng2 - $lng1) / 2) ** 2;
        return 2 * self::EARTH_RADIUS * asin(min(1, sqrt($h)));
    }

    private function note($value)
    {
        $annotation = $value->valueAnnotation();
        $note = $annotation ? $annotation->value('itinerario:note') : null;
        return $note ? (string) $note : null;
    }

    private function text(ItemRepresentation $item, $term)
    {
        $value = $item->value($term);
        return $value ? (string) $value : null;
    }
}
