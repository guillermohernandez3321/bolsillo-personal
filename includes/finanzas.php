<?php
declare(strict_types=1);

/**
 * Lógica de cálculo del presupuesto.
 *
 * Regla para no contar dos veces: los pagos a deudas se registran SOLO como "abonos"
 * (tabla abonos), nunca como gastos. El presupuesto del mes es:
 *
 *   Disponible = Ingresos − Gastos − Cuotas de deuda del mes
 *   Cuotas de deuda del mes = por cada deuda: máx(cuota esperada, lo abonado en el mes)
 *                           = abonado en el mes + lo que falta por pagar de la cuota
 */

function config_salario(int $uid): array
{
    $st = db()->prepare('SELECT sueldo_mensual, frecuencia, dia_pago_1, dia_pago_2 FROM config_salario WHERE usuario_id = ?');
    $st->execute([$uid]);
    $c = $st->fetch();
    return $c ?: ['sueldo_mensual' => 0, 'frecuencia' => 'mensual', 'dia_pago_1' => 30, 'dia_pago_2' => null];
}

/** Fechas y montos de pago del salario dentro de un mes. */
function pagos_salario_mes(array $cfg, int $anio, int $mes): array
{
    $sueldo = (float)$cfg['sueldo_mensual'];
    if ($sueldo <= 0) {
        return [];
    }
    if ($cfg['frecuencia'] === 'quincenal' && $cfg['dia_pago_2']) {
        $mitad = round($sueldo / 2, 2);
        $pagos = [
            ['fecha' => fecha_en_mes($anio, $mes, (int)$cfg['dia_pago_1']), 'monto' => $mitad, 'desc' => 'Salario - 1ª quincena'],
            ['fecha' => fecha_en_mes($anio, $mes, (int)$cfg['dia_pago_2']), 'monto' => round($sueldo - $mitad, 2), 'desc' => 'Salario - 2ª quincena'],
        ];
        usort($pagos, fn($a, $b) => strcmp($a['fecha'], $b['fecha']));
        return $pagos;
    }
    return [['fecha' => fecha_en_mes($anio, $mes, (int)$cfg['dia_pago_1']), 'monto' => $sueldo, 'desc' => 'Salario mensual']];
}

/** Deudas con su situación para un mes concreto. */
function deudas_mes(int $uid, int $anio, int $mes): array
{
    [$ini, $fin] = rango_mes($anio, $mes);
    $st = db()->prepare(
        'SELECT d.*,
            COALESCE((SELECT SUM(a.monto - a.interes) FROM abonos a WHERE a.deuda_id = d.id AND a.fecha < ?), 0) AS capital_previo,
            COALESCE((SELECT SUM(a.monto) FROM abonos a WHERE a.deuda_id = d.id AND a.fecha BETWEEN ? AND ?), 0) AS pagado_mes,
            COALESCE((SELECT SUM(a.monto - a.interes) FROM abonos a WHERE a.deuda_id = d.id AND a.fecha <= ?), 0) AS capital_hasta_fin
         FROM deudas d
         WHERE d.usuario_id = ? AND d.fecha_inicio <= ?
         ORDER BY d.dia_pago, d.nombre'
    );
    $st->execute([$ini, $ini, $fin, $fin, $uid, $fin]);
    $hoy = date('Y-m-d');
    $res = [];
    foreach ($st as $d) {
        $saldoIni  = max(0.0, (float)$d['saldo_inicial'] - (float)$d['capital_previo']);
        $saldoFin  = max(0.0, (float)$d['saldo_inicial'] - (float)$d['capital_hasta_fin']);
        $pagado    = (float)$d['pagado_mes'];
        $aplica    = (int)$d['activa'] === 1 && $saldoIni > 0.004;
        $intEst    = $saldoIni * (float)$d['tasa_interes'] / 1200;
        $cuotaMes  = $aplica ? round(min((float)$d['cuota_mensual'], $saldoIni + $intEst), 2) : 0.0;
        if ($cuotaMes <= 0 && $pagado <= 0) {
            continue; // sin obligaciones este mes
        }
        $pendiente = max(0.0, round($cuotaMes - $pagado, 2));
        $fechaPago = fecha_en_mes($anio, $mes, (int)$d['dia_pago']);
        $dias      = (int)round((strtotime($fechaPago) - strtotime($hoy)) / 86400);
        if ($pendiente <= 0) {
            $estado = 'pagado';
        } elseif ($dias < 0) {
            $estado = 'vencido';
        } elseif ($dias <= 7) {
            $estado = 'proximo';
        } else {
            $estado = 'pendiente';
        }
        $res[] = [
            'id' => (int)$d['id'], 'nombre' => $d['nombre'], 'entidad' => $d['entidad'], 'tipo' => $d['tipo'],
            'tasa' => (float)$d['tasa_interes'], 'cuota_mensual' => (float)$d['cuota_mensual'],
            'saldo_inicio' => $saldoIni, 'saldo_fin' => $saldoFin,
            'cuota_mes' => $cuotaMes, 'pagado_mes' => $pagado, 'pendiente' => $pendiente,
            'compromiso' => max($cuotaMes, $pagado), 'fecha_pago' => $fechaPago, 'dias' => $dias, 'estado' => $estado,
        ];
    }
    return $res;
}

/** Categorías con su límite efectivo del mes y lo gastado. */
function categorias_mes(int $uid, int $anio, int $mes): array
{
    [$ini, $fin] = rango_mes($anio, $mes);
    $st = db()->prepare(
        'SELECT c.id, c.nombre, c.ambito, c.color, c.limite_mensual, l.limite AS limite_mes,
                COALESCE(l.limite, c.limite_mensual) AS limite,
                COALESCE((SELECT SUM(g.monto) FROM gastos g WHERE g.categoria_id = c.id AND g.fecha BETWEEN ? AND ?), 0) AS gastado
         FROM categorias c
         LEFT JOIN limites_categoria l ON l.categoria_id = c.id AND l.anio = ? AND l.mes = ?
         WHERE c.usuario_id = ?
         ORDER BY gastado DESC, c.nombre'
    );
    $st->execute([$ini, $fin, $anio, $mes, $uid]);
    $res = [];
    foreach ($st as $c) {
        $lim = $c['limite'] === null ? null : (float)$c['limite'];
        $g   = (float)$c['gastado'];
        $p   = ($lim !== null && $lim > 0) ? $g / $lim * 100 : null;
        if ($lim === null) {
            $estado = 'sin_limite';
        } elseif ($g > $lim) {
            $estado = 'excedida';
        } elseif ($p !== null && $p >= 80) {
            $estado = 'alerta';
        } else {
            $estado = 'ok';
        }
        $res[] = [
            'id' => (int)$c['id'], 'nombre' => $c['nombre'], 'ambito' => $c['ambito'], 'color' => $c['color'],
            'limite_default' => $c['limite_mensual'] === null ? null : (float)$c['limite_mensual'],
            'limite_mes' => $c['limite_mes'] === null ? null : (float)$c['limite_mes'],
            'limite' => $lim, 'gastado' => $g, 'porcentaje' => $p,
            'diferencia' => $lim === null ? null : $lim - $g, 'estado' => $estado,
        ];
    }
    return $res;
}

/** Resumen completo del presupuesto de un mes. */
function resumen_mes(int $uid, int $anio, int $mes): array
{
    $db = db();
    [$ini, $fin] = rango_mes($anio, $mes);

    $ing = ['salario' => 0.0, 'adicional' => 0.0, 'extraordinario' => 0.0];
    $st = $db->prepare('SELECT tipo, SUM(monto) AS t FROM ingresos WHERE usuario_id = ? AND fecha BETWEEN ? AND ? GROUP BY tipo');
    $st->execute([$uid, $ini, $fin]);
    foreach ($st as $r) {
        $ing[$r['tipo']] = (float)$r['t'];
    }

    $gas = ['fijo' => 0.0, 'variable' => 0.0];
    $st = $db->prepare('SELECT tipo, SUM(monto) AS t FROM gastos WHERE usuario_id = ? AND fecha BETWEEN ? AND ? GROUP BY tipo');
    $st->execute([$uid, $ini, $fin]);
    foreach ($st as $r) {
        $gas[$r['tipo']] = (float)$r['t'];
    }

    $cats   = categorias_mes($uid, $anio, $mes);
    $deudas = deudas_mes($uid, $anio, $mes);
    $cfg    = config_salario($uid);

    $ingresos   = round(array_sum($ing), 2);
    $gastos     = round(array_sum($gas), 2);
    $cuotas     = round(array_sum(array_column($deudas, 'compromiso')), 2);
    $pagadoDeu  = round(array_sum(array_column($deudas, 'pagado_mes')), 2);
    $pendDeu    = round(array_sum(array_column($deudas, 'pendiente')), 2);
    $egresos    = $gastos + $cuotas;
    $disponible = round($ingresos - $egresos, 2);
    $usado      = $ingresos > 0 ? $egresos / $ingresos * 100 : ($egresos > 0 ? null : 0.0);

    // Planificado
    $limites      = array_filter(array_column($cats, 'limite'), fn($v) => $v !== null);
    $gastoPlan    = round(array_sum($limites), 2);
    $salarioPlan  = (float)$cfg['sueldo_mensual'];
    $ingresoPlan  = round(max($salarioPlan, $ing['salario']) + $ing['adicional'] + $ing['extraordinario'], 2);
    $cuotaPlan    = round(array_sum(array_column($deudas, 'cuota_mes')), 2);

    $alertas = array_values(array_filter($cats, fn($c) => in_array($c['estado'], ['excedida', 'alerta'], true)));

    return [
        'anio' => $anio, 'mes' => $mes, 'inicio' => $ini, 'fin' => $fin,
        'ingresos_detalle' => $ing, 'gastos_detalle' => $gas,
        'ingresos' => $ingresos, 'gastos' => $gastos,
        'cuotas_deuda' => $cuotas, 'deuda_pagado' => $pagadoDeu, 'deuda_pendiente' => $pendDeu,
        'egresos' => round($egresos, 2), 'disponible' => $disponible,
        'disponible_hoy' => round($ingresos - $gastos - $pagadoDeu, 2),
        'porcentaje_usado' => $usado, 'deficit' => $disponible < 0,
        'categorias' => $cats, 'deudas' => $deudas, 'alertas' => $alertas,
        'config' => $cfg,
        'salario_registrado' => $ing['salario'] > 0,
        'plan' => [
            'ingresos' => $ingresoPlan, 'gastos' => $gastoPlan, 'cuotas' => $cuotaPlan,
            'disponible' => round($ingresoPlan - $gastoPlan - $cuotaPlan, 2),
        ],
    ];
}

/** Totales mensuales para los N meses que terminan en el periodo indicado. */
function serie_meses(int $uid, int $anio, int $mes, int $n = 6): array
{
    $meses = [];
    [$a, $m] = [$anio, $mes];
    for ($i = 0; $i < $n; $i++) {
        array_unshift($meses, periodo_str($a, $m));
        [$a, $m] = mes_anterior($a, $m);
    }
    $ini = $meses[0] . '-01';
    $fin = date('Y-m-t', strtotime(end($meses) . '-01'));
    $datos = [];
    foreach ($meses as $p) {
        $datos[$p] = ['ingresos' => 0.0, 'gastos' => 0.0, 'deudas' => 0.0];
    }
    $consultas = [
        'ingresos' => 'SELECT DATE_FORMAT(fecha, "%Y-%m") p, SUM(monto) t FROM ingresos WHERE usuario_id = ? AND fecha BETWEEN ? AND ? GROUP BY p',
        'gastos'   => 'SELECT DATE_FORMAT(fecha, "%Y-%m") p, SUM(monto) t FROM gastos   WHERE usuario_id = ? AND fecha BETWEEN ? AND ? GROUP BY p',
        'deudas'   => 'SELECT DATE_FORMAT(fecha, "%Y-%m") p, SUM(monto) t FROM abonos   WHERE usuario_id = ? AND fecha BETWEEN ? AND ? GROUP BY p',
    ];
    foreach ($consultas as $k => $sql) {
        $st = db()->prepare($sql);
        $st->execute([$uid, $ini, $fin]);
        foreach ($st as $r) {
            if (isset($datos[$r['p']])) {
                $datos[$r['p']][$k] = (float)$r['t'];
            }
        }
    }
    $out = ['labels' => [], 'ingresos' => [], 'gastos' => [], 'deudas' => []];
    foreach ($datos as $p => $v) {
        [$a, $m] = array_map('intval', explode('-', $p));
        $out['labels'][]   = mb_substr(nombre_mes($m), 0, 3) . ' ' . substr((string)$a, 2);
        $out['ingresos'][] = round($v['ingresos'], 2);
        $out['gastos'][]   = round($v['gastos'], 2);
        $out['deudas'][]   = round($v['deudas'], 2);
    }
    return $out;
}

/** Saldo actual (con todos los abonos registrados) de las deudas del usuario. */
function deudas_saldo_actual(int $uid): array
{
    $st = db()->prepare(
        'SELECT d.*,
            COALESCE((SELECT SUM(a.monto - a.interes) FROM abonos a WHERE a.deuda_id = d.id), 0) AS capital_pagado,
            COALESCE((SELECT SUM(a.monto) FROM abonos a WHERE a.deuda_id = d.id), 0) AS total_pagado,
            (SELECT COUNT(*) FROM abonos a WHERE a.deuda_id = d.id) AS num_abonos
         FROM deudas d WHERE d.usuario_id = ? ORDER BY d.activa DESC, d.nombre'
    );
    $st->execute([$uid]);
    $res = [];
    foreach ($st as $d) {
        $saldo = max(0.0, (float)$d['saldo_inicial'] - (float)$d['capital_pagado']);
        $d['saldo_pendiente'] = round($saldo, 2);
        $d['progreso'] = (float)$d['saldo_inicial'] > 0 ? min(100, (float)$d['capital_pagado'] / (float)$d['saldo_inicial'] * 100) : 100;
        $d['meses_restantes'] = meses_para_liquidar($saldo, (float)$d['cuota_mensual'], (float)$d['tasa_interes']);
        $res[] = $d;
    }
    return $res;
}

/** Número estimado de cuotas para liquidar un saldo (null si la cuota no cubre los intereses). */
function meses_para_liquidar(float $saldo, float $cuota, float $tasaAnual): ?int
{
    if ($saldo <= 0) {
        return 0;
    }
    if ($cuota <= 0) {
        return null;
    }
    $r = $tasaAnual / 1200;
    if ($r <= 0) {
        return (int)ceil($saldo / $cuota);
    }
    if ($cuota <= $saldo * $r) {
        return null;
    }
    return (int)ceil(-log(1 - $r * $saldo / $cuota) / log(1 + $r));
}
