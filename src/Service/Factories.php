<?php
namespace Itinerarios\Service;

use Interop\Container\ContainerInterface;
use Itinerarios\Controller\Admin\PreviewController;
use Itinerarios\Controller\GeoJsonController;
use Itinerarios\Site\BlockLayout\Itinerario;
use Laminas\ServiceManager\Factory\FactoryInterface;

/**
 * Una sola fábrica para las tres piezas que necesitan la API de Omeka.
 */
class Factories implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        $api = $services->get('Omeka\ApiManager');
        switch ($requestedName) {
            case 'itinerario':
                return new Itinerario($api);
            case 'Itinerarios\Controller\GeoJson':
                return new GeoJsonController($api, $services->get('Omeka\Settings'));
            case 'Itinerarios\Controller\Admin\Preview':
                return new PreviewController($api);
        }
        throw new \InvalidArgumentException("Itinerarios no sabe crear $requestedName");
    }
}
