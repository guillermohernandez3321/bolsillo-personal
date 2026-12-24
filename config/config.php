<?php
declare(strict_types=1);
/**
 * Configuración general. Ajusta los datos de conexión a tu MySQL de XAMPP.
 * Por defecto XAMPP usa el usuario "root" sin contraseña.
 */
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'presupuesto_db');
define('DB_USER', 'root');
define('DB_PASS', 'Gestion');

define('APP_NAME', 'Mi Presupuesto');
define('MONEDA', 'Q');                       // Símbolo de moneda
define('ZONA_HORARIA', 'America/Guatemala'); // Cambia a tu zona horaria
define('SESSION_TIMEOUT', 1800);             // Cierre de sesión por inactividad (segundos)
define('MAX_INTENTOS_LOGIN', 5);             // Intentos fallidos permitidos...
define('VENTANA_INTENTOS_MIN', 15);          // ...en esta ventana de minutos
define('MODO_DEBUG', false);                 // true solo en desarrollo
