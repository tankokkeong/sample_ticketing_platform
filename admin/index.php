<?php
session_start();
require_once __DIR__ . '/../includes/db.php';

// Check if admin is logged in
$isAdminLoggedIn = isset($_SESSION['admin_id']);

if ($isAdminLoggedIn) {
    header("Location: dashboard.php");
} else {
    // Auto-create default admin if no admin exists
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin'");
    $stmt->execute();
    $stmt->bind_result($adminCount);
    $stmt->fetch();
    $stmt->close();

    if ($adminCount == 0) {
        $defaultPassword = password_hash('Admin@12345', PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES ('Admin', 'admin@tarc.edu.my', ?, 'admin')");
        $stmt->bind_param("s", $defaultPassword);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: login.php");
}
exit;
?>