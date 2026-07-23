<?php
$isAdminPage = true;
require_once __DIR__ . '/../includes/s3_config.php';
require_once __DIR__ . '/../includes/header.php';
requireAdmin();

$isEdit = isset($_GET['id']) && is_numeric($_GET['id']);
$eventId = $isEdit ? (int)$_GET['id'] : null;
$event = null;
$error = '';
$hasBookings = false;
$bookingCount = 0;

if ($isEdit) {
    $stmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $event = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$event) {
        $_SESSION['flash_error'] = 'Event not found.';
        redirect('events.php');
    }
    // Check for existing bookings
    $stmt = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE event_id = ? AND status = 'confirmed'");
    $stmt->bind_param("i", $eventId);
    $stmt->execute();
    $stmt->bind_result($bookingCount);
    $stmt->fetch();
    $stmt->close();
    $hasBookings = $bookingCount > 0;
}

// Handle media deletion
if ($isEdit && isset($_GET['delete_media']) && is_numeric($_GET['delete_media'])) {
    $mediaId = (int)$_GET['delete_media'];
    $stmt = $conn->prepare("SELECT file_path FROM event_media WHERE id = ? AND event_id = ?");
    $stmt->bind_param("ii", $mediaId, $eventId);
    $stmt->execute();
    $media = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($media) {
        $s3Client->deleteObject([
            'Bucket' => S3_BUCKET,
            'Key'    => $media['file_path'],
        ]);
        $conn->query("DELETE FROM event_media WHERE id = $mediaId");
        $_SESSION['flash_success'] = 'Media removed.';
    }
    redirect("event_form.php?id=$eventId");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Guard: if POST was truncated (exceeds post_max_size), $_POST will be empty
    if (empty($_POST)) {
        $error = 'The submitted data was too large (exceeds server limit). Please reduce file sizes or upload fewer files and try again.';
    } else {
        $title = sanitize($_POST['title'] ?? '');
        $description = sanitize($_POST['description'] ?? '');
        $category = sanitize($_POST['category'] ?? '');
        $startDate = !empty($_POST['start_date']) ? sanitize($_POST['start_date']) : null;
        $endDate = !empty($_POST['end_date']) ? sanitize($_POST['end_date']) : null;
        $venue = sanitize($_POST['venue'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $status = sanitize($_POST['status'] ?? 'active');
    }

    if (!$error) {

    if (empty($title) || empty($category) || empty($venue)) {
        $error = 'Please fill in all required fields.';
    } elseif ($price < 0) {
        $error = 'Price cannot be negative.';
    } elseif (!in_array($category, ['reservation', 'schedule', 'booth'])) {
        $error = 'Invalid category.';
    } elseif ($startDate && $endDate && strtotime($endDate) < strtotime($startDate)) {
        $error = 'End date must be after start date.';
    } else {
        $conn->begin_transaction();
        try {
            if ($isEdit) {
                $stmt = $conn->prepare("UPDATE events SET title=?, description=?, category=?, start_date=?, end_date=?, venue=?, price=?, status=? WHERE id=?");
                $stmt->bind_param("ssssssdsi", $title, $description, $category, $startDate, $endDate, $venue, $price, $status, $eventId);
                $stmt->execute();
                $stmt->close();

                // Only clear + regenerate category config if NO bookings exist
                if (!$hasBookings) {
                    $conn->query("DELETE FROM reservation_config WHERE event_id = $eventId");
                    $conn->query("DELETE FROM time_slots WHERE event_id = $eventId");
                    $conn->query("DELETE FROM booths WHERE event_id = $eventId");
                }
            } else {
                $stmt = $conn->prepare("INSERT INTO events (title, description, category, start_date, end_date, venue, price, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssssds", $title, $description, $category, $startDate, $endDate, $venue, $price, $status);
                $stmt->execute();
                $eventId = $stmt->insert_id;
                $stmt->close();
            }

            // Category-specific config — only if no bookings exist
            if (!$hasBookings) {
                if ($category === 'reservation') {
                    $totalCapacity = (int)$_POST['total_capacity'];
                    if ($totalCapacity < 1) throw new Exception('Capacity must be at least 1.');
                    $stmt = $conn->prepare("INSERT INTO reservation_config (event_id, total_capacity) VALUES (?, ?)");
                    $stmt->bind_param("ii", $eventId, $totalCapacity);
                    $stmt->execute();
                    $stmt->close();
                }

                if ($category === 'schedule') {
                    $startTime = sanitize($_POST['start_time']);
                    $endTime = sanitize($_POST['end_time']);
                    $slotDuration = (int)$_POST['slot_duration'];
                    $maxPerSlot = (int)$_POST['max_per_slot'];

                    if (empty($startDate) || empty($endDate)) {
                        throw new Exception('Start date and end date are required for schedule events.');
                    }
                    if (empty($startTime) || empty($endTime) || $slotDuration < 15 || $maxPerSlot < 1) {
                        throw new Exception('Please fill in all schedule time fields correctly.');
                    }

                    // Loop through each day from start_date to end_date
                    $dayStart = new DateTime($startDate);
                    $dayEnd = new DateTime($endDate);
                    $dayEnd->setTime(0, 0); // include the last day fully

                    $insertStmt = $conn->prepare("INSERT INTO time_slots (event_id, start_time, end_time, max_capacity) VALUES (?, ?, ?, ?)");

                    while ($dayStart <= $dayEnd) {
                        $dateStr = $dayStart->format('Y-m-d');
                        $slotStart = new DateTime($dateStr . ' ' . $startTime);
                        $slotEnd = new DateTime($dateStr . ' ' . $endTime);
                        $interval = new DateInterval('PT' . $slotDuration . 'M');
                        $period = new DatePeriod($slotStart, $interval, $slotEnd);

                        foreach ($period as $s) {
                            $e = clone $s;
                            $e->add($interval);
                            if ($e > $slotEnd) break;
                            $startStr = $s->format('Y-m-d H:i:s');
                            $endStr = $e->format('Y-m-d H:i:s');
                            $insertStmt->bind_param("issi", $eventId, $startStr, $endStr, $maxPerSlot);
                            $insertStmt->execute();
                        }

                        $dayStart->modify('+1 day');
                    }
                    $insertStmt->close();
                }

                if ($category === 'booth') {
                    $boothNumbers = $_POST['booth_numbers'] ?? [];
                    $boothPrices = $_POST['booth_prices'] ?? [];
                    if (empty($boothNumbers)) throw new Exception('Please generate at least one booth.');

                    $insertStmt = $conn->prepare("INSERT INTO booths (event_id, booth_number, price, status) VALUES (?, ?, ?, 'available')");
                    for ($i = 0; $i < count($boothNumbers); $i++) {
                        $bn = sanitize($boothNumbers[$i]);
                        $bp = (float)($boothPrices[$i] ?? 0);
                        $insertStmt->bind_param("isd", $eventId, $bn, $bp);
                        $insertStmt->execute();
                    }
                    $insertStmt->close();
                }
            }

            // Handle media uploads (outside transaction — each file succeeds or fails independently)
            if (!empty($_FILES['media']['name'][0])) {
                $allowedImages = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                $allowedVideos = ['video/mp4', 'video/webm'];
                $maxImageSize = 5 * 1024 * 1024;
                $maxVideoSize = 50 * 1024 * 1024;

                $mediaCount = count($_FILES['media']['name']);
                $existingCount = $conn->query("SELECT COUNT(*) FROM event_media WHERE event_id = $eventId")->fetch_row()[0];

                $skippedFiles = [];
                $uploadedCount = 0;
                $sortOrder = $existingCount;
                $insertMedia = $conn->prepare("INSERT INTO event_media (event_id, file_path, file_type, sort_order) VALUES (?, ?, ?, ?)");

                for ($i = 0; $i < $mediaCount; $i++) {
                    if ($_FILES['media']['error'][$i] !== UPLOAD_ERR_OK) {
                        $skippedFiles[] = $_FILES['media']['name'][$i] . ' (upload error code: ' . $_FILES['media']['error'][$i] . ')';
                        continue;
                    }

                    if (($existingCount + $uploadedCount) >= 10) {
                        $skippedFiles[] = $_FILES['media']['name'][$i] . ' (max 10 media items)';
                        continue;
                    }

                    $tmpName = $_FILES['media']['tmp_name'][$i];
                    $fileType = $_FILES['media']['type'][$i];
                    $fileSize = $_FILES['media']['size'][$i];

                    if (in_array($fileType, $allowedImages)) {
                        if ($fileSize > $maxImageSize) {
                            $skippedFiles[] = $_FILES['media']['name'][$i] . ' (exceeds 5MB)';
                            continue;
                        }
                        $type = 'image';
                    } elseif (in_array($fileType, $allowedVideos)) {
                        if ($fileSize > $maxVideoSize) {
                            $skippedFiles[] = $_FILES['media']['name'][$i] . ' (exceeds 50MB)';
                            continue;
                        }
                        $type = 'video';
                    } else {
                        $skippedFiles[] = $_FILES['media']['name'][$i] . ' (unsupported type)';
                        continue;
                    }

                    $ext = pathinfo($_FILES['media']['name'][$i], PATHINFO_EXTENSION);
                    $fileName = 'event_' . $eventId . '_' . time() . '_' . uniqid() . '.' . $ext;

                    // Upload to S3
                    $s3Key = 'uploads/' . $fileName;
                    try {
                        $s3Client->putObject([
                            'Bucket'      => S3_BUCKET,
                            'Key'         => $s3Key,
                            'SourceFile'  => $tmpName,
                            'ContentType' => $fileType,
                        ]);
                        $storedPath = $s3Key;

                        $sortOrder++;
                        $insertMedia->bind_param("issi", $eventId, $storedPath, $type, $sortOrder);
                        $insertMedia->execute();
                        $uploadedCount++;
                    } catch (Exception $s3Ex) {
                        $skippedFiles[] = $_FILES['media']['name'][$i] . ' (S3 upload failed)';
                    }
                }
                $insertMedia->close();

                if (!empty($skippedFiles)) {
                    $skipMsg = 'Some files were skipped: ' . implode('; ', $skippedFiles);
                    if ($error) {
                        $error .= ' | ' . $skipMsg;
                    } else {
                        $error = $skipMsg;
                    }
                }
            }

            $conn->commit();
            $_SESSION['flash_success'] = $isEdit ? 'Event updated successfully.' : 'Event created successfully.';
            redirect("event_form.php?id=$eventId");
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
    } // end if (!$error)
}

// Fetch existing data for edit
$reservationConfig = null;
$timeSlots = [];
$booths = [];
$mediaItems = [];

// Initialize slot date (sticky from POST, then GET, then today)
$selectedSlotDate = date('Y-m-d');
if (isset($_POST['slot_date'])) {
    $selectedSlotDate = sanitize($_POST['slot_date']);
} elseif (isset($_GET['slot_date'])) {
    $selectedSlotDate = sanitize($_GET['slot_date']);
} elseif ($isEdit && $event['category'] === 'schedule' && $event['start_date']) {
    $selectedSlotDate = date('Y-m-d', strtotime($event['start_date']));
}

if ($isEdit) {
    if ($event['category'] === 'reservation') {
        $stmt = $conn->prepare("SELECT * FROM reservation_config WHERE event_id = ?");
        $stmt->bind_param("i", $eventId);
        $stmt->execute();
        $reservationConfig = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
    if ($event['category'] === 'schedule') {
        $stmt = $conn->prepare("SELECT * FROM time_slots WHERE event_id = ? AND DATE(start_time) = ? ORDER BY id");
        $stmt->bind_param("is", $eventId, $selectedSlotDate);
        $stmt->execute();
        $timeSlots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    if ($event['category'] === 'booth') {
        $result = $conn->query("SELECT * FROM booths WHERE event_id = $eventId ORDER BY id");
        $booths = $result->fetch_all(MYSQLI_ASSOC);
    }
    $result = $conn->query("SELECT * FROM event_media WHERE event_id = $eventId ORDER BY sort_order");
    $mediaItems = $result->fetch_all(MYSQLI_ASSOC);
}
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="events.php">Events</a></li>
        <li class="breadcrumb-item active"><?php echo $isEdit ? 'Edit Event' : 'Add New Event'; ?></li>
    </ol>
</nav>

<h2 class="fw-bold text-primary mb-4">
    <?php echo $isEdit ? 'Edit Event' : 'Add New Event'; ?>
</h2>

<?php if ($error): ?>
    <?php echo displayError($error); ?>
<?php endif; ?>

<?php if ($hasBookings): ?>
    <div class="alert alert-warning alert-dismissible fade show" role="alert">
        <strong><i class="bi bi-exclamation-triangle"></i> <?php echo $bookingCount; ?> confirmed booking(s) exist for this event.</strong><br>
        Category configuration (time slots, booths, capacity) is locked. Only price and general info can be modified.
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-body p-4">
        <form method="POST" action="event_form.php<?php echo $isEdit ? '?id=' . $eventId : ''; ?>" enctype="multipart/form-data" id="eventForm">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="title" class="form-label">Event Title <span class="text-danger">*</span></label>
                    <input type="text" name="title" id="title" class="form-control" required
                           value="<?php echo $isEdit ? sanitize($event['title']) : (isset($_POST['title']) ? sanitize($_POST['title']) : ''); ?>">
                </div>
                <div class="col-md-3">
                    <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                    <select name="category" id="category" class="form-select" required <?php echo $isEdit ? 'disabled' : ''; ?>>
                        <option value="">-- Select --</option>
                        <option value="reservation" <?php echo ($isEdit && $event['category'] === 'reservation') || (isset($_POST['category']) && $_POST['category'] === 'reservation') ? 'selected' : ''; ?>>Reservation</option>
                        <option value="schedule" <?php echo ($isEdit && $event['category'] === 'schedule') || (isset($_POST['category']) && $_POST['category'] === 'schedule') ? 'selected' : ''; ?>>Schedule</option>
                        <option value="booth" <?php echo ($isEdit && $event['category'] === 'booth') || (isset($_POST['category']) && $_POST['category'] === 'booth') ? 'selected' : ''; ?>>Booth</option>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="category" value="<?php echo $event['category']; ?>">
                        <small class="text-muted">Category cannot be changed after creation.</small>
                    <?php endif; ?>
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select name="status" id="status" class="form-select">
                        <option value="active" <?php echo ($isEdit && $event['status'] === 'active') ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo ($isEdit && $event['status'] === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>

                <!-- Date fields -->
                <div class="col-md-6">
                    <label for="start_date" class="form-label">Start Date & Time</label>
                    <input type="datetime-local" name="start_date" id="start_date" class="form-control"
                           value="<?php echo $isEdit && $event['start_date'] ? date('Y-m-d\TH:i', strtotime($event['start_date'])) : (isset($_POST['start_date']) ? sanitize($_POST['start_date']) : ''); ?>">
                </div>
                <div class="col-md-6">
                    <label for="end_date" class="form-label">End Date & Time</label>
                    <input type="datetime-local" name="end_date" id="end_date" class="form-control"
                           value="<?php echo $isEdit && $event['end_date'] ? date('Y-m-d\TH:i', strtotime($event['end_date'])) : (isset($_POST['end_date']) ? sanitize($_POST['end_date']) : ''); ?>">
                </div>

                <div class="col-12">
                    <label for="description" class="form-label">Description</label>
                    <textarea name="description" id="description" class="form-control" rows="4"><?php echo $isEdit ? sanitize($event['description']) : (isset($_POST['description']) ? sanitize($_POST['description']) : ''); ?></textarea>
                </div>
                <div class="col-md-6">
                    <label for="venue" class="form-label">Venue <span class="text-danger">*</span></label>
                    <input type="text" name="venue" id="venue" class="form-control" required
                           value="<?php echo $isEdit ? sanitize($event['venue']) : (isset($_POST['venue']) ? sanitize($_POST['venue']) : ''); ?>">
                </div>
                <div class="col-md-3" id="eventPriceField">
                    <label for="price" class="form-label">Price (RM) <span class="text-danger">*</span></label>
                    <input type="number" name="price" id="price" class="form-control" step="0.01" min="0" required
                           value="<?php echo $isEdit ? $event['price'] : (isset($_POST['price']) ? sanitize($_POST['price']) : '0.00'); ?>">
                    <small class="text-muted">Set 0 for free</small>
                </div>
                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <div class="form-control bg-light small text-muted">
                        <?php if ($isEdit): ?>
                            Created: <?php echo date('d M Y', strtotime($event['created_at'])); ?>
                        <?php else: ?>
                            New event will be created
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Category-specific config section -->
            <div class="mt-4 p-3 border rounded" id="categoryConfigSection">
                <h6 class="fw-bold text-primary mb-3">Category Configuration <?php if ($hasBookings): ?><span class="badge bg-warning text-dark"><i class="bi bi-lock"></i> Locked</span><?php endif; ?></h6>
                <div id="reservationConfig" class="category-config" style="display:none;">
                    <div class="row">
                        <div class="col-md-4">
                            <label for="total_capacity" class="form-label">Total Capacity <span class="text-danger">*</span></label>
                            <input type="number" name="total_capacity" id="total_capacity" class="form-control" min="1" <?php echo $hasBookings ? 'disabled' : ''; ?>
                                   value="<?php echo $reservationConfig ? $reservationConfig['total_capacity'] : (isset($_POST['total_capacity']) ? sanitize($_POST['total_capacity']) : '50'); ?>">
                        </div>
                    </div>
                </div>

                <div id="scheduleConfig" class="category-config" style="display:none;">
                    <p class="small text-muted mb-3">Time slots will be generated for each day from Start Date to End Date using the times below.</p>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label for="start_time" class="form-label">Start Time <span class="text-danger">*</span></label>
                            <input type="time" name="start_time" id="start_time" class="form-control" <?php echo $hasBookings ? 'disabled' : ''; ?>
                                   value="<?php
                                   if (isset($_POST['start_time'])) echo sanitize($_POST['start_time']);
                                   elseif ($isEdit && !empty($timeSlots)) echo date('H:i', strtotime($timeSlots[0]['start_time']));
                                   else echo '08:00';
                                   ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="end_time" class="form-label">End Time <span class="text-danger">*</span></label>
                            <input type="time" name="end_time" id="end_time" class="form-control" <?php echo $hasBookings ? 'disabled' : ''; ?>
                                   value="<?php
                                   if (isset($_POST['end_time'])) echo sanitize($_POST['end_time']);
                                   elseif ($isEdit && !empty($timeSlots)) echo date('H:i', strtotime($timeSlots[count($timeSlots)-1]['end_time']));
                                   else echo '20:00';
                                   ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="slot_duration" class="form-label">Duration (min) <span class="text-danger">*</span></label>
                            <input type="number" name="slot_duration" id="slot_duration" class="form-control" min="15" step="15" <?php echo $hasBookings ? 'disabled' : ''; ?>
                                   value="<?php
                                   if (isset($_POST['slot_duration'])) echo sanitize($_POST['slot_duration']);
                                   elseif ($isEdit && !empty($timeSlots) && count($timeSlots) > 1) {
                                       $diff = strtotime($timeSlots[1]['start_time']) - strtotime($timeSlots[0]['start_time']);
                                       echo $diff / 60;
                                   } else echo '60';
                                   ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="max_per_slot" class="form-label">Max/Slot <span class="text-danger">*</span></label>
                            <input type="number" name="max_per_slot" id="max_per_slot" class="form-control" min="1" <?php echo $hasBookings ? 'disabled' : ''; ?>
                                   value="<?php
                                   if (isset($_POST['max_per_slot'])) echo sanitize($_POST['max_per_slot']);
                                   elseif ($isEdit && !empty($timeSlots)) echo $timeSlots[0]['max_capacity'];
                                   else echo '20';
                                   ?>">
                        </div>
                    </div>
                    <?php if ($hasBookings): ?>
                        <small class="text-danger mt-2 d-block">Configuration locked — <?php echo $bookingCount; ?> booking(s) exist.</small>
                    <?php endif; ?>
                    <?php if ($isEdit): ?>
                    <div class="mt-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="mb-0">Existing Time Slots</h6>
                            <div class="d-flex gap-2 align-items-center">
                                <label class="form-label mb-0 small">Date:</label>
                                <input type="date" class="form-control form-control-sm" style="max-width: 180px;" id="slotDatePicker"
                                       value="<?php echo $selectedSlotDate; ?>"
                                       min="<?php echo $event['start_date'] ? date('Y-m-d', strtotime($event['start_date'])) : ''; ?>"
                                       max="<?php echo $event['end_date'] ? date('Y-m-d', strtotime($event['end_date'])) : ''; ?>"
                                       onchange="window.location.href='?id=<?php echo $eventId; ?>&slot_date=' + this.value;">
                                <input type="hidden" name="slot_date" value="<?php echo $selectedSlotDate; ?>">
                            </div>
                        </div>
                        <?php if (!empty($timeSlots)): ?>
                        <div class="table-responsive"><table class="table table-sm">
                            <thead><tr><th>Start</th><th>End</th><th>Max</th><th>Booked</th></tr></thead>
                            <tbody><?php foreach ($timeSlots as $slot): $booked = getSlotBookedCount($slot['id']); ?>
                                <tr><td><?php echo date('d M Y, h:i A', strtotime($slot['start_time'])); ?></td>
                                <td><?php echo date('h:i A', strtotime($slot['end_time'])); ?></td>
                                <td><?php echo $slot['max_capacity']; ?></td><td><?php echo $booked; ?></td></tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                        <?php else: ?>
                            <p class="text-muted small">No time slots for this date.</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <div id="boothConfig" class="category-config" style="display:none;">
                    <?php if (!$hasBookings): ?>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-2">
                            <label for="num_booths" class="form-label">No. of Booths <span class="text-danger">*</span></label>
                            <input type="number" id="num_booths" class="form-control" min="1" value="5">
                        </div>
                        <div class="col-md-2">
                            <label for="booth_prefix" class="form-label">Booth Prefix</label>
                            <input type="text" id="booth_prefix" class="form-control" value="A" maxlength="10">
                        </div>
                        <div class="col-md-3">
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="standardizePrice" checked>
                                <label class="form-check-label" for="standardizePrice">Standardize Price</label>
                            </div>
                            <input type="number" id="standardPrice" class="form-control form-control-sm mt-1" step="0.01" min="0" value="0.00" placeholder="Price per booth">
                        </div>
                        <div class="col-md-3">
                            <button type="button" id="generateBoothsBtn" class="btn btn-outline-primary">
                                <i class="bi bi-arrow-repeat"></i> Generate Booths
                            </button>
                        </div>
                    </div>
                    <div class="mt-3" id="boothPreviewTable" style="display:none;">
                        <h6>Booth List</h6>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Booth #</th><th>Price (RM)</th><th>Action</th></tr></thead>
                                <tbody id="boothTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <?php else: ?>
                    <p class="text-muted">Configuration locked — <?php echo $bookingCount; ?> booking(s) exist.</p>
                    <?php endif; ?>

                    <?php if ($isEdit && !empty($booths)): ?>
                    <div class="mt-3"><h6>Existing Booths</h6>
                        <div class="table-responsive"><table class="table table-sm">
                            <thead><tr><th>Booth #</th><th>Price</th><th>Status</th><th>Booked By</th></tr></thead>
                            <tbody><?php foreach ($booths as $booth): 
                                $bookedBy = '';
                                if ($booth['status'] === 'booked') {
                                    $bStmt = $conn->prepare("SELECT b.guest_name, b.booking_reference FROM bookings b WHERE b.booth_id = ? AND b.status = 'confirmed' LIMIT 1");
                                    $bStmt->bind_param("i", $booth['id']); $bStmt->execute();
                                    $bRow = $bStmt->get_result()->fetch_assoc();
                                    if ($bRow) $bookedBy = sanitize($bRow['guest_name'] ?? 'User') . ' ('.$bRow['booking_reference'].')';
                                    $bStmt->close();
                                } ?>
                                <tr><td><?php echo sanitize($booth['booth_number']); ?></td>
                                <td>RM <?php echo number_format($booth['price'], 2); ?></td>
                                <td><span class="badge <?php echo $booth['status']==='available'?'bg-success':'bg-danger'; ?>"><?php echo ucfirst($booth['status']); ?></span></td>
                                <td><?php echo $bookedBy?:'—'; ?></td></tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Media upload section -->
            <div class="mt-4 p-3 border rounded">
                <h6 class="fw-bold text-primary mb-3">Event Media (Images & Videos)</h6>
                <div class="mb-3">
                    <label for="media" class="form-label">Upload Images or Videos</label>
                    <input type="file" name="media[]" id="media" class="form-control" accept="image/*,video/*" multiple>
                    <small class="text-muted">Images: JPG/PNG/WebP/GIF (max 5MB each). Videos: MP4/WebM (max 50MB each). Max 10 items total.</small>
                </div>
                <!-- File preview container -->
                <div class="row g-3 mt-2" id="mediaPreviewContainer"></div>

                <?php if (!empty($mediaItems)): ?>
                <h6 class="mt-3">Current Media (<?php echo count($mediaItems); ?> items)</h6>
                <div class="row g-3">
                    <?php foreach ($mediaItems as $media): ?>
                    <div class="col-md-3 col-6">
                        <div class="card p-2 position-relative">
                            <?php $mediaUrl = getMediaUrl($media['file_path'], true); ?>
                            <?php if ($media['file_type'] === 'image'): ?>
                                <img src="<?php echo $mediaUrl; ?>" class="img-fluid rounded" style="height: 120px; object-fit: cover;" alt="Event image">
                            <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center bg-dark text-white rounded" style="height: 120px;">
                                    <i class="bi bi-play-circle" style="font-size: 2rem;"></i>
                                </div>
                            <?php endif; ?>
                            <a href="event_form.php?id=<?php echo $eventId; ?>&delete_media=<?php echo $media['id']; ?>" 
                               class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1" 
                               onclick="return confirm('Delete this media?');" title="Remove">
                                <i class="bi bi-x"></i>
                            </a>
                            <small class="text-truncate d-block mt-1 text-muted"><?php echo sanitize($media['file_path']); ?></small>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="bi bi-check-lg"></i> <?php echo $isEdit ? 'Update Event' : 'Create Event'; ?>
                </button>
                <a href="events.php" class="btn btn-outline-secondary btn-lg ms-2">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php
// Build sticky booth data for JS (on validation failure)
$stickyBooths = [];
if (isset($_POST['booth_numbers']) && isset($_POST['booth_prices'])) {
    for ($bi = 0; $bi < count($_POST['booth_numbers']); $bi++) {
        $stickyBooths[] = [
            'number' => sanitize($_POST['booth_numbers'][$bi]),
            'price'  => (float)($_POST['booth_prices'][$bi] ?? 0),
        ];
    }
}
$stickyBoothsJson = json_encode($stickyBooths);
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const categorySelect = document.getElementById('category');
    const configs = document.querySelectorAll('.category-config');
    const eventPriceField = document.getElementById('eventPriceField');
    const priceInput = document.getElementById('price');

    function showConfig() {
        const val = categorySelect.value;
        configs.forEach(c => c.style.display = 'none');
        const configSection = document.getElementById('categoryConfigSection');
        if (val === 'reservation') { document.getElementById('reservationConfig').style.display = ''; configSection.style.display = ''; }
        else if (val === 'schedule') { document.getElementById('scheduleConfig').style.display = ''; configSection.style.display = ''; }
        else if (val === 'booth') { document.getElementById('boothConfig').style.display = ''; configSection.style.display = ''; }
        else { configSection.style.display = 'none'; }

        if (eventPriceField) {
            eventPriceField.style.display = (val === 'booth') ? 'none' : '';
        }
        if (priceInput) {
            priceInput.required = (val !== 'booth');
        }
    }
    if (categorySelect && !categorySelect.disabled) categorySelect.addEventListener('change', showConfig);
    showConfig();

    // ============ Booth Generator ============
    const generateBtn = document.getElementById('generateBoothsBtn');
    const standardizeCheck = document.getElementById('standardizePrice');
    const standardPriceInput = document.getElementById('standardPrice');
    const prefixInput = document.getElementById('booth_prefix');
    const numBoothsInput = document.getElementById('num_booths');
    const boothPreviewTable = document.getElementById('boothPreviewTable');
    const boothTableBody = document.getElementById('boothTableBody');

    function renderBoothRow(boothNum, price) {
        const row = document.createElement('tr');
        row.innerHTML = `<td>${boothNum}</td>
            <td><input type="number" name="booth_prices[]" class="form-control form-control-sm booth-price" step="0.01" min="0" value="${parseFloat(price).toFixed(2)}" style="max-width:120px;"></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger btn-action remove-booth"><i class="bi bi-trash"></i></button></td>`;
        row.innerHTML += `<input type="hidden" name="booth_numbers[]" value="${boothNum}">`;
        return row;
    }

    // Rebuild sticky booth table from previous submission
    <?php if (!empty($stickyBooths)): ?>
    (function() {
        const data = <?php echo $stickyBoothsJson; ?>;
        boothTableBody.innerHTML = '';
        data.forEach(b => boothTableBody.appendChild(renderBoothRow(b.number, b.price)));
        boothPreviewTable.style.display = '';
    })();
    <?php endif; ?>

    if (generateBtn) {
        generateBtn.addEventListener('click', function() {
            const num = parseInt(numBoothsInput.value) || 0;
            const prefix = prefixInput.value.trim() || 'A';
            const stdPrice = parseFloat(standardPriceInput.value) || 0;
            if (num < 1) { alert('Please enter a valid number of booths.'); return; }
            if (!confirm('Generate ' + num + ' booths? Existing booth list will be replaced.')) return;

            boothTableBody.innerHTML = '';
            for (let i = 1; i <= num; i++) {
                boothTableBody.appendChild(renderBoothRow(prefix + i, stdPrice));
            }
            boothPreviewTable.style.display = '';
        });

        if (standardizeCheck && standardPriceInput) {
            standardizeCheck.addEventListener('change', function() {
                if (this.checked) {
                    const stdPrice = parseFloat(standardPriceInput.value) || 0;
                    document.querySelectorAll('.booth-price').forEach(inp => inp.value = stdPrice.toFixed(2));
                }
            });
            standardPriceInput.addEventListener('input', function() {
                if (standardizeCheck.checked) {
                    const stdPrice = parseFloat(this.value) || 0;
                    document.querySelectorAll('.booth-price').forEach(inp => inp.value = stdPrice.toFixed(2));
                }
            });
        }

        boothTableBody.addEventListener('click', function(e) {
            if (e.target.closest('.remove-booth')) {
                e.target.closest('tr').remove();
                if (boothTableBody.rows.length === 0) boothPreviewTable.style.display = 'none';
            }
        });
    }

    // ============ File Upload Preview ============
    const mediaInput = document.getElementById('media');
    const previewContainer = document.getElementById('mediaPreviewContainer');
    let selectedFiles = new DataTransfer();

    function renderPreview(file, index) {
        const col = document.createElement('div');
        col.className = 'col-md-3 col-6';
        col.dataset.index = index;

        let previewHtml = '';
        if (file.type.startsWith('image/')) {
            const url = URL.createObjectURL(file);
            previewHtml = `<img src="${url}" class="img-fluid rounded" style="height:120px;width:100%;object-fit:cover;" alt="${file.name}">`;
        } else if (file.type.startsWith('video/')) {
            const url = URL.createObjectURL(file);
            previewHtml = `<video class="w-100 rounded" style="height:120px;object-fit:cover;" muted><source src="${url}" type="${file.type}"></video>`;
        } else {
            previewHtml = `<div class="d-flex align-items-center justify-content-center bg-secondary text-white rounded" style="height:120px;"><i class="bi bi-file-earmark" style="font-size:2rem;"></i></div>`;
        }

        col.innerHTML = `<div class="card p-2 position-relative">
            ${previewHtml}
            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 remove-file" data-index="${index}" title="Remove"><i class="bi bi-x"></i></button>
            <small class="text-truncate d-block mt-1 text-muted">${file.name} (${(file.size / 1024 / 1024).toFixed(1)} MB)</small>
        </div>`;
        return col;
    }

    function updateFileInput() {
        selectedFiles = new DataTransfer();
        const currentFiles = Array.from(previewContainer.querySelectorAll('.card')).map((card, i) => {
            const idx = parseInt(card.querySelector('.remove-file').dataset.index);
            return Array.from(mediaInput.files).find((f, fi) => fi === idx);
        }).filter(f => f !== undefined);
        currentFiles.forEach(f => selectedFiles.items.add(f));
        mediaInput.files = selectedFiles.files;
    }

    if (mediaInput && previewContainer) {
        mediaInput.addEventListener('change', function() {
            const maxImage = 5 * 1024 * 1024;  // 5MB
            const maxVideo = 50 * 1024 * 1024; // 50MB
            let tooLarge = [];

            const validFiles = Array.from(mediaInput.files).filter(file => {
                if (file.type.startsWith('image/') && file.size > maxImage) {
                    tooLarge.push(file.name + ' (image max 5MB)');
                    return false;
                }
                if (file.type.startsWith('video/') && file.size > maxVideo) {
                    tooLarge.push(file.name + ' (video max 50MB)');
                    return false;
                }
                return true;
            });

            if (tooLarge.length > 0) {
                alert('The following files exceed size limits and were skipped:\n' + tooLarge.join('\n'));
            }

            // Rebuild DataTransfer with only valid files
            const dt = new DataTransfer();
            validFiles.forEach(f => dt.items.add(f));
            mediaInput.files = dt.files;

            // Render previews for valid files only
            previewContainer.innerHTML = '';
            validFiles.forEach((file, idx) => {
                previewContainer.appendChild(renderPreview(file, idx));
            });
        });

        previewContainer.addEventListener('click', function(e) {
            const removeBtn = e.target.closest('.remove-file');
            if (removeBtn) {
                const idx = parseInt(removeBtn.dataset.index);
                const allFiles = Array.from(mediaInput.files);
                allFiles.splice(idx, 1);
                
                // Rebuild DataTransfer
                const dt = new DataTransfer();
                allFiles.forEach(f => dt.items.add(f));
                mediaInput.files = dt.files;

                // Re-render previews
                previewContainer.innerHTML = '';
                allFiles.forEach((file, i) => previewContainer.appendChild(renderPreview(file, i)));
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>