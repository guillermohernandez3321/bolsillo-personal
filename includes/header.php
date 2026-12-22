<?php
/** @var string $titulo  @var string $activo  @var int $uid  @var int $anio  @var int $mes */
$__alertas = isset($resumen) ? $resumen['alertas']
    : array_values(array_filter(categorias_mes($uid, $anio, $mes), fn($c) => in_array($c['estado'], ['excedida', 'alerta'], true)));
$__menu = [
    'dashboard'   => ['dashboard.php', 'Panel principal', 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z'],
    'ingresos'    => ['ingresos.php', 'Ingresos', 'M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
    'gastos'      => ['gastos.php', 'Gastos', 'M3 3h18v4H3zM5 7v13h14V7M9 11h6'],
    'categorias'  => ['categorias.php', 'Categorías', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z'],
    'deudas'      => ['deudas.php', 'Deudas y tarjetas', 'M2 6h20v12H2zM2 10h20M6 15h4'],
    'presupuesto' => ['presupuesto.php', 'Presupuesto', 'M12 2a10 10 0 1 0 10 10H12z M14 2.2V10h7.8A10 10 0 0 0 14 2.2z'],
    'reportes'    => ['reportes.php', 'Reportes', 'M6 2h9l5 5v15H6zM14 2v6h6M9 13h6M9 17h6'],
];
$__self = basename($_SERVER['SCRIPT_NAME']);
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/styles.css?v=1">
</head>
<body data-moneda="<?= e(MONEDA) ?>">
<div class="layout">
  <aside class="sidebar" id="sidebar">
    <div class="brand"><span class="brand-logo"><?= e(MONEDA) ?></span><?= e(APP_NAME) ?></div>
    <nav>
      <?php foreach ($__menu as $k => [$url, $label, $ico]): ?>
        <a href="<?= e($url) ?>" class="<?= $activo === $k ? 'active' : '' ?>">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= e($ico) ?>"/></svg><?= e($label) ?>
          <?php if ($k === 'presupuesto' && $__alertas): ?><span class="badge-count"><?= count($__alertas) ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <div class="user">👤 <?= e($_SESSION['nombre'] ?? '') ?></div>
      <form method="post" action="logout.php"><?= csrf_field() ?><button class="btn btn-ghost btn-block" type="submit">Cerrar sesión</button></form>
    </div>
  </aside>
  <div class="backdrop" id="backdrop"></div>
  <main class="main">
    <header class="topbar">
      <button class="menu-btn" id="menuBtn" type="button" aria-label="Abrir menú">☰</button>
      <h1><?= e($titulo) ?></h1>
      <form method="get" action="<?= e($__self) ?>" class="period-form" id="periodForm">
        <?php [$__pa, $__pm] = mes_anterior($anio, $mes); $__sig = $mes === 12 ? [$anio + 1, 1] : [$anio, $mes + 1]; ?>
        <a class="btn btn-ghost btn-sm" href="<?= e($__self) ?>?periodo=<?= e(periodo_str($__pa, $__pm)) ?>" title="Mes anterior">‹</a>
        <input type="month" name="periodo" value="<?= e(periodo_str($anio, $mes)) ?>" min="2000-01" max="2100-12" aria-label="Mes y año" required>
        <a class="btn btn-ghost btn-sm" href="<?= e($__self) ?>?periodo=<?= e(periodo_str(...$__sig)) ?>" title="Mes siguiente">›</a>
        <noscript><button class="btn btn-sm">Ver</button></noscript>
      </form>
    </header>
    <div class="content">
      <?php foreach (obtener_flashes() as [$t, $m]): ?>
        <div class="alert alert-<?= e($t) ?>" role="alert"><?= e($m) ?><button type="button" class="alert-close" aria-label="Cerrar">×</button></div>
      <?php endforeach; ?>
      <?php if ($__alertas && $activo !== 'dashboard' && $activo !== 'presupuesto'): ?>
        <div class="alert alert-warning">
          ⚠ <?= count($__alertas) ?> categoría(s) excedieron o están por exceder su presupuesto en <?= e(periodo_label($anio, $mes)) ?>.
          <a href="presupuesto.php">Ver detalle</a>
        </div>
      <?php endif; ?>
