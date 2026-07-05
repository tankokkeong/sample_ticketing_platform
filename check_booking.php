<?php
require_once __DIR__ . '/includes/header.php';

$error = '';
$booking = null;
$timeSlotInfo = null;
$boothInfo = null;
$stickyEmail = '';

$bookings = [];

// View single booking detail via GET
if (isset($_GET['booking_id']) && is_numeric($_GET['booking_id'])) {
    $bid = (int)$_GET['booking_id'];
    $stmt = $conn->prepare("SELECT b.*, e.title, e.category, e.venue, e.price 
                            FROM bookings b 
                            JOIN events e ON b.event_id = e.id 
                            WHERE b.id = ?");
    $stmt->bind_param("i", $bid);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($booking) {
        $stickyEmail = $booking['guest_email']; // pre-fill email from this booking
        
        // If email was passed in URL, also reload the bookings list
        if (isset($_GET['email']) && !empty($_GET['email'])) {
            $stmt2 = $conn->prepare("SELECT b.*, e.title, e.category, e.venue, e.price 
                                     FROM bookings b 
                                     JOIN events e ON b.event_id = e.id 
                                     WHERE b.guest_email = ?
                                     ORDER BY b.created_at DESC");
            $stmt2->bind_param("s", $stickyEmail);
            $stmt2->execute();
            $bookings = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt2->close();
        }

        if ($booking['time_slot_id']) {
            $ts = $conn->query("SELECT * FROM time_slots WHERE id = {$booking['time_slot_id']}")->fetch_assoc();
            $timeSlotInfo = $ts;
        }
        if ($booking['booth_id']) {
            $bt = $conn->query("SELECT * FROM booths WHERE id = {$booking['booth_id']}")->fetch_assoc();
            $boothInfo = $bt;
        }
    } else {
        $error = 'Booking not found.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reference = sanitize($_POST['booking_reference'] ?? '');
    $email = sanitize($_POST['email']);
    $stickyEmail = $email; // preserve email for re-display

    if (empty($email)) {
        $error = 'Please provide your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        if (!empty($reference)) {
            // Search by reference + email
            $stmt = $conn->prepare("SELECT b.*, e.title, e.category, e.venue, e.price 
                                    FROM bookings b 
                                    JOIN events e ON b.event_id = e.id 
                                    WHERE b.booking_reference = ? AND b.guest_email = ?");
            $stmt->bind_param("ss", $reference, $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $booking = $result->fetch_assoc();
            $stmt->close();

            if ($booking) {
                if ($booking['time_slot_id']) {
                    $ts = $conn->query("SELECT * FROM time_slots WHERE id = {$booking['time_slot_id']}")->fetch_assoc();
                    $timeSlotInfo = $ts;
                }
                if ($booking['booth_id']) {
                    $bt = $conn->query("SELECT * FROM booths WHERE id = {$booking['booth_id']}")->fetch_assoc();
                    $boothInfo = $bt;
                }
            } else {
                $error = 'No booking found with that reference and email combination.';
            }
        } else {
            // Search by email only
            $stmt = $conn->prepare("SELECT b.*, e.title, e.category, e.venue, e.price 
                                    FROM bookings b 
                                    JOIN events e ON b.event_id = e.id 
                                    WHERE b.guest_email = ?
                                    ORDER BY b.created_at DESC");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $bookings = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            if (empty($bookings)) {
                $error = 'No bookings found for this email address.';
            }
        }
    }
}
?>

<div class="row justify-content-center">
    <div class="col-lg-7">
        <h2 class="fw-bold text-primary mb-4">Check Your Booking</h2>

        <div class="card shadow-sm mb-4">
            <div class="card-body p-4">
                <form method="POST" action="check_booking.php">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="booking_reference" class="form-label">Booking Reference <small class="text-muted">(optional)</small></label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-ticket-perforated"></i></span>
                                <input type="text" name="booking_reference" id="booking_reference" class="form-control" 
                                       placeholder="e.g. BKG-XXXXXXXX">
                            </div>
                            <small class="text-muted">Leave empty to list all bookings for your email</small>
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label">Email Address</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                <input type="email" name="email" id="email" class="form-control" 
                                       placeholder="you@example.com" required
                                       value="<?php echo sanitize($stickyEmail); ?>">
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3">
                        <i class="bi bi-search"></i> Check Booking
                    </button>
                </form>
            </div>
        </div>

        <?php if ($error): ?>
            <?php echo displayError($error); ?>
        <?php endif; ?>

        <?php if ($booking): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body p-4">
                    <h5 class="fw-bold text-primary mb-3">Booking Details</h5>
                    <div class="booking-summary">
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
                            <div class="col-8"><?php echo sanitize($booking['guest_name']); ?></div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-4 text-muted">Quantity</div>
                            <div class="col-8"><?php echo $booking['quantity']; ?> <?php echo $booking['category'] === 'booth' ? 'booth' : 'slot(s)'; ?></div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-4 text-muted">Total Price</div>
                            <div class="col-8 fw-bold">
                                <?php if ($booking['total_price'] > 0): ?>
                                    RM <?php echo number_format($booking['total_price'], 2); ?>
                                <?php else: ?>
                                    Free
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-4 text-muted">Status</div>
                            <div class="col-8">
                                <?php if ($booking['status'] === 'confirmed'): ?>
                                    <span class="badge bg-success">Confirmed</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Cancelled</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($bookings)): ?>
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h5 class="fw-bold text-primary mb-3">Your Bookings (<?php echo count($bookings); ?>)</h5>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Event</th>
                                    <th>Category</th>
                                    <th>Qty</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $b): ?>
                                <tr>
                                    <td><span class="reference-code" style="font-size: 0.8rem;"><?php echo sanitize($b['booking_reference']); ?></span></td>
                                    <td><?php echo sanitize($b['title']); ?></td>
                                    <td><?php echo getCategoryLabel($b['category']); ?></td>
                                    <td><?php echo $b['quantity']; ?></td>
                                    <td><?php echo $b['total_price'] > 0 ? 'RM ' . number_format($b['total_price'], 2) : 'Free'; ?></td>
                                    <td>
                                        <?php if ($b['status'] === 'confirmed'): ?>
                                            <span class="badge bg-success">Confirmed</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Cancelled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="check_booking.php?booking_id=<?php echo $b['id']; ?>&email=<?php echo urlencode($stickyEmail); ?>" class="btn btn-sm btn-outline-primary btn-action">
                                            <i class="bi bi-eye"></i> Details
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>