<?php
namespace Itinerarios\Planificador;

/**
 * Horario semanal de un lugar, leído del campo schema:openingHours.
 *
 * Formatos aceptados (uno o varios renglones, separados por salto de línea, «;» o
 * en valores distintos del campo):
 *   schema.org      Mo-Fr 09:00-17:00 · Sa 10:00-14:00 · Mo,We,Fr 9:00-12:00,14:00-18:00 · Mo-Su 00:00-24:00
 *   español         Lunes a viernes de 9 a 12 y de 14 a 18 · Sábados 10:00-14:00 · Todos los días de 8 a 20
 *                   Martes a domingo 10-18 · Lunes: 9:00 a 17:00 · Lunes cerrado
 *
 * Es estricto a propósito: si un renglón no se entiende, el horario entero queda
 * como no interpretable y el planificador no usa el lugar. Mejor no recomendarlo
 * que recomendarlo cerrado.
 *
 * Los días van de 0 (lunes) a 6 (domingo). Cada franja es [inicio, fin] en minutos
 * desde las 0:00; si cruza la medianoche, fin pasa de 1440 (20:00-02:00 → [1200, 1560]).
 */
class Horario
{
    const DIAS = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];

    private const ALIAS = [
        'mo' => 0, 'tu' => 1, 'we' => 2, 'th' => 3, 'fr' => 4, 'sa' => 5, 'su' => 6,
        'lu' => 0, 'ma' => 1, 'mi' => 2, 'ju' => 3, 'vi' => 4, 'sá' => 5, 'do' => 6,
        'lun' => 0, 'mar' => 1, 'mie' => 2, 'mié' => 2, 'jue' => 3, 'vie' => 4, 'sab' => 5, 'sáb' => 5, 'dom' => 6,
        'lunes' => 0, 'martes' => 1, 'miercoles' => 2, 'miércoles' => 2, 'jueves' => 3, 'viernes' => 4,
        'sabado' => 5, 'sábado' => 5, 'sabados' => 5, 'sábados' => 5, 'domingo' => 6, 'domingos' => 6,
        'monday' => 0, 'tuesday' => 1, 'wednesday' => 2, 'thursday' => 3, 'friday' => 4, 'saturday' => 5, 'sunday' => 6,
    ];

    /** @var array<int, array<int, array{0:int,1:int}>> */
    private $semana;

    private function __construct(array $semana)
    {
        $this->semana = $semana;
    }

    /**
     * @param string|string[] $texto Valor(es) del campo
     * @return self|null null si está vacío o si algún renglón no se entiende
     */
    public static function interpretar($texto)
    {
        $renglones = [];
        foreach ((array) $texto as $valor) {
            foreach (preg_split('/\R|;|\s\|\s/u', (string) $valor) as $r) {
                $r = trim($r);
                if ($r !== '') {
                    $renglones[] = $r;
                }
            }
        }
        if (!$renglones) {
            return null;
        }
        $semana = array_fill(0, 7, []);
        foreach ($renglones as $renglon) {
            $leido = self::renglon($renglon);
            if ($leido === null) {
                return null;
            }
            [$dias, $franjas] = $leido;
            foreach ($dias as $d) {
                foreach ($franjas as $f) {
                    $semana[$d][] = $f;
                }
            }
        }
        foreach ($semana as &$franjas) {
            usort($franjas, function ($a, $b) {
                return $a[0] <=> $b[0];
            });
        }
        return new self($semana);
    }

    /** Horario fijo, para lugares al aire libre sin horario (ver Lugares). */
    public static function todosLosDias($inicio, $fin)
    {
        return new self(array_fill(0, 7, [[$inicio, $fin]]));
    }

    /**
     * Franjas abiertas de un día de la semana (0 = lunes), incluida la parte que
     * viene de una franja del día anterior que cruza la medianoche.
     */
    public function franjas($dia)
    {
        $out = $this->semana[$dia] ?? [];
        foreach ($this->semana[($dia + 6) % 7] ?? [] as [$ini, $fin]) {
            if ($fin > 1440) {
                $out[] = [0, $fin - 1440];
            }
        }
        usort($out, function ($a, $b) {
            return $a[0] <=> $b[0];
        });
        return $out;
    }

    public function abreAlgunDia()
    {
        return (bool) array_filter($this->semana);
    }

    /**
     * ¿Está abierto durante todo [inicio, fin] ese día? Es la verificación final del
     * plan: ninguna visita puede quedar fuera de una franja.
     */
    public function abiertoEntre($dia, $inicio, $fin)
    {
        foreach ($this->franjas($dia) as [$a, $c]) {
            if ($inicio >= $a && $fin <= $c) {
                return true;
            }
        }
        return false;
    }

    /** Texto corto para mostrar: «lun a vie 9:00–12:00 y 14:00–18:00 · sáb 10:00–14:00». */
    public function resumen()
    {
        $grupos = [];
        foreach ($this->semana as $d => $franjas) {
            $clave = json_encode($franjas);
            if ($grupos && end($grupos)['clave'] === $clave && end($grupos)['hasta'] === $d - 1) {
                $grupos[count($grupos) - 1]['hasta'] = $d;
            } else {
                $grupos[] = ['clave' => $clave, 'desde' => $d, 'hasta' => $d, 'franjas' => $franjas];
            }
        }
        $partes = [];
        foreach ($grupos as $g) {
            if (!$g['franjas']) {
                continue;
            }
            $corto = function ($d) {
                return mb_substr(self::DIAS[$d], 0, 3);
            };
            if ($g['desde'] === 0 && $g['hasta'] === 6) {
                $dias = 'todos los días';
            } elseif ($g['desde'] === $g['hasta']) {
                $dias = $corto($g['desde']);
            } else {
                $dias = $corto($g['desde']) . ' a ' . $corto($g['hasta']);
            }
            $partes[] = $dias . ' ' . implode(' y ', array_map(function ($f) {
                return $f === [0, 1440] ? 'las 24 horas' : self::hora($f[0]) . '–' . self::hora($f[1]);
            }, $g['franjas']));
        }
        return implode('; ', $partes);
    }

    public static function hora($minutos)
    {
        $minutos = (int) round($minutos) % 1440;
        return sprintf('%d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    /**
     * Un renglón: días + franjas, o días + «cerrado».
     *
     * @return array|null [[días], [[ini, fin], ...]]
     */
    private static function renglon($texto)
    {
        $t = mb_strtolower(trim($texto));
        $t = str_replace(['–', '—', '−'], '-', $t);
        $t = preg_replace('/\s+/u', ' ', $t);

        // Separar días y horas: los días son todo lo que va antes del primer número
        if (!preg_match('/^(?<dias>[^\d]*?)\s*:?\s*(?<horas>\d.*|cerrado|closed|off)?$/u', $t, $m)) {
            return null;
        }
        $dias = self::dias(preg_replace('/\s+(de las|desde las|desde|de|a partir de las|a partir de)$/u', '', trim($m['dias'], " :,.")));
        if ($dias === null) {
            return null;
        }
        $horas = trim($m['horas'] ?? '');
        if ($horas === '' && preg_match('/\b(cerrado|closed)\b/u', $m['dias'])) {
            return [$dias, []];
        }
        if (in_array($horas, ['cerrado', 'closed', 'off'], true)) {
            return [$dias, []];
        }
        $franjas = self::franjasDeTexto($horas);
        return $franjas === null ? null : [$dias, $franjas];
    }

    private static function dias($t)
    {
        $t = trim(preg_replace('/\b(cerrado|closed)\b/u', '', $t));
        $t = preg_replace('/^(los|de|el)\s+/u', '', $t);
        if ($t === '' || preg_match('/^(todos los d[ií]as|todos|diario|todo el a[ñn]o|every ?day|daily)$/u', $t)) {
            return $t === '' ? null : range(0, 6);
        }
        if (preg_match('/^(lunes a viernes|d[ií]as h[aá]biles|entre semana)$/u', $t)) {
            return range(0, 4);
        }
        if (preg_match('/^(fines de semana|fin de semana|s[aá]bados? y domingos?)$/u', $t)) {
            return [5, 6];
        }
        $dias = [];
        foreach (preg_split('/\s*(?:,|\by\b|\be\b|&)\s*/u', $t) as $parte) {
            if ($parte === '') {
                continue;
            }
            if (preg_match('/^(\S+)\s*(?:-|\ba\b|\bal\b|to)\s*(\S+)$/u', $parte, $r)) {
                $a = self::dia($r[1]);
                $b = self::dia($r[2]);
                if ($a === null || $b === null) {
                    return null;
                }
                for ($d = $a; ; $d = ($d + 1) % 7) {
                    $dias[] = $d;
                    if ($d === $b) {
                        break;
                    }
                }
                continue;
            }
            $d = self::dia($parte);
            if ($d === null) {
                return null;
            }
            $dias[] = $d;
        }
        return $dias ? array_values(array_unique($dias)) : null;
    }

    private static function dia($t)
    {
        $t = trim($t, " .:");
        return self::ALIAS[$t] ?? null;
    }

    /**
     * «09:00-12:00,14:00-18:00» · «de 9 a 12 y de 14 a 18» · «9 a 17 hs» · «10-18»
     */
    private static function franjasDeTexto($t)
    {
        $t = preg_replace('/\b(hs?|hrs?|horas)\b\.?/u', '', $t);
        $partes = preg_split('/\s*(?:,|\by\b|\band\b|\/)\s*/u', trim($t));
        $franjas = [];
        foreach ($partes as $parte) {
            $parte = preg_replace(['/\blas\s+/u', '/^(de|desde)\s+/u'], '', trim($parte));
            if ($parte === '') {
                continue;
            }
            if (!preg_match('/^(\d{1,2}(?:[:.]\d{2})?)\s*(?:-|\ba\b|hasta|to)\s*(\d{1,2}(?:[:.]\d{2})?)$/u', $parte, $m)) {
                return null;
            }
            $ini = self::minutos($m[1]);
            $fin = self::minutos($m[2]);
            if ($ini === null || $fin === null || $ini === $fin) {
                return null;
            }
            if ($fin < $ini) {
                $fin += 1440; // cruza la medianoche
            }
            $franjas[] = [$ini, $fin];
        }
        return $franjas ?: null;
    }

    private static function minutos($t)
    {
        $p = preg_split('/[:.]/', $t);
        $h = (int) $p[0];
        $min = isset($p[1]) ? (int) $p[1] : 0;
        if ($h > 24 || $min > 59 || ($h === 24 && $min > 0)) {
            return null;
        }
        return $h * 60 + $min;
    }
}
