<?php
namespace Itinerarios\Controller;

use Itinerarios\GeoJson;
use Itinerarios\Module;
use Itinerarios\Route;
use Laminas\Mvc\Controller\AbstractActionController;
use Omeka\Api\Exception\NotFoundException;
use Omeka\Api\Manager as ApiManager;
use Omeka\Settings\Settings;

/**
 * GET /itinerarios/{id}/geojson[?site=slug]
 *
 * Descarga pública del recorrido. Solo responde si el itinerario es público, y solo
 * incluye paradas públicas, aunque quien lo pida haya iniciado sesión.
 */
class GeoJsonController extends AbstractActionController
{
    /** @var ApiManager */
    private $api;

    /** @var Settings */
    private $settings;

    /** @var Route */
    private $route;

    public function __construct(ApiManager $api, Settings $settings, Route $route)
    {
        $this->api = $api;
        $this->settings = $settings;
        $this->route = $route;
    }

    public function indexAction()
    {
        try {
            $item = $this->api->read('items', $this->params('id'))->getContent();
        } catch (NotFoundException $e) {
            return $this->notFound();
        }
        $class = $item->resourceClass();
        if (!$item->isPublic() || !$class || $class->term() !== Module::CLASS_TERM) {
            return $this->notFound();
        }

        $geojson = (new GeoJson($this->route))->build($item, $this->siteSlug());
        $body = json_encode($geojson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $filename = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(
            iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $item->displayTitle()) ?: 'itinerario'
        )), '-') ?: 'itinerario';

        $response = $this->getResponse();
        $response->getHeaders()
            ->addHeaderLine('Content-Type', 'application/geo+json; charset=utf-8')
            ->addHeaderLine('Content-Disposition', sprintf('attachment; filename="%s.geojson"', $filename))
            ->addHeaderLine('Access-Control-Allow-Origin', '*');
        $response->setContent($body);
        return $response;
    }

    /**
     * Sitio para las URL de las fichas: ?site=slug si existe, si no el sitio por
     * defecto de Omeka. Sin sitio, las URL son de la API.
     */
    private function siteSlug()
    {
        $slug = $this->params()->fromQuery('site');
        $query = $slug ? ['slug' => $slug] : ['id' => $this->settings->get('default_site')];
        if (empty(array_filter($query))) {
            return null;
        }
        $sites = $this->api->search('sites', $query + ['limit' => 1])->getContent();
        return $sites ? $sites[0]->slug() : null;
    }

    private function notFound()
    {
        $response = $this->getResponse();
        $response->setStatusCode(404);
        $response->getHeaders()->addHeaderLine('Content-Type', 'application/json');
        $response->setContent(json_encode(['error' => 'Itinerary not found or not public']));
        return $response;
    }
}
