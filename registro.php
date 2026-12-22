<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (!empty($_SESSION['uid'])) {
    redirect('dashboard.php');
}

$datos = ['nombre' => '', 'email' => ''];
$errores = [];
if (es_post()) {
    verificar_csrf();
    $datos['nombre'] = post_str('nombre', 100);
    $datos['email']  = mb_strtolower(post_str('email', 150));
    $pass  = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';

    if (mb_strlen($datos['nombre']) < 2) {
        $errores[] = 'El nombre debe tener al menos 2 caracteres.';
    }
    if (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = 'El correo electrónico no es válido.';
    }
    if (!is_string($pass) || strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) {
        $errores[] = 'La contraseña debe tener al menos 8 caracteres e incluir letras y números.';
    } elseif ($pass !== $pass2) {
        $errores[] = 'Las contraseñas no coinciden.';
    }

    if (!$errores) {
        $db = db();
        $st = $db->prepare('SELECT 1 FROM usuarios WHERE email = ?');
        $st->execute([$datos['email']]);
        if ($st->fetchColumn()) {
            $errores[] = 'Ya existe una cuenta con ese correo.';
        } else {
            $db->beginTransaction();
            try {
                $db->prepare('INSERT INTO usuarios (nombre, email, password_hash) VALUES (?, ?, ?)')
                   ->execute([$datos['nombre'], $datos['email'], password_hash($pass, PASSWORD_DEFAULT)]);
                $uid = (int)$db->lastInsertId();
                $db->prepare('INSERT INTO config_salario (usuario_id) VALUES (?)')->execute([$uid]);
                $cats = [
                    ['Vivienda', 'hogar', '#6366f1'], ['Servicios (luz, agua, internet)', 'hogar', '#0ea5e9'],
                    ['Alimentación', 'hogar', '#22c55e'], ['Transporte', 'personal', '#f59e0b'],
                    ['Salud', 'personal', '#ef4444'], ['Educación', 'personal', '#8b5cf6'],
                    ['Entretenimiento', 'personal', '#ec4899'], ['Ropa y cuidado personal', 'personal', '#14b8a6'],
                    ['Otros', 'personal', '#64748b'],
                ];
                $ins = $db->prepare('INSERT INTO categorias (usuario_id, nombre, ambito, color) VALUES (?, ?, ?, ?)');
                foreach ($cats as [$n, $a, $c]) {
                    $ins->execute([$uid, $n, $a, $c]);
                }
                $db->commit();
            } catch (Throwable $ex) {
                $db->rollBack();
                throw $ex;
            }
            iniciar_sesion_usuario(['id' => $uid, 'nombre' => $datos['nombre']]);
            flash('success', '¡Bienvenido! Empieza configurando tu sueldo en el módulo de Ingresos.');
            redirect('dashboard.php');
        }
    }
}

$titulo = 'Crear cuenta';
require __DIR__ . '/includes/auth_layout.php';
?>
  <h2>Crear cuenta</h2>
  <?php foreach ($errores as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" class="form" novalidate data-validate>
    <?= csrf_field() ?>
    <label>Nombre
      <input type="text" name="nombre" value="<?= e($datos['nombre']) ?>" required minlength="2" maxlength="100" autocomplete="name">
    </label>
    <label>Correo electrónico
      <input type="email" name="email" value="<?= e($datos['email']) ?>" required maxlength="150" autocomplete="email">
    </label>
    <label>Contraseña <small class="muted">(mín. 8 caracteres, letras y números)</small>
      <input type="password" name="password" id="password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" autocomplete="new-password">
    </label>
    <label>Confirmar contraseña
      <input type="password" name="password2" required data-match="password" autocomplete="new-password">
    </label>
    <button class="btn btn-block" type="submit">Crear cuenta</button>
  </form>
  <p class="muted center">¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></p>
</div>
<script src="assets/js/app.js?v=1"></script>
</body></html>
