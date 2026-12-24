<?php
declare(strict_types=1);

/** Reúne toda la información del reporte mensual. */
function datos_reporte(int $uid, int $anio, int $mes): array
{
    $db = db();
    $r = resumen_mes($uid, $anio, $mes);
    $st = $db->prepare('SELECT fecha, tipo, descripcion, monto FROM ingresos WHERE usuario_id = ? AND fecha BETWEEN ? AND ? ORDER BY fecha, id');
    $st->execute([$uid, $r['inicio'], $r['fin']]);
    $r['lista_ingresos'] = $st->fetchAll();
    $st = $db->prepare('SELECT g.fecha, c.nombre AS categoria, g.tipo, g.descripcion, g.monto FROM gastos g JOIN categorias c ON c.id = g.categoria_id
                        WHERE g.usuario_id = ? AND g.fecha BETWEEN ? AND ? ORDER BY g.fecha, g.id');
    $st->execute([$uid, $r['inicio'], $r['fin']]);
    $r['lista_gastos'] = $st->fetchAll();
    $st = $db->prepare('SELECT a.fecha, d.nombre, a.monto, a.interes, a.tipo, a.nota FROM abonos a JOIN deudas d ON d.id = a.deuda_id
                        WHERE a.usuario_id = ? AND a.fecha BETWEEN ? AND ? ORDER BY a.fecha, a.id');
    $st->execute([$uid, $r['inicio'], $r['fin']]);
    $r['lista_abonos'] = $st->fetchAll();
    return $r;
}

/** Resumen de los 12 meses de un año. */
function resumen_anual(int $uid, int $anio): array
{
    $filas = [];
    for ($m = 1; $m <= 12; $m++) {
        $r = resumen_mes($uid, $anio, $m);
        $filas[] = ['mes' => $m, 'ingresos' => $r['ingresos'], 'gastos' => $r['gastos'], 'deudas' => $r['cuotas_deuda'],
                    'disponible' => $r['disponible'], 'usado' => $r['porcentaje_usado']];
    }
    return $filas;
}

function estado_cat(string $e): string
{
    return ['excedida' => 'Excedida', 'alerta' => 'Cerca del límite', 'ok' => 'Dentro del presupuesto', 'sin_limite' => 'Sin límite'][$e] ?? $e;
}
