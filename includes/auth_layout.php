<?php /** @var string $titulo */ ?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/styles.css?v=1">
</head>
<body class="auth-body">
<div class="auth-card">
  <div class="brand brand-center"><span class="brand-logo"><?= e(MONEDA) ?></span><?= e(APP_NAME) ?></div>
  <?php foreach (obtener_flashes() as [$t, $m]): ?>
    <div class="alert alert-<?= e($t) ?>" role="alert"><?= e($m) ?></div>
  <?php endforeach; ?>
