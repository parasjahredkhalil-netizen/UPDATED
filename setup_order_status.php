<?php
// Run this file once via browser to add the status column
include 'db.php';

$result = $conn->query("DESCRIBE orders");
$hasStatus = false;
while ($row = $result->fetch_assoc()) {
    if ($row['Field'] === 'status') {
        $hasStatus = true;
        break;
    }
}

if (!$hasStatus) {
    $conn->query("ALTER TABLE orders ADD COLUMN status VARCHAR(50) DEFAULT 'Pending' AFTER payment_method");
    echo "Added 'status' column to orders table.<br>";
} else {
    echo "'status' column already exists.<br>";
}

// Add receipt_image column if not exists
$result = $conn->query("DESCRIBE orders");
$hasReceipt = false;
while ($row = $result->fetch_assoc()) {
    if ($row['Field'] === 'receipt_image') {
        $hasReceipt = true;
        break;
    }
}

if (!$hasReceipt) {
    $conn->query("ALTER TABLE orders ADD COLUMN receipt_image VARCHAR(255) DEFAULT NULL AFTER status");
    echo "Added 'receipt_image' column to orders table.<br>";
} else {
    echo "'receipt_image' column already exists.<br>";
}

// Create order_notifications table if not exists
$result = $conn->query("SHOW TABLES LIKE 'order_notifications'");
if ($result->num_rows === 0) {
    $conn->query("CREATE TABLE order_notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        user_id INT NOT NULL,
        message VARCHAR(255) NOT NULL,
        status VARCHAR(50) DEFAULT 'unread',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user (user_id),
        INDEX idx_order (order_id)
    )");
    echo "Created 'order_notifications' table.<br>";
} else {
    echo "'order_notifications' table already exists.<br>";
}

echo "Setup complete!";
?>