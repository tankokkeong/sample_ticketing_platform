<?php
require_once __DIR__ . '/../includes/session.php';
session_start();
if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit;
}

$defaultAdminCreated = false;
$stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin'");
$stmt->execute();
$stmt->bind_result($adminCount);
$stmt->fetch();
$stmt->close();

if ($adminCount == 0) {
    $defaultName = 'Admin';
    $defaultEmail = 'admin@tarc.edu.my';
    $defaultPassword = password_hash('Admin@12345', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')");
    $stmt->bind_param("sss", $defaultName, $defaultEmail, $defaultPassword);
    if ($stmt->execute()) {
        $defaultAdminCreated = true;
    }
    $stmt->close();
}

$isAdminPage = true;
require_once __DIR__ . '/../includes/header.php';

if ($defaultAdminCreated) {
    echo '<div class="alert alert-info alert-dismissible fade show" role="alert">
        <strong><i class="bi bi-info-circle"></i> Default admin account created!</strong><br>
        Email: <strong>admin@tarc.edu.my</strong><br>
        Password: <strong>Admin@12345</strong><br>
        <small>Please login and change the password immediately.</small>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>';
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        $stmt = $conn->prepare("SELECT id, name, email, password, role FROM users WHERE email = ? AND role = 'admin'");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['admin_id'] = $user['id'];
            $_SESSION['admin_name'] = $user['name'];
            $_SESSION['admin_role'] = $user['role'];
            $_SESSION['flash_success'] = 'Welcome, Admin ' . $user['name'] . '!';
            redirect('dashboard.php');
        } else {
            $error = 'Invalid admin credentials.';
        }
    }
}
?>

<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <div class="text-center mb-3">
                    <i class="bi bi-shield-lock text-primary" style="font-size: 3rem;"></i>
                    <h3 class="fw-bold text-primary mt-2">Admin Login</h3>
                    <p class="text-muted small">Restricted access for administrators only</p>
                </div>

                <?php if ($error): ?>
                    <?php echo displayError($error); ?>
                <?php endif; ?>

                <form method="POST" action="login.php">
                    <div class="mb-3">
                        <label for="email" class="form-label">Admin Email</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="email" name="email" id="email" class="form-control" 
                                   placeholder="admin@example.com" required value="<?php echo isset($_POST['email']) ? sanitize($_POST['email']) : ''; ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" name="password" id="password" class="form-control" 
                                   placeholder="Enter admin password" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-box-arrow-in-right"></i> Login as Admin
                    </button>
                </form>

                <div class="text-center mt-3">
                    <small><a href="../index.php">Back to Website</a></small>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>