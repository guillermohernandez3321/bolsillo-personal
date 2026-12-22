<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$uid = requerir_login();
[$anio, $mes] = periodo();
$db = db();

if (es_post()) {
    verificar_csrf();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar_limites') {
        $limites = $_POST['limite'] ?? [];
        if (!is_array($limites)) {
            $limites = [];
        }
        $st = $db->prepare('SELECT id FROM categorias WHERE usuario_id = ?');
        $st->execute([$uid]);
        $propias = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        $up  = $db->prepare('INSERT INTO limites_categoria (usuario_id, categoria_id, anio, mes, limite) VALUES (?, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE limite = VALUES(limite)');
        $del = $db->prepare('DELETE FROM limites_categoria WHERE usuario_id = ? AND categoria_id = ? AND anio = ? AND mes = ?');
        $def = $db->prepare('UPDATE categorias SET limite_mensual = ? WHERE id = ? AND usuario_id = ?');
        $comoDefault = isset($_POST['predeterminado']);
        $invalidos = 0;
        $db->beginTransaction();
        foreach ($limites as $catId => $valor) {
            $catId = (int)$catId;
            if (!in_array($catId, $propias, true)) {
                continue;
            }
            $valor = trim((string)$valor);
            if ($valor === '') {
                $del->execute([$uid, $catId, $anio, $mes]);
                if ($comoDefault) { $def->execute([null, $catId, $uid]); }
                continue;
            }
            $m = parse_monto($valor, true);
            if ($m === null) {
                $invalidos++;
                continue;
            }
            $up->execute([$uid, $catId, $anio, $mes, $m]);
            if ($comoDefault) { $def->execute([$m, $catId, $uid]); }
        }
        $db->commit();
        flash($invalidos ? 'warning' : 'success', $invalidos ? "Límites guardados, pero se ignoraron $invalidos valor(es) no válido(s)." : 'Presupuesto de ' . periodo_label($anio, $mes) . ' guardado.');
        redirect('presupuesto.php');
    }

    if ($accion === 'copiar_anterior') {
        [$pa, $pm] = mes_anterior($anio, $mes);
        $n = 0;
        $ins = $db->prepare('INSERT INTO limites_categoria (usuario_id, categoria_id, anio, mes, limite) VALUES (?, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE limite = VALUES(limite)');
        foreach (categorias_mes($uid, $pa, $pm) as $c) {
            if ($c['limite'] !== null) {
                $ins->execute([$uid, $c['id'], $anio, $mes, $c['limite']]);
                $n++;
            }
        }
        flash($n ? 'success' : 'info', $n ? "Se copiaron $n límite(s) de " . periodo_label($pa, $pm) . '.' : 'El mes anterior no tenía límites definidos.');
        redirect('presupuesto.php');
    }
    redirect('presupuesto.php');
}

$resumen = resumen_mes($uid, $anio, $mes);
$plan = $resumen['plan'];
$comparativa = [
    ['Ingresos', $plan['ingresos'], $resumen['ingresos'], true],
    ['Gastos (según límites)', $plan['gastos'], $resumen['gastos'], false],
    ['Cuotas de deudas', $plan['cuotas'], $resumen['cuotas_deuda'], false],
    ['Disponible', $plan['disponible'], $resumen['disponible'], true],
];

$titulo = 'Presupuesto mensual';
$activo = 'presupuesto';
require __DIR__ . '/includes/header.php';
?>
<?php if ($resumen['deficit']): ?>
  <div class="alert alert-error big">⛔ <b>Déficit:</b> tus gastos y cuotas superan tus ingresos de <?= e(periodo_label($anio, $mes)) ?> por <?= money(abs($resumen['disponible'])) ?>.</div>
<?php endif; ?>
<?php foreach ($resumen['alertas'] as $a): ?>
  <div class="alert <?= $a['estado'] === 'excedida' ? 'alert-error' : 'alert-warning' ?>">
    <?= $a['estado'] === 'excedida' ? '⛔' : '⚠' ?> <b><?= e($a['nombre']) ?></b>:
    <?= $a['estado'] === 'excedida'
        ? 'excedió su presupuesto por ' . money(abs($a['diferencia'])) . ' (' . pct($a['porcentaje'], 0) . ').'
        : 'ha usado el ' . pct($a['porcentaje'], 0) . ' de su presupuesto; quedan ' . money($a['diferencia']) . '.' ?>
  </div>
<?php endforeach; ?>

<section class="card">
  <h2>Planificado vs. real · <?= e(periodo_label($anio, $mes)) ?></h2>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Concepto</th><th class="num">Planificado</th><th class="num">Real</th><th class="num">Diferencia</th></tr></thead>
      <tbody>
      <?php foreach ($comparativa as [$concepto, $p, $r, $masEsMejor]): $dif = $r - $p; $bien = $masEsMejor ? $dif >= 0 : $dif <= 0; ?>
        <tr>
          <td><?= e($concepto) ?></td>
          <td class="num"><?= money($p) ?></td>
          <td class="num"><?= money($r) ?></td>
          <td class="num <?= $bien ? 'text-success' : 'text-danger' ?>"><?= ($dif > 0 ? '+' : '') . money($dif) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted small">El ingreso planificado usa tu sueldo configurado (o el registrado, si es mayor) más los ingresos adicionales del mes. El gasto planificado es la suma de los límites por categoría.</p>
</section>

<section class="card">
  <div class="card-head">
    <h2>Límites por categoría</h2>
    <form method="post" class="inline" data-confirm="¿Reemplazar los límites de este mes con los del mes anterior?">
      <?= csrf_field() ?><input type="hidden" name="accion" value="copiar_anterior">
      <button class="btn btn-ghost btn-sm" type="submit">⟳ Copiar límites del mes anterior</button>
    </form>
  </div>
  <form method="post" novalidate data-validate id="formLimites" data-ingreso="<?= e($plan['ingresos']) ?>" data-cuotas="<?= e($plan['cuotas']) ?>">
    <?= csrf_field() ?><input type="hidden" name="accion" value="guardar_limites">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Categoría</th><th class="num">Límite del mes</th><th class="num">Gastado</th><th class="num">Restante</th><th class="progress-col">Uso</th></tr></thead>
        <tbody>
        <?php foreach ($resumen['categorias'] as $c): $p = $c['porcentaje']; ?>
          <tr class="row-<?= e($c['estado']) ?>">
            <td><span class="dot" style="background:<?= e($c['color']) ?>"></span><?= e($c['nombre']) ?>
              <?php if ($c['limite_mes'] === null && $c['limite_default'] !== null): ?><small class="muted">(predeterminado)</small><?php endif; ?></td>
            <td class="num"><input class="input-sm" type="number" step="0.01" min="0" max="9999999999.99" name="limite[<?= (int)$c['id'] ?>]"
                  value="<?= e($c['limite'] === null ? '' : number_format($c['limite'], 2, '.', '')) ?>" placeholder="Sin límite" data-gastado="<?= e($c['gastado']) ?>" aria-label="Límite <?= e($c['nombre']) ?>"></td>
            <td class="num"><?= money($c['gastado']) ?></td>
            <td class="num <?= $c['diferencia'] !== null && $c['diferencia'] < 0 ? 'text-danger' : '' ?>" data-restante><?= $c['diferencia'] === null ? '—' : money($c['diferencia']) ?></td>
            <td class="progress-col">
              <div class="progress"><div class="progress-bar bar-<?= e($c['estado']) ?>" style="width:<?= e(min(100, round($p ?? 0, 1))) ?>%"></div></div>
              <small><?= e(pct($p, 0)) ?></small>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr><th>Total presupuestado</th><th class="num" id="totLimites"><?= money($plan['gastos']) ?></th><th class="num"><?= money($resumen['gastos']) ?></th><th colspan="2"></th></tr>
        </tfoot>
      </table>
    </div>
    <div class="calc-box" id="calcLimites" aria-live="polite"></div>
    <label class="check"><input type="checkbox" name="predeterminado" value="1"> Usar también como límite predeterminado para los próximos meses</label>
    <div class="form-actions"><button class="btn" type="submit">Guardar presupuesto del mes</button></div>
  </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
