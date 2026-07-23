<?php
$isAdminPage = true;
require_once __DIR__ . '/../includes/header.php';
requireAdmin();

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = (int)$_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM events WHERE id = ?");
    $stmt->bind_param("i", $deleteId);
    if ($stmt->execute()) {
        $_SESSION['flash_success'] = 'Event deleted successfully.';
    } else {
        $_SESSION['flash_error'] = 'Failed to delete event. It may have existing bookings.';
    }
    $stmt->close();
    redirect('events.php');
}

$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

$query = "SELECT e.*, 
          COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN b.quantity ELSE 0 END), 0) AS booked,
          CASE 
            WHEN e.category = 'reservation' THEN (SELECT rc.total_capacity FROM reservation_config rc WHERE rc.event_id = e.id)
            ELSE NULL
          END AS total_capacity
          FROM events e 
          LEFT JOIN bookings b ON e.id = b.event_id";

if ($search) {
    $searchTerm = "%$search%";
    $query .= " WHERE e.title LIKE ? OR e.venue LIKE ?";
}

$query .= " GROUP BY e.id ORDER BY e.created_at DESC";

$stmt = $conn->prepare($query);
if ($search) {
    $stmt->bind_param("ss", $searchTerm, $searchTerm);
}
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="fw-bold text-primary"><i class="bi bi-calendar-range"></i> Events Management</h2>
    <a href="event_form.php" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Add New Event
    </a>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="events.php" class="row g-2">
            <div class="col-md-8">
                <input type="text" name="search" class="form-control" placeholder="Search events..." value="<?php echo $search; ?>">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search"></i> Search</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <?php if (empty($events)): ?>
            <div class="empty-state">
                <i class="bi bi-calendar-x"></i>
                <h5>No events found</h5>
                <a href="event_form.php" class="btn btn-primary btn-sm mt-2">Create First Event</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Date</th>
                            <th>Venue</th>
                            <th>Price</th>
                            <th>Capacity</th>
                            <th>Booked</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events as $event): 
                            $capacityDisplay = '—';
                            if ($event['category'] === 'reservation' && $event['total_capacity']) {
                                $capacityDisplay = $event['total_capacity'];
                            } elseif ($event['category'] === 'schedule') {
                                $slotCount = $conn->query("SELECT COUNT(*) FROM time_slots WHERE event_id = {$event['id']}")->fetch_row()[0];
                                $capacityDisplay = $slotCount . ' slots';
                            } elseif ($event['category'] === 'booth') {
                                $boothCount = $conn->query("SELECT COUNT(*) FROM booths WHERE event_id = {$event['id']}")->fetch_row()[0];
                                $capacityDisplay = $boothCount . ' booths';
                            }
                        ?>
                            <tr>
                                <td><?php echo $event['id']; ?></td>
                                <td>
                                    <strong><?php echo sanitize($event['title']); ?></strong>
                                    <br><small class="text-muted"><?php echo sanitize(substr($event['description'], 0, 40)); ?>...</small>
                                </td>
                                <td><?php echo getCategoryLabel($event['category']); ?></td>
                                <td>
                                    <?php if ($event['start_date']): ?>
                                        <?php echo date('d M Y', strtotime($event['start_date'])); ?>
                                        <?php if ($event['end_date'] && $event['end_date'] != $event['start_date']): ?>
                                            - <?php echo date('d M Y', strtotime($event['end_date'])); ?>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo sanitize($event['venue']); ?></td>
                                <td>
                                    <?php if ($event['category'] === 'booth'): 
                                        $priceRange = $conn->query("SELECT MIN(price) as min_p, MAX(price) as max_p FROM booths WHERE event_id = {$event['id']}")->fetch_assoc();
                                        $minP = $priceRange['min_p'] ?? 0;
                                        $maxP = $priceRange['max_p'] ?? 0;
                                        if ($minP == 0 && $maxP == 0): ?><span class="badge bg-success">Free</span>
                                        <?php elseif ($minP == $maxP): ?>RM <?php echo number_format($minP, 2); ?>
                                        <?php else: ?>RM <?php echo number_format($minP, 2); ?> – RM <?php echo number_format($maxP, 2); ?>
                                        <?php endif;
                                    elseif ($event['price'] > 0): ?>
                                        RM <?php echo number_format($event['price'], 2); ?>
                                    <?php else: ?>
                                        <span class="badge bg-success">Free</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $capacityDisplay; ?></td>
                                <td><?php echo $event['booked']; ?></td>
                                <td>
                                    <?php if ($event['status'] === 'active'): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="event_form.php?id=<?php echo $event['id']; ?>" class="btn btn-sm btn-outline-primary btn-action" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="GET" action="events.php" class="d-inline" onsubmit="return confirm('Delete this event? This action cannot be undone.');">
                                        <input type="hidden" name="delete" value="<?php echo $event['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger btn-action" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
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