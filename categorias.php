<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$uid = requerir_login();
[$anio, $mes] = periodo();
$db = db();

if (es_post()) {
    verificar_csrf();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar') {
        $id     = post_int('id');
        $nombre = post_str('nombre', 80);
        $ambito = valor_en($_POST['ambito'] ?? '', ['personal', 'hogar']);
        $color  = post_str('color', 7);
        $limRaw = trim((string)($_POST['limite_mensual'] ?? ''));
        $limite = $limRaw === '' ? null : parse_monto($limRaw, true);
        $err = [];
        if (mb_strlen($nombre) < 2) { $err[] = 'nombre (mín. 2 caracteres)'; }
        if (!$ambito) { $err[] = 'ámbito'; }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) { $err[] = 'color'; }
        if ($limRaw !== '' && $limite === null) { $err[] = 'límite mensual'; }
        if ($err) {
            flash('error', 'Datos inválidos: ' . implode(', ', $err) . '.');
            redirect('categorias.php' . ($id ? '?editar=' . $id : ''));
        }
        try {
            if ($id) {
                $db->prepare('UPDATE categorias SET nombre = ?, ambito = ?, color = ?, limite_mensual = ? WHERE id = ? AND usuario_id = ?')
                   ->execute([$nombre, $ambito, $color, $limite, $id, $uid]);
                flash('success', 'Categoría actualizada.');
            } else {
                $db->prepare('INSERT INTO categorias (usuario_id, nombre, ambito, color, limite_mensual) VALUES (?, ?, ?, ?, ?)')
                   ->execute([$uid, $nombre, $ambito, $color, $limite]);
                flash('success', 'Categoría creada.');
            }
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') { throw $ex; }
            flash('error', 'Ya existe una categoría con ese nombre.');
        }
        redirect('categorias.php');
    }

    if ($accion === 'eliminar' && ($id = post_int('id'))) {
        try {
            $st = $db->prepare('DELETE FROM categorias WHERE id = ? AND usuario_id = ?');
            $st->execute([$id, $uid]);
            flash($st->rowCount() ? 'success' : 'error', $st->rowCount() ? 'Categoría eliminada.' : 'No se encontró la categoría.');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') { throw $ex; }
            flash('error', 'No puedes eliminar una categoría que tiene gastos registrados. Reasigna o elimina esos gastos primero.');
        }
        redirect('categorias.php');
    }
    redirect('categorias.php');
}

$editar = null;
if ($idEd = get_int('editar')) {
    $st = $db->prepare('SELECT * FROM categorias WHERE id = ? AND usuario_id = ?');
    $st->execute([$idEd, $uid]);
    $editar = $st->fetch() ?: null;
}
$st = $db->prepare('SELECT c.*, (SELECT COUNT(*) FROM gastos g WHERE g.categoria_id = c.id) AS num_gastos
                    FROM categorias c WHERE c.usuario_id = ? ORDER BY c.ambito, c.nombre');
$st->execute([$uid]);
$categorias = $st->fetchAll();
$totalLim = array_sum(array_map(fn($c) => (float)$c['limite_mensual'], $categorias));

$titulo = 'Categorías de gastos';
$activo = 'categorias';
require __DIR__ . '/includes/header.php';
?>
<div class="grid-2 grid-2-wide">
  <section class="card" id="form">
    <h2><?= $editar ? 'Editar categoría' : 'Nueva categoría' ?></h2>
    <form method="post" class="form" novalidate data-validate>
      <?= csrf_field() ?><input type="hidden" name="accion" value="guardar">
      <?php if ($editar): ?><input type="hidden" name="id" value="<?= (int)$editar['id'] ?>"><?php endif; ?>
      <label>Nombre
        <input type="text" name="nombre" required minlength="2" maxlength="80" value="<?= e($editar['nombre'] ?? '') ?>">
      </label>
      <label>Ámbito
        <select name="ambito" required>
          <option value="personal" <?= ($editar['ambito'] ?? '') === 'personal' ? 'selected' : '' ?>>Personal</option>
          <option value="hogar" <?= ($editar['ambito'] ?? '') === 'hogar' ? 'selected' : '' ?>>Hogar</option>
        </select>
      </label>
      <label>Color
        <input type="color" name="color" value="<?= e($editar['color'] ?? '#4f46e5') ?>">
      </label>
      <label>Límite mensual predeterminado <small class="muted">(opcional)</small>
        <input type="number" name="limite_mensual" step="0.01" min="0" max="9999999999.99" value="<?= e($editar['limite_mensual'] ?? '') ?>" placeholder="Sin límite">
      </label>
      <div class="form-actions">
        <button class="btn" type="submit"><?= $editar ? 'Guardar cambios' : 'Crear categoría' ?></button>
        <?php if ($editar): ?><a class="btn btn-ghost" href="categorias.php">Cancelar</a><?php endif; ?>
      </div>
    </form>
    <p class="muted small">El límite predeterminado se aplica a todos los meses. Puedes ajustarlo para un mes concreto en <a href="presupuesto.php">Presupuesto</a>.</p>
  </section>

  <section class="card">
    <h2>Mis categorías</h2>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Categoría</th><th>Ámbito</th><th class="num">Límite mensual</th><th class="num">Gastos</th><th class="actions">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($categorias as $c): ?>
          <tr>
            <td><span class="dot" style="background:<?= e($c['color']) ?>"></span><?= e($c['nombre']) ?></td>
            <td><span class="tag tag-<?= e($c['ambito']) ?>"><?= e(etiqueta_tipo($c['ambito'])) ?></span></td>
            <td class="num"><?= $c['limite_mensual'] === null ? '<span class="muted">Sin límite</span>' : money($c['limite_mensual']) ?></td>
            <td class="num"><?= (int)$c['num_gastos'] ?></td>
            <td class="actions">
              <a class="btn btn-ghost btn-sm" href="categorias.php?editar=<?= (int)$c['id'] ?>#form">Editar</a>
              <form method="post" class="inline" data-confirm="¿Eliminar la categoría «<?= e($c['nombre']) ?>»?">
                <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <button class="btn btn-danger btn-sm" type="submit" <?= $c['num_gastos'] ? 'disabled title="Tiene gastos registrados"' : '' ?>>Eliminar</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th colspan="2">Total de límites</th><th class="num"><?= money($totalLim) ?></th><th colspan="2"></th></tr></tfoot>
      </table>
    </div>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
