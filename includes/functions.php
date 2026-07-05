<?php
require_once __DIR__ . '/db.php';

// =============================================
// BOOKING REFERENCE
// =============================================
function generateBookingReference(): string {
    return 'BKG-' . strtoupper(substr(uniqid(), -8));
}

// =============================================
// AUTH HELPERS — DUAL SESSION
// =============================================

/** Regular user is logged in */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

/** Admin is logged in (separate admin session keys) */
function isAdminLoggedIn(): bool {
    return isset($_SESSION['admin_id']);
}

/** Legacy / combined check — true if admin session exists */
function isAdmin(): bool {
    return isAdminLoggedIn();
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        redirect('../login.php');
    }
}

function requireAdmin(): void {
    if (!isAdminLoggedIn()) {
        redirect('login.php');
    }
}

// =============================================
// SANITIZATION & REDIRECT
// =============================================
function sanitize($input): string {
    return htmlspecialchars(trim($input ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void {
    header("Location: $url");
    exit;
}

// =============================================
// CATEGORY-AWARE CAPACITY / AVAILABILITY
// =============================================

/**
 * Get remaining slots for a reservation-type event.
 */
function getReservationAvailable(int $eventId): int {
    global $conn;
    $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) FROM bookings WHERE event_id = ? AND status = 'confirmed'");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $stmt->bind_result($booked);
    $stmt->fetch();
    $stmt->close();
    $booked = (int)$booked;

    $stmt = $conn->prepare("SELECT total_capacity FROM reservation_config WHERE event_id = ?");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $stmt->bind_result($capacity);
    $stmt->fetch();
    $stmt->close();

    return (int)$capacity - $booked;
}

/**
 * Get remaining slots for a specific time slot.
 */
function getSlotAvailable(int $slotId): int {
    global $conn;
    $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) FROM bookings WHERE time_slot_id = ? AND status = 'confirmed'");
    $stmt->bind_param("i", $slotId);
    $stmt->execute();
    $stmt->bind_result($booked);
    $stmt->fetch();
    $stmt->close();
    $booked = (int)$booked;

    $stmt = $conn->prepare("SELECT max_capacity FROM time_slots WHERE id = ?");
    $stmt->bind_param("i", $slotId);
    $stmt->execute();
    $stmt->bind_result($capacity);
    $stmt->fetch();
    $stmt->close();

    return (int)$capacity - $booked;
}

/**
 * Check if a booth is available.
 */
function isBoothAvailable(int $boothId): bool {
    global $conn;
    $stmt = $conn->prepare("SELECT status FROM booths WHERE id = ?");
    $stmt->bind_param("i", $boothId);
    $stmt->execute();
    $stmt->bind_result($status);
    $stmt->fetch();
    $stmt->close();
    return $status === 'available';
}

/**
 * Legacy helper — delegates to category-aware functions.
 * Returns remaining capacity based on event category.
 */
function getAvailableSlots(int $eventId): int {
    global $conn;
    $stmt = $conn->prepare("SELECT category FROM events WHERE id = ?");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $stmt->bind_result($category);
    $stmt->fetch();
    $stmt->close();

    if ($category === 'reservation') {
        return getReservationAvailable($eventId);
    }
    // For schedule/booth, return a generic count (used by old code paths)
    return 1;
}

/**
 * Calculate revenue — optionally per event, otherwise total.
 */
function calculateRevenue(?int $eventId = null): float {
    global $conn;
    if ($eventId) {
        $stmt = $conn->prepare("SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE event_id = ? AND status = 'confirmed'");
        $stmt->bind_param("i", $eventId);
    } else {
        $stmt = $conn->prepare("SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE status = 'confirmed'");
    }
    $stmt->execute();
    $stmt->bind_result($revenue);
    $stmt->fetch();
    $stmt->close();
    return (float)$revenue;
}

/**
 * Get total booked quantity for a specific time slot.
 */
function getSlotBookedCount(int $slotId): int {
    global $conn;
    $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) FROM bookings WHERE time_slot_id = ? AND status = 'confirmed'");
    $stmt->bind_param("i", $slotId);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return (int)$count;
}

// =============================================
// DISPLAY HELPERS
// =============================================
function displayError(string $message): string {
    return '<div class="alert alert-danger alert-dismissible fade show" role="alert">'
        . sanitize($message)
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
        . '</div>';
}

function displaySuccess(string $message): string {
    return '<div class="alert alert-success alert-dismissible fade show" role="alert">'
        . sanitize($message)
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
        . '</div>';
}

function displayInfo(string $message): string {
    return '<div class="alert alert-info alert-dismissible fade show" role="alert">'
        . sanitize($message)
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
        . '</div>';
}

/**
 * Get the category display label with icon.
 */
function getCategoryLabel(string $category): string {
    return match ($category) {
        'reservation' => '<span class="badge bg-info"><i class="bi bi-people-fill"></i> Reservation</span>',
        'schedule'    => '<span class="badge bg-warning text-dark"><i class="bi bi-clock"></i> Schedule</span>',
        'booth'       => '<span class="badge bg-secondary"><i class="bi bi-shop"></i> Booth</span>',
        default       => '<span class="badge bg-light text-dark">' . sanitize($category) . '</span>',
    };
}
?>