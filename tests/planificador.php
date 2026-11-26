<?php
/**
 * Pruebas del horario y del motor del planificador. No necesitan Omeka:
 *
 *   php tests/planificador.php
 *
 * La última prueba arma miles de planes al azar y verifica, por fuera del motor, que
 * ninguna visita caiga con el lugar cerrado, fuera de la franja del visitante, se
 * superponga con otra o no deje tiempo para el traslado.
 */
require __DIR__ . '/../src/Ruteo.php';
require __DIR__ . '/../src/Planificador/Horario.php';
require __DIR__ . '/../src/Planificador/Lugares.php';
require __DIR__ . '/../src/Planificador/Motor.php';

use Itinerarios\Planificador\Horario;
use Itinerarios\Planificador\Lugares;
use Itinerarios\Planificador\Motor;

$fallas = 0;
$pruebas = 0;
function ok($cond, $msg)
{
    global $fallas, $pruebas;
    $pruebas++;
    if (!$cond) {
        $fallas++;
        echo "FALLA: $msg\n";
    }
}

// --- Horario -------------------------------------------------------------------
$casos = [
    'Mo-Fr 09:00-17:00' => [0 => [[540, 1020]], 4 => [[540, 1020]], 5 => []],
    'Lunes a viernes de 9 a 12 y de 14 a 18' => [0 => [[540, 720], [840, 1080]], 6 => []],
    'Sábados 10:00-14:00' => [5 => [[600, 840]], 4 => []],
    'Todos los días de 8 a 20' => [6 => [[480, 1200]]],
    'Martes a domingo 10-18' => [0 => [], 1 => [[600, 1080]], 6 => [[600, 1080]]],
    'Lunes: 9:00 a 17:00' => [0 => [[540, 1020]], 1 => []],
    "Mo-Sa 09:00-12:00\nSu 10:00-13:00" => [5 => [[540, 720]], 6 => [[600, 780]]],
    'Mo,We,Fr 9:00-12:00,14:00-18:00' => [2 => [[540, 720], [840, 1080]], 1 => []],
    'Lunes a sábado de 9 a 12' => [5 => [[540, 720]], 6 => []],
    'Fines de semana 10 a 19 hs' => [5 => [[600, 1140]], 0 => []],
    'Vi-Sa 20:00-02:00' => [4 => [[1200, 1560]], 5 => [[0, 120], [1200, 1560]], 6 => [[0, 120]]],
    'Mo-Su 00:00-24:00' => [3 => [[0, 1440]]],
    // El formato fijo del modelo de datos (modelo/ficha-recurso.csv, campo horario)
    'Lu-Vi 09:00-17:00; Sa 10:00-14:00' => [0 => [[540, 1020]], 4 => [[540, 1020]], 5 => [[600, 840]], 6 => []],
    'Ma-Do 10:00-18:00' => [0 => [], 1 => [[600, 1080]], 6 => [[600, 1080]]],
    'Lu,Mi,Vi 9:00-12:00,15:00-19:00' => [2 => [[540, 720], [900, 1140]], 3 => []],
];
foreach ($casos as $texto => $esperado) {
    $h = Horario::interpretar($texto);
    ok($h !== null, "interpreta «{$texto}»");
    if ($h) {
        foreach ($esperado as $dia => $franjas) {
            ok($h->franjas($dia) == $franjas, "«{$texto}» día $dia: " . json_encode($h->franjas($dia)) . ' ≠ ' . json_encode($franjas));
        }
    }
}
foreach (['Consultar', 'de mañana', 'Lunes 9 a', 'abierto en temporada', 'Mo-Fr 25:00-26:00', 'Lunes a viernes; consultar feriados'] as $malo) {
    ok(Horario::interpretar($malo) === null, "rechaza «{$malo}»");
}
ok(Horario::interpretar('Lunes cerrado; Martes a domingo 10-18')->franjas(0) === [], 'lunes cerrado explícito');
ok(Horario::interpretar('Mo-Fr 09:00-17:00')->resumen() === 'lun a vie 9:00–17:00', 'resumen: ' . Horario::interpretar('Mo-Fr 09:00-17:00')->resumen());

// --- Luz del día ---------------------------------------------------------------
[$sale, $pone] = Lugares::luzDelDia('2026-12-21');
// Uruguay usa UTC-3 y está al oeste: en diciembre el sol se pone cerca de las 20:00
ok($sale > 5 * 60 && $sale < 6 * 60 && $pone > 19 * 60 + 40 && $pone < 20 * 60 + 30, "luz en verano: $sale-$pone");
[$sale, $pone] = Lugares::luzDelDia('2026-06-21');
ok($sale > 7 * 60 && $sale < 8 * 60 + 15 && $pone > 17 * 60 && $pone < 18 * 60, "luz en invierno: $sale-$pone");

// --- Motor: casos concretos ------------------------------------------------------
function lugar($id, $horario, $dur = 45, $lat = -34.099, $lng = -56.215, $tipo = 'Museo o centro de interpretación')
{
    $h = $horario === 'luz' ? null : Horario::interpretar($horario);
    return ['id' => $id, 'titulo' => "L$id", 'tipo' => $tipo, 'lat' => $lat, 'lng' => $lng, 'duracion' => $dur,
        'fuente_horario' => $horario === 'luz' ? 'luz_del_dia' : 'cargado', 'horario' => $h,
        'horario_texto' => $h ? $h->resumen() : 'con luz de día'];
}
$motor = new Motor();
// 2026-11-30 es lunes
$op = Motor::opciones(['desde' => '2026-11-30', 'hasta' => '2026-11-30', 'hora_inicio' => '09:00', 'hora_fin' => '18:00']);
$r = $motor->planificar([lugar(1, 'Martes a domingo 10-18'), lugar(2, 'Lunes a viernes 9 a 12')], $op);
ok(count($r['dias'][0]['paradas']) === 1 && $r['dias'][0]['paradas'][0]['id'] === 2, 'el lunes solo entra el que abre el lunes');
ok(count($r['sin_programar']) === 1 && strpos($r['sin_programar'][0]['motivo'], 'cerrado') !== false, 'motivo cerrado: ' . json_encode($r['sin_programar']));

$op = Motor::opciones(['desde' => '2026-11-30', 'hasta' => '2026-12-01', 'hora_inicio' => '09:00', 'hora_fin' => '18:00']);
$r = $motor->planificar([lugar(1, 'Martes a domingo 10-18'), lugar(2, 'Lunes a viernes 9 a 12')], $op);
ok(!$r['sin_programar'], 'con el martes entran los dos');
$martes = array_column($r['dias'][1]['paradas'], null, 'id');
ok(isset($martes[1]) && $martes[1]['inicio_min'] >= 600, 'el que abre martes a las 10 va el martes y no antes de las 10: ' . json_encode($r['dias']));

// Visita que no termina antes del cierre: no se programa aunque abra
$op = Motor::opciones(['desde' => '2026-12-01', 'hasta' => '2026-12-01', 'hora_inicio' => '11:30', 'hora_fin' => '18:00']);
$r = $motor->planificar([lugar(3, 'Martes 9 a 12', 45)], $op);
ok(count($r['sin_programar']) === 1, 'visita de 45 min con 30 min abiertos no entra');

// Almuerzo
$op = Motor::opciones(['desde' => '2026-12-01', 'hasta' => '2026-12-01', 'hora_inicio' => '09:00', 'hora_fin' => '19:00']);
$varios = [];
for ($i = 1; $i <= 5; $i++) {
    $varios[] = lugar($i, 'Todos los días 9 a 19', 60, -34.099 + $i * 0.001, -56.215);
}
$r = $motor->planificar($varios, $op);
$alm = $r['dias'][0]['almuerzo'];
ok($alm && $alm['inicio_min'] >= 720 && $alm['inicio_min'] <= 870, 'almuerzo entre 12:00 y 14:30: ' . json_encode($alm));
foreach ($r['dias'][0]['paradas'] as $p) {
    ok(!$alm || $p['fin_min'] <= $alm['inicio_min'] || $p['inicio_min'] >= $alm['inicio_min'] + 60, "la visita {$p['id']} no se pisa con el almuerzo");
}

// Parque sin horario: solo con luz de día (en invierno no a las 19:30)
$op = Motor::opciones(['desde' => '2026-06-20', 'hasta' => '2026-06-20', 'hora_inicio' => '18:30', 'hora_fin' => '22:00']);
$r = $motor->planificar([lugar(9, 'luz', 45, -34.099, -56.215, 'Parque o espacio público')], $op);
ok(count($r['sin_programar']) === 1, 'parque de noche en invierno: no');

// Lejos a pie
$op = Motor::opciones(['desde' => '2026-12-01', 'hasta' => '2026-12-01', 'hora_inicio' => '09:00', 'hora_fin' => '18:00', 'modo' => 'pie']);
$r = $motor->planificar([lugar(1, 'Todos los días 9 a 18'), lugar(2, 'Todos los días 9 a 18', 45, -33.72, -56.33)], $op);
ok(count($r['sin_programar']) === 1 && strpos($r['sin_programar'][0]['motivo'], 'auto') !== false, 'a 40 km a pie: sugiere auto. ' . json_encode($r['sin_programar']));
$op['modo'] = 'auto';
$r = $motor->planificar([lugar(1, 'Todos los días 9 a 18'), lugar(2, 'Todos los días 9 a 18', 45, -33.72, -56.33)], $op);
ok(!$r['sin_programar'], 'en auto entran los dos');

// Opciones inválidas
foreach ([['desde' => '2026-12-01', 'hasta' => '2026-12-20'], ['desde' => '2026-12-02', 'hasta' => '2026-12-01'],
          ['desde' => '2026-12-01', 'hora_inicio' => '10:00', 'hora_fin' => '11:00'], []] as $malas) {
    $lanzo = false;
    try {
        Motor::opciones($malas);
    } catch (InvalidArgumentException $e) {
        $lanzo = true;
    }
    ok($lanzo, 'rechaza opciones ' . json_encode($malas));
}

// --- Motor: miles de planes al azar -------------------------------------------------
mt_srand(20261126);
$horarios = ['Mo-Fr 09:00-17:00', 'Martes a domingo 10-18', 'Lunes a viernes de 9 a 12 y de 14 a 18', 'Sábados 10:00-14:00',
    'Todos los días de 8 a 20', 'Fines de semana 10 a 19', 'Mo,We,Fr 9:00-12:00,14:00-18:00', 'Ju-Do 15:00-23:00',
    'Vi-Sa 20:00-02:00', 'Mo-Su 11:00-13:00', 'luz'];
$visitas = 0;
for ($n = 0; $n < 1500; $n++) {
    $lugares = [];
    for ($i = 1, $k = mt_rand(1, 9); $i <= $k; $i++) {
        $lugares[] = lugar($i, $horarios[mt_rand(0, count($horarios) - 1)], [20, 30, 45, 60, 90, 120][mt_rand(0, 5)],
            -34.10 + mt_rand(-40, 40) / 1000, -56.215 + mt_rand(-40, 40) / 1000,
            mt_rand(0, 1) ? 'Parque o espacio público' : 'Museo o centro de interpretación');
    }
    $desde = (new DateTimeImmutable('2026-01-01'))->modify('+' . mt_rand(0, 364) . ' days');
    $hi = mt_rand(6, 14);
    $op = Motor::opciones([
        'desde' => $desde->format('Y-m-d'), 'hasta' => $desde->modify('+' . mt_rand(0, 3) . ' days')->format('Y-m-d'),
        'hora_inicio' => sprintf('%02d:%02d', $hi, mt_rand(0, 1) * 30), 'hora_fin' => sprintf('%02d:00', mt_rand($hi + 3, 23)),
        'modo' => ['pie', 'auto', 'bici'][mt_rand(0, 2)], 'ritmo' => ['relajado', 'moderado', 'intenso'][mt_rand(0, 2)],
        'almuerzo' => (bool) mt_rand(0, 1),
    ]);
    $r = $motor->planificar($lugares, $op);
    $porId = array_column($lugares, null, 'id');
    $vistos = [];
    foreach ($r['dias'] as $dia) {
        $prevFin = null;
        foreach ($dia['paradas'] as $p) {
            $visitas++;
            $l = $porId[$p['id']];
            $abierto = false;
            foreach (Lugares::franjasDelDia($l, $dia['fecha']) as [$a, $c]) {
                $abierto = $abierto || ($p['inicio_min'] >= $a && $p['fin_min'] <= $c);
            }
            ok($abierto, "plan $n: {$p['id']} ({$l['horario_texto']}) el {$dia['fecha']} {$p['inicio']}-{$p['fin']} con el lugar cerrado");
            ok($p['inicio_min'] >= $op['hora_inicio'] && $p['fin_min'] <= $op['hora_fin'], "plan $n: fuera de la franja del visitante");
            ok($p['fin_min'] - $p['inicio_min'] === $l['duracion'], "plan $n: duración");
            if ($prevFin !== null) {
                ok($p['inicio_min'] >= $prevFin + $p['traslado_min'], "plan $n: no da el tiempo de traslado");
            }
            if ($dia['almuerzo']) {
                $ai = $dia['almuerzo']['inicio_min'];
                ok($p['fin_min'] <= $ai || $p['inicio_min'] >= $ai + 60, "plan $n: visita encima del almuerzo");
            }
            ok(!isset($vistos[$p['id']]), "plan $n: lugar repetido");
            $vistos[$p['id']] = true;
            $prevFin = $p['fin_min'];
        }
        ok(count($dia['paradas']) <= Motor::RITMOS[$op['ritmo']]['max'], "plan $n: más visitas que el ritmo");
    }
    foreach ($r['sin_programar'] as $s) {
        ok(!isset($vistos[$s['id']]), "plan $n: programado y sin programar a la vez");
        $vistos[$s['id']] = true;
    }
    ok(count($vistos) === count($lugares), "plan $n: se perdió un lugar");
}

echo "$pruebas comprobaciones, $visitas visitas al azar verificadas, $fallas fallas\n";
exit($fallas ? 1 : 0);
