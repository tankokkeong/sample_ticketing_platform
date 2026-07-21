<?php
require_once __DIR__ . '/session.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/functions.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$isAdminPage = strpos($_SERVER['PHP_SELF'], '/admin/') !== false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TAR UMT - Campus Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?php echo $isAdminPage ? '../' : ''; ?>assets/css/style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?php echo $isAdminPage ? '../' : ''; ?>index.php">
            <i class="bi bi-calendar-event"></i> TAR UMT Events
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link <?php echo $currentPage === 'index.php' ? 'active' : ''; ?>" href="<?php echo $isAdminPage ? '../' : ''; ?>index.php">Home</a>
                </li>
                <?php if ($isAdminPage && isAdminLoggedIn()): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo $currentPage === 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $currentPage === 'events.php' || $currentPage === 'event_form.php' ? 'active' : ''; ?>" href="events.php">
                        <i class="bi bi-calendar-range"></i> Events
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $currentPage === 'bookings.php' ? 'active' : ''; ?>" href="bookings.php">
                        <i class="bi bi-ticket-detailed"></i> Bookings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $currentPage === 'users.php' ? 'active' : ''; ?>" href="users.php">
                        <i class="bi bi-people"></i> Users
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $currentPage === 'reports.php' ? 'active' : ''; ?>" href="reports.php">
                        <i class="bi bi-bar-chart"></i> Reports
                    </a>
                </li>
                <?php elseif (!$isAdminPage): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo $currentPage === 'check_booking.php' ? 'active' : ''; ?>" href="check_booking.php">Check Booking</a>
                </li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav">
                <?php if (isLoggedIn() && !$isAdminPage): ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'profile.php' ? 'active' : ''; ?>" href="profile.php">
                            <i class="bi bi-person"></i> <?php echo sanitize($_SESSION['user_name']); ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </li>
                <?php elseif (isAdminLoggedIn() && $isAdminPage): ?>
                    <li class="nav-item">
                        <span class="navbar-text text-white-50 me-2">
                            <i class="bi bi-shield-check"></i> <?php echo sanitize($_SESSION['admin_name']); ?>
                        </span>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="bi bi-box-arrow-right"></i> Logout
                        </a>
                    </li>
                <?php elseif (isAdminLoggedIn() && !$isAdminPage): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="admin/dashboard.php">
                            <i class="bi bi-speedometer2"></i> Admin Panel
                        </a>
                    </li>
                <?php elseif (!$isAdminPage): ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'login.php' ? 'active' : ''; ?>" href="login.php">Login</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'signup.php' ? 'active' : ''; ?>" href="signup.php">Sign Up</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<main class="container py-4">
<?php
if (isset($_SESSION['flash_error'])) {
    echo displayError($_SESSION['flash_error']);
    unset($_SESSION['flash_error']);
}
if (isset($_SESSION['flash_success'])) {
    echo displaySuccess($_SESSION['flash_success']);
    unset($_SESSION['flash_success']);
}
?>