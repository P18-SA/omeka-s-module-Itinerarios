<?php
namespace Itinerarios;

use Doctrine\DBAL\Connection;
use Laminas\Http\Client;
use Laminas\Log\LoggerInterface;
use Omeka\Settings\Settings;

/**
 * Recorridos por calles con OSRM (Open Source Routing Machine).
 *
 * Hay un servidor OSRM por perfil ("pie" y "auto"); sus URL se configuran en el
 * módulo. Las respuestas se guardan en la tabla itinerarios_ruta_cache: las páginas
 * públicas no consultan OSRM en cada visita y un itinerario guardado sigue viéndose
 * aunque OSRM esté caído un rato.
 *
 * Si OSRM no responde, los métodos devuelven null: quien llama NO dibuja una línea
 * recta en su lugar (pasaría por arriba de las manzanas), muestra solo las paradas.
 */
class Ruteo
{
    const PERFIL_PIE = 'pie';
    const PERFIL_AUTO = 'auto';

    const SETTING_URL = 'itinerarios_osrm_%s';
    const URL_POR_DEFECTO = ['pie' => 'http://osrm-pie:5000', 'auto' => 'http://osrm-auto:5000'];

    /** Días que vale una respuesta guardada; las calles cambian poco. */
    const DIAS_CACHE = 30;
    const TIMEOUT = 10;
    /** Tope de puntos por consulta (el servidor se levanta con --max-table-size 200). */
    const MAX_PUNTOS = 100;

    /** @var Connection */
    private $db;
    /** @var Settings */
    private $settings;
    /** @var LoggerInterface */
    private $logger;
    /** @var callable|null Para las pruebas: reemplaza la consulta HTTP */
    private $http;

    public function __construct(Connection $db, Settings $settings, LoggerInterface $logger, ?callable $http = null)
    {
        $this->db = $db;
        $this->settings = $settings;
        $this->logger = $logger;
        $this->http = $http;
    }

    /**
     * Perfil de OSRM según el modo de recorrido escrito en el itinerario. En
     * bicicleta se usa la red de calles de a pie (permite contramano y sendas) con
     * velocidad de bicicleta: ver duracion().
     */
    public static function perfil($modo)
    {
        $modo = mb_strtolower(trim((string) $modo));
        if (preg_match('/auto|coche|carro|veh[ií]culo|manej|car\b|driv|[oó]mnibus|bus\b/u', $modo)) {
            return self::PERFIL_AUTO;
        }
        return self::PERFIL_PIE;
    }

    public static function esBicicleta($modo)
    {
        return (bool) preg_match('/bici|cicl|bike|bicycle/u', mb_strtolower((string) $modo));
    }

    /**
     * Recorrido por calles que pasa por los puntos en orden.
     *
     * @param array $puntos [[longitud, latitud], ...] (al menos 2)
     * @return array|null ['geometry' => [[lng, lat], ...], 'distance' => metros,
     *     'duration' => segundos, 'legs' => [['distance' => m, 'duration' => s], ...]]
     */
    public function ruta(array $puntos, $perfil = self::PERFIL_PIE)
    {
        $puntos = $this->normalizar($puntos);
        if (count($puntos) < 2) {
            return null;
        }
        $datos = $this->consultar('route', $puntos, $perfil, [
            'overview' => 'full', 'geometries' => 'geojson', 'steps' => 'false',
        ]);
        $ruta = $datos['routes'][0] ?? null;
        if (!$ruta || empty($ruta['geometry']['coordinates'])) {
            return null;
        }
        return [
            'geometry' => array_map(function ($c) {
                return [round($c[0], 6), round($c[1], 6)];
            }, $ruta['geometry']['coordinates']),
            'distance' => (int) round($ruta['distance']),
            'duration' => (int) round($ruta['duration']),
            'legs' => array_map(function ($leg) {
                return ['distance' => (int) round($leg['distance']), 'duration' => (int) round($leg['duration'])];
            }, $ruta['legs'] ?? []),
        ];
    }

    /**
     * Matriz de tiempos y distancias por calle entre todos los puntos.
     *
     * @return array|null ['durations' => [[s]], 'distances' => [[m]]]; null en una celda = sin camino
     */
    public function matriz(array $puntos, $perfil = self::PERFIL_PIE)
    {
        $puntos = $this->normalizar($puntos);
        if (count($puntos) < 2) {
            return count($puntos) === 1 ? ['durations' => [[0]], 'distances' => [[0]]] : null;
        }
        $datos = $this->consultar('table', $puntos, $perfil, ['annotations' => 'duration,distance']);
        if (!isset($datos['durations'], $datos['distances'])) {
            return null;
        }
        return ['durations' => $datos['durations'], 'distances' => $datos['distances']];
    }

    /**
     * Duración ajustada al modo: en bicicleta, ~3 veces más rápido que a pie.
     */
    public static function duracion($segundos, $modo)
    {
        if ($segundos === null) {
            return null;
        }
        return (int) round(self::esBicicleta($modo) ? $segundos / 3 : $segundos);
    }

    private function normalizar(array $puntos)
    {
        $out = [];
        foreach (array_slice($puntos, 0, self::MAX_PUNTOS) as $p) {
            if (!is_array($p) || count($p) < 2 || !is_numeric($p[0]) || !is_numeric($p[1])) {
                continue;
            }
            [$lng, $lat] = [(float) $p[0], (float) $p[1]];
            if ($lng < -180 || $lng > 180 || $lat < -90 || $lat > 90) {
                continue;
            }
            $out[] = [round($lng, 6), round($lat, 6)];
        }
        return $out;
    }

    private function consultar($servicio, array $puntos, $perfil, array $parametros)
    {
        $perfil = $perfil === self::PERFIL_AUTO ? self::PERFIL_AUTO : self::PERFIL_PIE;
        $clave = sha1(json_encode([$servicio, $perfil, $puntos, $parametros]));
        $guardado = $this->leerCache($clave);
        if ($guardado !== null) {
            return $guardado;
        }

        $base = rtrim($this->settings->get(sprintf(self::SETTING_URL, $perfil)) ?: self::URL_POR_DEFECTO[$perfil], '/');
        $coords = implode(';', array_map(function ($p) {
            return $p[0] . ',' . $p[1];
        }, $puntos));
        // El segmento de perfil lo ignora osrm-routed: cada servidor tiene un solo perfil
        $url = sprintf('%s/%s/v1/%s/%s?%s', $base, $servicio, $perfil === self::PERFIL_AUTO ? 'driving' : 'foot',
            $coords, http_build_query($parametros));

        try {
            $cuerpo = $this->http ? ($this->http)($url) : $this->get($url);
            $datos = json_decode((string) $cuerpo, true);
        } catch (\Throwable $e) {
            $this->logger->warn(sprintf('Itinerarios: OSRM (%s) no respondió: %s', $perfil, $e->getMessage()));
            return null;
        }
        if (($datos['code'] ?? null) !== 'Ok') {
            $this->logger->warn(sprintf('Itinerarios: OSRM (%s) respondió %s', $perfil, $datos['code'] ?? 'algo inválido'));
            return null;
        }
        $this->guardarCache($clave, $datos);
        return $datos;
    }

    private function get($url)
    {
        $client = new Client($url, ['timeout' => self::TIMEOUT, 'adapter' => Client\Adapter\Curl::class]);
        $response = $client->send();
        if (!$response->isSuccess() && $response->getStatusCode() !== 400) {
            // 400 trae un JSON con code (NoRoute, InvalidQuery...): se interpreta arriba
            throw new \RuntimeException('HTTP ' . $response->getStatusCode());
        }
        return $response->getBody();
    }

    private function leerCache($clave)
    {
        try {
            $fila = $this->db->fetchAssociative(
                'SELECT datos FROM itinerarios_ruta_cache WHERE clave = ? AND creado > ?',
                [$clave, date('Y-m-d H:i:s', strtotime('-' . self::DIAS_CACHE . ' days'))]
            );
        } catch (\Throwable $e) {
            return null; // sin tabla (módulo sin actualizar): se consulta OSRM igual
        }
        return $fila ? json_decode($fila['datos'], true) : null;
    }

    private function guardarCache($clave, array $datos)
    {
        try {
            $this->db->executeStatement(
                'REPLACE INTO itinerarios_ruta_cache (clave, datos, creado) VALUES (?, ?, ?)',
                [$clave, json_encode($datos), date('Y-m-d H:i:s')]
            );
        } catch (\Throwable $e) {
            $this->logger->warn('Itinerarios: no se pudo guardar el recorrido en la cache: ' . $e->getMessage());
        }
    }

    public static function crearTabla(Connection $db)
    {
        $db->executeStatement('CREATE TABLE IF NOT EXISTS itinerarios_ruta_cache (
            clave CHAR(40) NOT NULL PRIMARY KEY,
            datos LONGTEXT NOT NULL,
            creado DATETIME NOT NULL,
            INDEX itinerarios_ruta_cache_creado (creado)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public static function borrarTabla(Connection $db)
    {
        $db->executeStatement('DROP TABLE IF EXISTS itinerarios_ruta_cache');
    }
}
