<?php
namespace Itinerarios\Site\BlockLayout;

use Laminas\Form\Element;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Representation\SitePageBlockRepresentation;
use Omeka\Api\Representation\SitePageRepresentation;
use Omeka\Api\Representation\SiteRepresentation;
use Omeka\Site\BlockLayout\AbstractBlockLayout;

/**
 * Bloque «Armá tu viaje»: el visitante elige qué le interesa y cuándo viene, elige
 * entre los lugares abiertos en esos días y horas, y recibe un plan día por día con
 * horarios y el recorrido por calles. La lógica está en Planificador\Motor.
 */
class Planificador extends AbstractBlockLayout
{
    public function getLabel()
    {
        return 'Trip planner'; // @translate
    }

    public function form(PhpRenderer $view, SiteRepresentation $site,
        ?SitePageRepresentation $page = null, ?SitePageBlockRepresentation $block = null
    ) {
        $data = $block ? $block->data() : [];
        $heading = new Element\Text('o:block[__blockIndex__][o:data][heading]');
        $heading->setLabel($view->translate('Heading')) // @translate
            ->setValue($data['heading'] ?? $view->translate('Plan your trip')); // @translate
        $intro = new Element\Textarea('o:block[__blockIndex__][o:data][intro]');
        $intro->setLabel($view->translate('Introduction')) // @translate
            ->setAttribute('rows', 3)
            ->setValue($data['intro'] ?? '');
        return $view->formRow($heading) . $view->formRow($intro)
            . '<p>' . $view->escapeHtml($view->translate('The planner uses the items of this site that have a location on the map, a resource type and opening hours (schema:openingHours). Open-air places without opening hours are planned in daylight.')) // @translate
            . '</p>';
    }

    public function prepareRender(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/dist/leaflet.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('css/itinerarios.css', 'Itinerarios'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/dist/leaflet.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/ubicacion.js', 'Itinerarios'), 'text/javascript', ['defer' => 'defer']);
        $view->headScript()->appendFile($view->assetUrl('js/planificador.js', 'Itinerarios'), 'text/javascript', ['defer' => 'defer']);
    }

    public function render(PhpRenderer $view, SitePageBlockRepresentation $block)
    {
        return $view->partial('common/block-layout/planificador', [
            'heading' => $block->dataValue('heading'),
            'intro' => $block->dataValue('intro'),
            'site' => $block->page()->site(),
            'blockId' => $block->id(),
        ]);
    }
}
