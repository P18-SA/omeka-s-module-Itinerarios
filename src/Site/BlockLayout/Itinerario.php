<?php
namespace Itinerarios\Site\BlockLayout;

use Itinerarios\Module;
use Itinerarios\Route;
use Laminas\Form\Element;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Exception\NotFoundException;
use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\SitePageBlockRepresentation;
use Omeka\Api\Representation\SitePageRepresentation;
use Omeka\Api\Representation\SiteRepresentation;
use Omeka\Site\BlockLayout\AbstractBlockLayout;

/**
 * Bloque de página «Itinerario»: mapa de OpenStreetMap con las paradas numeradas
 * y la línea del recorrido, la lista de paradas con enlace a cada ficha y la
 * descarga en GeoJSON.
 */
class Itinerario extends AbstractBlockLayout
{
    const DEFAULT_HEIGHT = 450;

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
        return 'Itinerary'; // @translate
    }

    public function form(PhpRenderer $view, SiteRepresentation $site,
        ?SitePageRepresentation $page = null, ?SitePageBlockRepresentation $block = null
    ) {
        $data = $block ? $block->data() : [];
        $options = [];
        $classes = $this->api->search('resource_classes', ['term' => Module::CLASS_TERM])->getContent();
        if ($classes) {
            $itineraries = $this->api->search('items', [
                'resource_class_id' => $classes[0]->id(), 'sort_by' => 'title', 'sort_order' => 'asc',
            ])->getContent();
            foreach ($itineraries as $itinerary) {
                $options[$itinerary->id()] = $itinerary->displayTitle();
            }
        }

        $select = new Element\Select('o:block[__blockIndex__][o:data][itinerary_id]');
        $select->setLabel($view->translate('Itinerary')) // @translate
            ->setEmptyOption($view->translate('Choose an itinerary')) // @translate
            ->setValueOptions($options)
            ->setValue($data['itinerary_id'] ?? '');

        $height = new Element\Number('o:block[__blockIndex__][o:data][height]');
        $height->setLabel($view->translate('Map height (pixels)')) // @translate
            ->setAttributes(['min' => 200, 'max' => 1200, 'step' => 10])
            ->setValue($data['height'] ?? self::DEFAULT_HEIGHT);

        $list = new Element\Checkbox('o:block[__blockIndex__][o:data][show_list]');
        $list->setLabel($view->translate('Show the list of stops')) // @translate
            ->setValue(array_key_exists('show_list', $data) ? $data['show_list'] : '1');

        $html = $view->formRow($select) . $view->formRow($height) . $view->formRow($list);
        if (!$options) {
            $html .= '<p>' . $view->escapeHtml($view->translate(
                'There are no itineraries yet. Create an item with the "Itinerary" template first.' // @translate
            )) . '</p>';
        }
        return $html;
    }

    public function prepareRender(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/dist/leaflet.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('css/itinerarios.css', 'Itinerarios'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/dist/leaflet.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/itinerario-mapa.js', 'Itinerarios'), 'text/javascript', ['defer' => 'defer']);
    }

    public function render(PhpRenderer $view, SitePageBlockRepresentation $block)
    {
        $id = (int) $block->dataValue('itinerary_id');
        if (!$id) {
            return '';
        }
        try {
            // Si el itinerario es privado y el visitante no puede verlo, el bloque no muestra nada
            $itinerary = $this->api->read('items', $id)->getContent();
        } catch (NotFoundException $e) {
            return '';
        }
        $siteSlug = $block->page()->site()->slug();
        return $view->partial('common/block-layout/itinerario', [
            'itinerary' => $itinerary,
            'route' => $this->route->forItinerary($itinerary, $siteSlug),
            'height' => max(200, min(1200, (int) ($block->dataValue('height') ?: self::DEFAULT_HEIGHT))),
            'showList' => (bool) $block->dataValue('show_list', '1'),
            'geojsonUrl' => $view->url('itinerarios-geojson', ['id' => $id], ['query' => ['site' => $siteSlug]]),
        ]);
    }
}
