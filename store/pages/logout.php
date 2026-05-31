<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
$slug = $_SESSION['store_slug'] ?? '';
session_destroy();
header('Location: '.BASE."/$slug/login"); exit;
