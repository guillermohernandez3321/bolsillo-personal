<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/reportes.php';
$uid = requerir_login();
[$anio, $mes] = periodo();
$r = datos_reporte($uid, $anio, $mes);
$resumen = $r;
$anual = resumen_anual($uid, $anio);

$titulo = 'Reportes';
$activo = 'reportes';
require __DIR__ . '/includes/header.php';
?>
<section class="card report-head">
  <div>
    <h2>Reporte mensual · <?= e(periodo_label($anio, $mes)) ?></h2>
    <p class="muted">Generado el <?= date('d/m/Y H:i') ?> para <?= e($_SESSION['nombre'] ?? '') ?></p>
  </div>
  <div class="toolbar no-print">
    <a class="btn btn-success" href="exportar.php?formato=excel">⬇ Exportar a Excel</a>
    <a class="btn btn-danger" href="exportar.php?formato=pdf">⬇ Exportar a PDF</a>
    <button class="btn btn-ghost" type="button" data-print>🖨 Imprimir</button>
  </div>
</section>

<div class="cards cards-4">
  <div class="card kpi"><span>Ingresos</span><strong class="text-success"><?= money($r['ingresos']) ?></strong></div>
  <div class="card kpi"><span>Gastos</span><strong class="text-danger"><?= money($r['gastos']) ?></strong></div>
  <div class="card kpi"><span>Cuotas de deuda</span><strong class="text-warning"><?= money($r['cuotas_deuda']) ?></strong></div>
  <div class="card kpi kpi-main <?= $r['deficit'] ? 'kpi-neg' : 'kpi-pos' ?>"><span>Disponible</span><strong><?= money($r['disponible']) ?></strong>
    <small><?= $r['porcentaje_usado'] === null ? 'Sin ingresos' : e(pct($r['porcentaje_usado'])) . ' del ingreso utilizado' ?></small></div>
</div>

<div class="grid-2">
  <section class="card">
    <h2>Planificado vs. real</h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Concepto</th><th class="num">Planificado</th><th class="num">Real</th><th class="num">Diferencia</th></tr></thead>
      <tbody>
        <?php foreach ([['Ingresos', 'ingresos', 'ingresos', true], ['Gastos', 'gastos', 'gastos', false], ['Cuotas de deuda', 'cuotas', 'cuotas_deuda', false], ['Disponible', 'disponible', 'disponible', true]] as [$l, $kp, $kr, $mas]):
            $d = $r[$kr] - $r['plan'][$kp]; ?>
          <tr><td><?= e($l) ?></td><td class="num"><?= money($r['plan'][$kp]) ?></td><td class="num"><?= money($r[$kr]) ?></td>
            <td class="num <?= ($mas ? $d >= 0 : $d <= 0) ? 'text-success' : 'text-danger' ?>"><?= ($d > 0 ? '+' : '') . money($d) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
  <section class="card">
    <h2>Deudas del mes</h2>
    <?php if (!$r['deudas']): ?><p class="empty">Sin cuotas de deuda este mes.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Deuda</th><th class="num">Cuota</th><th class="num">Pagado</th><th class="num">Pendiente</th><th class="num">Capital al cierre</th><th class="num">Total con intereses</th></tr></thead>
      <tbody><?php foreach ($r['deudas'] as $d): ?>
        <tr><td><?= e($d['nombre']) ?></td><td class="num"><?= money($d['cuota_mes']) ?></td><td class="num"><?= money($d['pagado_mes']) ?></td>
          <td class="num"><?= money($d['pendiente']) ?></td><td class="num"><?= money($d['saldo_fin']) ?></td><td class="num"><?= money($d['total_fin']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Gastos por categoría</h2>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Categoría</th><th class="num">Límite</th><th class="num">Gastado</th><th class="num">Restante</th><th class="num">% uso</th><th>Estado</th></tr></thead>
    <tbody><?php foreach ($r['categorias'] as $c): ?>
      <tr class="row-<?= e($c['estado']) ?>"><td><span class="dot" style="background:<?= e($c['color']) ?>"></span><?= e($c['nombre']) ?></td>
        <td class="num"><?= $c['limite'] === null ? '—' : money($c['limite']) ?></td><td class="num"><?= money($c['gastado']) ?></td>
        <td class="num"><?= $c['diferencia'] === null ? '—' : money($c['diferencia']) ?></td><td class="num"><?= e(pct($c['porcentaje'], 0)) ?></td>
        <td><span class="status status-<?= e(['excedida' => 'vencido', 'alerta' => 'proximo', 'ok' => 'pagado', 'sin_limite' => 'pendiente'][$c['estado']]) ?>"><?= e(estado_cat($c['estado'])) ?></span></td></tr>
    <?php endforeach; ?></tbody>
    <tfoot><tr><th>Total</th><th class="num"><?= money($r['plan']['gastos']) ?></th><th class="num"><?= money($r['gastos']) ?></th><th colspan="3"></th></tr></tfoot>
  </table></div>
</section>

<div class="grid-2">
  <section class="card">
    <h2>Ingresos (<?= count($r['lista_ingresos']) ?>)</h2>
    <?php if (!$r['lista_ingresos']): ?><p class="empty">Sin ingresos.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><tbody>
      <?php foreach ($r['lista_ingresos'] as $i): ?><tr><td><?= e(fecha_corta($i['fecha'])) ?></td><td><?= e($i['descripcion']) ?></td><td class="num"><?= money($i['monto']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
  <section class="card">
    <h2>Abonos a deudas (<?= count($r['lista_abonos']) ?>)</h2>
    <?php if (!$r['lista_abonos']): ?><p class="empty">Sin abonos.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><tbody>
      <?php foreach ($r['lista_abonos'] as $a): ?><tr><td><?= e(fecha_corta($a['fecha'])) ?></td><td><?= e($a['nombre']) ?></td><td><small class="muted"><?= e(etiqueta_abono($a['tipo'])) ?></small></td><td class="num"><?= money($a['monto']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Gastos (<?= count($r['lista_gastos']) ?>)</h2>
  <?php if (!$r['lista_gastos']): ?><p class="empty">Sin gastos.</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Fecha</th><th>Categoría</th><th>Tipo</th><th>Descripción</th><th class="num">Monto</th></tr></thead>
    <tbody><?php foreach ($r['lista_gastos'] as $g): ?>
      <tr><td><?= e(fecha_corta($g['fecha'])) ?></td><td><?= e($g['categoria']) ?></td><td><?= e(etiqueta_tipo($g['tipo'])) ?></td><td><?= e($g['descripcion']) ?></td><td class="num"><?= money($g['monto']) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</section>

<section class="card">
  <h2>Resumen anual <?= (int)$anio ?></h2>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Mes</th><th class="num">Ingresos</th><th class="num">Gastos</th><th class="num">Deudas</th><th class="num">Disponible</th><th class="num">% usado</th><th class="no-print"></th></tr></thead>
    <tbody><?php foreach ($anual as $f): ?>
      <tr class="<?= $f['mes'] === $mes ? 'row-current' : '' ?>"><td><?= e(nombre_mes($f['mes'])) ?></td><td class="num"><?= money($f['ingresos']) ?></td><td class="num"><?= money($f['gastos']) ?></td>
        <td class="num"><?= money($f['deudas']) ?></td><td class="num <?= $f['disponible'] < 0 ? 'text-danger' : '' ?>"><?= money($f['disponible']) ?></td>
        <td class="num"><?= $f['usado'] === null ? '—' : e(pct($f['usado'])) ?></td>
        <td class="no-print"><a href="reportes.php?periodo=<?= e(periodo_str($anio, $f['mes'])) ?>">Ver</a></td></tr>
    <?php endforeach; ?></tbody>
    <tfoot><tr><th>Total</th><th class="num"><?= money(array_sum(array_column($anual, 'ingresos'))) ?></th><th class="num"><?= money(array_sum(array_column($anual, 'gastos'))) ?></th>
      <th class="num"><?= money(array_sum(array_column($anual, 'deudas'))) ?></th><th class="num"><?= money(array_sum(array_column($anual, 'disponible'))) ?></th><th colspan="2"></th></tr></tfoot>
  </table></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
