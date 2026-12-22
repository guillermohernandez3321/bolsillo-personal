<?php
declare(strict_types=1);

/** Devuelve una única conexión PDO configurada de forma segura. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // consultas preparadas reales
        ]);
    } catch (PDOException $ex) {
        error_log('Error de conexión: ' . $ex->getMessage());
        http_response_code(500);
        $detalle = MODO_DEBUG ? htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8') : '';
        exit('<!doctype html><meta charset="utf-8"><title>Error</title>'
            . '<div style="font-family:sans-serif;max-width:560px;margin:60px auto">'
            . '<h2>No se pudo conectar con la base de datos</h2>'
            . '<p>Verifica que MySQL esté iniciado en XAMPP, que importaste <code>database/presupuesto.sql</code> '
            . 'y que los datos de <code>config/config.php</code> son correctos.</p><p>' . $detalle . '</p></div>');
    }
    return $pdo;
}
