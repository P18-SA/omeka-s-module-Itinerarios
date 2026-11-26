<?php
namespace Itinerarios\Controller\Admin;

use Itinerarios\Route;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\JsonModel;
use Omeka\Api\Exception\NotFoundException;
use Omeka\Api\Manager as ApiManager;

/**
 * GET /admin/itinerarios/vista-previa?ids=12,15,40[&modo=A pie]
 *
 * Recorrido de las paradas tal como están en el formulario, antes de guardar.
 * Respeta los permisos de quien edita: un ítem que no puede ver no aparece.
 */
class PreviewController extends AbstractActionController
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

    public function indexAction()
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $this->params()->fromQuery('ids')))), 0, 200);
        $items = [];
        foreach ($ids as $id) {
            try {
                $items[] = $this->api->read('items', $id)->getContent();
            } catch (NotFoundException $e) {
                continue;
            }
        }
        return new JsonModel($this->route->forItems($items, $this->params()->fromQuery('modo')));
    }
}
