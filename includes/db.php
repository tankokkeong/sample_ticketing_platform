<?php
define('DB_HOST', 'database-1.cgpul9avgdqf.us-east-1.rds.amazonaws.com');
define('DB_PORT', '3306');
define('DB_USER', 'admin');
define('DB_PASS', 'Admin12345');
define('DB_NAME', 'ccb_assignment_db');

// Attempt connection
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

if ($conn->connect_error) {
    // DB connection failed — show a clean error page and stop
    http_response_code(500);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Database Connection Failed</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    </head>
    <body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 100vh;">
        <div class="card shadow-sm text-center p-5" style="max-width: 500px;">
            <i class="bi bi-exclamation-triangle text-danger" style="font-size: 3rem;"></i>
            <h3 class="mt-3 text-danger">Database Connection Failed</h3>
            <p class="text-muted">Unable to connect to the database server. Please ensure MySQL is running and the credentials are correct.</p>
            <hr>
            <small class="text-muted">Error: <?php echo htmlspecialchars($conn->connect_error); ?></small>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$conn->set_charset("utf8mb4");

// One‑time table bootstrap: run only if the 'users' table does not exist
$tableCheck = $conn->query("SHOW TABLES LIKE 'users'");
if ($tableCheck && $tableCheck->num_rows === 0) {
    // Execute the full schema
    $sql = "
    CREATE TABLE users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(150) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role ENUM('user','admin') DEFAULT 'user',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB;

    CREATE TABLE events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(200) NOT NULL,
        description TEXT,
        category ENUM('reservation','schedule','booth') NOT NULL,
        start_date DATETIME DEFAULT NULL,
        end_date DATETIME DEFAULT NULL,
        venue VARCHAR(200),
        price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        status ENUM('active','inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB;

    CREATE TABLE reservation_config (
        event_id INT PRIMARY KEY,
        total_capacity INT NOT NULL CHECK (total_capacity > 0),
        FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
    ) ENGINE=InnoDB;

    CREATE TABLE time_slots (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT NOT NULL,
        start_time DATETIME NOT NULL,
        end_time DATETIME NOT NULL,
        max_capacity INT NOT NULL CHECK (max_capacity > 0),
        FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
        INDEX idx_event_time (event_id, start_time)
    ) ENGINE=InnoDB;

    CREATE TABLE booths (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT NOT NULL,
        booth_number VARCHAR(50) NOT NULL,
        price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        status ENUM('available','booked') DEFAULT 'available',
        FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
        UNIQUE KEY unique_booth_event (event_id, booth_number)
    ) ENGINE=InnoDB;

    CREATE TABLE bookings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        booking_reference VARCHAR(20) NOT NULL UNIQUE,
        event_id INT NOT NULL,
        user_id INT DEFAULT NULL,
        guest_name VARCHAR(100) DEFAULT NULL,
        guest_email VARCHAR(150) DEFAULT NULL,
        quantity INT NOT NULL DEFAULT 1 CHECK (quantity > 0),
        total_price DECIMAL(10,2) NOT NULL,
        time_slot_id INT DEFAULT NULL,
        booth_id INT DEFAULT NULL,
        status ENUM('confirmed','cancelled') DEFAULT 'confirmed',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (time_slot_id) REFERENCES time_slots(id) ON DELETE SET NULL,
        FOREIGN KEY (booth_id) REFERENCES booths(id) ON DELETE SET NULL,
        INDEX idx_event_booking (event_id, status)
    ) ENGINE=InnoDB;

    CREATE TABLE event_media (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        file_type ENUM('image','video') NOT NULL,
        sort_order INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
        INDEX idx_event_media_order (event_id, sort_order)
    ) ENGINE=InnoDB;

    CREATE TABLE sessions (
        id VARCHAR(128) PRIMARY KEY,
        data MEDIUMTEXT NOT NULL,
        last_access INT UNSIGNED NOT NULL,
        INDEX idx_last_access (last_access)
    ) ENGINE=InnoDB;
    ";

    // Execute multi-query
    if (!$conn->multi_query($sql)) {
        http_response_code(500);
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Table Creation Failed</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        </head>
        <body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 100vh;">
            <div class="card shadow-sm text-center p-5" style="max-width: 500px;">
                <i class="bi bi-exclamation-triangle text-danger" style="font-size: 3rem;"></i>
                <h3 class="mt-3 text-danger">Table Setup Failed</h3>
                <p class="text-muted">Unable to create the required database tables automatically. Please run the SQL manually.</p>
                <hr>
                <small class="text-muted">Error: <?php echo htmlspecialchars($conn->error); ?></small>
            </div>
        </body>
        </html>
        <?php
        exit;
    }

    // Flush multi-query results
    while ($conn->more_results()) {
        $conn->next_result();
        if ($result = $conn->store_result()) {
            $result->free();
        }
    }
}
?>