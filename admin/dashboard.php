<?php
$isAdminPage = true;
require_once __DIR__ . '/../includes/header.php';
requireAdmin();

$totalEvents = $conn->query("SELECT COUNT(*) FROM events")->fetch_row()[0];
$totalBookings = $conn->query("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed'")->fetch_row()[0];
$totalUsers = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetch_row()[0];
$totalRevenue = $conn->query("SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE status = 'confirmed'")->fetch_row()[0];

$upcomingEvents = $conn->query("SELECT e.*, 
                                COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN b.quantity ELSE 0 END), 0) AS booked,
                                CASE 
                                    WHEN e.category = 'reservation' THEN (SELECT rc.total_capacity FROM reservation_config rc WHERE rc.event_id = e.id)
                                    ELSE NULL
                                END AS total_capacity
                                FROM events e 
                                LEFT JOIN bookings b ON e.id = b.event_id 
                                WHERE e.status = 'active' 
                                GROUP BY e.id 
                                ORDER BY e.created_at DESC 
                                LIMIT 5")->fetch_all(MYSQLI_ASSOC);
?>

<h2 class="fw-bold text-primary mb-4"><i class="bi bi-speedometer2"></i> Admin Dashboard</h2>

<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="admin-stat-card stat-events">
            <div class="stat-value"><?php echo $totalEvents; ?></div>
            <div class="stat-label">Total Events</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="admin-stat-card stat-bookings">
            <div class="stat-value"><?php echo $totalBookings; ?></div>
            <div class="stat-label">Total Bookings</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="admin-stat-card stat-users">
            <div class="stat-value"><?php echo $totalUsers; ?></div>
            <div class="stat-label">Registered Users</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="admin-stat-card stat-revenue">
            <div class="stat-value">RM <?php echo number_format($totalRevenue, 2); ?></div>
            <div class="stat-label">Total Revenue</div>
        </div>
    </div>
</div>

<h5 class="fw-bold mb-3">Quick Actions</h5>
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <a href="events.php" class="quick-action-card">
            <div class="action-icon"><i class="bi bi-calendar-range"></i></div>
            <div class="action-title">Manage Events</div>
            <div class="action-desc">Add, edit, or remove events</div>
        </a>
    </div>
    <div class="col-md-3">
        <a href="bookings.php" class="quick-action-card">
            <div class="action-icon"><i class="bi bi-ticket-detailed"></i></div>
            <div class="action-title">View Bookings</div>
            <div class="action-desc">Search, filter, and cancel bookings</div>
        </a>
    </div>
    <div class="col-md-3">
        <a href="users.php" class="quick-action-card">
            <div class="action-icon"><i class="bi bi-people"></i></div>
            <div class="action-title">Registered Users</div>
            <div class="action-desc">View all registered members</div>
        </a>
    </div>
    <div class="col-md-3">
        <a href="reports.php" class="quick-action-card">
            <div class="action-icon"><i class="bi bi-bar-chart"></i></div>
            <div class="action-title">Reports & Analytics</div>
            <div class="action-desc">Booking progress and revenue</div>
        </a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h5 class="fw-bold text-primary mb-0">All Events — Booking Progress</h5>
        <a href="events.php" class="btn btn-sm btn-primary">Manage Events</a>
    </div>
    <div class="card-body">
        <?php if (empty($upcomingEvents)): ?>
            <div class="empty-state">
                <i class="bi bi-calendar-x"></i>
                <h5>No events found</h5>
                <a href="event_form.php" class="btn btn-primary btn-sm mt-2">Add New Event</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Category</th>
                            <th>Date</th>
                            <th>Venue</th>
                            <th>Price</th>
                            <th>Progress</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($upcomingEvents as $event): 
                            $capacityForBar = $event['total_capacity'] ?? 0;
                            if ($event['category'] === 'schedule') {
                                $slotCount = $conn->query("SELECT COUNT(*) FROM time_slots WHERE event_id = {$event['id']}")->fetch_row()[0];
                                $capacityForBar = $slotCount > 0 ? $slotCount : 1;
                            } elseif ($event['category'] === 'booth') {
                                $boothCount = $conn->query("SELECT COUNT(*) FROM booths WHERE event_id = {$event['id']}")->fetch_row()[0];
                                $capacityForBar = $boothCount > 0 ? $boothCount : 1;
                            }
                            $percent = $capacityForBar > 0 ? ($event['booked'] / $capacityForBar) * 100 : 0;
                            $barColor = $percent >= 100 ? 'bg-danger' : ($percent >= 80 ? 'bg-warning' : 'bg-success');
                        ?>
                            <tr>
                                <td>
                                    <strong><?php echo sanitize($event['title']); ?></strong>
                                    <br><small class="text-muted"><?php echo sanitize(substr($event['description'], 0, 50)); ?>...</small>
                                </td>
                                <td><?php echo getCategoryLabel($event['category']); ?></td>
                                <td>
                                    <?php if ($event['start_date']): ?>
                                        <?php echo date('d M Y', strtotime($event['start_date'])); ?>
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
                                        if ($minP == 0 && $maxP == 0): ?>Free
                                        <?php elseif ($minP == $maxP): ?>RM <?php echo number_format($minP, 2); ?>
                                        <?php else: ?>RM <?php echo number_format($minP, 2); ?> – RM <?php echo number_format($maxP, 2); ?>
                                        <?php endif;
                                    elseif ($event['price'] > 0): ?>
                                        RM <?php echo number_format($event['price'], 2); ?>
                                    <?php else: ?>
                                        Free
                                    <?php endif; ?>
                                </td>
                                <td style="min-width: 150px;">
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span><?php echo $event['booked']; ?> / <?php echo $event['total_capacity'] ?: '—'; ?></span>
                                        <span><?php echo round($percent); ?>%</span>
                                    </div>
                                    <div class="progress progress-thin">
                                        <div class="progress-bar <?php echo $barColor; ?>" style="width: <?php echo $percent; ?>%"></div>
                                    </div>
                                </td>
                                <td>
                                    <a href="event_form.php?id=<?php echo $event['id']; ?>" class="btn btn-sm btn-outline-primary btn-action">
                                        <i class="bi bi-pencil"></i>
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>