<?php
include 'db.php';

$result = $conn->query("DESCRIBE orders");
echo "=== ORDERS TABLE STRUCTURE ===\n";
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . " | " . $row['Type'] . " | " . ($row['Key'] === 'PRI' ? 'PRIMARY KEY' : '') . "\n";
    }
} else {
    echo "Error: " . $conn->error . "\n";
}

// Also check if table exists
$result = $conn->query("SHOW TABLES LIKE 'orders'");
echo "\n=== TABLE EXISTS ===\n";
echo ($result->num_rows > 0) ? "Yes" : "No";
echo "\n";
?>