<?php
namespace Itinerarios\Planificador;

use Itinerarios\Ruteo;

/**
 * Arma el plan «Armá tu viaje»: reparte los lugares elegidos en los días disponibles
 * y les pone hora, respetando:
 *   - el horario de cada lugar en cada fecha (nunca una visita con el lugar cerrado,
 *     ni que empiece abierto y termine cerrado);
 *   - la franja horaria que eligió el visitante para cada día;
 *   - el tiempo de traslado por calle entre lugares (OSRM), según el modo;
 *   - un almuerzo libre de una hora entre las 12:00 y las 14:30, si el día lo abarca;
 *   - un máximo de visitas por día según el ritmo.
 *
 * Lo que no entra no se fuerza: queda en sin_programar con el motivo. Al final una
 * verificación independiente vuelve a revisar cada visita contra el horario.
 *
 * Heurística: primero los lugares con menos días posibles; cada uno se inserta en
 * el día y la posición que menos tiempo agrega (traslados + esperas), con una
 * penalización para repartir entre días. Después, en cada día de hasta 7 paradas, se
 * prueban todos los órdenes y queda el mejor.
 */
class Motor
{
    const MAX_DIAS = 7;
    const RITMOS = [
        'relajado' => ['max' => 4, 'colchon' => 20],
        'moderado' => ['max' => 6, 'colchon' => 10],
        'intenso' => ['max' => 8, 'colchon' => 5],
    ];
    const ALMUERZO_DESDE = 720;   // 12:00
    const ALMUERZO_HASTA = 870;   // 14:30: si una visita terminaría después, se almuerza antes
    const ALMUERZO_MIN = 60;
    /** Metros por minuto si OSRM no responde (distancia en línea recta × 1,35). */
    const VELOCIDAD = ['pie' => 75, 'bici' => 220, 'auto' => 450];
    const ESTACIONAR_MIN = 5;
    /** En auto, lugares a menos de esta distancia (m) se recorren sin volver a estacionar. */
    const A_PIE_HASTA = 300;
    const ORDEN_EXACTO_HASTA = 7;

    const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
        'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** @var Ruteo|null */
    private $ruteo;

    private $lugares;
    private $fechas;
    private $op;
    private $t;          // matriz de traslado en minutos [id][id]
    private $m;          // matriz de distancias en metros [id][id]
    private $estimados = false;
    private $franjas;    // [id][fecha] => franjas ya recortadas al horario del visitante

    public function __construct(?Ruteo $ruteo = null)
    {
        $this->ruteo = $ruteo;
    }

    /**
     * Valida y completa las opciones del visitante.
     *
     * @throws \InvalidArgumentException con un mensaje para mostrar
     */
    public static function opciones(array $in)
    {
        $desde = self::fecha($in['desde'] ?? null);
        $hasta = self::fecha($in['hasta'] ?? null) ?: $desde;
        if (!$desde) {
            throw new \InvalidArgumentException('Elegí la fecha de llegada.');
        }
        if ($hasta < $desde) {
            throw new \InvalidArgumentException('La fecha de salida es anterior a la de llegada.');
        }
        $dias = (new \DateTimeImmutable($desde))->diff(new \DateTimeImmutable($hasta))->days + 1;
        if ($dias > self::MAX_DIAS) {
            throw new \InvalidArgumentException(sprintf('El plan puede tener hasta %d días.', self::MAX_DIAS));
        }
        $hi = self::minutos($in['hora_inicio'] ?? '9:00');
        $hf = self::minutos($in['hora_fin'] ?? '19:00');
        if ($hi === null || $hf === null || $hi < 360 || $hf > 1439 || $hf - $hi < 120) {
            throw new \InvalidArgumentException('Elegí un horario de al menos dos horas, entre las 6:00 y las 23:59.');
        }
        $modo = in_array($in['modo'] ?? '', ['pie', 'auto', 'bici'], true) ? $in['modo'] : 'pie';
        $ritmo = isset(self::RITMOS[$in['ritmo'] ?? '']) ? $in['ritmo'] : 'moderado';
        return [
            'desde' => $desde, 'hasta' => $hasta, 'hora_inicio' => $hi, 'hora_fin' => $hf,
            'modo' => $modo, 'ritmo' => $ritmo,
            'almuerzo' => !array_key_exists('almuerzo', $in) || filter_var($in['almuerzo'], FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public static function fechas(array $op)
    {
        $out = [];
        for ($d = new \DateTimeImmutable($op['desde']); $d->format('Y-m-d') <= $op['hasta']; $d = $d->modify('+1 day')) {
            $out[] = $d->format('Y-m-d');
        }
        return $out;
    }

    /**
     * Franjas en que se puede visitar el lugar esa fecha: las del horario del lugar,
     * recortadas a la franja del visitante, y solo las que alcanzan para la visita.
     */
    public static function franjasPosibles(array $lugar, $fecha, array $op)
    {
        $out = [];
        foreach (Lugares::franjasDelDia($lugar, $fecha) as [$a, $c]) {
            $a = max($a, $op['hora_inicio']);
            $c = min($c, $op['hora_fin']);
            if ($c - $a >= $lugar['duracion']) {
                $out[] = [$a, $c];
            }
        }
        return $out;
    }

    /** Fechas del viaje en que el lugar se puede visitar. */
    public static function diasPosibles(array $lugar, array $op)
    {
        return array_values(array_filter(self::fechas($op), function ($f) use ($lugar, $op) {
            return (bool) self::franjasPosibles($lugar, $f, $op);
        }));
    }

    /**
     * @param array $lugares lugares elegidos, como los arma Lugares::lugar()
     */
    public function planificar(array $lugares, array $op)
    {
        $this->lugares = [];
        foreach ($lugares as $l) {
            $this->lugares[$l['id']] = $l;
        }
        $this->op = $op;
        $this->fechas = self::fechas($op);
        $this->franjas = [];
        $ritmo = self::RITMOS[$op['ritmo']];
        $this->matrices();

        $sinProgramar = [];
        $posibles = [];
        foreach ($this->lugares as $id => $l) {
            foreach ($this->fechas as $f) {
                $this->franjas[$id][$f] = self::franjasPosibles($l, $f, $op);
            }
            $dias = array_keys(array_filter($this->franjas[$id]));
            if (!$dias) {
                $sinProgramar[$id] = $this->motivoCerrado($l);
            } else {
                $posibles[$id] = $dias;
            }
        }

        // Más restringidos primero; a igualdad, las visitas más largas
        uksort($posibles, function ($a, $b) use ($posibles) {
            return [count($posibles[$a]), -$this->lugares[$a]['duracion'], $a]
                <=> [count($posibles[$b]), -$this->lugares[$b]['duracion'], $b];
        });

        $orden = array_fill_keys($this->fechas, []);
        foreach ($posibles as $id => $dias) {
            $mejor = null;
            foreach ($dias as $f) {
                if (count($orden[$f]) >= $ritmo['max']) {
                    continue;
                }
                $base = $orden[$f] ? $this->simular($f, $orden[$f])['costo'] : 0;
                $reparto = 25 * count($orden[$f]); // empuja a repartir entre días
                $entro = false;
                for ($k = 0; $k <= count($orden[$f]); $k++) {
                    $prueba = $orden[$f];
                    array_splice($prueba, $k, 0, [$id]);
                    $s = $this->simular($f, $prueba);
                    if (!$s) {
                        continue;
                    }
                    $entro = true;
                    $costo = $s['costo'] - $base + $reparto;
                    if (!$mejor || $costo < $mejor[0]) {
                        $mejor = [$costo, $f, $prueba];
                    }
                }
                // Si no entra en ningún hueco del orden actual, probar reordenando el día
                if (!$entro && count($orden[$f]) + 1 <= self::ORDEN_EXACTO_HASTA) {
                    $r = $this->mejorOrden($f, array_merge($orden[$f], [$id]));
                    if ($r && (!$mejor || $r['costo'] - $base + $reparto < $mejor[0])) {
                        $mejor = [$r['costo'] - $base + $reparto, $f, $r['orden']];
                    }
                }
            }
            if ($mejor) {
                $orden[$mejor[1]] = $mejor[2];
            } else {
                $sinProgramar[$id] = $this->motivoNoEntra($id, $dias, $orden, $ritmo['max']);
            }
        }

        $dias = [];
        foreach ($this->fechas as $f) {
            if (count($orden[$f]) > 1 && count($orden[$f]) <= self::ORDEN_EXACTO_HASTA) {
                $r = $this->mejorOrden($f, $orden[$f]);
                if ($r) {
                    $orden[$f] = $r['orden'];
                }
            }
            $dias[] = $this->dia($f, $orden[$f] ? $this->simular($f, $orden[$f]) : null);
        }

        // Verificación independiente: ninguna visita fuera de horario ni de la franja del visitante
        foreach ($dias as &$dia) {
            foreach ($dia['paradas'] as $n => $p) {
                $problema = $this->verificar($dia['fecha'], $p);
                if ($problema) {
                    unset($dia['paradas'][$n]);
                    $sinProgramar[$p['id']] = $problema;
                }
            }
            $dia['paradas'] = array_values($dia['paradas']);
        }
        unset($dia);

        return [
            'dias' => $dias,
            'sin_programar' => array_map(function ($id, $motivo) {
                return ['id' => $id, 'titulo' => $this->lugares[$id]['titulo'], 'motivo' => $motivo];
            }, array_keys($sinProgramar), $sinProgramar),
            'tiempos_estimados' => $this->estimados,
        ];
    }

    /**
     * Recorre el día en ese orden. null si alguna visita no entra en su horario.
     */
    private function simular($fecha, array $orden)
    {
        $op = $this->op;
        $colchon = self::RITMOS[$op['ritmo']]['colchon'];
        $almuerzaEseDia = $op['almuerzo'] && $op['hora_inicio'] <= 750 && $op['hora_fin'] >= self::ALMUERZO_HASTA;
        $t = $op['hora_inicio'];
        $prev = null;
        $almuerzo = null;
        $paradas = [];
        $traslados = 0;
        $esperas = 0;
        foreach ($orden as $id) {
            $l = $this->lugares[$id];
            $viaje = $prev === null ? 0 : $this->t[$prev][$id];
            if ($viaje === null) {
                return null; // sin camino por calle
            }
            // Almuerzo antes de salir hacia la próxima visita
            if ($almuerzaEseDia && !$almuerzo && $prev !== null && $t >= 690
                && ($t >= self::ALMUERZO_DESDE || $t + $viaje + $l['duracion'] > self::ALMUERZO_HASTA)
            ) {
                $ini = max($t, self::ALMUERZO_DESDE);
                $almuerzo = [$ini, $ini + self::ALMUERZO_MIN];
                $t = $almuerzo[1];
            }
            $llega = $t + $viaje;
            $inicio = null;
            foreach ($this->franjas[$id][$fecha] as [$a, $c]) {
                $s = max($llega, $a);
                if ($s + $l['duracion'] <= $c) {
                    $inicio = $s;
                    break;
                }
            }
            if ($inicio === null) {
                return null;
            }
            $paradas[] = [
                'id' => $id, 'llegada' => $llega, 'inicio' => $inicio, 'fin' => $inicio + $l['duracion'],
                'traslado_min' => $prev === null ? null : $viaje,
                'traslado_m' => $prev === null ? null : $this->m[$prev][$id],
            ];
            $traslados += $viaje;
            $esperas += $inicio - $llega;
            $t = $inicio + $l['duracion'] + $colchon;
            $prev = $id;
        }
        $fin = $t - $colchon;
        return [
            'paradas' => $paradas, 'almuerzo' => $almuerzo, 'fin' => $fin,
            'traslados' => $traslados, 'esperas' => $esperas,
            // Se minimiza el tiempo muerto; el fin del día desempata
            'costo' => $traslados + $esperas + $fin / 1000,
        ];
    }

    private function mejorOrden($fecha, array $ids)
    {
        $mejor = null;
        foreach (self::permutaciones($ids) as $p) {
            $s = $this->simular($fecha, $p);
            if ($s && (!$mejor || $s['costo'] < $mejor['costo'])) {
                $mejor = ['orden' => $p, 'costo' => $s['costo']];
            }
        }
        return $mejor;
    }

    private static function permutaciones(array $a)
    {
        if (count($a) <= 1) {
            yield $a;
            return;
        }
        foreach ($a as $i => $x) {
            $resto = $a;
            unset($resto[$i]);
            foreach (self::permutaciones(array_values($resto)) as $p) {
                array_unshift($p, $x);
                yield $p;
            }
        }
    }

    private function dia($fecha, $s)
    {
        $d = new \DateTimeImmutable($fecha);
        $etiqueta = sprintf('%s %d de %s', ucfirst(Horario::DIAS[(int) $d->format('N') - 1]), (int) $d->format('j'),
            self::MESES[(int) $d->format('n') - 1]);
        $paradas = [];
        foreach ($s['paradas'] ?? [] as $p) {
            $l = $this->lugares[$p['id']];
            $paradas[] = [
                'id' => $p['id'], 'titulo' => $l['titulo'], 'tipo' => $l['tipo'], 'url' => $l['url'] ?? null,
                'imagen' => $l['imagen'] ?? null, 'lat' => $l['lat'], 'lng' => $l['lng'],
                'inicio_min' => $p['inicio'], 'fin_min' => $p['fin'],
                'llegada' => Horario::hora($p['llegada']), 'inicio' => Horario::hora($p['inicio']),
                'fin' => Horario::hora($p['fin']), 'espera_min' => $p['inicio'] - $p['llegada'],
                'traslado_min' => $p['traslado_min'], 'traslado_m' => $p['traslado_m'],
                'horario_texto' => $l['horario_texto'], 'duracion' => $l['duracion'],
            ];
        }
        $geometria = null;
        $ruteo = null;
        if (count($paradas) >= 2) {
            $ruta = $this->ruteo ? $this->ruteo->ruta(array_map(function ($p) {
                return [$p['lng'], $p['lat']];
            }, $paradas), $this->perfil()) : null;
            $geometria = $ruta['geometry'] ?? null;
            $ruteo = $ruta ? 'streets' : 'unavailable';
        }
        return [
            'fecha' => $fecha, 'etiqueta' => $etiqueta, 'paradas' => $paradas,
            'almuerzo' => !empty($s['almuerzo']) ? ['inicio' => Horario::hora($s['almuerzo'][0]),
                'fin' => Horario::hora($s['almuerzo'][1]), 'inicio_min' => $s['almuerzo'][0]] : null,
            'fin' => $s ? Horario::hora($s['fin']) : null,
            'traslado_total_min' => $s['traslados'] ?? 0,
            'geometria' => $geometria, 'ruteo' => $ruteo,
        ];
    }

    private function verificar($fecha, array $p)
    {
        $l = $this->lugares[$p['id']];
        if ($p['inicio_min'] < $this->op['hora_inicio'] || $p['fin_min'] > $this->op['hora_fin']) {
            return 'Quedaba fuera de tu horario: se sacó del plan.';
        }
        foreach (Lugares::franjasDelDia($l, $fecha) as [$a, $c]) {
            if ($p['inicio_min'] >= $a && $p['fin_min'] <= $c) {
                return null;
            }
        }
        return 'Quedaba fuera del horario del lugar: se sacó del plan.';
    }

    private function motivoCerrado(array $l)
    {
        $abreAlgunaFecha = false;
        foreach ($this->fechas as $f) {
            if (Lugares::franjasDelDia($l, $f)) {
                $abreAlgunaFecha = true;
            }
        }
        if (!$abreAlgunaFecha) {
            return sprintf('Está cerrado los días que elegiste. Abre %s.', $l['horario_texto']);
        }
        return sprintf('Esos días no abre dentro de tu horario (%s a %s), o no alcanza para la visita de %d minutos. Abre %s.',
            Horario::hora($this->op['hora_inicio']), Horario::hora($this->op['hora_fin']), $l['duracion'], $l['horario_texto']);
    }

    private function motivoNoEntra($id, array $dias, array $orden, $max)
    {
        $otros = array_diff(array_keys($this->lugares), [$id]);
        $cerca = array_filter($otros, function ($o) use ($id) {
            return $this->t[$o][$id] !== null && $this->t[$o][$id] <= 60;
        });
        if ($otros && !$cerca && $this->op['modo'] === 'pie') {
            return 'Queda a más de una hora a pie de los otros lugares: probá con «En auto» o sumá un día.';
        }
        $llenos = array_filter($dias, function ($f) use ($orden, $max) {
            return count($orden[$f]) >= $max;
        });
        if (count($llenos) === count($dias)) {
            return 'Los días en que abre ya tienen todas las visitas de tu ritmo: probá un ritmo más intenso o sumá un día.';
        }
        return 'No entra en el tiempo disponible de los días en que abre: sumá un día, ampliá el horario o quitá otro lugar.';
    }

    private function perfil()
    {
        return $this->op['modo'] === 'auto' ? Ruteo::PERFIL_AUTO : Ruteo::PERFIL_PIE;
    }

    /** Tiempos (min) y distancias (m) por calle entre todos los lugares elegidos. */
    private function matrices()
    {
        $ids = array_keys($this->lugares);
        $this->t = [];
        $this->m = [];
        $tabla = $this->ruteo && count($ids) > 1 ? $this->ruteo->matriz(array_map(function ($id) {
            return [$this->lugares[$id]['lng'], $this->lugares[$id]['lat']];
        }, $ids), $this->perfil()) : null;
        $this->estimados = count($ids) > 1 && !$tabla;
        $extra = $this->op['modo'] === 'auto' ? self::ESTACIONAR_MIN : 0;
        foreach ($ids as $i => $a) {
            foreach ($ids as $j => $b) {
                if ($a === $b) {
                    $this->t[$a][$b] = 0;
                    $this->m[$a][$b] = 0;
                    continue;
                }
                if ($tabla) {
                    $seg = $tabla['durations'][$i][$j];
                    $this->m[$a][$b] = $tabla['distances'][$i][$j] === null ? null : (int) round($tabla['distances'][$i][$j]);
                    $this->t[$a][$b] = $seg === null ? null
                        : (int) ceil(($this->op['modo'] === 'bici' ? $seg / 3 : $seg) / 60)
                            + ($this->m[$a][$b] > self::A_PIE_HASTA ? $extra : 0);
                } else {
                    $metros = self::metros($this->lugares[$a], $this->lugares[$b]) * 1.35;
                    $this->m[$a][$b] = (int) round($metros);
                    $this->t[$a][$b] = (int) ceil($metros / self::VELOCIDAD[$this->op['modo']])
                        + ($metros > self::A_PIE_HASTA ? $extra : 0);
                }
            }
        }
    }

    private static function metros(array $a, array $b)
    {
        $r = 6371008.8;
        [$la1, $lo1, $la2, $lo2] = array_map('deg2rad', [$a['lat'], $a['lng'], $b['lat'], $b['lng']]);
        $h = sin(($la2 - $la1) / 2) ** 2 + cos($la1) * cos($la2) * sin(($lo2 - $lo1) / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($h)));
    }

    private static function fecha($v)
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }

    private static function minutos($v)
    {
        if (is_int($v)) {
            return $v;
        }
        if (!is_string($v) || !preg_match('/^(\d{1,2}):(\d{2})$/', $v, $m) || $m[1] > 23 || $m[2] > 59) {
            return null;
        }
        return $m[1] * 60 + $m[2];
    }
}
