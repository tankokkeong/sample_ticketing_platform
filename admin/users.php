<?php
$isAdminPage = true;
require_once __DIR__ . '/../includes/header.php';
requireAdmin();

$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

$query = "SELECT u.*, COUNT(b.id) AS total_bookings 
          FROM users u 
          LEFT JOIN bookings b ON u.id = b.user_id 
          WHERE u.role = 'user'";

if ($search) {
    $searchTerm = "%$search%";
    $query .= " AND (u.name LIKE ? OR u.email LIKE ?)";
}

$query .= " GROUP BY u.id ORDER BY u.created_at DESC";

$stmt = $conn->prepare($query);
if ($search) {
    $stmt->bind_param("ss", $searchTerm, $searchTerm);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<h2 class="fw-bold text-primary mb-4"><i class="bi bi-people"></i> Registered Users</h2>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="users.php" class="row g-2">
            <div class="col-md-8">
                <input type="text" name="search" class="form-control" placeholder="Search by name or email..." value="<?php echo $search; ?>">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search"></i> Search</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <?php if (empty($users)): ?>
            <div class="empty-state">
                <i class="bi bi-person-x"></i>
                <h5>No users found</h5>
                <p>No registered users match your search criteria.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Total Bookings</th>
                            <th>Joined</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?php echo $user['id']; ?></td>
                                <td>
                                    <i class="bi bi-person-circle text-primary me-2"></i>
                                    <strong><?php echo sanitize($user['name']); ?></strong>
                                </td>
                                <td><?php echo sanitize($user['email']); ?></td>
                                <td>
                                    <?php if ($user['total_bookings'] > 0): ?>
                                        <span class="badge bg-primary"><?php echo $user['total_bookings']; ?> booking(s)</span>
                                    <?php else: ?>
                                        <span class="text-muted">0</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('d M Y', strtotime($user['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="mt-3 text-muted small">
                Total: <?php echo count($users); ?> registered user(s)
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>