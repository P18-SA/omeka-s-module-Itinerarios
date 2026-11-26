<?php
namespace Itinerarios\Controller;

use Itinerarios\Planificador\Lugares;
use Itinerarios\Planificador\Motor;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\JsonModel;
use Omeka\Api\Manager as ApiManager;

/**
 * API del planificador «Armá tu viaje» (la usa asset/js/planificador.js).
 *
 * GET  /itinerarios/planificador/lugares?site=slug[&desde=&hasta=&hora_inicio=&hora_fin=]
 *      Categorías y lugares que el planificador puede usar. Con fechas y horario,
 *      solo los que se pueden visitar en esa disponibilidad (nunca uno cerrado).
 * POST /itinerarios/planificador/plan  {"site": slug, "ids": [..], "desde": ..., ...}
 *      El plan armado: días con paradas y horas, y lo que no entró con su motivo.
 *
 * Todo pasa por la API de Omeka: cada visitante solo ve los ítems que puede ver.
 */
class PlanificadorController extends AbstractActionController
{
    const MAX_ELEGIDOS = 40;

    /** @var ApiManager */
    private $api;
    /** @var Lugares */
    private $lugares;
    /** @var Motor */
    private $motor;

    public function __construct(ApiManager $api, Lugares $lugares, Motor $motor)
    {
        $this->api = $api;
        $this->lugares = $lugares;
        $this->motor = $motor;
    }

    public function lugaresAction()
    {
        $query = $this->params()->fromQuery();
        $site = $this->site($query['site'] ?? null);
        if (!$site) {
            return $this->error(404, 'Sitio inexistente.');
        }
        $op = null;
        if (!empty($query['desde'])) {
            try {
                $op = Motor::opciones($query);
            } catch (\InvalidArgumentException $e) {
                return $this->error(400, $e->getMessage());
            }
        }
        $datos = $this->lugares->delSitio($site->id());
        $lugares = [];
        $noDisponibles = 0;
        foreach ($datos['lugares'] as $l) {
            $salida = $this->publico($l, $site->slug());
            if ($op) {
                $dias = Motor::diasPosibles($l, $op);
                if (!$dias) {
                    $noDisponibles++;
                    continue; // cerrado en toda la disponibilidad del visitante: no se recomienda
                }
                $salida['dias_posibles'] = $dias;
            }
            $lugares[] = $salida;
        }
        $categorias = [];
        foreach ($lugares as $l) {
            $categorias[$l['tipo']] = ($categorias[$l['tipo']] ?? 0) + 1;
        }
        ksort($categorias);
        return new JsonModel([
            'categorias' => array_map(function ($tipo, $n) {
                return ['tipo' => $tipo, 'cantidad' => $n];
            }, array_keys($categorias), $categorias),
            'lugares' => $lugares,
            'no_disponibles' => $noDisponibles,
            'opciones' => $op,
        ]);
    }

    public function planAction()
    {
        if (!$this->getRequest()->isPost()) {
            return $this->error(405, 'Usar POST.');
        }
        $in = json_decode($this->getRequest()->getContent(), true);
        if (!is_array($in)) {
            return $this->error(400, 'Pedido inválido.');
        }
        $site = $this->site($in['site'] ?? null);
        if (!$site) {
            return $this->error(404, 'Sitio inexistente.');
        }
        try {
            $op = Motor::opciones($in);
        } catch (\InvalidArgumentException $e) {
            return $this->error(400, $e->getMessage());
        }
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($in['ids'] ?? []))))),
            0, self::MAX_ELEGIDOS);
        if (!$ids) {
            return $this->error(400, 'Elegí al menos un lugar.');
        }
        $datos = $this->lugares->delSitio($site->id());
        $elegidos = [];
        $fuera = [];
        foreach ($ids as $id) {
            if (isset($datos['lugares'][$id])) {
                $elegidos[] = $this->publico($datos['lugares'][$id], $site->slug(), true);
            } else {
                $fuera[] = ['id' => $id, 'titulo' => null,
                    'motivo' => 'Ya no está disponible para el planificador' . (isset($datos['descartados'][$id]) ? ' (' . $datos['descartados'][$id] . ').' : '.')];
            }
        }
        $plan = $elegidos ? $this->motor->planificar($elegidos, $op) : ['dias' => [], 'sin_programar' => [], 'tiempos_estimados' => false];
        $plan['sin_programar'] = array_merge($plan['sin_programar'], $fuera);
        $plan['opciones'] = $op;
        return new JsonModel($plan);
    }

    /**
     * Lo que se manda al navegador (sin objetos de Omeka). Con $conHorario se
     * mantiene el horario interpretado para el motor.
     */
    private function publico(array $l, $slug, $conHorario = false)
    {
        $l['url'] = $l['item']->siteUrl($slug);
        unset($l['item']);
        if (!$conHorario) {
            unset($l['horario']);
        }
        return $l;
    }

    private function site($slug)
    {
        if (!is_string($slug) || $slug === '') {
            return null;
        }
        $sites = $this->api->search('sites', ['slug' => $slug, 'limit' => 1])->getContent();
        return $sites[0] ?? null;
    }

    private function error($status, $mensaje)
    {
        $this->getResponse()->setStatusCode($status);
        return new JsonModel(['error' => $mensaje]);
    }
}
