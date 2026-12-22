<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$uid = requerir_login();
[$anio, $mes] = periodo();
$db = db();

function deuda_del_usuario(int $uid, ?int $id): ?array
{
    if (!$id) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM deudas WHERE id = ? AND usuario_id = ?');
    $st->execute([$id, $uid]);
    return $st->fetch() ?: null;
}

if (es_post()) {
    verificar_csrf();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar') {
        $id     = post_int('id');
        $tipo   = valor_en($_POST['tipo'] ?? '', ['tarjeta', 'prestamo']);
        $nombre = post_str('nombre', 100);
        $ent    = post_str('entidad', 100);
        $saldo  = parse_monto($_POST['saldo_inicial'] ?? '');
        $cuota  = parse_monto($_POST['cuota_mensual'] ?? '');
        $tasaR  = str_replace(',', '.', trim((string)($_POST['tasa_interes'] ?? '0')));
        $tasa   = preg_match('/^\d{1,3}(\.\d{1,2})?$/', $tasaR) && (float)$tasaR <= 999 ? (float)$tasaR : null;
        $dia    = post_int('dia_pago', 1, 31);
        $fIni   = parse_fecha($_POST['fecha_inicio'] ?? '');
        $notas  = post_str('notas', 255);
        $activa = isset($_POST['activa']) ? 1 : 0;
        $err = [];
        if (!$tipo) { $err[] = 'tipo'; }
        if (mb_strlen($nombre) < 2) { $err[] = 'nombre'; }
        if ($saldo === null) { $err[] = 'saldo pendiente'; }
        if ($cuota === null) { $err[] = 'cuota mensual'; }
        if ($tasa === null) { $err[] = 'tasa de interés (0 a 999 %)'; }
        if (!$dia) { $err[] = 'día de pago (1-31)'; }
        if (!$fIni) { $err[] = 'fecha de registro'; }
        if ($err) {
            flash('error', 'Datos inválidos: ' . implode(', ', $err) . '.');
            redirect('deudas.php' . ($id ? '?editar=' . $id : '') . '#form');
        }
        if ($id) {
            $db->prepare('UPDATE deudas SET tipo=?, nombre=?, entidad=?, saldo_inicial=?, cuota_mensual=?, tasa_interes=?, dia_pago=?, fecha_inicio=?, notas=?, activa=?
                          WHERE id = ? AND usuario_id = ?')
               ->execute([$tipo, $nombre, $ent ?: null, $saldo, $cuota, $tasa, $dia, $fIni, $notas ?: null, $activa, $id, $uid]);
            flash('success', 'Deuda actualizada.');
        } else {
            $db->prepare('INSERT INTO deudas (usuario_id, tipo, nombre, entidad, saldo_inicial, cuota_mensual, tasa_interes, dia_pago, fecha_inicio, notas, activa)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)')
               ->execute([$uid, $tipo, $nombre, $ent ?: null, $saldo, $cuota, $tasa, $dia, $fIni, $notas ?: null]);
            flash('success', 'Deuda registrada.');
        }
        redirect('deudas.php');
    }

    if ($accion === 'eliminar' && ($id = post_int('id'))) {
        $st = $db->prepare('DELETE FROM deudas WHERE id = ? AND usuario_id = ?');
        $st->execute([$id, $uid]);
        flash($st->rowCount() ? 'success' : 'error', $st->rowCount() ? 'Deuda y sus abonos eliminados.' : 'No se encontró la deuda.');
        redirect('deudas.php');
    }

    if ($accion === 'abonar') {
        $deuda   = deuda_del_usuario($uid, post_int('deuda_id'));
        $monto   = parse_monto($_POST['monto'] ?? '');
        $intRaw  = trim((string)($_POST['interes'] ?? ''));
        $interes = $intRaw === '' ? 0.0 : parse_monto($intRaw, true);
        $fecha   = parse_fecha($_POST['fecha'] ?? '');
        $nota    = post_str('nota', 200);
        if (!$deuda || $monto === null || $interes === null || !$fecha || $interes > $monto) {
            flash('error', 'Abono inválido: selecciona la deuda, un monto mayor a 0, una fecha válida y un interés que no supere el monto.');
            redirect('deudas.php#abono');
        }
        if ($fecha < $deuda['fecha_inicio']) {
            flash('error', 'La fecha del abono no puede ser anterior a la fecha de registro de la deuda (' . fecha_corta($deuda['fecha_inicio']) . ').');
            redirect('deudas.php#abono');
        }
        $db->prepare('INSERT INTO abonos (usuario_id, deuda_id, monto, interes, fecha, nota) VALUES (?, ?, ?, ?, ?, ?)')
           ->execute([$uid, $deuda['id'], $monto, $interes, $fecha, $nota ?: null]);
        foreach (deudas_saldo_actual($uid) as $d) {
            if ((int)$d['id'] === (int)$deuda['id']) {
                flash('success', 'Abono registrado. Saldo pendiente de «' . $d['nombre'] . '»: ' . money($d['saldo_pendiente']) . '.');
                if ($d['saldo_pendiente'] <= 0) {
                    $db->prepare('UPDATE deudas SET activa = 0 WHERE id = ?')->execute([$d['id']]);
                    flash('success', '🎉 ¡Felicidades! Liquidaste «' . $d['nombre'] . '». Se marcó como inactiva.');
                }
            }
        }
        redirect('deudas.php?periodo=' . substr($fecha, 0, 7) . '&ver=' . $deuda['id'] . '#historial');
    }

    if ($accion === 'eliminar_abono' && ($id = post_int('id'))) {
        $st = $db->prepare('DELETE FROM abonos WHERE id = ? AND usuario_id = ?');
        $st->execute([$id, $uid]);
        flash($st->rowCount() ? 'success' : 'error', $st->rowCount() ? 'Abono eliminado.' : 'No se encontró el abono.');
        redirect('deudas.php' . (post_int('ver') ? '?ver=' . post_int('ver') . '#historial' : ''));
    }
    redirect('deudas.php');
}

// --- Vista ---
$deudas = deudas_saldo_actual($uid);
$delMes = [];
foreach (deudas_mes($uid, $anio, $mes) as $dm) {
    $delMes[$dm['id']] = $dm;
}
$editar = deuda_del_usuario($uid, get_int('editar'));
$ver = deuda_del_usuario($uid, get_int('ver'));

[$ini, $fin] = rango_mes($anio, $mes);
if ($ver) {
    $st = $db->prepare('SELECT a.*, d.nombre FROM abonos a JOIN deudas d ON d.id = a.deuda_id WHERE a.usuario_id = ? AND a.deuda_id = ? ORDER BY a.fecha DESC, a.id DESC');
    $st->execute([$uid, $ver['id']]);
} else {
    $st = $db->prepare('SELECT a.*, d.nombre FROM abonos a JOIN deudas d ON d.id = a.deuda_id WHERE a.usuario_id = ? AND a.fecha BETWEEN ? AND ? ORDER BY a.fecha DESC, a.id DESC');
    $st->execute([$uid, $ini, $fin]);
}
$abonos = $st->fetchAll();

$totSaldo = array_sum(array_column($deudas, 'saldo_pendiente'));
$totCuota = array_sum(array_map(fn($d) => $d['activa'] && $d['saldo_pendiente'] > 0 ? (float)$d['cuota_mensual'] : 0, $deudas));
$totPagadoMes = array_sum(array_column($delMes, 'pagado_mes'));
$totPendMes = array_sum(array_column($delMes, 'pendiente'));
$activas = array_values(array_filter($deudas, fn($d) => $d['activa'] && $d['saldo_pendiente'] > 0));

$titulo = 'Deudas y tarjetas de crédito';
$activo = 'deudas';
require __DIR__ . '/includes/header.php';
?>
<div class="cards cards-4">
  <div class="card kpi"><span>Saldo total pendiente</span><strong class="text-danger"><?= money($totSaldo) ?></strong></div>
  <div class="card kpi"><span>Cuotas mensuales</span><strong><?= money($totCuota) ?></strong></div>
  <div class="card kpi"><span>Pagado en <?= e(nombre_mes($mes)) ?></span><strong class="text-success"><?= money($totPagadoMes) ?></strong></div>
  <div class="card kpi"><span>Por pagar en <?= e(nombre_mes($mes)) ?></span><strong class="text-warning"><?= money($totPendMes) ?></strong></div>
</div>

<?php if ($deudas): ?>
<div class="debt-grid">
  <?php foreach ($deudas as $d): $m = $delMes[(int)$d['id']] ?? null; ?>
    <article class="card debt <?= $d['activa'] ? '' : 'debt-off' ?>">
      <div class="debt-head">
        <div>
          <span class="tag tag-<?= e($d['tipo']) ?>"><?= e(etiqueta_tipo($d['tipo'])) ?></span>
          <?php if (!$d['activa']): ?><span class="tag">Inactiva</span><?php endif; ?>
          <h3><?= e($d['nombre']) ?></h3>
          <?php if ($d['entidad']): ?><p class="muted small"><?= e($d['entidad']) ?></p><?php endif; ?>
        </div>
        <?php if ($m): ?><span class="status status-<?= e($m['estado']) ?>"><?= e(['pagado' => 'Pagado', 'vencido' => 'Vencido', 'proximo' => 'Próximo', 'pendiente' => 'Pendiente'][$m['estado']]) ?></span><?php endif; ?>
      </div>
      <div class="debt-amount"><span>Saldo pendiente</span><strong><?= money($d['saldo_pendiente']) ?></strong></div>
      <div class="progress" title="<?= e(pct($d['progreso'])) ?> pagado"><div class="progress-bar bar-ok" style="width:<?= e(round($d['progreso'], 1)) ?>%"></div></div>
      <p class="muted small"><?= e(pct($d['progreso'])) ?> del capital pagado · <?= money($d['saldo_inicial']) ?> inicial</p>
      <dl class="debt-data">
        <div><dt>Cuota mensual</dt><dd><?= money($d['cuota_mensual']) ?></dd></div>
        <div><dt>Tasa anual</dt><dd><?= e(pct((float)$d['tasa_interes'], 2)) ?></dd></div>
        <div><dt>Día de pago</dt><dd><?= (int)$d['dia_pago'] ?> de cada mes</dd></div>
        <div><dt>Cuotas restantes</dt><dd><?= $d['meses_restantes'] === null ? '<span class="text-danger">La cuota no cubre intereses</span>' : (int)$d['meses_restantes'] ?></dd></div>
        <?php if ($m): ?>
          <div><dt>Abonado este mes</dt><dd><?= money($m['pagado_mes']) ?></dd></div>
          <div><dt>Falta este mes</dt><dd><?= money($m['pendiente']) ?></dd></div>
        <?php endif; ?>
      </dl>
      <div class="debt-actions">
        <a class="btn btn-ghost btn-sm" href="deudas.php?ver=<?= (int)$d['id'] ?>#historial">Historial (<?= (int)$d['num_abonos'] ?>)</a>
        <a class="btn btn-ghost btn-sm" href="deudas.php?editar=<?= (int)$d['id'] ?>#form">Editar</a>
        <form method="post" class="inline" data-confirm="¿Eliminar «<?= e($d['nombre']) ?>» y todos sus abonos?">
          <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
          <button class="btn btn-danger btn-sm" type="submit">Eliminar</button>
        </form>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid-2">
  <section class="card" id="form">
    <h2><?= $editar ? 'Editar deuda' : 'Registrar tarjeta o préstamo' ?></h2>
    <form method="post" class="form form-grid" novalidate data-validate id="formDeuda">
      <?= csrf_field() ?><input type="hidden" name="accion" value="guardar">
      <?php if ($editar): ?><input type="hidden" name="id" value="<?= (int)$editar['id'] ?>"><?php endif; ?>
      <label>Tipo
        <select name="tipo" required>
          <option value="tarjeta" <?= ($editar['tipo'] ?? '') === 'tarjeta' ? 'selected' : '' ?>>Tarjeta de crédito</option>
          <option value="prestamo" <?= ($editar['tipo'] ?? '') === 'prestamo' ? 'selected' : '' ?>>Préstamo</option>
        </select>
      </label>
      <label>Nombre
        <input type="text" name="nombre" required minlength="2" maxlength="100" placeholder="Ej. Visa Oro, Préstamo auto" value="<?= e($editar['nombre'] ?? '') ?>">
      </label>
      <label>Banco / entidad <small class="muted">(opcional)</small>
        <input type="text" name="entidad" maxlength="100" value="<?= e($editar['entidad'] ?? '') ?>">
      </label>
      <label>Saldo pendiente <?= $editar ? 'inicial' : 'actual' ?>
        <input type="number" name="saldo_inicial" step="0.01" min="0.01" max="9999999999.99" required value="<?= e($editar['saldo_inicial'] ?? '') ?>" data-calc="saldo">
      </label>
      <label>Cuota mensual
        <input type="number" name="cuota_mensual" step="0.01" min="0.01" max="9999999999.99" required value="<?= e($editar['cuota_mensual'] ?? '') ?>" data-calc="cuota">
      </label>
      <label>Tasa de interés anual (%)
        <input type="number" name="tasa_interes" step="0.01" min="0" max="999" required value="<?= e($editar['tasa_interes'] ?? '0') ?>" data-calc="tasa">
      </label>
      <label>Día de pago (1-31)
        <input type="number" name="dia_pago" min="1" max="31" required value="<?= e($editar['dia_pago'] ?? '15') ?>">
      </label>
      <label>Fecha de registro
        <input type="date" name="fecha_inicio" required value="<?= e($editar['fecha_inicio'] ?? sprintf('%04d-%02d-01', $anio, $mes)) ?>">
      </label>
      <label class="full">Notas <small class="muted">(opcional)</small>
        <input type="text" name="notas" maxlength="255" value="<?= e($editar['notas'] ?? '') ?>">
      </label>
      <?php if ($editar): ?>
        <label class="check full"><input type="checkbox" name="activa" value="1" <?= $editar['activa'] ? 'checked' : '' ?>> Deuda activa (se incluye en el presupuesto)</label>
      <?php endif; ?>
      <div class="calc-box full" id="calcDeuda" aria-live="polite">Completa saldo, cuota y tasa para estimar el plazo.</div>
      <div class="form-actions full">
        <button class="btn" type="submit"><?= $editar ? 'Guardar cambios' : 'Registrar deuda' ?></button>
        <?php if ($editar): ?><a class="btn btn-ghost" href="deudas.php">Cancelar</a><?php endif; ?>
      </div>
    </form>
  </section>

  <section class="card" id="abono">
    <h2>Registrar abono / pago</h2>
    <?php if (!$activas): ?>
      <p class="empty">No tienes deudas activas con saldo pendiente.</p>
    <?php else: ?>
    <form method="post" class="form form-grid" novalidate data-validate id="formAbono">
      <?= csrf_field() ?><input type="hidden" name="accion" value="abonar">
      <label class="full">Deuda
        <select name="deuda_id" required id="abonoDeuda">
          <option value="">Selecciona…</option>
          <?php foreach ($activas as $d): ?>
            <option value="<?= (int)$d['id'] ?>" data-saldo="<?= e($d['saldo_pendiente']) ?>" data-tasa="<?= e($d['tasa_interes']) ?>" data-cuota="<?= e($d['cuota_mensual']) ?>"
              <?= $ver && (int)$ver['id'] === (int)$d['id'] ? 'selected' : '' ?>>
              <?= e($d['nombre']) ?> — saldo <?= money($d['saldo_pendiente']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Monto pagado
        <input type="number" name="monto" step="0.01" min="0.01" max="9999999999.99" required id="abonoMonto">
      </label>
      <label>De ese monto, intereses <small class="muted">(opcional)</small>
        <input type="number" name="interes" step="0.01" min="0" max="9999999999.99" id="abonoInteres" placeholder="0.00">
      </label>
      <label>Fecha
        <input type="date" name="fecha" required value="<?= e(fecha_default($anio, $mes)) ?>">
      </label>
      <label>Nota <small class="muted">(opcional)</small>
        <input type="text" name="nota" maxlength="200">
      </label>
      <div class="calc-box full" id="calcAbono" aria-live="polite"></div>
      <div class="form-actions full"><button class="btn btn-success" type="submit">Registrar abono</button></div>
    </form>
    <p class="muted small">Los abonos se descuentan del presupuesto como <b>pago de deuda</b>, separados de tus gastos personales, para no contabilizarlos dos veces.</p>
    <?php endif; ?>
  </section>
</div>

<section class="card" id="historial">
  <div class="card-head">
    <h2><?= $ver ? 'Historial de abonos: ' . e($ver['nombre']) : 'Abonos de ' . e(periodo_label($anio, $mes)) ?></h2>
    <?php if ($ver): ?><a class="btn btn-ghost btn-sm" href="deudas.php#historial">Ver abonos del mes</a><?php endif; ?>
  </div>
  <?php if (!$abonos): ?>
    <p class="empty">No hay abonos registrados.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Fecha</th><th>Deuda</th><th>Nota</th><th class="num">Monto</th><th class="num">Intereses</th><th class="num">A capital</th><th class="actions"></th></tr></thead>
      <tbody>
      <?php foreach ($abonos as $a): ?>
        <tr>
          <td><?= e(fecha_corta($a['fecha'])) ?></td>
          <td><?= e($a['nombre']) ?></td>
          <td><?= e($a['nota'] ?? '') ?></td>
          <td class="num"><?= money($a['monto']) ?></td>
          <td class="num"><?= money($a['interes']) ?></td>
          <td class="num"><?= money((float)$a['monto'] - (float)$a['interes']) ?></td>
          <td class="actions">
            <form method="post" class="inline" data-confirm="¿Eliminar este abono? El saldo de la deuda se recalculará.">
              <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar_abono"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <?php if ($ver): ?><input type="hidden" name="ver" value="<?= (int)$ver['id'] ?>"><?php endif; ?>
              <button class="btn btn-danger btn-sm" type="submit">Eliminar</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><th colspan="3">Total</th><th class="num"><?= money(array_sum(array_column($abonos, 'monto'))) ?></th>
        <th class="num"><?= money(array_sum(array_column($abonos, 'interes'))) ?></th>
        <th class="num"><?= money(array_sum(array_column($abonos, 'monto')) - array_sum(array_column($abonos, 'interes'))) ?></th><th></th></tr></tfoot>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
