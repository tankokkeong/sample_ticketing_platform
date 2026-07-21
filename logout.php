<?php
require_once __DIR__ . '/includes/session.php';
session_start();

// Only clear USER session keys — leave admin session intact
unset($_SESSION['user_id']);
unset($_SESSION['user_name']);
unset($_SESSION['user_role']);

$_SESSION['flash_success'] = 'You have been logged out.';
header("Location: index.php");
exit;
?>