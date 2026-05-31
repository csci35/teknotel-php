<?php
require_once __DIR__.'/../../core/db.php';
require_once __DIR__.'/../../core/auth.php';
session_destroy();
header('Location: '.BASE.'/admin/'); exit;
