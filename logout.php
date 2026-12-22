<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
if (es_post()) {
    verificar_csrf();
    cerrar_sesion();
}
redirect('login.php');
