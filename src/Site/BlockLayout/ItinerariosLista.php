<?php
namespace Itinerarios\Site\BlockLayout;

use Itinerarios\Module;
use Itinerarios\Route;
use Laminas\Form\Element;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\ItemRepresentation;
use Omeka\Api\Representation\SitePageBlockRepresentation;
use Omeka\Api\Representation\SitePageRepresentation;
use Omeka\Api\Representation\SiteRepresentation;
use Omeka\Site\BlockLayout\AbstractBlockLayout;

/**
 * Bloque «Lista de itinerarios»: tarjetas con los itinerarios del sitio que cargaron
 * los editores en el panel. Cada tarjeta lleva a la ficha del itinerario, que muestra
 * el recorrido por calles en el mapa.
 */
class ItinerariosLista extends AbstractBlockLayout
{
    /** @var ApiManager */
    private $api;
    /** @var Route */
    private $route;

    public function __construct(ApiManager $api, Route $route)
    {
        $this->api = $api;
        $this->route = $route;
    }

    public function getLabel()
    {
        return 'Itinerary list'; // @translate
    }

    public function form(PhpRenderer $view, SiteRepresentation $site,
        ?SitePageRepresentation $page = null, ?SitePageBlockRepresentation $block = null
    ) {
        $data = $block ? $block->data() : [];
        $heading = new Element\Text('o:block[__blockIndex__][o:data][heading]');
        $heading->setLabel($view->translate('Heading')) // @translate
            ->setValue($data['heading'] ?? '');
        $limit = new Element\Number('o:block[__blockIndex__][o:data][limit]');
        $limit->setLabel($view->translate('Maximum number of itineraries (0: all)')) // @translate
            ->setAttributes(['min' => 0, 'max' => 100])
            ->setValue($data['limit'] ?? 0);
        return $view->formRow($heading) . $view->formRow($limit);
    }

    public function prepareRender(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('css/itinerarios.css', 'Itinerarios'));
    }

    public function render(PhpRenderer $view, SitePageBlockRepresentation $block)
    {
        $site = $block->page()->site();
        $classes = $this->api->search('resource_classes', ['term' => Module::CLASS_TERM])->getContent();
        $itineraries = [];
        if ($classes) {
            $query = ['resource_class_id' => $classes[0]->id(), 'site_id' => $site->id(),
                'sort_by' => 'title', 'sort_order' => 'asc'];
            if ($limit = (int) $block->dataValue('limit')) {
                $query['limit'] = $limit;
            }
            $itineraries = $this->api->search('items', $query)->getContent();
        }
        $cards = [];
        foreach ($itineraries as $itinerary) {
            $route = $this->route->forItinerary($itinerary, $site->slug());
            $cards[] = [
                'itinerary' => $itinerary,
                'route' => $route,
                'image' => $this->image($itinerary),
            ];
        }
        return $view->partial('common/block-layout/itinerarios-lista', [
            'heading' => $block->dataValue('heading'),
            'cards' => $cards,
            'site' => $site,
        ]);
    }

    /**
     * Imagen de la tarjeta: la del itinerario o, si no tiene, la de su primera parada con imagen.
     */
    private function image(ItemRepresentation $itinerary)
    {
        $media = $itinerary->primaryMedia();
        if ($media && $media->hasThumbnails()) {
            return $media->thumbnailUrl('medium');
        }
        foreach ($itinerary->value('itinerario:stop', ['all' => true]) as $value) {
            $stop = $value->valueResource();
            $media = $stop instanceof ItemRepresentation ? $stop->primaryMedia() : null;
            if ($media && $media->hasThumbnails()) {
                return $media->thumbnailUrl('medium');
            }
        }
        return null;
    }
}
