<?php
$isAdminPage = true;
require_once __DIR__ . '/../includes/header.php';
requireAdmin();

if (isset($_GET['cancel']) && is_numeric($_GET['cancel'])) {
    $cancelId = (int)$_GET['cancel'];
    
    // Get booking info first to revert booth status if needed
    $infoStmt = $conn->prepare("SELECT booth_id FROM bookings WHERE id = ?");
    $infoStmt->bind_param("i", $cancelId);
    $infoStmt->execute();
    $infoResult = $infoStmt->get_result();
    $bookingInfo = $infoResult->fetch_assoc();
    $infoStmt->close();

    $stmt = $conn->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?");
    $stmt->bind_param("i", $cancelId);
    if ($stmt->execute()) {
        // Revert booth status if this was a booth booking
        if ($bookingInfo && $bookingInfo['booth_id']) {
            $conn->query("UPDATE booths SET status = 'available' WHERE id = {$bookingInfo['booth_id']}");
        }
        $_SESSION['flash_success'] = 'Booking cancelled successfully.';
    } else {
        $_SESSION['flash_error'] = 'Failed to cancel booking.';
    }
    $stmt->close();
    redirect('bookings.php');
}

$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$statusFilter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$catFilter = isset($_GET['cat']) ? sanitize($_GET['cat']) : '';

$query = "SELECT b.*, e.title AS event_title, e.category, u.name AS user_name 
          FROM bookings b 
          JOIN events e ON b.event_id = e.id 
          LEFT JOIN users u ON b.user_id = u.id 
          WHERE 1=1";

$params = [];
$types = '';

if ($search) {
    $query .= " AND (b.booking_reference LIKE ? OR b.guest_name LIKE ? OR b.guest_email LIKE ? OR e.title LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'ssss';
}

if ($statusFilter && in_array($statusFilter, ['confirmed', 'cancelled'])) {
    $query .= " AND b.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

if ($catFilter && in_array($catFilter, ['reservation', 'schedule', 'booth'])) {
    $query .= " AND e.category = ?";
    $params[] = $catFilter;
    $types .= 's';
}

$query .= " ORDER BY b.created_at DESC";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<h2 class="fw-bold text-primary mb-4"><i class="bi bi-ticket-detailed"></i> Bookings Management</h2>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="bookings.php" class="row g-2">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control" placeholder="Search by reference, name, email, event..." value="<?php echo $search; ?>">
            </div>
            <div class="col-md-3">
                <select name="cat" class="form-select">
                    <option value="">All Categories</option>
                    <option value="reservation" <?php echo $catFilter === 'reservation' ? 'selected' : ''; ?>>Reservation</option>
                    <option value="schedule" <?php echo $catFilter === 'schedule' ? 'selected' : ''; ?>>Schedule</option>
                    <option value="booth" <?php echo $catFilter === 'booth' ? 'selected' : ''; ?>>Booth</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">All Statuses</option>
                    <option value="confirmed" <?php echo $statusFilter === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                    <option value="cancelled" <?php echo $statusFilter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-funnel"></i> Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <?php if (empty($bookings)): ?>
            <div class="empty-state">
                <i class="bi bi-ticket-perforated"></i>
                <h5>No bookings found</h5>
                <p>No bookings match your search criteria.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Event</th>
                            <th>Category</th>
                            <th>Customer</th>
                            <th>Detail</th>
                            <th>Qty</th>
                            <th>Total</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $booking): 
                            $detail = '—';
                            if ($booking['time_slot_id']) {
                                $s = $conn->query("SELECT start_time, end_time FROM time_slots WHERE id = {$booking['time_slot_id']}")->fetch_assoc();
                                if ($s) $detail = date('h:i A', strtotime($s['start_time'])) . '-' . date('h:i A', strtotime($s['end_time']));
                            }
                            if ($booking['booth_id']) {
                                $b = $conn->query("SELECT booth_number FROM booths WHERE id = {$booking['booth_id']}")->fetch_assoc();
                                if ($b) $detail = 'Booth ' . sanitize($b['booth_number']);
                            }
                        ?>
                            <tr>
                                <td><span class="reference-code" style="font-size: 0.8rem;"><?php echo sanitize($booking['booking_reference']); ?></span></td>
                                <td><strong><?php echo sanitize($booking['event_title']); ?></strong></td>
                                <td><?php echo getCategoryLabel($booking['category']); ?></td>
                                <td>
                                    <?php if ($booking['user_name']): ?>
                                        <?php echo sanitize($booking['user_name']); ?>
                                        <span class="badge bg-info">Registered</span>
                                    <?php else: ?>
                                        <?php echo sanitize($booking['guest_name']); ?>
                                        <br><small class="text-muted"><?php echo sanitize($booking['guest_email']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $detail; ?></td>
                                <td><?php echo $booking['quantity']; ?></td>
                                <td>
                                    <?php if ($booking['total_price'] > 0): ?>
                                        RM <?php echo number_format($booking['total_price'], 2); ?>
                                    <?php else: ?>
                                        Free
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('d M Y', strtotime($booking['created_at'])); ?></td>
                                <td>
                                    <?php if ($booking['status'] === 'confirmed'): ?>
                                        <span class="badge bg-success">Confirmed</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Cancelled</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($booking['status'] === 'confirmed'): ?>
                                        <form method="GET" action="bookings.php" class="d-inline cancel-confirm" onsubmit="return confirm('Cancel this booking?');">
                                            <input type="hidden" name="cancel" value="<?php echo $booking['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-warning btn-action" title="Cancel Booking">
                                                <i class="bi bi-x-circle"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>