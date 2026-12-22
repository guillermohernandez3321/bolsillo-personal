<?php
require __DIR__ . '/includes/bootstrap.php';
redirect(empty($_SESSION['uid']) ? 'login.php' : 'dashboard.php');
