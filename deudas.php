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
        $plazoRaw  = trim((string)($_POST['plazo_total'] ?? ''));
        $plazo     = $plazoRaw === '' ? null : post_int('plazo_total', 1, 600);
        $pagRaw    = trim((string)($_POST['cuotas_pagadas'] ?? ''));
        $pagadas   = $pagRaw === '' ? 0 : post_int('cuotas_pagadas', 0, 600);
        $err = [];
        if (!$tipo) { $err[] = 'tipo'; }
        if (mb_strlen($nombre) < 2) { $err[] = 'nombre'; }
        if ($saldo === null) { $err[] = 'saldo pendiente'; }
        if ($cuota === null) { $err[] = 'cuota mensual'; }
        if ($tasa === null) { $err[] = 'tasa de interés (0 a 999 %)'; }
        if (!$dia) { $err[] = 'día de pago (1-31)'; }
        if (!$fIni) { $err[] = 'fecha de registro'; }
        if ($plazoRaw !== '' && $plazo === null) { $err[] = 'plazo (1 a 600 cuotas)'; }
        if ($pagadas === null) { $err[] = 'cuotas ya pagadas'; }
        elseif ($plazo !== null && $pagadas >= $plazo) { $err[] = 'cuotas ya pagadas (deben ser menos que el plazo)'; }
        if ($plazo === null) { $pagadas = 0; }
        if ($err) {
            flash('error', 'Datos inválidos: ' . implode(', ', $err) . '.');
            redirect('deudas.php' . ($id ? '?editar=' . $id : '') . '#form');
        }
        if ($id) {
            $db->prepare('UPDATE deudas SET tipo=?, nombre=?, entidad=?, saldo_inicial=?, cuota_mensual=?, tasa_interes=?, dia_pago=?, plazo_total=?, cuotas_pagadas=?, fecha_inicio=?, notas=?, activa=?
                          WHERE id = ? AND usuario_id = ?')
               ->execute([$tipo, $nombre, $ent ?: null, $saldo, $cuota, $tasa, $dia, $plazo, $pagadas, $fIni, $notas ?: null, $activa, $id, $uid]);
            flash('success', 'Deuda actualizada.');
        } else {
            $db->prepare('INSERT INTO deudas (usuario_id, tipo, nombre, entidad, saldo_inicial, cuota_mensual, tasa_interes, dia_pago, plazo_total, cuotas_pagadas, fecha_inicio, notas, activa)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)')
               ->execute([$uid, $tipo, $nombre, $ent ?: null, $saldo, $cuota, $tasa, $dia, $plazo, $pagadas, $fIni, $notas ?: null]);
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
        $tipoAb  = valor_en($_POST['tipo_abono'] ?? 'cuota', ['cuota', 'capital_plazo', 'capital_cuota']);
        if ($tipoAb && $tipoAb !== 'cuota') {
            $interes = 0.0; // un abono a capital va completo a reducir la deuda
        }
        if (!$deuda || !$tipoAb || $monto === null || $interes === null || !$fecha || $interes > $monto) {
            flash('error', 'Abono inválido: selecciona la deuda, un monto mayor a 0, una fecha válida y un interés que no supere el monto.');
            redirect('deudas.php#abono');
        }
        if ($fecha < $deuda['fecha_inicio']) {
            flash('error', 'La fecha del abono no puede ser anterior a la fecha de registro de la deuda (' . fecha_corta($deuda['fecha_inicio']) . ').');
            redirect('deudas.php#abono');
        }
        $actual = null;
        foreach (deudas_saldo_actual($uid) as $x) {
            if ((int)$x['id'] === (int)$deuda['id']) { $actual = $x; }
        }
        $calc = null;
        if ($tipoAb !== 'cuota') {
            if ($monto > (float)$actual['saldo_pendiente'] + 0.01) {
                flash('error', 'El abono a capital (' . money($monto) . ') no puede ser mayor que el saldo capital (' . money($actual['saldo_pendiente']) . ').');
                redirect('deudas.php#abono');
            }
            $calc = recalculo_abono_capital($actual, $monto, $tipoAb);
            if (!$calc['ok']) {
                flash('error', $calc['error']);
                redirect('deudas.php#abono');
            }
        }
        $db->beginTransaction();
        try {
            // Se guardan los valores anteriores para poder deshacer el recálculo si se elimina el abono
            $db->prepare('INSERT INTO abonos (usuario_id, deuda_id, monto, interes, tipo, prev_cuota, prev_plazo, prev_pagadas, prev_base, fecha, nota)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$uid, $deuda['id'], $monto, $interes, $tipoAb,
                          $calc ? $deuda['cuota_mensual'] : null, $calc ? $deuda['plazo_total'] : null,
                          $calc ? $deuda['cuotas_pagadas'] : null, $calc ? $deuda['pagado_base'] : null,
                          $fecha, $nota ?: null]);
            if ($calc && $calc['campos']) {
                $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($calc['campos'])));
                $db->prepare("UPDATE deudas SET $sets WHERE id = ? AND usuario_id = ?")
                   ->execute([...array_values($calc['campos']), $deuda['id'], $uid]);
            }
            $db->commit();
        } catch (Throwable $ex) {
            $db->rollBack();
            throw $ex;
        }
        if ($calc && !$calc['liquida']) {
            flash('info', $tipoAb === 'capital_plazo'
                ? 'Abono a capital: tus cuotas restantes bajaron de ' . $calc['n_antes'] . ' a ' . $calc['n_despues'] . ' (la cuota sigue en ' . money($calc['cuota_despues']) . ').'
                : 'Abono a capital: tu cuota bajó de ' . money($calc['cuota_antes']) . ' a ' . money($calc['cuota_despues']) . ' (siguen ' . $calc['n_despues'] . ' cuotas).');
        }
        foreach (deudas_saldo_actual($uid) as $d) {
            if ((int)$d['id'] === (int)$deuda['id']) {
                flash('success', 'Abono registrado. «' . $d['nombre'] . '» — capital: ' . money($d['saldo_pendiente'])
                    . ($d['total_pendiente'] !== null ? ' · total con intereses: ' . money($d['total_pendiente']) : '') . '.');
                if ($d['saldo_pendiente'] <= 0 || ($d['con_plazo'] && $d['total_pendiente'] <= 0)) {
                    $db->prepare('UPDATE deudas SET activa = 0 WHERE id = ?')->execute([$d['id']]);
                    flash('success', '🎉 ¡Felicidades! Liquidaste «' . $d['nombre'] . '». Se marcó como inactiva.');
                }
            }
        }
        redirect('deudas.php?periodo=' . substr($fecha, 0, 7) . '&ver=' . $deuda['id'] . '#historial');
    }

    if ($accion === 'eliminar_abono' && ($id = post_int('id'))) {
        $st = $db->prepare('SELECT * FROM abonos WHERE id = ? AND usuario_id = ?');
        $st->execute([$id, $uid]);
        $ab = $st->fetch();
        if (!$ab) {
            flash('error', 'No se encontró el abono.');
        } elseif ($ab['tipo'] !== 'cuota') {
            // Un abono a capital cambió la cuota o el plazo: solo se puede deshacer si es el último abono de la deuda
            $st = $db->prepare('SELECT MAX(id) FROM abonos WHERE deuda_id = ?');
            $st->execute([$ab['deuda_id']]);
            if ((int)$st->fetchColumn() !== (int)$ab['id']) {
                flash('error', 'Este abono a capital recalculó la deuda. Para eliminarlo, primero elimina los abonos registrados después de él.');
            } else {
                $db->beginTransaction();
                $db->prepare('UPDATE deudas SET cuota_mensual = COALESCE(?, cuota_mensual), plazo_total = ?, cuotas_pagadas = COALESCE(?, cuotas_pagadas),
                              pagado_base = COALESCE(?, pagado_base) WHERE id = ? AND usuario_id = ?')
                   ->execute([$ab['prev_cuota'], $ab['prev_plazo'], $ab['prev_pagadas'], $ab['prev_base'], $ab['deuda_id'], $uid]);
                $db->prepare('DELETE FROM abonos WHERE id = ? AND usuario_id = ?')->execute([$id, $uid]);
                $db->commit();
                flash('success', 'Abono a capital eliminado. Se restauraron la cuota y el plazo que tenía la deuda antes.');
            }
        } else {
            $db->prepare('DELETE FROM abonos WHERE id = ? AND usuario_id = ?')->execute([$id, $uid]);
            flash('success', 'Abono eliminado.');
        }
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
$totConInteres = array_sum(array_map(fn($d) => $d['total_pendiente'] ?? $d['saldo_pendiente'], $deudas));
$totCuota = array_sum(array_map(fn($d) => $d['activa'] && $d['saldo_pendiente'] > 0 ? (float)$d['cuota_mensual'] : 0, $deudas));
$totPagadoMes = array_sum(array_column($delMes, 'pagado_mes'));
$totPendMes = array_sum(array_column($delMes, 'pendiente'));
$activas = array_values(array_filter($deudas, fn($d) => $d['activa'] && $d['saldo_pendiente'] > 0));

$titulo = 'Deudas y tarjetas de crédito';
$activo = 'deudas';
require __DIR__ . '/includes/header.php';
?>
<div class="cards cards-4">
  <div class="card kpi"><span>Deuda total con intereses</span><strong class="text-danger"><?= money($totConInteres) ?></strong>
    <small class="muted">Capital <?= money($totSaldo) ?> · Intereses <?= money(max(0, $totConInteres - $totSaldo)) ?></small></div>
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
      <div class="debt-amount"><span>Total con intereses</span><strong><?= $d['total_pendiente'] === null ? '—' : money($d['total_pendiente']) ?></strong></div>
      <div class="debt-split">
        <div><span>Saldo capital</span><b><?= money($d['saldo_pendiente']) ?></b></div>
        <div><span>Intereses por pagar</span><b><?= $d['intereses_pendientes'] === null ? '—' : money($d['intereses_pendientes']) ?></b></div>
      </div>
      <div class="progress" title="<?= e(pct($d['progreso'])) ?> pagado"><div class="progress-bar bar-ok" style="width:<?= e(round($d['progreso'], 1)) ?>%"></div></div>
      <p class="muted small"><?= e(pct($d['progreso'])) ?>
        <?= $d['con_plazo'] ? 'del plazo cubierto · ' . ((int)$d['plazo_total'] - (int)$d['meses_restantes']) . ' de ' . (int)$d['plazo_total'] . ' cuotas pagadas' : 'del capital pagado · ' . money($d['saldo_inicial']) . ' inicial' ?></p>
      <dl class="debt-data">
        <div><dt>Cuota mensual</dt><dd><?= money($d['cuota_mensual']) ?></dd></div>
        <div><dt>Tasa anual</dt><dd><?= e(pct((float)$d['tasa_interes'], 2)) ?></dd></div>
        <div><dt>Día de pago</dt><dd><?= (int)$d['dia_pago'] ?> de cada mes</dd></div>
        <div><dt>Cuotas restantes</dt><dd><?php if ($d['meses_restantes'] === null): ?><span class="text-danger">La cuota no cubre intereses</span><?php else: ?><?= (int)$d['meses_restantes'] ?><?= $d['con_plazo'] ? ' de ' . (int)$d['plazo_total'] : ' <small class="muted">(estimado)</small>' ?><?php endif; ?></dd></div>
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
      <label>Saldo capital <?= $editar ? 'al registrarla' : 'actual' ?> <small class="muted">(sin intereses)</small>
        <input type="number" name="saldo_inicial" step="0.01" min="0.01" max="9999999999.99" required value="<?= e($editar['saldo_inicial'] ?? '') ?>" data-calc="saldo">
      </label>
      <label>Cuota mensual
        <input type="number" name="cuota_mensual" step="0.01" min="0.01" max="9999999999.99" required value="<?= e($editar['cuota_mensual'] ?? '') ?>" data-calc="cuota">
      </label>
      <label>Tasa de interés anual (%)
        <input type="number" name="tasa_interes" step="0.01" min="0" max="999" required value="<?= e($editar['tasa_interes'] ?? '0') ?>" data-calc="tasa">
      </label>
      <label>Plazo total (cuotas) <small class="muted">(opcional)</small>
        <input type="number" name="plazo_total" min="1" max="600" step="1" placeholder="Ej. 60" value="<?= e($editar['plazo_total'] ?? '') ?>" data-calc="plazo">
      </label>
      <label>Cuotas ya pagadas <small class="muted">(antes de registrarla)</small>
        <input type="number" name="cuotas_pagadas" min="0" max="599" step="1" placeholder="0" value="<?= e(!empty($editar['cuotas_pagadas']) ? $editar['cuotas_pagadas'] : '') ?>" data-calc="pagadas">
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
      <div class="calc-box full" id="calcDeuda" aria-live="polite">Completa saldo, cuota y tasa (y el plazo, si lo conoces) para calcular el total con intereses.</div>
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
              data-total="<?= e($d['total_pendiente'] ?? '') ?>" data-plazo="<?= $d['con_plazo'] ? '1' : '0' ?>"
              data-restantes="<?= e($d['meses_restantes'] ?? '') ?>"
              <?= $ver && (int)$ver['id'] === (int)$d['id'] ? 'selected' : '' ?>>
              <?= e($d['nombre']) ?> — saldo <?= money($d['saldo_pendiente']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="full">Tipo de abono
        <select name="tipo_abono" id="abonoTipo" required>
          <option value="cuota">Pago de cuota normal (intereses + capital)</option>
          <option value="capital_plazo">Abono a capital · reducir plazo (misma cuota, terminas antes)</option>
          <option value="capital_cuota">Abono a capital · reducir cuota (mismo plazo, cuota más baja)</option>
        </select>
      </label>
      <label>Monto pagado
        <input type="number" name="monto" step="0.01" min="0.01" max="9999999999.99" required id="abonoMonto">
      </label>
      <label id="campoInteres">De ese monto, intereses <small class="muted">(opcional)</small>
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
      <thead><tr><th>Fecha</th><th>Deuda</th><th>Tipo</th><th>Nota</th><th class="num">Monto</th><th class="num">Intereses</th><th class="num">A capital</th><th class="actions"></th></tr></thead>
      <tbody>
      <?php foreach ($abonos as $a): ?>
        <tr>
          <td><?= e(fecha_corta($a['fecha'])) ?></td>
          <td><?= e($a['nombre']) ?></td>
          <td><span class="tag tag-abono-<?= e($a['tipo']) ?>"><?= e(etiqueta_abono($a['tipo'])) ?></span></td>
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
      <tfoot><tr><th colspan="4">Total</th><th class="num"><?= money(array_sum(array_column($abonos, 'monto'))) ?></th>
        <th class="num"><?= money(array_sum(array_column($abonos, 'interes'))) ?></th>
        <th class="num"><?= money(array_sum(array_column($abonos, 'monto')) - array_sum(array_column($abonos, 'interes'))) ?></th><th></th></tr></tfoot>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
