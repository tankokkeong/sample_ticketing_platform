<?php
require_once __DIR__ . '/includes/header.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['flash_error'] = 'Invalid event ID.';
    redirect('index.php');
}

$eventId = (int)$_GET['id'];
$slotId = isset($_GET['slot_id']) && is_numeric($_GET['slot_id']) ? (int)$_GET['slot_id'] : null;
$boothId = isset($_GET['booth_id']) && is_numeric($_GET['booth_id']) ? (int)$_GET['booth_id'] : null;

$stmt = $conn->prepare("SELECT * FROM events WHERE id = ? AND status = 'active'");
$stmt->bind_param("i", $eventId);
$stmt->execute();
$result = $stmt->get_result();
$event = $result->fetch_assoc();
$stmt->close();

if (!$event) {
    $_SESSION['flash_error'] = 'Event not found or no longer active.';
    redirect('index.php');
}

$category = $event['category'];
$error = '';

// Fetch category-specific details
$timeSlot = null;
$booth = null;
$reservationConfig = null;

if ($category === 'schedule' && $slotId) {
    $stmt = $conn->prepare("SELECT * FROM time_slots WHERE id = ? AND event_id = ?");
    $stmt->bind_param("ii", $slotId, $eventId);
    $stmt->execute();
    $timeSlot = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$timeSlot) { $_SESSION['flash_error'] = 'Invalid time slot.'; redirect('event.php?id=' . $eventId); }
}

if ($category === 'booth' && $boothId) {
    $stmt = $conn->prepare("SELECT * FROM booths WHERE id = ? AND event_id = ?");
    $stmt->bind_param("ii", $boothId, $eventId);
    $stmt->execute();
    $booth = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$booth) { $_SESSION['flash_error'] = 'Invalid booth.'; redirect('event.php?id=' . $eventId); }
    if ($booth['status'] !== 'available') { $_SESSION['flash_error'] = 'This booth is no longer available.'; redirect('event.php?id=' . $eventId); }
}

if ($category === 'reservation') {
    $stmt = $conn->prepare("SELECT * FROM reservation_config WHERE event_id = ?");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $reservationConfig = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $available = getReservationAvailable($eventId);
    if ($available <= 0) {
        $_SESSION['flash_error'] = 'Sorry, this event is fully booked.';
        redirect('event.php?id=' . $eventId);
    }
}

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $quantity = $category === 'booth' ? 1 : (int)$_POST['quantity'];
    $guestName = isLoggedIn() ? sanitize($_SESSION['user_name']) : sanitize($_POST['guest_name'] ?? '');
    $guestEmail = isLoggedIn() ? '' : sanitize($_POST['guest_email'] ?? '');

    // Validation
    if ($category === 'reservation') {
        $avail = getReservationAvailable($eventId);
        if ($quantity < 1 || $quantity > $avail) {
            $error = 'Invalid quantity. Available: ' . $avail;
        }
    } elseif ($category === 'schedule') {
        $avail = getSlotAvailable($slotId);
        if ($quantity < 1 || $quantity > $avail) {
            $error = 'Invalid quantity. Available: ' . $avail;
        }
    } elseif ($category === 'booth') {
        if (!isBoothAvailable($boothId)) {
            $error = 'This booth is no longer available.';
        }
    }

    if (!isLoggedIn() && (empty($guestName) || empty($guestEmail))) {
        $error = 'Please provide your name and email.';
    } elseif (!isLoggedIn() && !filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    }

    if (!$error) {
        $conn->begin_transaction();
        try {
            // Re-check availability with lock
            if ($category === 'reservation') {
                $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) FROM bookings WHERE event_id = ? AND status = 'confirmed' FOR UPDATE");
                $stmt->bind_param("i", $eventId);
                $stmt->execute();
                $stmt->bind_result($booked);
                $stmt->fetch();
                $stmt->close();
                if (($booked + $quantity) > $reservationConfig['total_capacity']) {
                    throw new Exception('Not enough slots. Only ' . ($reservationConfig['total_capacity'] - $booked) . ' remaining.');
                }
            } elseif ($category === 'schedule') {
                $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) FROM bookings WHERE time_slot_id = ? AND status = 'confirmed' FOR UPDATE");
                $stmt->bind_param("i", $slotId);
                $stmt->execute();
                $stmt->bind_result($slotBooked);
                $stmt->fetch();
                $stmt->close();
                if (($slotBooked + $quantity) > $timeSlot['max_capacity']) {
                    throw new Exception('Not enough capacity for this slot. Only ' . ($timeSlot['max_capacity'] - $slotBooked) . ' remaining.');
                }
            } elseif ($category === 'booth') {
                $stmt = $conn->prepare("SELECT status FROM booths WHERE id = ? FOR UPDATE");
                $stmt->bind_param("i", $boothId);
                $stmt->execute();
                $stmt->bind_result($boothStatus);
                $stmt->fetch();
                $stmt->close();
                if ($boothStatus !== 'available') {
                    throw new Exception('This booth has just been booked by someone else.');
                }
                $updateBooth = $conn->prepare("UPDATE booths SET status = 'booked' WHERE id = ?");
                $updateBooth->bind_param("i", $boothId);
                $updateBooth->execute();
                $updateBooth->close();
            }

            // Generate unique reference
            $reference = generateBookingReference();
            while (true) {
                $check = $conn->prepare("SELECT id FROM bookings WHERE booking_reference = ?");
                $check->bind_param("s", $reference);
                $check->execute();
                $check->store_result();
                if ($check->num_rows === 0) { $check->close(); break; }
                $check->close();
                $reference = generateBookingReference();
            }

            // Calculate price
            if ($category === 'booth') {
                $totalPrice = $booth['price'];
            } else {
                $totalPrice = $quantity * $event['price'];
            }

            $userId = isLoggedIn() ? $_SESSION['user_id'] : null;

            $stmt = $conn->prepare("INSERT INTO bookings (booking_reference, event_id, user_id, guest_name, guest_email, quantity, total_price, time_slot_id, booth_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'confirmed')");
            $stmt->bind_param("siissidii", $reference, $eventId, $userId, $guestName, $guestEmail, $quantity, $totalPrice, $slotId, $boothId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $_SESSION['booking_reference'] = $reference;
            redirect('booking_success.php');
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="index.php">Home</a></li>
        <li class="breadcrumb-item"><a href="event.php?id=<?php echo $eventId; ?>"><?php echo sanitize($event['title']); ?></a></li>
        <li class="breadcrumb-item active">Book</li>
    </ol>
</nav>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="booking-summary mb-4">
            <h5 class="fw-bold text-primary">Booking: <?php echo sanitize($event['title']); ?></h5>
            <div class="row mt-3">
                <div class="col-md-6">
                    <div class="event-meta">
                        <?php echo getCategoryLabel($category); ?>
                        <div class="mt-2"><i class="bi bi-geo-alt"></i> <?php echo sanitize($event['venue']); ?></div>
                        <div>
                            <i class="bi bi-tag"></i> 
                            <?php if ($event['price'] > 0): ?>
                                RM <?php echo number_format($event['price'], 2); ?>
                                <?php if ($category !== 'booth'): ?>per person<?php endif; ?>
                            <?php else: ?>
                                Free
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <?php if ($category === 'schedule' && $timeSlot): ?>
                        <div class="event-meta">
                            <div><i class="bi bi-clock"></i> <strong><?php echo date('h:i A', strtotime($timeSlot['start_time'])); ?> - <?php echo date('h:i A', strtotime($timeSlot['end_time'])); ?></strong></div>
                            <div><i class="bi bi-people"></i> <?php echo getSlotAvailable($slotId); ?> / <?php echo $timeSlot['max_capacity']; ?> available</div>
                        </div>
                    <?php elseif ($category === 'booth' && $booth): ?>
                        <div class="event-meta">
                            <div><i class="bi bi-shop"></i> <strong>Booth <?php echo sanitize($booth['booth_number']); ?></strong></div>
                            <div><i class="bi bi-tag"></i> RM <?php echo number_format($booth['price'], 2); ?></div>
                        </div>
                    <?php elseif ($category === 'reservation'): ?>
                        <div class="event-meta">
                            <div><i class="bi bi-people"></i> <?php echo getReservationAvailable($eventId); ?> slots available</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($error): ?>
            <?php echo displayError($error); ?>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h5 class="fw-bold text-primary mb-3">Complete Your Booking</h5>

                <form method="POST" action="book.php?id=<?php echo $eventId; ?><?php echo $slotId ? '&slot_id=' . $slotId : ''; ?><?php echo $boothId ? '&booth_id=' . $boothId : ''; ?>" id="bookingForm">
                    <?php if (!isLoggedIn()): ?>
                        <h6 class="text-muted mb-3">Personal Information</h6>
                        <div class="mb-3">
                            <label for="guest_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="guest_name" id="guest_name" class="form-control" placeholder="Your full name" required>
                        </div>
                        <div class="mb-3">
                            <label for="guest_email" class="form-label">Email Address <span class="text-danger">*</span></label>
                            <input type="email" name="guest_email" id="guest_email" class="form-control" placeholder="you@example.com" required>
                        </div>
                        <div class="mb-3">
                            <small class="text-muted"><i class="bi bi-info-circle"></i> <a href="login.php">Login</a> or <a href="signup.php">create an account</a> to skip this step.</small>
                        </div>
                        <hr>
                    <?php endif; ?>

                    <h6 class="text-muted mb-3">Booking Details</h6>

                    <?php if ($category === 'booth'): ?>
                        <input type="hidden" name="quantity" value="1">
                        <div class="mb-3">
                            <label class="form-label">Booth</label>
                            <div class="form-control bg-light fw-bold"><?php echo sanitize($booth['booth_number']); ?></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Total Price</label>
                            <div class="form-control bg-light fw-bold">RM <?php echo number_format($booth['price'], 2); ?></div>
                        </div>
                    <?php else: ?>
                        <div class="row align-items-start">
                            <div class="col-md-6 mb-3">
                                <label for="quantity" class="form-label">Number of Slots <span class="text-danger">*</span></label>
                                <?php 
                                $maxQty = 1;
                                if ($category === 'reservation') $maxQty = getReservationAvailable($eventId);
                                elseif ($category === 'schedule') $maxQty = getSlotAvailable($slotId);
                                ?>
                                <input type="number" name="quantity" id="quantity" class="form-control" min="1" max="<?php echo $maxQty; ?>" value="1" required>
                                <div id="quantityFeedback" class="invalid-feedback" style="display: none;"></div>
                                <small class="text-muted">Maximum <?php echo $maxQty; ?> slot(s) available</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Total Price</label>
                                <div class="form-control bg-light fw-bold" id="totalPrice">
                                    RM <?php echo number_format($event['price'], 2); ?>
                                </div>
                            </div>
                        </div>
                        <span id="eventPrice" data-price="<?php echo $event['price']; ?>" style="display:none;"></span>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-primary btn-lg w-100 mt-3">
                        <i class="bi bi-check-circle"></i> Confirm Booking
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>