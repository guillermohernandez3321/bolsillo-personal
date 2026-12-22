<?php
declare(strict_types=1);

/** Inicia la sesión con parámetros seguros, caducidad por inactividad y regeneración de ID. */
function iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('PRESUPUESTO_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    $ahora = time();
    if (isset($_SESSION['ultimo_acceso']) && $ahora - $_SESSION['ultimo_acceso'] > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'][] = ['info', 'Tu sesión expiró por inactividad. Inicia sesión de nuevo.'];
    }
    $_SESSION['ultimo_acceso'] = $ahora;

    if (!isset($_SESSION['creada'])) {
        $_SESSION['creada'] = $ahora;
    } elseif ($ahora - $_SESSION['creada'] > 900) {
        session_regenerate_id(true);
        $_SESSION['creada'] = $ahora;
    }
}

function huella_cliente(): string
{
    return hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
}

/** Exige un usuario autenticado y devuelve su ID. */
function requerir_login(): int
{
    if (empty($_SESSION['uid']) || ($_SESSION['huella'] ?? '') !== huella_cliente()) {
        $_SESSION = array_intersect_key($_SESSION, ['flash' => 1]);
        redirect('login.php');
    }
    return (int)$_SESSION['uid'];
}

function iniciar_sesion_usuario(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid']    = (int)$u['id'];
    $_SESSION['nombre'] = $u['nombre'];
    $_SESSION['huella'] = huella_cliente();
    $_SESSION['creada'] = time();
    unset($_SESSION['csrf']);
}

function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
