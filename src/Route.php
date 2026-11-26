<?php
namespace Itinerarios;

use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\ItemRepresentation;

/**
 * Calcula el recorrido de un itinerario a partir de sus paradas y de los puntos de
 * Mapping de cada una. Lo usan la API, los bloques de página, la vista previa del
 * panel y la exportación GeoJSON.
 *
 * La línea del recorrido sigue las calles (OSRM, ver Ruteo). Si el ruteo no está
 * disponible, route_geometry queda en null y nadie dibuja una recta en su lugar.
 */
class Route
{
    /** Radio medio de la Tierra en metros (IUGG). */
    const EARTH_RADIUS = 6371008.8;

    /** @var ApiManager */
    private $api;

    /** @var Ruteo|null */
    private $ruteo;

    public function __construct(ApiManager $api, ?Ruteo $ruteo = null)
    {
        $this->api = $api;
        $this->ruteo = $ruteo;
    }

    /**
     * Las paradas son los valores de itinerario:stop en su orden. Omeka ya filtra
     * los ítems privados que el usuario no puede ver. Con $publicOnly además se
     * descartan las paradas privadas aunque el usuario pueda verlas (GeoJSON).
     *
     * @param string|null $siteSlug Si se da, cada parada lleva la URL de su ficha en ese sitio.
     */
    public function forItinerary(ItemRepresentation $itinerary, $siteSlug = null, $publicOnly = false)
    {
        $stops = [];
        foreach ($itinerary->value('itinerario:stop', ['all' => true]) as $value) {
            $item = $value->valueResource();
            if (!$item instanceof ItemRepresentation) {
                continue;
            }
            if ($publicOnly && (!$item->isPublic() || !$value->isPublic())) {
                continue;
            }
            $stops[] = [$item, $this->note($value, $publicOnly)];
        }

        $modo = $this->text($itinerary, 'itinerario:travelMode');
        return $this->build($stops, $siteSlug, $modo) + [
            'estimated_distance' => $this->text($itinerary, 'itinerario:estimatedDistance'),
            'estimated_duration' => $this->text($itinerary, 'itinerario:estimatedDuration'),
            'travel_mode' => $modo,
        ];
    }

    /**
     * Recorrido de una lista de ítems en ese orden, sin notas. Lo usa la vista
     * previa del panel, que todavía no guardó el itinerario.
     *
     * @param ItemRepresentation[] $items
     */
    public function forItems(array $items, $modo = null)
    {
        return $this->build(array_map(function ($item) {
            return [$item, null];
        }, $items), null, $modo);
    }

    /**
     * @param array $stops Pares [ItemRepresentation, nota|null] en orden
     */
    private function build(array $stops, $siteSlug, $modo = null)
    {
        $out = [];
        $straightLine = 0;
        $withoutLocation = 0;
        $previous = null;
        foreach ($stops as [$item, $note]) {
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
            $out[] = [
                'order' => count($out) + 1,
                'o:item' => $item->getReference(),
                'o:title' => $item->displayTitle(),
                'url' => $siteSlug ? $item->siteUrl($siteSlug, true) : $item->apiUrl(),
                'note' => $note,
                'latitude' => $point ? $point[1] : null,
                'longitude' => $point ? $point[0] : null,
                'distance_from_previous' => $leg,
            ];
        }
        $calles = $this->streets($out, $modo); // completa los tramos por calle de $out
        return [
            'stops' => $out,
            'stops_without_location' => $withoutLocation,
            'straight_line_distance' => $straightLine,
        ] + $calles;
    }

    /**
     * Recorrido por calles entre las paradas con ubicación, en orden. Agrega a cada
     * parada la distancia y el tiempo por calle desde la anterior.
     *
     * routing: "streets" si se calculó, "unavailable" si OSRM no respondió,
     * null si hay menos de dos paradas con ubicación.
     */
    private function streets(array &$stops, $modo)
    {
        $vacio = ['routing' => null, 'route_geometry' => null, 'street_distance' => null, 'street_duration' => null,
            'routing_profile' => Ruteo::perfil($modo)];
        $conPunto = array_keys(array_filter($stops, function ($s) {
            return $s['latitude'] !== null;
        }));
        foreach ($stops as &$stop) {
            $stop['street_distance_from_previous'] = null;
            $stop['travel_time_from_previous'] = null;
        }
        unset($stop);
        if (count($conPunto) < 2) {
            return $vacio;
        }
        $ruta = $this->ruteo ? $this->ruteo->ruta(array_map(function ($i) use ($stops) {
            return [$stops[$i]['longitude'], $stops[$i]['latitude']];
        }, $conPunto), Ruteo::perfil($modo)) : null;
        if (!$ruta) {
            return ['routing' => 'unavailable'] + $vacio;
        }
        foreach ($ruta['legs'] as $n => $leg) {
            $i = $conPunto[$n + 1];
            $stops[$i]['street_distance_from_previous'] = $leg['distance'];
            $stops[$i]['travel_time_from_previous'] = Ruteo::duracion($leg['duration'], $modo);
        }
        return [
            'routing' => 'streets',
            'route_geometry' => $ruta['geometry'],
            'street_distance' => $ruta['distance'],
            'street_duration' => Ruteo::duracion($ruta['duration'], $modo),
        ] + $vacio;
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

    private function note($value, $publicOnly)
    {
        $annotation = $value->valueAnnotation();
        if (!$annotation) {
            return null;
        }
        foreach ($annotation->value('itinerario:note', ['all' => true]) as $note) {
            if (!$publicOnly || $note->isPublic()) {
                return (string) $note;
            }
        }
        return null;
    }

    private function text(ItemRepresentation $item, $term)
    {
        $value = $item->value($term);
        return $value ? (string) $value : null;
    }
}
