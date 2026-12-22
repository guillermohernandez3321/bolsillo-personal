<?php
declare(strict_types=1);

/* ---------- Salida segura (XSS) ---------- */
function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(float|int|string|null $n): string
{
    $n = (float)$n;
    return ($n < 0 ? '-' : '') . MONEDA . number_format(abs($n), 2, '.', ',');
}

function pct(?float $n, int $dec = 1): string
{
    return $n === null ? '—' : number_format($n, $dec, '.', ',') . '%';
}

/** JSON seguro para incrustar dentro de <script type="application/json">. */
function json_seguro(mixed $data): string
{
    return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verificar_csrf(): void
{
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        exit('Solicitud no válida (token CSRF). Vuelve atrás y recarga la página.');
    }
}

/* ---------- Mensajes flash y redirecciones ---------- */
function flash(string $tipo, string $msg): void
{
    $_SESSION['flash'][] = [$tipo, $msg];
}

function obtener_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/* ---------- Lectura y validación de entradas ---------- */
function post_str(string $k, int $max = 200): string
{
    $v = $_POST[$k] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $v) ?? '');
    return mb_substr($v, 0, $max);
}

function get_int(string $k): ?int
{
    $v = filter_input(INPUT_GET, $k, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $v === false || $v === null ? null : $v;
}

function post_int(string $k, int $min = 1, int $max = PHP_INT_MAX): ?int
{
    $v = filter_var($_POST[$k] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $v === false ? null : $v;
}

/** Valida un monto con hasta 2 decimales. Devuelve null si no es válido. */
function parse_monto(mixed $v, bool $permitirCero = false): ?float
{
    if (!is_string($v) && !is_numeric($v)) {
        return null;
    }
    $v = str_replace([',', ' ', MONEDA], ['', '', ''], trim((string)$v));
    if ($v === '' || !preg_match('/^\d{1,10}(\.\d{1,2})?$/', $v)) {
        return null;
    }
    $n = round((float)$v, 2);
    if ($n < 0 || (!$permitirCero && $n <= 0) || $n > 9999999999.99) {
        return null;
    }
    return $n;
}

/** Valida una fecha AAAA-MM-DD real. */
function parse_fecha(mixed $v): ?string
{
    if (!is_string($v)) {
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v || (int)$d->format('Y') < 2000 || (int)$d->format('Y') > 2100) {
        return null;
    }
    return $v;
}

function valor_en(mixed $v, array $permitidos): ?string
{
    return is_string($v) && in_array($v, $permitidos, true) ? $v : null;
}

/* ---------- Periodo (mes/año) seleccionado ---------- */
function periodo(): array
{
    $p = $_GET['periodo'] ?? null;
    if (is_string($p) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/', $p)) {
        $_SESSION['periodo'] = $p;
    }
    $p = $_SESSION['periodo'] ?? date('Y-m');
    [$a, $m] = array_map('intval', explode('-', $p));
    return [$a, $m];
}

function periodo_str(int $anio, int $mes): string
{
    return sprintf('%04d-%02d', $anio, $mes);
}

function nombre_mes(int $m): string
{
    return ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
        'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'][$m] ?? '';
}

function periodo_label(int $anio, int $mes): string
{
    return nombre_mes($mes) . ' ' . $anio;
}

/** [primer día, último día] del mes en formato Y-m-d */
function rango_mes(int $anio, int $mes): array
{
    $ini = sprintf('%04d-%02d-01', $anio, $mes);
    return [$ini, date('Y-m-t', strtotime($ini))];
}

/** Fecha del día indicado dentro del mes (ajusta 31 → último día en meses cortos). */
function fecha_en_mes(int $anio, int $mes, int $dia): string
{
    $ultimo = (int)date('t', strtotime(sprintf('%04d-%02d-01', $anio, $mes)));
    return sprintf('%04d-%02d-%02d', $anio, $mes, min(max($dia, 1), $ultimo));
}

function mes_anterior(int $anio, int $mes): array
{
    return $mes === 1 ? [$anio - 1, 12] : [$anio, $mes - 1];
}

function fecha_corta(string $f): string
{
    $t = strtotime($f);
    return date('d', $t) . ' ' . mb_substr(nombre_mes((int)date('n', $t)), 0, 3) . ' ' . date('Y', $t);
}

/** Fecha por defecto para un formulario: hoy si cae en el periodo, si no el día 1 del periodo. */
function fecha_default(int $anio, int $mes): string
{
    return date('Y-m') === periodo_str($anio, $mes) ? date('Y-m-d') : sprintf('%04d-%02d-01', $anio, $mes);
}

function etiqueta_tipo(string $t): string
{
    return [
        'salario' => 'Salario', 'adicional' => 'Adicional', 'extraordinario' => 'Extraordinario',
        'fijo' => 'Fijo', 'variable' => 'Variable', 'tarjeta' => 'Tarjeta de crédito', 'prestamo' => 'Préstamo',
        'personal' => 'Personal', 'hogar' => 'Hogar', 'mensual' => 'Mensual', 'quincenal' => 'Quincenal',
    ][$t] ?? $t;
}
