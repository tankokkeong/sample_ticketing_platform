<?php
require_once __DIR__ . '/includes/s3_config.php';
require_once __DIR__ . '/includes/header.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['flash_error'] = 'Invalid event ID.';
    redirect('index.php');
}

$eventId = (int)$_GET['id'];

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

// Fetch category-specific data
$reservationConfig = null;
$timeSlots = [];
$booths = [];
$totalBooked = 0;
$availableSlots = 0;

if ($category === 'reservation') {
    $stmt = $conn->prepare("SELECT * FROM reservation_config WHERE event_id = ?");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $reservationConfig = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) FROM bookings WHERE event_id = ? AND status = 'confirmed'");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $stmt->bind_result($totalBooked);
    $stmt->fetch();
    $stmt->close();

    $availableSlots = $reservationConfig ? ($reservationConfig['total_capacity'] - $totalBooked) : 0;
}
elseif ($category === 'schedule') {
    $selectedDate = isset($_GET['date']) ? sanitize($_GET['date']) : ($event['start_date'] ? date('Y-m-d', strtotime($event['start_date'])) : date('Y-m-d'));
    $stmt = $conn->prepare("SELECT * FROM time_slots WHERE event_id = ? AND DATE(start_time) = ? ORDER BY id");
    $stmt->bind_param("is", $eventId, $selectedDate);
    $stmt->execute();
    $timeSlots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Get distinct dates for the date picker
    $datesResult = $conn->query("SELECT DISTINCT DATE(start_time) AS slot_date FROM time_slots WHERE event_id = $eventId ORDER BY slot_date");
    $availableDates = $datesResult->fetch_all(MYSQLI_ASSOC);
}
elseif ($category === 'booth') {
    $result = $conn->query("SELECT * FROM booths WHERE event_id = $eventId ORDER BY id");
    $booths = $result->fetch_all(MYSQLI_ASSOC);
}
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="index.php">Home</a></li>
        <li class="breadcrumb-item active"><?php echo sanitize($event['title']); ?></li>
    </ol>
</nav>

<div class="row">
    <div class="col-lg-8">
        <div class="event-detail-header">
            <?php echo getCategoryLabel($category); ?>
            <h1 class="fw-bold mt-2"><?php echo sanitize($event['title']); ?></h1>
            <div class="event-meta mt-3">
                <?php if ($event['start_date']): ?>
                <div class="mb-2">
                    <i class="bi bi-calendar3 text-white"></i> 
                    <strong>Date:</strong> <?php echo date('l, d F Y', strtotime($event['start_date'])); ?>
                </div>
                <div class="mb-2">
                    <i class="bi bi-clock text-white"></i> 
                    <strong>Time:</strong> <?php echo date('h:i A', strtotime($event['start_date'])); ?>
                    <?php if ($event['end_date']): ?>
                        - <?php echo date('h:i A, d F Y', strtotime($event['end_date'])); ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="mb-2">
                    <i class="bi bi-geo-alt text-white"></i> 
                    <strong>Venue:</strong> <?php echo sanitize($event['venue']); ?>
                </div>
                <div class="mb-2">
                    <i class="bi bi-tag text-white"></i> 
                    <strong>Price:</strong> 
                    <?php if ($category === 'booth'): 
                        $priceRange = $conn->query("SELECT MIN(price) as min_p, MAX(price) as max_p FROM booths WHERE event_id = $eventId")->fetch_assoc();
                        $minP = $priceRange['min_p'] ?? 0;
                        $maxP = $priceRange['max_p'] ?? 0;
                        if ($minP == 0 && $maxP == 0): ?>Free
                        <?php elseif ($minP == $maxP): ?>RM <?php echo number_format($minP, 2); ?>
                        <?php else: ?>RM <?php echo number_format($minP, 2); ?> – RM <?php echo number_format($maxP, 2); ?>
                        <?php endif; ?>
                    <?php elseif ($event['price'] > 0): ?>
                        RM <?php echo number_format($event['price'], 2); ?> 
                        <?php if ($category === 'reservation'): ?>per person<?php endif; ?>
                        <?php if ($category === 'schedule'): ?>per person per slot<?php endif; ?>
                    <?php else: ?>
                        Free
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php
        // Fetch media for this event
        $mediaResult = $conn->query("SELECT * FROM event_media WHERE event_id = $eventId ORDER BY sort_order");
        $mediaItems = $mediaResult->fetch_all(MYSQLI_ASSOC);
        if (!empty($mediaItems)):
        ?>
        <div class="profile-section">
            <h5 class="fw-bold text-primary">Gallery</h5>
            <div class="row g-3 mt-2">
                <?php foreach ($mediaItems as $media): ?>
                <div class="col-md-4 col-6">
                    <?php $galleryUrl = getMediaUrl($media['file_path'], false); ?>
                    <?php if ($media['file_type'] === 'image'): ?>
                        <a href="<?php echo $galleryUrl; ?>" target="_blank">
                            <img src="<?php echo $galleryUrl; ?>" class="img-fluid rounded shadow-sm" style="height: 180px; width: 100%; object-fit: cover;" alt="Event image">
                        </a>
                    <?php else: ?>
                        <video controls class="w-100 rounded shadow-sm" style="height: 180px; object-fit: cover;">
                            <source src="<?php echo $galleryUrl; ?>" type="video/mp4">
                            Your browser does not support video.
                        </video>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="profile-section">
            <h5 class="fw-bold text-primary">About This Event</h5>
            <p class="mt-3"><?php echo nl2br(sanitize($event['description'])); ?></p>
        </div>

        <!-- Category-specific detail sections -->
        <?php if ($category === 'reservation'): ?>
            <div class="profile-section">
                <h5 class="fw-bold text-primary">Reservation Details</h5>
                <div class="row mt-3">
                    <div class="col-md-4 text-center">
                        <div class="fw-bold fs-4 text-primary"><?php echo $reservationConfig ? $reservationConfig['total_capacity'] : 0; ?></div>
                        <div class="text-muted small">Total Capacity</div>
                    </div>
                    <div class="col-md-4 text-center">
                        <div class="fw-bold fs-4"><?php echo $totalBooked; ?></div>
                        <div class="text-muted small">Booked</div>
                    </div>
                    <div class="col-md-4 text-center">
                        <div class="fw-bold fs-4 <?php echo $availableSlots <= 0 ? 'text-danger' : ($availableSlots <= 5 ? 'text-warning' : 'text-success'); ?>">
                            <?php echo $availableSlots; ?>
                        </div>
                        <div class="text-muted small">Available</div>
                    </div>
                </div>
                <div class="progress mt-3" style="height: 10px;">
                    <?php $percent = $reservationConfig && $reservationConfig['total_capacity'] > 0 ? ($totalBooked / $reservationConfig['total_capacity']) * 100 : 0; ?>
                    <div class="progress-bar <?php echo $percent >= 100 ? 'bg-danger' : ($percent >= 80 ? 'bg-warning' : 'bg-success'); ?>" 
                         style="width: <?php echo $percent; ?>%"></div>
                </div>
            </div>
        <?php elseif ($category === 'schedule'): ?>
            <div class="profile-section">
                <h5 class="fw-bold text-primary">Available Time Slots</h5>
                <div class="mb-3">
                    <label for="scheduleDatePicker" class="form-label fw-bold">Select Date</label>
                    <input type="date" id="scheduleDatePicker" class="form-control" 
                           style="max-width: 250px;"
                           value="<?php echo $selectedDate; ?>"
                           min="<?php echo $event['start_date'] ? date('Y-m-d', strtotime($event['start_date'])) : ''; ?>"
                           max="<?php echo $event['end_date'] ? date('Y-m-d', strtotime($event['end_date'])) : ''; ?>"
                           onchange="window.location.href='?id=<?php echo $eventId; ?>&date=' + this.value;">
                </div>
                <?php if (empty($timeSlots)): ?>
                    <p class="text-muted">No time slots for <?php echo date('d M Y', strtotime($selectedDate)); ?>. Try another date.</p>
                <?php else: ?>
                    <div class="row g-3 mt-2">
                        <?php foreach ($timeSlots as $slot): 
                            $slotAvailable = getSlotAvailable($slot['id']);
                            $slotFull = $slotAvailable <= 0;
                        ?>
                            <div class="col-md-6">
                                <div class="card p-3 <?php echo $slotFull ? 'border-danger bg-light' : ''; ?>">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong><?php echo date('h:i A', strtotime($slot['start_time'])); ?> - <?php echo date('h:i A', strtotime($slot['end_time'])); ?></strong>
                                            <br><small class="text-muted">
                                                <?php if ($slotFull): ?>
                                                    <span class="text-danger">Fully booked</span>
                                                <?php else: ?>
                                                    <?php echo $slotAvailable; ?> / <?php echo $slot['max_capacity']; ?> available
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                        <?php if (!$slotFull): ?>
                                            <a href="book.php?id=<?php echo $eventId; ?>&slot_id=<?php echo $slot['id']; ?>" class="btn btn-sm btn-primary">Book</a>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-secondary" disabled>Full</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif ($category === 'booth'): ?>
            <div class="profile-section">
                <h5 class="fw-bold text-primary">Available Booths</h5>
                <?php if (empty($booths)): ?>
                    <p class="text-muted">No booths set up for this event.</p>
                <?php else: ?>
                    <div class="row g-3 mt-2">
                        <?php foreach ($booths as $booth): 
                            $isAvail = $booth['status'] === 'available';
                        ?>
                            <div class="col-md-4 col-lg-3">
                                <div class="card p-3 text-center <?php echo !$isAvail ? 'border-danger bg-light' : ''; ?>">
                                    <div class="fw-bold fs-5"><?php echo sanitize($booth['booth_number']); ?></div>
                                    <div class="text-muted small">
                                        <?php if ($booth['price'] > 0): ?>
                                            RM <?php echo number_format($booth['price'], 2); ?>
                                        <?php else: ?>
                                            Free
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($isAvail): ?>
                                        <span class="badge bg-success mt-1">Available</span>
                                        <a href="book.php?id=<?php echo $eventId; ?>&booth_id=<?php echo $booth['id']; ?>" class="btn btn-sm btn-primary mt-2 w-100">Book</a>
                                    <?php else: ?>
                                        <span class="badge bg-danger mt-1">Booked</span>
                                        <button class="btn btn-sm btn-secondary mt-2 w-100" disabled>Booked</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-4">
        <div class="card p-3 sticky-top" style="top: 1rem;">
            <h5 class="fw-bold text-primary">Booking Info</h5>
            <hr>
            <?php if ($category === 'reservation'): ?>
                <div class="mb-3">
                    <span class="text-muted">Category:</span>
                    <strong>Reservation</strong>
                </div>
                <div class="mb-3">
                    <span class="text-muted">Available:</span>
                    <?php if ($availableSlots <= 0): ?>
                        <span class="badge badge-full">Fully Booked</span>
                    <?php elseif ($availableSlots <= 5): ?>
                        <span class="badge badge-limited">Only <?php echo $availableSlots; ?> left</span>
                    <?php else: ?>
                        <span class="badge badge-available"><?php echo $availableSlots; ?> slots</span>
                    <?php endif; ?>
                </div>
                <?php if ($availableSlots > 0): ?>
                    <a href="book.php?id=<?php echo $eventId; ?>" class="btn btn-primary w-100 btn-lg">
                        <i class="bi bi-ticket-perforated"></i> Book Now
                    </a>
                <?php else: ?>
                    <button class="btn btn-secondary w-100" disabled>Fully Booked</button>
                <?php endif; ?>
            <?php elseif ($category === 'schedule'): ?>
                <div class="mb-3">
                    <span class="text-muted">Category:</span>
                    <strong>Schedule</strong>
                </div>
                <div class="mb-3">
                    <span class="text-muted">Time Slots:</span>
                    <strong><?php echo count($timeSlots); ?> available</strong>
                </div>
                <p class="text-muted small">Select a time slot from the list to book.</p>
            <?php elseif ($category === 'booth'): ?>
                <div class="mb-3">
                    <span class="text-muted">Category:</span>
                    <strong>Booth</strong>
                </div>
                <div class="mb-3">
                    <?php $availBooths = array_filter($booths, fn($b) => $b['status'] === 'available'); ?>
                    <span class="text-muted">Available Booths:</span>
                    <strong><?php echo count($availBooths); ?> / <?php echo count($booths); ?></strong>
                </div>
                <p class="text-muted small">Select an available booth from the list to book.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>