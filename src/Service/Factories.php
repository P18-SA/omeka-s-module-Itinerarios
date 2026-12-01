<?php
namespace Itinerarios\Service;

use Interop\Container\ContainerInterface;
use Itinerarios\Controller\Admin\PreviewController;
use Itinerarios\Controller\GeoJsonController;
use Itinerarios\Controller\PlanificadorController;
use Itinerarios\Planificador\Lugares;
use Itinerarios\Planificador\Motor;
use Itinerarios\Route;
use Itinerarios\Ruteo;
use Itinerarios\Site\BlockLayout\Itinerario;
use Itinerarios\Site\BlockLayout\ItinerariosLista;
use Itinerarios\Site\BlockLayout\MapaCapas;
use Itinerarios\Site\BlockLayout\Planificador;
use Laminas\ServiceManager\Factory\FactoryInterface;

/**
 * Una sola fábrica para los servicios, bloques y controladores del módulo.
 */
class Factories implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        $api = $services->get('Omeka\ApiManager');
        switch ($requestedName) {
            case 'Itinerarios\Ruteo':
                return new Ruteo($services->get('Omeka\Connection'), $services->get('Omeka\Settings'),
                    $services->get('Omeka\Logger'));
            case 'Itinerarios\Route':
                return new Route($api, $services->get('Itinerarios\Ruteo'));
            case 'Itinerarios\Lugares':
                return new Lugares($api, $services->get('Itinerarios\Route'));
            case 'itinerario':
                return new Itinerario($api, $services->get('Itinerarios\Route'));
            case 'itinerariosLista':
                return new ItinerariosLista($api, $services->get('Itinerarios\Route'));
            case 'mapaCapas':
                return new MapaCapas($api);
            case 'planificador':
                return new Planificador();
            case 'Itinerarios\Controller\GeoJson':
                return new GeoJsonController($api, $services->get('Omeka\Settings'), $services->get('Itinerarios\Route'));
            case 'Itinerarios\Controller\Admin\Preview':
                return new PreviewController($api, $services->get('Itinerarios\Route'));
            case 'Itinerarios\Controller\Planificador':
                return new PlanificadorController($api, $services->get('Itinerarios\Lugares'),
                    new Motor($services->get('Itinerarios\Ruteo')));
        }
        throw new \InvalidArgumentException("Itinerarios no sabe crear $requestedName");
    }
}
