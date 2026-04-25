<?php
include 'db.php';

echo "=== ORDER_NOTIFICATIONS TABLE STRUCTURE ===\n";
$result = $conn->query("DESCRIBE order_notifications");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . " | " . $row['Type'] . "\n";
    }
} else {
    echo "Error: " . $conn->error . "\n";
}

echo "\n=== SAMPLE NOTIFICATIONS ===\n";
$result = $conn->query("SELECT * FROM order_notifications LIMIT 5");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        print_r($row);
    }
} else {
    echo "Error: " . $conn->error . "\n";
}
?>