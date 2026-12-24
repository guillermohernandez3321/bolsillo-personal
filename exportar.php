<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/reportes.php';
$uid = requerir_login();
[$anio, $mes] = periodo();
$formato = valor_en($_GET['formato'] ?? '', ['excel', 'pdf']);
if (!$formato) {
    http_response_code(400);
    exit('Formato no válido.');
}
$r = datos_reporte($uid, $anio, $mes);
$nombreArchivo = sprintf('reporte_presupuesto_%04d_%02d', $anio, $mes);
$periodo = periodo_label($anio, $mes);
$usuario = $_SESSION['nombre'] ?? '';

$resumenFilas = [
    ['Ingresos totales', $r['ingresos']],
    ['   Salario', $r['ingresos_detalle']['salario']],
    ['   Adicionales', $r['ingresos_detalle']['adicional']],
    ['   Extraordinarios', $r['ingresos_detalle']['extraordinario']],
    ['Gastos totales', $r['gastos']],
    ['   Gastos fijos', $r['gastos_detalle']['fijo']],
    ['   Gastos variables', $r['gastos_detalle']['variable']],
    ['Cuotas de deuda del mes', $r['cuotas_deuda']],
    ['   Pagado a deudas', $r['deuda_pagado']],
    ['   Pendiente por pagar', $r['deuda_pendiente']],
    ['Dinero disponible', $r['disponible']],
];

/* ===================== EXCEL (SpreadsheetML, se abre directamente en Excel) ===================== */
if ($formato === 'excel') {
    $x = fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $celda = function ($v, string $estilo = '') use ($x): string {
        $s = $estilo ? ' ss:StyleID="' . $estilo . '"' : '';
        if (is_int($v) || is_float($v)) {
            return "<Cell$s><Data ss:Type=\"Number\">" . round((float)$v, 2) . '</Data></Cell>';
        }
        return "<Cell$s><Data ss:Type=\"String\">" . $x($v) . '</Data></Cell>';
    };
    $hoja = function (string $nombre, array $cabeceras, array $filas, array $anchos, ?array $total = null) use ($x, $celda, $periodo): string {
        $out = '<Worksheet ss:Name="' . $x($nombre) . '"><Table>';
        foreach ($anchos as $w) {
            $out .= '<Column ss:Width="' . $w . '"/>';
        }
        $out .= '<Row><Cell ss:StyleID="titulo"><Data ss:Type="String">' . $x($nombre . ' - ' . $periodo) . '</Data></Cell></Row><Row/>';
        $out .= '<Row>' . implode('', array_map(fn($h) => $celda($h, 'cab'), $cabeceras)) . '</Row>';
        foreach ($filas as $f) {
            $out .= '<Row>' . implode('', array_map(fn($v) => $celda($v, is_float($v) ? 'moneda' : (is_int($v) ? 'num' : '')), $f)) . '</Row>';
        }
        if ($total) {
            $out .= '<Row>' . implode('', array_map(fn($v) => $celda($v, is_float($v) ? 'totalmoneda' : 'total'), $total)) . '</Row>';
        }
        return $out . '</Table></Worksheet>';
    };

    $xml = '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?>'
        . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
        . '<Styles>'
        . '<Style ss:ID="titulo"><Font ss:Bold="1" ss:Size="14" ss:Color="#312E81"/></Style>'
        . '<Style ss:ID="cab"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#4F46E5" ss:Pattern="Solid"/></Style>'
        . '<Style ss:ID="moneda"><NumberFormat ss:Format="&quot;' . $x(MONEDA) . '&quot;#,##0.00"/></Style>'
        . '<Style ss:ID="num"><NumberFormat ss:Format="0"/></Style>'
        . '<Style ss:ID="total"><Font ss:Bold="1"/><Interior ss:Color="#E8E8F5" ss:Pattern="Solid"/></Style>'
        . '<Style ss:ID="totalmoneda"><Font ss:Bold="1"/><Interior ss:Color="#E8E8F5" ss:Pattern="Solid"/><NumberFormat ss:Format="&quot;' . $x(MONEDA) . '&quot;#,##0.00"/></Style>'
        . '</Styles>';

    $res = array_map(fn($f) => [$f[0], (float)$f[1]], $resumenFilas);
    $res[] = ['Porcentaje del ingreso utilizado', $r['porcentaje_usado'] === null ? 'Sin ingresos' : round($r['porcentaje_usado'], 1) . '%'];
    $res[] = ['Estado', $r['deficit'] ? 'DÉFICIT' : 'Superávit / equilibrio'];
    $xml .= $hoja('Resumen', ['Concepto', 'Monto'], $res, [220, 120]);

    $cats = array_map(fn($c) => [$c['nombre'], etiqueta_tipo($c['ambito']), $c['limite'] === null ? 'Sin límite' : (float)$c['limite'], (float)$c['gastado'],
        $c['diferencia'] === null ? '' : (float)$c['diferencia'], $c['porcentaje'] === null ? '' : round($c['porcentaje'], 1) . '%', estado_cat($c['estado'])], $r['categorias']);
    $xml .= $hoja('Categorías', ['Categoría', 'Ámbito', 'Límite', 'Gastado', 'Restante', '% usado', 'Estado'], $cats, [180, 70, 90, 90, 90, 60, 140],
        ['Total', '', (float)$r['plan']['gastos'], (float)$r['gastos'], '', '', '']);

    $gas = array_map(fn($g) => [$g['fecha'], $g['categoria'], etiqueta_tipo($g['tipo']), $g['descripcion'], (float)$g['monto']], $r['lista_gastos']);
    $xml .= $hoja('Gastos', ['Fecha', 'Categoría', 'Tipo', 'Descripción', 'Monto'], $gas, [75, 150, 70, 220, 90], ['Total', '', '', '', (float)$r['gastos']]);

    $ing = array_map(fn($i) => [$i['fecha'], etiqueta_tipo($i['tipo']), $i['descripcion'], (float)$i['monto']], $r['lista_ingresos']);
    $xml .= $hoja('Ingresos', ['Fecha', 'Tipo', 'Descripción', 'Monto'], $ing, [75, 100, 240, 90], ['Total', '', '', (float)$r['ingresos']]);

    $deu = array_map(fn($d) => [$d['nombre'], etiqueta_tipo($d['tipo']), $d['fecha_pago'], (float)$d['cuota_mes'], (float)$d['pagado_mes'], (float)$d['pendiente'], (float)$d['saldo_fin'], (float)$d['total_fin']], $r['deudas']);
    $xml .= $hoja('Deudas', ['Deuda', 'Tipo', 'Fecha de pago', 'Cuota del mes', 'Pagado', 'Pendiente', 'Capital al cierre', 'Total con intereses'], $deu, [160, 110, 85, 90, 90, 90, 100, 120],
        ['Total', '', '', (float)array_sum(array_column($r['deudas'], 'cuota_mes')), (float)$r['deuda_pagado'], (float)$r['deuda_pendiente'], (float)array_sum(array_column($r['deudas'], 'saldo_fin')), (float)array_sum(array_column($r['deudas'], 'total_fin'))]);

    $abo = array_map(fn($a) => [$a['fecha'], $a['nombre'], etiqueta_abono($a['tipo']), (float)$a['monto'], (float)$a['interes'], (float)$a['monto'] - (float)$a['interes'], (string)($a['nota'] ?? '')], $r['lista_abonos']);
    $xml .= $hoja('Abonos', ['Fecha', 'Deuda', 'Tipo', 'Monto', 'Intereses', 'A capital', 'Nota'], $abo, [75, 160, 130, 90, 90, 90, 200]);
    $xml .= '</Workbook>';

    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '.xls"');
    header('Cache-Control: no-store');
    echo $xml;
    exit;
}

/* ===================== PDF ===================== */
require __DIR__ . '/includes/SimplePDF.php';
$pdf = new SimplePDF(APP_NAME . ' · Reporte de ' . $periodo . ' · Generado el ' . date('d/m/Y H:i'));
$pdf->rect(0, 0, 595.28, 70, [79, 70, 229]);
$pdf->texto(40, 34, 'Reporte mensual de presupuesto', 18, true, [255, 255, 255]);
$pdf->texto(40, 54, $periodo . '  ·  ' . $usuario, 11, false, [224, 231, 255]);
$pdf->y = 80;

// Tarjetas resumen
$kpis = [['Ingresos', $r['ingresos'], [22, 163, 74]], ['Gastos', $r['gastos'], [220, 38, 38]],
         ['Cuotas de deuda', $r['cuotas_deuda'], [217, 119, 6]], ['Disponible', $r['disponible'], $r['disponible'] < 0 ? [220, 38, 38] : [79, 70, 229]]];
$w = ($pdf->anchoUtil() - 30) / 4;
foreach ($kpis as $i => [$lbl, $val, $col]) {
    $x0 = 40 + $i * ($w + 10);
    $pdf->rect($x0, $pdf->y + 10, $w, 48, [243, 244, 250]);
    $pdf->rect($x0, $pdf->y + 10, 3, 48, $col);
    $pdf->texto($x0 + 10, $pdf->y + 27, $lbl, 8.5, false, [100, 100, 110]);
    $pdf->texto($x0 + 10, $pdf->y + 47, money($val), 12, true, $col);
}
$pdf->y += 66;
$estado = $r['porcentaje_usado'] === null ? 'Sin ingresos registrados' : 'Has utilizado el ' . pct($r['porcentaje_usado']) . ' de tus ingresos.';
$pdf->texto(40, $pdf->y + 10, $estado . ($r['deficit'] ? '  DÉFICIT de ' . money(abs($r['disponible'])) . '.' : ''), 10, $r['deficit'], $r['deficit'] ? [220, 38, 38] : [30, 30, 30]);
$pdf->y += 10;

$pdf->titulo('Resumen');
$pdf->tabla([['Concepto', 3], ['Monto', 1, 'R']], array_map(fn($f) => [$f[0], money($f[1])], $resumenFilas));

$pdf->titulo('Planificado vs. real');
$plan = $r['plan'];
$pdf->tabla([['Concepto', 3], ['Planificado', 1.4, 'R'], ['Real', 1.4, 'R'], ['Diferencia', 1.4, 'R']], [
    ['Ingresos', money($plan['ingresos']), money($r['ingresos']), money($r['ingresos'] - $plan['ingresos'])],
    ['Gastos', money($plan['gastos']), money($r['gastos']), money($r['gastos'] - $plan['gastos'])],
    ['Cuotas de deuda', money($plan['cuotas']), money($r['cuotas_deuda']), money($r['cuotas_deuda'] - $plan['cuotas'])],
    ['Disponible', money($plan['disponible']), money($r['disponible']), money($r['disponible'] - $plan['disponible'])],
]);

$pdf->titulo('Presupuesto por categoría');
$filas = array_map(fn($c) => [$c['nombre'], $c['limite'] === null ? 'Sin límite' : money($c['limite']), money($c['gastado']),
    $c['diferencia'] === null ? '—' : money($c['diferencia']), pct($c['porcentaje'], 0), estado_cat($c['estado'])], $r['categorias']);
$estados = array_column($r['categorias'], 'estado');
$pdf->tabla([['Categoría', 3], ['Límite', 1.5, 'R'], ['Gastado', 1.5, 'R'], ['Restante', 1.5, 'R'], ['% uso', 0.9, 'R'], ['Estado', 2]],
    $filas, ['Total', money($plan['gastos']), money($r['gastos']), '', '', ''],
    fn($f, $k) => $estados[$k] === 'excedida' ? [220, 38, 38] : ($estados[$k] === 'alerta' ? [180, 100, 0] : null));

$pdf->titulo('Deudas del mes');
$pdf->tabla([['Deuda', 3], ['Vence', 1.4], ['Cuota', 1.4, 'R'], ['Pagado', 1.4, 'R'], ['Pendiente', 1.4, 'R'], ['Capital cierre', 1.6, 'R'], ['Total c/ interés', 1.7, 'R']],
    array_map(fn($d) => [$d['nombre'], fecha_corta($d['fecha_pago']), money($d['cuota_mes']), money($d['pagado_mes']), money($d['pendiente']), money($d['saldo_fin']), money($d['total_fin'])], $r['deudas']),
    ['Total', '', money(array_sum(array_column($r['deudas'], 'cuota_mes'))), money($r['deuda_pagado']), money($r['deuda_pendiente']), money(array_sum(array_column($r['deudas'], 'saldo_fin'))), money(array_sum(array_column($r['deudas'], 'total_fin')))]);

$pdf->titulo('Ingresos');
$pdf->tabla([['Fecha', 1.3], ['Tipo', 1.5], ['Descripción', 4], ['Monto', 1.5, 'R']],
    array_map(fn($i) => [fecha_corta($i['fecha']), etiqueta_tipo($i['tipo']), $i['descripcion'], money($i['monto'])], $r['lista_ingresos']),
    ['Total', '', '', money($r['ingresos'])]);

$pdf->titulo('Gastos');
$pdf->tabla([['Fecha', 1.3], ['Categoría', 2.2], ['Tipo', 1], ['Descripción', 3.3], ['Monto', 1.5, 'R']],
    array_map(fn($g) => [fecha_corta($g['fecha']), $g['categoria'], etiqueta_tipo($g['tipo']), $g['descripcion'], money($g['monto'])], $r['lista_gastos']),
    ['Total', '', '', '', money($r['gastos'])]);

$pdf->titulo('Abonos a deudas');
$pdf->tabla([['Fecha', 1.3], ['Deuda', 2.2], ['Tipo', 2.2], ['Monto', 1.5, 'R'], ['Intereses', 1.5, 'R'], ['A capital', 1.5, 'R']],
    array_map(fn($a) => [fecha_corta($a['fecha']), $a['nombre'], etiqueta_abono($a['tipo']), money($a['monto']), money($a['interes']), money((float)$a['monto'] - (float)$a['interes'])], $r['lista_abonos']),
    ['Total', '', '', money(array_sum(array_column($r['lista_abonos'], 'monto'))), money(array_sum(array_column($r['lista_abonos'], 'interes'))), '']);

$contenido = $pdf->salida();
header('Content-Type: application/pdf');
header('Content-Disposition: ' . (isset($_GET['ver']) ? 'inline' : 'attachment') . '; filename="' . $nombreArchivo . '.pdf"');
header('Content-Length: ' . strlen($contenido));
header('Cache-Control: no-store');
echo $contenido;
