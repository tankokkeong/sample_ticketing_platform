<?php
require_once __DIR__ . '/includes/s3_config.php';
require_once __DIR__ . '/includes/header.php';

$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$categoryFilter = isset($_GET['cat']) ? sanitize($_GET['cat']) : '';

$query = "SELECT e.*, 
          COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN b.quantity ELSE 0 END), 0) AS booked,
          CASE 
            WHEN e.category = 'reservation' THEN (SELECT rc.total_capacity FROM reservation_config rc WHERE rc.event_id = e.id)
            WHEN e.category = 'schedule' THEN (SELECT COUNT(*) FROM time_slots ts WHERE ts.event_id = e.id)
            WHEN e.category = 'booth' THEN (SELECT COUNT(*) FROM booths bt WHERE bt.event_id = e.id)
            ELSE NULL
          END AS item_count
          FROM events e 
          LEFT JOIN bookings b ON e.id = b.event_id 
          WHERE e.status = 'active'";

$params = [];
$types = '';

if ($search) {
    $searchTerm = "%$search%";
    $query .= " AND (e.title LIKE ? OR e.venue LIKE ? OR e.description LIKE ?)";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'sss';
}

if ($categoryFilter && in_array($categoryFilter, ['reservation', 'schedule', 'booth'])) {
    $query .= " AND e.category = ?";
    $params[] = $categoryFilter;
    $types .= 's';
}

$query .= " GROUP BY e.id ORDER BY e.created_at DESC";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$events = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="fw-bold text-primary">Upcoming Events</h2>
        <p class="text-muted">Browse and book campus events and facilities</p>
    </div>
</div>

<div class="search-bar">
    <form method="GET" action="index.php" class="row g-3">
        <div class="col-md-6">
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="text" name="search" id="eventSearch" class="form-control" 
                       placeholder="Search events by title, venue..." value="<?php echo $search; ?>">
            </div>
        </div>
        <div class="col-md-3">
            <select name="cat" class="form-select">
                <option value="">All Categories</option>
                <option value="reservation" <?php echo $categoryFilter === 'reservation' ? 'selected' : ''; ?>>Reservation</option>
                <option value="schedule" <?php echo $categoryFilter === 'schedule' ? 'selected' : ''; ?>>Schedule</option>
                <option value="booth" <?php echo $categoryFilter === 'booth' ? 'selected' : ''; ?>>Booth</option>
            </select>
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-primary w-100">
                <i class="bi bi-funnel"></i> Filter
            </button>
        </div>
    </form>
</div>

<?php if (empty($events)): ?>
    <div class="empty-state">
        <i class="bi bi-calendar-x"></i>
        <h4>No events found</h4>
        <p>There are no upcoming events at this time. Please check back later.</p>
    </div>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($events as $event): 
            $available = 0;
            $availableText = 'Available';
            $availableClass = 'badge-available';

            if ($event['category'] === 'reservation') {
                $available = $event['item_count'] ? ($event['item_count'] - $event['booked']) : 0;
                $availableText = $available . ' slots left';
                if ($available <= 0) { $availableClass = 'badge-full'; $availableText = 'Fully booked'; }
                elseif ($available <= 5) { $availableClass = 'badge-limited'; $availableText = 'Only ' . $available . ' left'; }
            } elseif ($event['category'] === 'schedule') {
                $totalSlots = $conn->query("SELECT COUNT(*) FROM time_slots WHERE event_id = {$event['id']}")->fetch_row()[0];
                $availableText = $totalSlots . ' time slots';
                if ($event['start_date'] && $event['end_date'] && $event['start_date'] !== $event['end_date']) {
                    $availableText = date('d M Y', strtotime($event['start_date'])) . ' – ' . date('d M Y', strtotime($event['end_date']));
                }
            } elseif ($event['category'] === 'booth') {
                $availBo = $conn->query("SELECT COUNT(*) FROM booths WHERE event_id = {$event['id']} AND status = 'available'")->fetch_row()[0];
                $availableText = $availBo . ' / ' . $event['item_count'] . ' booths available';
                if ($availBo <= 0) { $availableClass = 'badge-full'; $availableText = 'All booths booked'; }
                elseif ($availBo <= 3) { $availableClass = 'badge-limited'; }
            }
        ?>
            <div class="col-md-4 col-lg-3">
                <div class="card event-card h-100" data-title="<?php echo strtolower(sanitize($event['title'])); ?>" 
                     data-venue="<?php echo strtolower(sanitize($event['venue'])); ?>">
                    <?php 
                    // Get first image for this event
                    $firstImage = $conn->query("SELECT file_path FROM event_media WHERE event_id = {$event['id']} AND file_type='image' ORDER BY sort_order LIMIT 1")->fetch_assoc();
                    if ($firstImage):
                        $thumbUrl = getMediaUrl($firstImage['file_path'], false);
                    ?>
                        <img src="<?php echo $thumbUrl; ?>" class="card-img-top" alt="<?php echo sanitize($event['title']); ?>">
                    <?php else: ?>
                    <div class="card-img-top d-flex align-items-center justify-content-center bg-light">
                        <i class="bi <?php echo $event['category'] === 'reservation' ? 'bi-people' : ($event['category'] === 'schedule' ? 'bi-clock' : 'bi-shop'); ?> text-primary" style="font-size: 3rem;"></i>
                    </div>
                    <?php endif; ?>
                    <div class="card-body d-flex flex-column">
                        <div class="mb-2"><?php echo getCategoryLabel($event['category']); ?></div>
                        <h5 class="card-title"><?php echo sanitize($event['title']); ?></h5>
                        <p class="card-text text-muted small flex-grow-1">
                            <?php echo sanitize(substr($event['description'], 0, 80)); ?>...
                        </p>
                        <div class="event-meta mb-2">
                            <?php if ($event['start_date']): ?>
                                <div><i class="bi bi-calendar3"></i> <?php echo date('d M Y', strtotime($event['start_date'])); ?></div>
                            <?php endif; ?>
                            <div><i class="bi bi-geo-alt"></i> <?php echo sanitize($event['venue']); ?></div>
                            <?php if ($event['category'] === 'booth'): 
                                $priceRange = $conn->query("SELECT MIN(price) as min_p, MAX(price) as max_p FROM booths WHERE event_id = {$event['id']}")->fetch_assoc();
                                $minP = $priceRange['min_p'] ?? 0;
                                $maxP = $priceRange['max_p'] ?? 0;
                                if ($minP == 0 && $maxP == 0): ?>
                                    <div><i class="bi bi-tag"></i> Free</div>
                                <?php elseif ($minP == $maxP): ?>
                                    <div><i class="bi bi-tag"></i> RM <?php echo number_format($minP, 2); ?></div>
                                <?php else: ?>
                                    <div><i class="bi bi-tag"></i> RM <?php echo number_format($minP, 2); ?> – RM <?php echo number_format($maxP, 2); ?></div>
                                <?php endif;
                            elseif ($event['price'] > 0): ?>
                                <div><i class="bi bi-tag"></i> RM <?php echo number_format($event['price'], 2); ?></div>
                            <?php else: ?>
                                <div><i class="bi bi-tag"></i> Free</div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-auto">
                            <span class="badge <?php echo $availableClass; ?>"><?php echo $availableText; ?></span>
                            <a href="event.php?id=<?php echo $event['id']; ?>" class="btn btn-sm btn-outline-primary">View Details</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div id="noResults" class="empty-state" style="display: none;">
        <i class="bi bi-search"></i>
        <h4>No matching events</h4>
        <p>Try adjusting your search terms.</p>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>