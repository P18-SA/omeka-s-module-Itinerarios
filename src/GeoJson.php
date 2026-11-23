<?php
namespace Itinerarios;

use Omeka\Api\Representation\ItemRepresentation;

/**
 * Arma el GeoJSON (RFC 7946) de un itinerario: un LineString con el recorrido y un
 * Point por parada. Coordenadas en [longitud, latitud], WGS 84, sin miembro "crs".
 */
class GeoJson
{
    /** @var Route */
    private $route;

    public function __construct(Route $route)
    {
        $this->route = $route;
    }

    /**
     * Solo paradas públicas: el llamador ya verificó que el itinerario sea público.
     */
    public function build(ItemRepresentation $itinerary, $siteSlug = null)
    {
        $route = $this->route->forItinerary($itinerary, $siteSlug, true);
        $url = $siteSlug ? $itinerary->siteUrl($siteSlug, true) : $itinerary->apiUrl();

        $features = [];
        $line = [];
        foreach ($route['stops'] as $stop) {
            if ($stop['latitude'] === null) {
                continue;
            }
            $position = [$stop['longitude'], $stop['latitude']];
            $line[] = $position;
            $features[] = [
                'type' => 'Feature',
                'id' => 'stop-' . $stop['order'],
                'geometry' => ['type' => 'Point', 'coordinates' => $position],
                'properties' => [
                    'kind' => 'stop',
                    'order' => $stop['order'],
                    'title' => $stop['o:title'],
                    'url' => $stop['url'],
                    'note' => $stop['note'],
                    'distance_from_previous' => $stop['distance_from_previous'],
                ],
            ];
        }
        // Un LineString necesita al menos dos posiciones (RFC 7946, 3.1.4)
        if (count($line) >= 2) {
            array_unshift($features, [
                'type' => 'Feature',
                'id' => 'route',
                'geometry' => ['type' => 'LineString', 'coordinates' => $line],
                'properties' => [
                    'kind' => 'route',
                    'title' => $itinerary->displayTitle(),
                    'url' => $url,
                    'description' => $itinerary->displayDescription(),
                    'stops' => count($route['stops']),
                    'stops_without_location' => $route['stops_without_location'],
                    'straight_line_distance' => $route['straight_line_distance'],
                    'estimated_distance' => $route['estimated_distance'],
                    'estimated_duration' => $route['estimated_duration'],
                    'travel_mode' => $route['travel_mode'],
                ],
            ]);
        }

        $collection = ['type' => 'FeatureCollection', 'features' => $features];
        if ($line) {
            $lngs = array_column($line, 0);
            $lats = array_column($line, 1);
            $collection['bbox'] = [min($lngs), min($lats), max($lngs), max($lats)];
        }
        return $collection;
    }
}
