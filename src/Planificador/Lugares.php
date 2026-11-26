<?php
namespace Itinerarios\Planificador;

use Itinerarios\Module;
use Itinerarios\Route;
use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\ItemRepresentation;

/**
 * Puntos de interés que puede usar el planificador: los ítems del sitio con
 * ubicación de Mapping, un tipo (dcterms:type) que sea de visita y un horario que se
 * pueda interpretar.
 *
 * Sin horario cargado, solo entran los lugares al aire libre (parques, espacios
 * naturales…), y con la luz del día: desde media hora después de la salida del sol
 * hasta media hora antes de la puesta, calculadas para cada fecha. Cualquier otro
 * lugar sin horario NO se recomienda: no se puede saber si está abierto.
 */
class Lugares
{
    /** Tipos que no son lugares para visitar (son alojamiento). */
    const TIPOS_EXCLUIDOS = ['Alojamiento', 'Camping'];

    /** Tipos al aire libre: sin horario cargado, se pueden visitar con luz de día. */
    const TIPOS_AIRE_LIBRE = ['Parque o espacio público', 'Espacio natural'];

    /** Duración de la visita (minutos) cuando la ficha no la trae, por palabra del tipo. */
    const DURACIONES = [
        'museo' => 75, 'centro de interpretación' => 75, 'religioso' => 30, 'histórico' => 40,
        'arquitect' => 40, 'parque' => 45, 'espacio público' => 45, 'natural' => 90, 'mirador' => 30,
    ];
    const DURACION_POR_DEFECTO = 45;

    /** Latitud y longitud de la ciudad de Florida, para la luz del día. */
    const LAT = -34.099;
    const LNG = -56.215;
    const ZONA = 'America/Montevideo';

    /** @var ApiManager */
    private $api;
    /** @var Route */
    private $route;

    public function __construct(ApiManager $api, Route $route)
    {
        $this->api = $api;
        $this->route = $route;
    }

    /**
     * @return array ['lugares' => [id => lugar], 'descartados' => [id => motivo]]
     */
    public function delSitio($siteId, array $tiposExcluidos = self::TIPOS_EXCLUIDOS)
    {
        $items = $this->api->search('items', [
            'site_id' => $siteId, 'has_features' => 1, 'sort_by' => 'title', 'sort_order' => 'asc',
        ])->getContent();
        $lugares = [];
        $descartados = [];
        foreach ($items as $item) {
            $r = $this->lugar($item, $tiposExcluidos);
            if (is_string($r)) {
                $descartados[$item->id()] = $r;
            } elseif ($r) {
                $lugares[$item->id()] = $r;
            }
        }
        return ['lugares' => $lugares, 'descartados' => $descartados];
    }

    /**
     * @return array|string|null el lugar, el motivo por el que no entra, o null si
     *     no es un lugar (itinerarios, eventos)
     */
    public function lugar(ItemRepresentation $item, array $tiposExcluidos = self::TIPOS_EXCLUIDOS)
    {
        $clase = $item->resourceClass() ? $item->resourceClass()->term() : '';
        if (in_array($clase, [Module::CLASS_TERM, 'schema:Event', 'dctype:Event', 'schema:TouristTrip'], true)) {
            return null;
        }
        $tipo = $item->value('dcterms:type');
        $tipo = $tipo ? trim((string) $tipo) : '';
        if ($tipo === '') {
            return 'sin tipo de recurso';
        }
        if (in_array($tipo, $tiposExcluidos, true)) {
            return null;
        }
        $punto = $this->route->point($item);
        if (!$punto) {
            return 'sin ubicación en el mapa';
        }

        $textoHorario = array_map('strval', $item->value('schema:openingHours', ['all' => true]));
        $horario = null;
        $fuente = null;
        if ($textoHorario) {
            $horario = Horario::interpretar($textoHorario);
            if (!$horario) {
                return 'horario que no se puede interpretar: «' . implode(' / ', $textoHorario) . '»';
            }
            if (!$horario->abreAlgunDia()) {
                return 'el horario no abre ningún día';
            }
            $fuente = 'cargado';
        } elseif (in_array($tipo, self::TIPOS_AIRE_LIBRE, true)) {
            $fuente = 'luz_del_dia';
        } else {
            return 'sin horario cargado';
        }

        $media = $item->primaryMedia();
        $resumen = $item->value('dcterms:abstract') ?: $item->value('dcterms:description');
        return [
            'id' => $item->id(),
            'titulo' => $item->displayTitle(),
            'tipo' => $tipo,
            'localidad' => ($l = $item->value('schema:addressLocality')) ? (string) $l : null,
            'resumen' => $resumen ? mb_strimwidth(strip_tags((string) $resumen), 0, 220, '…') : null,
            'imagen' => $media ? $media->thumbnailUrl('medium') : null,
            'lng' => $punto[0],
            'lat' => $punto[1],
            'duracion' => $this->duracion($item, $tipo),
            'fuente_horario' => $fuente,
            'horario' => $horario,
            'horario_texto' => $horario ? $horario->resumen() : 'con luz de día',
            'accesibilidad' => ($a = $item->value('fa:accesibilidadFisica')) ? (string) $a : null,
            'item' => $item,
        ];
    }

    /**
     * Franjas abiertas del lugar en una fecha (Y-m-d), en minutos.
     */
    public static function franjasDelDia(array $lugar, $fecha)
    {
        $dia = (int) (new \DateTimeImmutable($fecha))->format('N') - 1;
        if ($lugar['fuente_horario'] === 'luz_del_dia') {
            [$sale, $pone] = self::luzDelDia($fecha);
            return [[$sale + 30, $pone - 30]];
        }
        return $lugar['horario']->franjas($dia);
    }

    /**
     * Salida y puesta del sol en Florida (minutos desde las 0:00, hora de Uruguay).
     */
    public static function luzDelDia($fecha)
    {
        $zona = new \DateTimeZone(self::ZONA);
        $mediodia = new \DateTimeImmutable($fecha . ' 12:00', $zona);
        $sol = date_sun_info($mediodia->getTimestamp(), self::LAT, self::LNG);
        $min = function ($ts) use ($zona) {
            $d = (new \DateTimeImmutable('@' . $ts))->setTimezone($zona);
            return (int) $d->format('G') * 60 + (int) $d->format('i');
        };
        return [$min($sol['sunrise']), $min($sol['sunset'])];
    }

    private function duracion(ItemRepresentation $item, $tipo)
    {
        $v = $item->value('fa:duracionVisita');
        if ($v && is_numeric((string) $v) && (int) (string) $v >= 10) {
            return min(480, (int) (string) $v);
        }
        $t = mb_strtolower($tipo);
        foreach (self::DURACIONES as $palabra => $min) {
            if (mb_strpos($t, $palabra) !== false) {
                return $min;
            }
        }
        return self::DURACION_POR_DEFECTO;
    }
}
