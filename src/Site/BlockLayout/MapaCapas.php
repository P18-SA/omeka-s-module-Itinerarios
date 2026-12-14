<?php
namespace Itinerarios\Site\BlockLayout;

use Laminas\Form\Element;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\SitePageBlockRepresentation;
use Omeka\Api\Representation\SitePageRepresentation;
use Omeka\Api\Representation\SiteRepresentation;
use Omeka\Site\BlockLayout\AbstractBlockLayout;

/**
 * Bloque «Mapa por capas»: todas las fichas del sitio con ubicación, una capa por
 * colección (item set), cada una con su color y un control para mostrarla u
 * ocultarla. Mapa base de OpenStreetMap, sin claves.
 *
 * Existe porque el bloque «Map by groups» de Mapping necesita MySQL 8.0.24+ o
 * MariaDB 11.7+ (ST_COLLECT); este funciona con cualquier base que soporte Omeka.
 */
class MapaCapas extends AbstractBlockLayout
{
    const COLORES = ['#0a677c', '#b3141a', '#6b3fa0', '#2f7d32', '#a85600', '#1f4e9c', '#7a6400', '#00796b'];
    const MAX_FICHAS = 2000;

    /** @var ApiManager */
    private $api;

    public function __construct(ApiManager $api)
    {
        $this->api = $api;
    }

    public function getLabel()
    {
        return 'Map by layers'; // @translate
    }

    public function form(PhpRenderer $view, SiteRepresentation $site,
        ?SitePageRepresentation $page = null, ?SitePageBlockRepresentation $block = null
    ) {
        $data = $block ? $block->data() : [];
        $opciones = [];
        foreach ($this->api->search('item_sets', ['site_id' => $site->id(), 'sort_by' => 'title'])->getContent() as $itemSet) {
            $opciones[$itemSet->id()] = $itemSet->displayTitle();
        }
        $capas = new Element\Select('o:block[__blockIndex__][o:data][item_set_ids]');
        $capas->setLabel($view->translate('Layers (one per item set, in this order)')) // @translate
            ->setAttributes(['multiple' => true, 'class' => 'chosen-select', 'size' => min(8, max(3, count($opciones)))])
            ->setValueOptions($opciones)
            ->setValue($data['item_set_ids'] ?? []);
        $alto = new Element\Number('o:block[__blockIndex__][o:data][height]');
        $alto->setLabel($view->translate('Map height (pixels)')) // @translate
            ->setAttributes(['min' => 250, 'max' => 1200, 'step' => 10])
            ->setValue($data['height'] ?? 560);
        return $view->formRow($capas) . $view->formRow($alto);
    }

    public function prepareRender(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/dist/leaflet.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('css/itinerarios.css', 'Itinerarios'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/dist/leaflet.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/ubicacion.js', 'Itinerarios'), 'text/javascript', ['defer' => 'defer']);
        $view->headScript()->appendFile($view->assetUrl('js/mapa-capas.js', 'Itinerarios'), 'text/javascript', ['defer' => 'defer']);
    }

    public function render(PhpRenderer $view, SitePageBlockRepresentation $block)
    {
        $site = $block->page()->site();
        $ids = array_values(array_filter(array_map('intval', (array) $block->dataValue('item_set_ids', []))));
        $capas = [];
        $capaDeItem = [];
        foreach ($ids as $n => $itemSetId) {
            try {
                $itemSet = $this->api->read('item_sets', $itemSetId)->getContent();
            } catch (\Omeka\Api\Exception\NotFoundException $e) {
                continue; // colección borrada o privada para este visitante
            }
            $capas[] = ['id' => $itemSetId, 'titulo' => $itemSet->displayTitle(), 'color' => self::COLORES[$n % count(self::COLORES)], 'cantidad' => 0];
            $items = $this->api->search('items', [
                'item_set_id' => $itemSetId, 'site_id' => $site->id(), 'has_features' => 1, 'limit' => self::MAX_FICHAS,
            ], ['responseContent' => 'resource'])->getContent();
            foreach ($items as $item) {
                // Una ficha en varias colecciones va en la primera capa
                $capaDeItem[$item->getId()] = $capaDeItem[$item->getId()] ?? count($capas) - 1;
            }
        }

        $puntos = [];
        if ($capaDeItem) {
            $features = $this->api->search('mapping_features', ['item_id' => array_keys($capaDeItem)])->getContent();
            $vistos = [];
            foreach ($features as $feature) {
                $item = $feature->item();
                if (isset($vistos[$item->id()]) || strtolower($feature->geographyType()) !== 'point') {
                    continue; // un punto por ficha
                }
                $vistos[$item->id()] = true;
                $c = array_map('floatval', $feature->geographyCoordinates());
                $capa = $capaDeItem[$item->id()];
                $capas[$capa]['cantidad']++;
                $media = $item->primaryMedia();
                $tipo = $item->value('dcterms:type');
                $puntos[] = [
                    'capa' => $capa,
                    'id' => $item->id(),
                    'titulo' => $item->displayTitle(),
                    'tipo' => $tipo ? (string) $tipo : null,
                    'url' => $item->siteUrl($site->slug()),
                    'imagen' => $media && $media->hasThumbnails() ? $media->thumbnailUrl('square') : null,
                    'lat' => $c[1],
                    'lng' => $c[0],
                ];
            }
        }

        return $view->partial('common/block-layout/mapa-capas', [
            'capas' => $capas,
            'puntos' => $puntos,
            'height' => max(250, min(1200, (int) ($block->dataValue('height') ?: 560))),
            'blockId' => $block->id(),
        ]);
    }
}
