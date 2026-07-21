<?php
require_once __DIR__ . '/../includes/session.php';
session_start();

// Only clear ADMIN session keys — leave user session intact
unset($_SESSION['admin_id']);
unset($_SESSION['admin_name']);
unset($_SESSION['admin_role']);

$_SESSION['flash_success'] = 'Admin logged out successfully.';
header("Location: login.php");
exit;
?>