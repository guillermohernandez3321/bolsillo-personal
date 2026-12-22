<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (!empty($_SESSION['uid'])) {
    redirect('dashboard.php');
}

$email = '';
if (es_post()) {
    verificar_csrf();
    $email = mb_strtolower(post_str('email', 150));
    $pass  = $_POST['password'] ?? '';
    $ip    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $db    = db();

    $st = $db->prepare('SELECT COUNT(*) FROM login_intentos WHERE ip = ? AND email = ? AND creado_en > (NOW() - INTERVAL ? MINUTE)');
    $st->execute([$ip, $email, VENTANA_INTENTOS_MIN]);
    if ((int)$st->fetchColumn() >= MAX_INTENTOS_LOGIN) {
        flash('error', 'Demasiados intentos fallidos. Espera ' . VENTANA_INTENTOS_MIN . ' minutos e inténtalo de nuevo.');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($pass) || $pass === '') {
        flash('error', 'Escribe un correo y una contraseña válidos.');
    } else {
        $st = $db->prepare('SELECT id, nombre, password_hash FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();
        if ($u && password_verify($pass, $u['password_hash'])) {
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                $db->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?')
                   ->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            }
            $db->prepare('DELETE FROM login_intentos WHERE ip = ? AND email = ?')->execute([$ip, $email]);
            iniciar_sesion_usuario($u);
            redirect('dashboard.php');
        }
        $db->prepare('INSERT INTO login_intentos (ip, email) VALUES (?, ?)')->execute([$ip, $email]);
        flash('error', 'Correo o contraseña incorrectos.');
    }
    $_SESSION['login_email'] = $email;
    redirect('login.php');
}
$email = $_SESSION['login_email'] ?? '';
unset($_SESSION['login_email']);

$titulo = 'Iniciar sesión';
require __DIR__ . '/includes/auth_layout.php';
?>
  <h2>Iniciar sesión</h2>
  <form method="post" class="form" novalidate data-validate>
    <?= csrf_field() ?>
    <label>Correo electrónico
      <input type="email" name="email" value="<?= e($email) ?>" required maxlength="150" autocomplete="username" autofocus>
    </label>
    <label>Contraseña
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <button class="btn btn-block" type="submit">Entrar</button>
  </form>
  <p class="muted center">¿No tienes cuenta? <a href="registro.php">Regístrate</a></p>
</div>
<script src="assets/js/app.js?v=1"></script>
</body></html>
