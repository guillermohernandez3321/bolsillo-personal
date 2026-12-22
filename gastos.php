<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$uid = requerir_login();
[$anio, $mes] = periodo();
$db = db();

/** Verifica que la categoría pertenezca al usuario. */
function categoria_valida(int $uid, ?int $cat): bool
{
    if (!$cat) {
        return false;
    }
    $st = db()->prepare('SELECT 1 FROM categorias WHERE id = ? AND usuario_id = ?');
    $st->execute([$cat, $uid]);
    return (bool)$st->fetchColumn();
}

if (es_post()) {
    verificar_csrf();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar') {
        $id    = post_int('id');
        $cat   = post_int('categoria_id');
        $tipo  = valor_en($_POST['tipo'] ?? '', ['fijo', 'variable']);
        $desc  = post_str('descripcion', 200);
        $monto = parse_monto($_POST['monto'] ?? '');
        $fecha = parse_fecha($_POST['fecha'] ?? '');
        $err = [];
        if (!categoria_valida($uid, $cat)) { $err[] = 'categoría'; }
        if (!$tipo) { $err[] = 'tipo'; }
        if ($desc === '') { $err[] = 'descripción'; }
        if ($monto === null) { $err[] = 'monto (mayor a 0, máx. 2 decimales)'; }
        if (!$fecha) { $err[] = 'fecha'; }
        if ($err) {
            flash('error', 'Datos inválidos: ' . implode(', ', $err) . '.');
            redirect('gastos.php' . ($id ? '?editar=' . $id : ''));
        }
        if ($id) {
            $db->prepare('UPDATE gastos SET categoria_id = ?, tipo = ?, descripcion = ?, monto = ?, fecha = ? WHERE id = ? AND usuario_id = ?')
               ->execute([$cat, $tipo, $desc, $monto, $fecha, $id, $uid]);
            flash('success', 'Gasto actualizado.');
        } else {
            $db->prepare('INSERT INTO gastos (usuario_id, categoria_id, tipo, descripcion, monto, fecha) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$uid, $cat, $tipo, $desc, $monto, $fecha]);
            flash('success', 'Gasto registrado.');
        }
        // Aviso inmediato si la categoría supera su presupuesto
        [$ga, $gm] = array_map('intval', explode('-', substr($fecha, 0, 7)));
        foreach (categorias_mes($uid, $ga, $gm) as $c) {
            if ($c['id'] === $cat && $c['estado'] === 'excedida') {
                flash('warning', '⚠ La categoría "' . $c['nombre'] . '" superó su presupuesto: ' . money($c['gastado']) . ' de ' . money($c['limite']) . '.');
            }
        }
        redirect('gastos.php?periodo=' . substr($fecha, 0, 7));
    }

    if ($accion === 'eliminar' && ($id = post_int('id'))) {
        $st = $db->prepare('DELETE FROM gastos WHERE id = ? AND usuario_id = ?');
        $st->execute([$id, $uid]);
        flash($st->rowCount() ? 'success' : 'error', $st->rowCount() ? 'Gasto eliminado.' : 'No se encontró el gasto.');
        redirect('gastos.php');
    }

    if ($accion === 'copiar_fijos') {
        [$pa, $pm] = mes_anterior($anio, $mes);
        [$pi, $pf] = rango_mes($pa, $pm);
        [$ini, $fin] = rango_mes($anio, $mes);
        $st = $db->prepare('SELECT categoria_id, descripcion, monto, fecha FROM gastos WHERE usuario_id = ? AND tipo = "fijo" AND fecha BETWEEN ? AND ?');
        $st->execute([$uid, $pi, $pf]);
        $existe = $db->prepare('SELECT 1 FROM gastos WHERE usuario_id = ? AND tipo = "fijo" AND categoria_id = ? AND descripcion = ? AND fecha BETWEEN ? AND ?');
        $ins = $db->prepare('INSERT INTO gastos (usuario_id, categoria_id, tipo, descripcion, monto, fecha) VALUES (?, ?, "fijo", ?, ?, ?)');
        $n = 0;
        foreach ($st->fetchAll() as $g) {
            $existe->execute([$uid, $g['categoria_id'], $g['descripcion'], $ini, $fin]);
            if (!$existe->fetchColumn()) {
                $ins->execute([$uid, $g['categoria_id'], $g['descripcion'], $g['monto'], fecha_en_mes($anio, $mes, (int)substr($g['fecha'], 8, 2))]);
                $n++;
            }
        }
        flash($n ? 'success' : 'info', $n ? "Se copiaron $n gasto(s) fijo(s) de " . periodo_label($pa, $pm) . '.' : 'No hay gastos fijos nuevos para copiar del mes anterior.');
        redirect('gastos.php');
    }
    redirect('gastos.php');
}

// --- Vista ---
$st = $db->prepare('SELECT id, nombre, ambito FROM categorias WHERE usuario_id = ? ORDER BY nombre');
$st->execute([$uid]);
$categorias = $st->fetchAll();

$editar = null;
if ($idEd = get_int('editar')) {
    $st = $db->prepare('SELECT * FROM gastos WHERE id = ? AND usuario_id = ?');
    $st->execute([$idEd, $uid]);
    $editar = $st->fetch() ?: null;
}

$fCat  = get_int('cat');
$fTipo = valor_en($_GET['tipo'] ?? '', ['fijo', 'variable']);
[$ini, $fin] = rango_mes($anio, $mes);
$sql = 'SELECT g.*, c.nombre AS categoria, c.color, c.ambito FROM gastos g JOIN categorias c ON c.id = g.categoria_id
        WHERE g.usuario_id = ? AND g.fecha BETWEEN ? AND ?';
$params = [$uid, $ini, $fin];
if ($fCat) { $sql .= ' AND g.categoria_id = ?'; $params[] = $fCat; }
if ($fTipo) { $sql .= ' AND g.tipo = ?'; $params[] = $fTipo; }
$st = $db->prepare($sql . ' ORDER BY g.fecha DESC, g.id DESC');
$st->execute($params);
$gastos = $st->fetchAll();
$total = array_sum(array_map(fn($g) => (float)$g['monto'], $gastos));
$totFijo = array_sum(array_map(fn($g) => $g['tipo'] === 'fijo' ? (float)$g['monto'] : 0, $gastos));
$totHogar = array_sum(array_map(fn($g) => $g['ambito'] === 'hogar' ? (float)$g['monto'] : 0, $gastos));

$titulo = 'Gastos';
$activo = 'gastos';
require __DIR__ . '/includes/header.php';
?>
<div class="cards cards-4">
  <div class="card kpi"><span>Total<?= ($fCat || $fTipo) ? ' (filtrado)' : '' ?></span><strong class="text-danger"><?= money($total) ?></strong></div>
  <div class="card kpi"><span>Fijos</span><strong><?= money($totFijo) ?></strong></div>
  <div class="card kpi"><span>Variables</span><strong><?= money($total - $totFijo) ?></strong></div>
  <div class="card kpi"><span>Hogar / Personal</span><strong><?= money($totHogar) ?> / <?= money($total - $totHogar) ?></strong></div>
</div>

<section class="card" id="form">
  <h2><?= $editar ? 'Editar gasto' : 'Registrar gasto' ?></h2>
  <?php if (!$categorias): ?>
    <p class="empty">Primero crea al menos una <a href="categorias.php">categoría</a>.</p>
  <?php else: ?>
  <form method="post" class="form form-grid form-grid-3" novalidate data-validate>
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="guardar">
    <?php if ($editar): ?><input type="hidden" name="id" value="<?= (int)$editar['id'] ?>"><?php endif; ?>
    <label>Categoría
      <select name="categoria_id" required>
        <option value="">Selecciona…</option>
        <?php foreach ($categorias as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= (int)($editar['categoria_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>>
            <?= e($c['nombre']) ?> (<?= e(etiqueta_tipo($c['ambito'])) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Tipo de gasto
      <select name="tipo" required>
        <option value="variable" <?= ($editar['tipo'] ?? '') === 'variable' ? 'selected' : '' ?>>Variable</option>
        <option value="fijo" <?= ($editar['tipo'] ?? '') === 'fijo' ? 'selected' : '' ?>>Fijo (se repite cada mes)</option>
      </select>
    </label>
    <label>Monto
      <input type="number" name="monto" step="0.01" min="0.01" max="9999999999.99" required value="<?= e($editar['monto'] ?? '') ?>">
    </label>
    <label class="span-2">Descripción
      <input type="text" name="descripcion" maxlength="200" required placeholder="Ej. Supermercado, renta, gasolina…" value="<?= e($editar['descripcion'] ?? '') ?>">
    </label>
    <label>Fecha
      <input type="date" name="fecha" required value="<?= e($editar['fecha'] ?? fecha_default($anio, $mes)) ?>">
    </label>
    <div class="form-actions full">
      <button class="btn" type="submit"><?= $editar ? 'Guardar cambios' : 'Registrar gasto' ?></button>
      <?php if ($editar): ?><a class="btn btn-ghost" href="gastos.php">Cancelar</a><?php endif; ?>
    </div>
  </form>
  <p class="muted small">ℹ Los pagos de tarjetas y préstamos <b>no</b> se registran aquí: regístralos como abono en <a href="deudas.php">Deudas</a> para no contarlos dos veces.</p>
  <?php endif; ?>
</section>

<section class="card">
  <div class="card-head">
    <h2>Gastos de <?= e(periodo_label($anio, $mes)) ?></h2>
    <div class="toolbar">
      <form method="get" class="inline filters">
        <select name="cat" aria-label="Filtrar por categoría" data-autosubmit>
          <option value="">Todas las categorías</option>
          <?php foreach ($categorias as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $fCat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="tipo" aria-label="Filtrar por tipo" data-autosubmit>
          <option value="">Fijos y variables</option>
          <option value="fijo" <?= $fTipo === 'fijo' ? 'selected' : '' ?>>Solo fijos</option>
          <option value="variable" <?= $fTipo === 'variable' ? 'selected' : '' ?>>Solo variables</option>
        </select>
        <noscript><button class="btn btn-sm">Filtrar</button></noscript>
      </form>
      <form method="post" class="inline" data-confirm="¿Copiar los gastos fijos del mes anterior a este mes?">
        <?= csrf_field() ?><input type="hidden" name="accion" value="copiar_fijos">
        <button class="btn btn-ghost btn-sm" type="submit">⟳ Copiar fijos del mes anterior</button>
      </form>
    </div>
  </div>
  <?php if (!$gastos): ?>
    <p class="empty">No hay gastos registrados con estos criterios.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Fecha</th><th>Categoría</th><th>Descripción</th><th>Tipo</th><th class="num">Monto</th><th class="actions">Acciones</th></tr></thead>
      <tbody>
      <?php foreach ($gastos as $g): ?>
        <tr>
          <td><?= e(fecha_corta($g['fecha'])) ?></td>
          <td><span class="dot" style="background:<?= e($g['color']) ?>"></span><?= e($g['categoria']) ?></td>
          <td><?= e($g['descripcion']) ?></td>
          <td><span class="tag tag-<?= e($g['tipo']) ?>"><?= e(etiqueta_tipo($g['tipo'])) ?></span></td>
          <td class="num"><?= money($g['monto']) ?></td>
          <td class="actions">
            <a class="btn btn-ghost btn-sm" href="gastos.php?editar=<?= (int)$g['id'] ?>#form">Editar</a>
            <form method="post" class="inline" data-confirm="¿Eliminar este gasto?">
              <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit">Eliminar</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><th colspan="4">Total</th><th class="num"><?= money($total) ?></th><th></th></tr></tfoot>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
