<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$uid = requerir_login();
[$anio, $mes] = periodo();
$db = db();
$TIPOS = ['salario', 'adicional', 'extraordinario'];

if (es_post()) {
    verificar_csrf();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'config_salario') {
        $sueldo = parse_monto($_POST['sueldo_mensual'] ?? '', true);
        $frec   = valor_en($_POST['frecuencia'] ?? '', ['mensual', 'quincenal']);
        $d1     = post_int('dia_pago_1', 1, 31);
        $d2     = $frec === 'quincenal' ? post_int('dia_pago_2', 1, 31) : null;
        if ($sueldo === null || !$frec || !$d1 || ($frec === 'quincenal' && (!$d2 || $d2 === $d1))) {
            flash('error', 'Revisa la configuración: sueldo válido, frecuencia y día(s) de pago entre 1 y 31 (en quincenal, dos días distintos).');
        } else {
            $db->prepare('INSERT INTO config_salario (usuario_id, sueldo_mensual, frecuencia, dia_pago_1, dia_pago_2)
                          VALUES (?, ?, ?, ?, ?)
                          ON DUPLICATE KEY UPDATE sueldo_mensual = VALUES(sueldo_mensual), frecuencia = VALUES(frecuencia),
                                                  dia_pago_1 = VALUES(dia_pago_1), dia_pago_2 = VALUES(dia_pago_2)')
               ->execute([$uid, $sueldo, $frec, $d1, $d2]);
            flash('success', 'Configuración de salario guardada.');
        }
        redirect('ingresos.php');
    }

    if ($accion === 'generar_salario') {
        [$ini, $fin] = rango_mes($anio, $mes);
        $st = $db->prepare('SELECT COUNT(*) FROM ingresos WHERE usuario_id = ? AND tipo = "salario" AND fecha BETWEEN ? AND ?');
        $st->execute([$uid, $ini, $fin]);
        $pagos = pagos_salario_mes(config_salario($uid), $anio, $mes);
        if ((int)$st->fetchColumn() > 0) {
            flash('warning', 'El salario de ' . periodo_label($anio, $mes) . ' ya está registrado.');
        } elseif (!$pagos) {
            flash('error', 'Primero configura tu sueldo mensual.');
        } else {
            $ins = $db->prepare('INSERT INTO ingresos (usuario_id, tipo, descripcion, monto, fecha) VALUES (?, "salario", ?, ?, ?)');
            foreach ($pagos as $p) {
                $ins->execute([$uid, $p['desc'], $p['monto'], $p['fecha']]);
            }
            flash('success', 'Salario de ' . periodo_label($anio, $mes) . ' registrado (' . count($pagos) . ' pago(s)).');
        }
        redirect(($_POST['volver'] ?? '') === 'dashboard' ? 'dashboard.php' : 'ingresos.php');
    }

    if ($accion === 'guardar') {
        $id    = post_int('id');
        $tipo  = valor_en($_POST['tipo'] ?? '', $TIPOS);
        $desc  = post_str('descripcion', 200);
        $monto = parse_monto($_POST['monto'] ?? '');
        $fecha = parse_fecha($_POST['fecha'] ?? '');
        $err = [];
        if (!$tipo)  { $err[] = 'tipo'; }
        if ($desc === '') { $err[] = 'descripción'; }
        if ($monto === null) { $err[] = 'monto (mayor a 0, máx. 2 decimales)'; }
        if (!$fecha) { $err[] = 'fecha'; }
        if ($err) {
            flash('error', 'Datos inválidos: ' . implode(', ', $err) . '.');
            redirect('ingresos.php' . ($id ? '?editar=' . $id : ''));
        }
        if ($id) {
            $st = $db->prepare('UPDATE ingresos SET tipo = ?, descripcion = ?, monto = ?, fecha = ? WHERE id = ? AND usuario_id = ?');
            $st->execute([$tipo, $desc, $monto, $fecha, $id, $uid]);
            flash('success', 'Ingreso actualizado.');
        } else {
            $db->prepare('INSERT INTO ingresos (usuario_id, tipo, descripcion, monto, fecha) VALUES (?, ?, ?, ?, ?)')
               ->execute([$uid, $tipo, $desc, $monto, $fecha]);
            flash('success', 'Ingreso registrado.');
        }
        redirect('ingresos.php?periodo=' . substr($fecha, 0, 7));
    }

    if ($accion === 'eliminar' && ($id = post_int('id'))) {
        $st = $db->prepare('DELETE FROM ingresos WHERE id = ? AND usuario_id = ?');
        $st->execute([$id, $uid]);
        flash($st->rowCount() ? 'success' : 'error', $st->rowCount() ? 'Ingreso eliminado.' : 'No se encontró el ingreso.');
        redirect('ingresos.php');
    }
    redirect('ingresos.php');
}

// --- Datos para la vista ---
$editar = null;
if ($idEd = get_int('editar')) {
    $st = $db->prepare('SELECT * FROM ingresos WHERE id = ? AND usuario_id = ?');
    $st->execute([$idEd, $uid]);
    $editar = $st->fetch() ?: null;
}
$cfg = config_salario($uid);
$pagosMes = pagos_salario_mes($cfg, $anio, $mes);
[$ini, $fin] = rango_mes($anio, $mes);
$st = $db->prepare('SELECT * FROM ingresos WHERE usuario_id = ? AND fecha BETWEEN ? AND ? ORDER BY fecha DESC, id DESC');
$st->execute([$uid, $ini, $fin]);
$ingresos = $st->fetchAll();
$tot = ['salario' => 0, 'adicional' => 0, 'extraordinario' => 0];
foreach ($ingresos as $i) {
    $tot[$i['tipo']] += (float)$i['monto'];
}
$salarioRegistrado = $tot['salario'] > 0;

$titulo = 'Ingresos';
$activo = 'ingresos';
require __DIR__ . '/includes/header.php';
?>
<div class="cards cards-4">
  <div class="card kpi"><span>Total del mes</span><strong class="text-success"><?= money(array_sum($tot)) ?></strong></div>
  <div class="card kpi"><span>Salario</span><strong><?= money($tot['salario']) ?></strong></div>
  <div class="card kpi"><span>Adicionales</span><strong><?= money($tot['adicional']) ?></strong></div>
  <div class="card kpi"><span>Extraordinarios</span><strong><?= money($tot['extraordinario']) ?></strong></div>
</div>

<div class="grid-2">
  <section class="card">
    <h2>Sueldo mensual y fechas de pago</h2>
    <form method="post" class="form form-grid" novalidate data-validate>
      <?= csrf_field() ?><input type="hidden" name="accion" value="config_salario">
      <label>Sueldo mensual (neto)
        <input type="number" name="sueldo_mensual" step="0.01" min="0" max="9999999999.99" required value="<?= e($cfg['sueldo_mensual']) ?>">
      </label>
      <label>Frecuencia de pago
        <select name="frecuencia" id="frecuencia" required>
          <?php foreach (['mensual', 'quincenal'] as $f): ?>
            <option value="<?= $f ?>" <?= $cfg['frecuencia'] === $f ? 'selected' : '' ?>><?= etiqueta_tipo($f) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Día de pago <span id="lblDia1"><?= $cfg['frecuencia'] === 'quincenal' ? '(1ª quincena)' : '' ?></span>
        <input type="number" name="dia_pago_1" min="1" max="31" required value="<?= e($cfg['dia_pago_1']) ?>">
      </label>
      <label id="campoDia2" class="<?= $cfg['frecuencia'] === 'quincenal' ? '' : 'hidden' ?>">Día de pago (2ª quincena)
        <input type="number" name="dia_pago_2" min="1" max="31" value="<?= e($cfg['dia_pago_2'] ?? 30) ?>">
      </label>
      <div class="form-actions full"><button class="btn" type="submit">Guardar configuración</button></div>
    </form>
    <?php if ($pagosMes): ?>
      <h3>Pagos de salario en <?= e(periodo_label($anio, $mes)) ?></h3>
      <ul class="list">
        <?php foreach ($pagosMes as $p): ?>
          <li><span><?= e($p['desc']) ?> · <?= e(fecha_corta($p['fecha'])) ?></span><strong><?= money($p['monto']) ?></strong></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($salarioRegistrado): ?>
        <p class="tag tag-success">✓ Salario de este mes registrado</p>
      <?php else: ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="generar_salario">
          <button class="btn btn-success" type="submit">Registrar salario de <?= e(periodo_label($anio, $mes)) ?></button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="card" id="form">
    <h2><?= $editar ? 'Editar ingreso' : 'Registrar ingreso' ?></h2>
    <form method="post" class="form form-grid" novalidate data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="guardar">
      <?php if ($editar): ?><input type="hidden" name="id" value="<?= (int)$editar['id'] ?>"><?php endif; ?>
      <label>Tipo
        <select name="tipo" required>
          <?php foreach ($TIPOS as $t): ?>
            <option value="<?= $t ?>" <?= ($editar['tipo'] ?? 'adicional') === $t ? 'selected' : '' ?>><?= etiqueta_tipo($t) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Monto
        <input type="number" name="monto" step="0.01" min="0.01" max="9999999999.99" required value="<?= e($editar['monto'] ?? '') ?>">
      </label>
      <label class="full">Descripción
        <input type="text" name="descripcion" maxlength="200" required placeholder="Ej. Trabajo freelance, bono, aguinaldo…" value="<?= e($editar['descripcion'] ?? '') ?>">
      </label>
      <label>Fecha
        <input type="date" name="fecha" required value="<?= e($editar['fecha'] ?? fecha_default($anio, $mes)) ?>">
      </label>
      <div class="form-actions">
        <button class="btn" type="submit"><?= $editar ? 'Guardar cambios' : 'Registrar' ?></button>
        <?php if ($editar): ?><a class="btn btn-ghost" href="ingresos.php">Cancelar</a><?php endif; ?>
      </div>
    </form>
    <p class="muted small"><b>Adicional:</b> ingresos recurrentes extra (rentas, trabajos secundarios). <b>Extraordinario:</b> ingresos únicos (bonos, aguinaldo, venta de un bien).</p>
  </section>
</div>

<section class="card">
  <h2>Ingresos de <?= e(periodo_label($anio, $mes)) ?></h2>
  <?php if (!$ingresos): ?>
    <p class="empty">No hay ingresos registrados en este mes.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Fecha</th><th>Tipo</th><th>Descripción</th><th class="num">Monto</th><th class="actions">Acciones</th></tr></thead>
      <tbody>
      <?php foreach ($ingresos as $i): ?>
        <tr>
          <td><?= e(fecha_corta($i['fecha'])) ?></td>
          <td><span class="tag tag-<?= e($i['tipo']) ?>"><?= e(etiqueta_tipo($i['tipo'])) ?></span></td>
          <td><?= e($i['descripcion']) ?></td>
          <td class="num"><?= money($i['monto']) ?></td>
          <td class="actions">
            <a class="btn btn-ghost btn-sm" href="ingresos.php?editar=<?= (int)$i['id'] ?>#form">Editar</a>
            <form method="post" class="inline" data-confirm="¿Eliminar este ingreso?">
              <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit">Eliminar</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><th colspan="3">Total</th><th class="num"><?= money(array_sum($tot)) ?></th><th></th></tr></tfoot>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
