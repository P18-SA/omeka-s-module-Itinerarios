<?php
namespace Itinerarios\Form;

use Laminas\Form\Element;
use Laminas\Form\Form;

/**
 * Configuración del módulo: dónde están los servidores de ruteo OSRM.
 */
class ConfigForm extends Form
{
    public function init()
    {
        $this->add([
            'name' => 'osrm_pie',
            'type' => Element\Url::class,
            'options' => [
                'label' => 'Routing server, on foot (OSRM)', // @translate
                'info' => 'Base URL of the OSRM server with the "foot" profile, as seen from the Omeka server. Routes follow the streets; without it, maps show only the stops.', // @translate
            ],
            'attributes' => ['id' => 'osrm_pie', 'required' => true],
        ]);
        $this->add([
            'name' => 'osrm_auto',
            'type' => Element\Url::class,
            'options' => [
                'label' => 'Routing server, by car (OSRM)', // @translate
                'info' => 'Base URL of the OSRM server with the "car" profile.', // @translate
            ],
            'attributes' => ['id' => 'osrm_auto', 'required' => true],
        ]);
    }
}
