<?php
$isAdminPage = true;
require_once __DIR__ . '/../includes/header.php';
requireAdmin();

$events = $conn->query("SELECT e.*, 
                        COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN b.quantity ELSE 0 END), 0) AS booked, 
                        COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END), 0) AS revenue 
                        FROM events e 
                        LEFT JOIN bookings b ON e.id = b.event_id 
                        GROUP BY e.id 
                        ORDER BY e.created_at DESC")->fetch_all(MYSQLI_ASSOC);

$totalRevenue = $conn->query("SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE status = 'confirmed'")->fetch_row()[0];
$totalBookings = $conn->query("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed'")->fetch_row()[0];
$totalBooths = $conn->query("SELECT COUNT(*) FROM booths WHERE status = 'booked'")->fetch_row()[0];
?>

<h2 class="fw-bold text-primary mb-4"><i class="bi bi-bar-chart"></i> Reports & Analytics</h2>

<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="admin-stat-card stat-revenue" style="color: #333;">
            <div class="stat-value" style="color: #333;">RM <?php echo number_format($totalRevenue, 2); ?></div>
            <div class="stat-label">Total Revenue</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="admin-stat-card stat-bookings">
            <div class="stat-value"><?php echo $totalBookings; ?></div>
            <div class="stat-label">Confirmed Bookings</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="admin-stat-card stat-events">
            <div class="stat-value"><?php echo count($events); ?></div>
            <div class="stat-label">Total Events</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="admin-stat-card stat-users">
            <div class="stat-value"><?php echo $totalBooths; ?></div>
            <div class="stat-label">Booked Booths</div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white">
        <h5 class="fw-bold text-primary mb-0">Booking Progress Per Event</h5>
    </div>
    <div class="card-body">
        <?php if (empty($events)): ?>
            <div class="empty-state">
                <i class="bi bi-bar-chart"></i>
                <h5>No data available</h5>
                <p>Create events and bookings to see reports.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Category</th>
                            <th>Date</th>
                            <th>Price</th>
                            <th>Capacity</th>
                            <th>Booked</th>
                            <th>Fill Rate</th>
                            <th>Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events as $event): 
                            $capacityForBar = 0;
                            if ($event['category'] === 'reservation') {
                                $rc = $conn->query("SELECT total_capacity FROM reservation_config WHERE event_id = {$event['id']}")->fetch_assoc();
                                $capacityForBar = $rc ? $rc['total_capacity'] : 0;
                            } elseif ($event['category'] === 'schedule') {
                                $capacityForBar = $conn->query("SELECT COUNT(*) FROM time_slots WHERE event_id = {$event['id']}")->fetch_row()[0];
                            } elseif ($event['category'] === 'booth') {
                                $capacityForBar = $conn->query("SELECT COUNT(*) FROM booths WHERE event_id = {$event['id']}")->fetch_row()[0];
                            }
                            $fillPercent = $capacityForBar > 0 ? ($event['booked'] / $capacityForBar) * 100 : 0;
                            $barColor = $fillPercent >= 100 ? 'bg-danger' : ($fillPercent >= 80 ? 'bg-warning' : 'bg-success');
                        ?>
                            <tr>
                                <td>
                                    <strong><?php echo sanitize($event['title']); ?></strong>
                                    <?php if ($event['status'] === 'inactive'): ?>
                                        <span class="badge bg-secondary ms-1">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo getCategoryLabel($event['category']); ?></td>
                                <td>
                                    <?php if ($event['start_date']): ?>
                                        <?php echo date('d M Y', strtotime($event['start_date'])); ?>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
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
                                <td><?php echo $capacityForBar; ?></td>
                                <td><?php echo $event['booked']; ?></td>
                                <td style="min-width: 150px;">
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span><?php echo round($fillPercent); ?>%</span>
                                    </div>
                                    <div class="progress progress-thin">
                                        <div class="progress-bar <?php echo $barColor; ?>" style="width: <?php echo $fillPercent; ?>%"></div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($event['revenue'] > 0): ?>
                                        <strong>RM <?php echo number_format($event['revenue'], 2); ?></strong>
                                    <?php else: ?>
                                        <span class="text-muted">RM 0.00</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                <h6 class="fw-bold text-primary">Summary</h6>
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="profile-section text-center">
                            <div class="text-muted small">Total Events</div>
                            <div class="fw-bold fs-4 text-primary"><?php echo count($events); ?></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="profile-section text-center">
                            <div class="text-muted small">Total Revenue</div>
                            <div class="fw-bold fs-4 text-success">RM <?php echo number_format($totalRevenue, 2); ?></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="profile-section text-center">
                            <div class="text-muted small">Confirmed Bookings</div>
                            <div class="fw-bold fs-4 text-primary"><?php echo $totalBookings; ?></div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>