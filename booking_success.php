<?php
require_once __DIR__ . '/includes/header.php';

if (!isset($_SESSION['booking_reference'])) {
    redirect('index.php');
}

$reference = $_SESSION['booking_reference'];
unset($_SESSION['booking_reference']);

$stmt = $conn->prepare("SELECT b.*, e.title, e.venue, e.price, e.category
                        FROM bookings b 
                        JOIN events e ON b.event_id = e.id 
                        WHERE b.booking_reference = ?");
$stmt->bind_param("s", $reference);
$stmt->execute();
$result = $stmt->get_result();
$booking = $result->fetch_assoc();
$stmt->close();

if (!$booking) {
    $_SESSION['flash_error'] = 'Booking not found.';
    redirect('index.php');
}

// Fetch category-specific details
$timeSlotInfo = null;
$boothInfo = null;

if ($booking['time_slot_id']) {
    $stmt = $conn->prepare("SELECT * FROM time_slots WHERE id = ?");
    $stmt->bind_param("i", $booking['time_slot_id']);
    $stmt->execute();
    $timeSlotInfo = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if ($booking['booth_id']) {
    $stmt = $conn->prepare("SELECT * FROM booths WHERE id = ?");
    $stmt->bind_param("i", $booking['booth_id']);
    $stmt->execute();
    $boothInfo = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}
?>

<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-body text-center p-5">
                <div class="mb-4">
                    <i class="bi bi-check-circle text-success" style="font-size: 4rem;"></i>
                </div>
                <h2 class="fw-bold text-success">Booking Confirmed!</h2>
                <p class="text-muted">Your booking has been successfully placed. Please keep your reference code for future inquiries.</p>

                <div class="booking-summary my-4 text-start">
                    <div class="row mb-3">
                        <div class="col-4 text-muted">Reference Code</div>
                        <div class="col-8"><span class="reference-code"><?php echo sanitize($booking['booking_reference']); ?></span></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-4 text-muted">Event</div>
                        <div class="col-8 fw-bold"><?php echo sanitize($booking['title']); ?></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-4 text-muted">Category</div>
                        <div class="col-8"><?php echo getCategoryLabel($booking['category']); ?></div>
                    </div>
                    <?php
                    $evtStmt = $conn->prepare("SELECT start_date, end_date FROM events WHERE id = ?");
                    $evtStmt->bind_param("i", $booking['event_id']);
                    $evtStmt->execute();
                    $evtResult = $evtStmt->get_result();
                    $evtDates = $evtResult->fetch_assoc();
                    $evtStmt->close();
                    if ($evtDates && $evtDates['start_date']):
                    ?>
                    <div class="row mb-3">
                        <div class="col-4 text-muted">Date & Time</div>
                        <div class="col-8">
                            <?php echo date('d M Y, h:i A', strtotime($evtDates['start_date'])); ?>
                            <?php if ($evtDates['end_date']): ?>
                                - <?php echo date('d M Y, h:i A', strtotime($evtDates['end_date'])); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="row mb-3">
                        <div class="col-4 text-muted">Venue</div>
                        <div class="col-8"><?php echo sanitize($booking['venue']); ?></div>
                    </div>

                    <?php if ($timeSlotInfo): ?>
                    <div class="row mb-3">
                        <div class="col-4 text-muted">Time Slot</div>
                        <div class="col-8">
                            <?php echo date('d M Y, h:i A', strtotime($timeSlotInfo['start_time'])); ?> - 
                            <?php echo date('h:i A', strtotime($timeSlotInfo['end_time'])); ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($boothInfo): ?>
                    <div class="row mb-3">
                        <div class="col-4 text-muted">Booth</div>
                        <div class="col-8 fw-bold"><?php echo sanitize($boothInfo['booth_number']); ?></div>
                    </div>
                    <?php endif; ?>

                    <div class="row mb-3">
                        <div class="col-4 text-muted">Booked By</div>
                        <div class="col-8"><?php echo sanitize($booking['guest_name'] ?: $_SESSION['user_name'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-4 text-muted">Quantity</div>
                        <div class="col-8"><?php echo $booking['quantity']; ?> <?php echo $booking['category'] === 'booth' ? 'booth' : 'slot(s)'; ?></div>
                    </div>
                    <div class="row">
                        <div class="col-4 text-muted">Total Price</div>
                        <div class="col-8 fw-bold">
                            <?php if ($booking['total_price'] > 0): ?>
                                RM <?php echo number_format($booking['total_price'], 2); ?>
                            <?php else: ?>
                                Free
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <a href="index.php" class="btn btn-primary">
                        <i class="bi bi-house"></i> Back to Home
                    </a>
                    <a href="check_booking.php" class="btn btn-outline-primary ms-2">
                        <i class="bi bi-search"></i> Check Another Booking
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>