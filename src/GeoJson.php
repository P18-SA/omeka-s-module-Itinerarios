<?php
namespace Itinerarios;

use Omeka\Api\Representation\ItemRepresentation;

/**
 * Arma el GeoJSON (RFC 7946) de un itinerario: un LineString con el recorrido por
 * calles y un Point por parada. Coordenadas en [longitud, latitud], WGS 84, sin
 * miembro "crs". Si el ruteo no está disponible no hay LineString: una recta entre
 * paradas no es un recorrido que se pueda seguir.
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
        $points = [];
        foreach ($route['stops'] as $stop) {
            if ($stop['latitude'] === null) {
                continue;
            }
            $position = [$stop['longitude'], $stop['latitude']];
            $points[] = $position;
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
                    'street_distance_from_previous' => $stop['street_distance_from_previous'],
                    'travel_time_from_previous' => $stop['travel_time_from_previous'],
                ],
            ];
        }
        $line = $route['route_geometry'] ?: [];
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
                    'street_distance' => $route['street_distance'],
                    'street_duration' => $route['street_duration'],
                    'routing_profile' => $route['routing_profile'],
                    'estimated_distance' => $route['estimated_distance'],
                    'estimated_duration' => $route['estimated_duration'],
                    'travel_mode' => $route['travel_mode'],
                ],
            ]);
        }

        $collection = ['type' => 'FeatureCollection', 'features' => $features];
        $todo = array_merge($line, $points);
        if ($todo) {
            $lngs = array_column($todo, 0);
            $lats = array_column($todo, 1);
            $collection['bbox'] = [min($lngs), min($lats), max($lngs), max($lats)];
        }
        return $collection;
    }
}
