<?php
require_once __DIR__ . '/includes/header.php';
requireLogin();

$userId = $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$stmt = $conn->prepare("SELECT b.*, e.title, e.category, e.venue, e.price 
                        FROM bookings b 
                        JOIN events e ON b.event_id = e.id 
                        WHERE b.user_id = ? 
                        ORDER BY b.created_at DESC");
$stmt->bind_param("i", $userId);
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="fw-bold text-primary">My Profile</h2>
</div>

<div class="row">
    <div class="col-lg-4">
        <div class="profile-section">
            <div class="text-center mb-3">
                <i class="bi bi-person-circle text-primary" style="font-size: 4rem;"></i>
                <h5 class="mt-2"><?php echo sanitize($user['name']); ?></h5>
                <p class="text-muted"><?php echo sanitize($user['email']); ?></p>
            </div>
            <hr>
            <div class="small text-muted">
                <div>Member since: <?php echo date('d M Y', strtotime($user['created_at'])); ?></div>
                <div>Total bookings: <?php echo count($bookings); ?></div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="profile-section">
            <h5 class="fw-bold text-primary mb-3">My Bookings</h5>
            <?php if (empty($bookings)): ?>
                <div class="empty-state">
                    <i class="bi bi-ticket-perforated"></i>
                    <h5>No bookings yet</h5>
                    <p>You haven't made any bookings yet. <a href="index.php">Browse events</a></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Event</th>
                                <th>Category</th>
                                <th>Detail</th>
                                <th>Qty</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $booking): 
                                $detail = '—';
                                if ($booking['time_slot_id']) {
                                    $s = $conn->query("SELECT start_time, end_time FROM time_slots WHERE id = {$booking['time_slot_id']}")->fetch_assoc();
                                    if ($s) $detail = date('h:i A', strtotime($s['start_time'])) . ' - ' . date('h:i A', strtotime($s['end_time']));
                                }
                                if ($booking['booth_id']) {
                                    $b = $conn->query("SELECT booth_number FROM booths WHERE id = {$booking['booth_id']}")->fetch_assoc();
                                    if ($b) $detail = 'Booth ' . sanitize($b['booth_number']);
                                }
                            ?>
                                <tr>
                                    <td><span class="reference-code" style="font-size: 0.8rem;"><?php echo sanitize($booking['booking_reference']); ?></span></td>
                                    <td><?php echo sanitize($booking['title']); ?></td>
                                    <td><?php echo getCategoryLabel($booking['category']); ?></td>
                                    <td><?php echo $detail; ?></td>
                                    <td><?php echo $booking['quantity']; ?></td>
                                    <td>
                                        <?php if ($booking['total_price'] > 0): ?>
                                            RM <?php echo number_format($booking['total_price'], 2); ?>
                                        <?php else: ?>
                                            Free
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($booking['status'] === 'confirmed'): ?>
                                            <span class="badge bg-success">Confirmed</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Cancelled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="check_booking.php?booking_id=<?php echo $booking['id']; ?>" class="btn btn-sm btn-outline-primary btn-action">
                                            <i class="bi bi-eye"></i> Details
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>