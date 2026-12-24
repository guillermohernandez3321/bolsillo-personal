<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$uid = requerir_login();
[$anio, $mes] = periodo();

$resumen = resumen_mes($uid, $anio, $mes);
$serie   = serie_meses($uid, $anio, $mes, 6);
$r = $resumen;
$usado = $r['porcentaje_usado'];
$nivel = $usado === null || $usado > 100 ? 'excedida' : ($usado >= 85 ? 'alerta' : 'ok');
$proximos = array_values(array_filter($r['deudas'], fn($d) => $d['estado'] !== 'pagado'));
usort($proximos, fn($a, $b) => strcmp($a['fecha_pago'], $b['fecha_pago']));
$deudaTotal = array_sum(array_map(fn($d) => $d['total_pendiente'] ?? $d['saldo_pendiente'], deudas_saldo_actual($uid)));
$catsGasto = array_values(array_filter($r['categorias'], fn($c) => $c['gastado'] > 0));

$db = db();
$st = $db->prepare('SELECT g.descripcion, g.monto, g.fecha, c.nombre AS categoria, c.color FROM gastos g JOIN categorias c ON c.id = g.categoria_id
                    WHERE g.usuario_id = ? AND g.fecha BETWEEN ? AND ? ORDER BY g.fecha DESC, g.id DESC LIMIT 6');
$st->execute([$uid, $r['inicio'], $r['fin']]);
$ultimos = $st->fetchAll();

$titulo = 'Panel principal';
$activo = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<?php if ($r['deficit']): ?>
  <div class="alert alert-error big">⛔ <b>Déficit en <?= e(periodo_label($anio, $mes)) ?>:</b> tus gastos y cuotas de deuda superan tus ingresos por <b><?= money(abs($r['disponible'])) ?></b>.</div>
<?php endif; ?>
<?php if (!$r['salario_registrado'] && (float)$r['config']['sueldo_mensual'] > 0): ?>
  <div class="alert alert-info">
    Tu salario de <?= e(periodo_label($anio, $mes)) ?> (<?= money($r['config']['sueldo_mensual']) ?>) aún no está registrado.
    <form method="post" action="ingresos.php" class="inline"><?= csrf_field() ?><input type="hidden" name="accion" value="generar_salario"><input type="hidden" name="volver" value="dashboard">
      <button class="btn btn-sm btn-success" type="submit">Registrarlo ahora</button></form>
  </div>
<?php elseif ((float)$r['config']['sueldo_mensual'] <= 0): ?>
  <div class="alert alert-info">Configura tu sueldo mensual y sus fechas de pago en <a href="ingresos.php">Ingresos</a> para empezar.</div>
<?php endif; ?>

<div class="cards cards-4">
  <a class="card kpi kpi-link" href="ingresos.php">
    <span>Ingresos del mes</span><strong class="text-success"><?= money($r['ingresos']) ?></strong>
    <small class="muted">Salario <?= money($r['ingresos_detalle']['salario']) ?> · Otros <?= money($r['ingresos_detalle']['adicional'] + $r['ingresos_detalle']['extraordinario']) ?></small>
  </a>
  <a class="card kpi kpi-link" href="gastos.php">
    <span>Gastos del mes</span><strong class="text-danger"><?= money($r['gastos']) ?></strong>
    <small class="muted">Fijos <?= money($r['gastos_detalle']['fijo']) ?> · Variables <?= money($r['gastos_detalle']['variable']) ?></small>
  </a>
  <a class="card kpi kpi-link" href="deudas.php">
    <span>Cuotas de deuda</span><strong class="text-warning"><?= money($r['cuotas_deuda']) ?></strong>
    <small class="muted">Pagado <?= money($r['deuda_pagado']) ?> · Pendiente <?= money($r['deuda_pendiente']) ?></small>
    <small class="muted">Deuda total con intereses: <b><?= money($deudaTotal) ?></b></small>
  </a>
  <div class="card kpi kpi-main <?= $r['deficit'] ? 'kpi-neg' : 'kpi-pos' ?>">
    <span>Dinero disponible</span><strong><?= money($r['disponible']) ?></strong>
    <small>Después de todos los pagos · En caja hoy: <?= money($r['disponible_hoy']) ?></small>
  </div>
</div>

<section class="card">
  <div class="card-head">
    <h2>Porcentaje del ingreso utilizado</h2>
    <strong class="big-pct text-<?= $nivel === 'ok' ? 'success' : ($nivel === 'alerta' ? 'warning' : 'danger') ?>"><?= $usado === null ? 'Sin ingresos' : e(pct($usado)) ?></strong>
  </div>
  <div class="progress progress-lg">
    <?php $base = max($r['ingresos'], $r['egresos'], 0.01); ?>
    <div class="progress-bar bar-gasto" style="width:<?= e(round($r['gastos'] / $base * 100, 2)) ?>%" title="Gastos"></div>
    <div class="progress-bar bar-deuda" style="width:<?= e(round($r['cuotas_deuda'] / $base * 100, 2)) ?>%" title="Cuotas de deuda"></div>
  </div>
  <div class="legend">
    <span><i class="dot bar-gasto"></i>Gastos <?= money($r['gastos']) ?></span>
    <span><i class="dot bar-deuda"></i>Deudas <?= money($r['cuotas_deuda']) ?></span>
    <span><i class="dot bar-libre"></i>Disponible <?= money(max(0, $r['disponible'])) ?></span>
  </div>
</section>

<div class="grid-2 grid-2-chart">
  <section class="card">
    <h2>Ingresos vs. gastos (últimos 6 meses)</h2>
    <div class="chart-box"><canvas id="chartBarras" height="280" aria-label="Gráfica de ingresos frente a gastos"></canvas></div>
    <script type="application/json" id="dataBarras"><?= json_seguro($serie) ?></script>
  </section>
  <section class="card">
    <h2>Gastos por categoría</h2>
    <?php if ($catsGasto): ?>
      <div class="chart-box"><canvas id="chartDona" height="280" aria-label="Gastos por categoría"></canvas></div>
      <script type="application/json" id="dataDona"><?= json_seguro(array_map(fn($c) => ['label' => $c['nombre'], 'value' => $c['gastado'], 'color' => $c['color']], $catsGasto)) ?></script>
    <?php else: ?>
      <p class="empty">Aún no hay gastos este mes.</p>
    <?php endif; ?>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Pagos próximos a vencer</h2><a class="btn btn-ghost btn-sm" href="deudas.php#abono">Registrar abono</a></div>
    <?php if (!$proximos): ?>
      <p class="empty">✓ No tienes pagos de deuda pendientes en <?= e(periodo_label($anio, $mes)) ?>.</p>
    <?php else: ?>
      <ul class="list list-pay">
        <?php foreach ($proximos as $p): ?>
          <li>
            <div>
              <b><?= e($p['nombre']) ?></b>
              <small class="muted"><?= e(etiqueta_tipo($p['tipo'])) ?> · vence <?= e(fecha_corta($p['fecha_pago'])) ?>
                <?php if ($p['estado'] === 'vencido'): ?>(hace <?= abs($p['dias']) ?> día<?= abs($p['dias']) === 1 ? '' : 's' ?>)<?php elseif ($p['dias'] === 0): ?>(hoy)<?php else: ?>(en <?= $p['dias'] ?> día<?= $p['dias'] === 1 ? '' : 's' ?>)<?php endif; ?>
              </small>
            </div>
            <div class="right">
              <strong><?= money($p['pendiente']) ?></strong>
              <span class="status status-<?= e($p['estado']) ?>"><?= e(['vencido' => 'Vencido', 'proximo' => 'Próximo', 'pendiente' => 'Pendiente'][$p['estado']]) ?></span>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2>Presupuesto por categoría</h2><a class="btn btn-ghost btn-sm" href="presupuesto.php">Ajustar</a></div>
    <?php $conLimite = array_values(array_filter($r['categorias'], fn($c) => $c['limite'] !== null || $c['gastado'] > 0)); ?>
    <?php if (!$conLimite): ?>
      <p class="empty">Define límites por categoría en <a href="presupuesto.php">Presupuesto</a>.</p>
    <?php else: ?>
      <ul class="list list-cats">
        <?php foreach (array_slice($conLimite, 0, 7) as $c): ?>
          <li>
            <div class="row-between"><span><span class="dot" style="background:<?= e($c['color']) ?>"></span><?= e($c['nombre']) ?>
              <?php if ($c['estado'] === 'excedida'): ?><span class="status status-vencido">Excedida</span><?php elseif ($c['estado'] === 'alerta'): ?><span class="status status-proximo">≥80%</span><?php endif; ?></span>
              <small><?= money($c['gastado']) ?> / <?= $c['limite'] === null ? 'sin límite' : money($c['limite']) ?></small></div>
            <div class="progress"><div class="progress-bar bar-<?= e($c['estado']) ?>" style="width:<?= e(min(100, round($c['porcentaje'] ?? 0, 1))) ?>%"></div></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <div class="card-head"><h2>Últimos gastos</h2><a class="btn btn-ghost btn-sm" href="gastos.php#form">+ Nuevo gasto</a></div>
  <?php if (!$ultimos): ?>
    <p class="empty">Sin gastos registrados este mes.</p>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <tbody>
      <?php foreach ($ultimos as $g): ?>
        <tr><td><?= e(fecha_corta($g['fecha'])) ?></td><td><span class="dot" style="background:<?= e($g['color']) ?>"></span><?= e($g['categoria']) ?></td><td><?= e($g['descripcion']) ?></td><td class="num"><?= money($g['monto']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
