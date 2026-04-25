<?php
include 'db.php';

echo "=== ORDER_ITEMS TABLE STRUCTURE ===\n";
$result = $conn->query("DESCRIBE order_items");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . " | " . $row['Type'] . " | " . ($row['Key'] === 'PRI' ? 'PRIMARY KEY' : '') . "\n";
    }
} else {
    echo "Error: " . $conn->error . "\n";
}

echo "\n=== SAMPLE ORDER DATA ===\n";
$result = $conn->query("SELECT * FROM orders LIMIT 3");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        print_r($row);
    }
} else {
    echo "Error: " . $conn->error . "\n";
}
?>