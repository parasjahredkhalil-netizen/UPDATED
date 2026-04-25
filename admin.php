<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

include "db.php";
include "site_config.php";

$categories = [
    'Sandwiches',
    'Snacks & Sides',
    'Meals',
    'Cold Coffee',
    'Cold Drinks'
];

$errors = [];
$success = "";
$flash = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_product'])) {
        $name = trim($_POST['name'] ?? '');
        $price = trim($_POST['price'] ?? '');
        $stock = trim($_POST['stock'] ?? '');
        $image = trim($_POST['image'] ?? '');
        $category = trim($_POST['category'] ?? '');

        if ($name === '') {
            $errors[] = "Product name is required.";
        }
        if ($category === '' || !in_array($category, $categories, true)) {
            $errors[] = "Please choose a valid category.";
        }

        if ($price === '' || !is_numeric($price) || floatval($price) < 0) {
            $errors[] = "Enter a valid price.";
        }

        if ($stock === '' || !is_numeric($stock) || intval($stock) < 0) {
            $errors[] = "Enter a valid stock quantity.";
        }

        if (empty($errors)) {
            $stmt = $conn->prepare("INSERT INTO products (name, price, stock, image, category) VALUES (?, ?, ?, ?, ?)");
            $priceValue = number_format(floatval($price), 2, '.', '');
            $stockValue = intval($stock);
            $stmt->bind_param("sdiss", $name, $priceValue, $stockValue, $image, $category);

            if ($stmt->execute()) {
                $_SESSION['flash_message'] = "Product added successfully.";
                $stmt->close();
                header("Location: admin.php#add-product");
                exit();
            } else {
                $errors[] = "Unable to add product. Please try again.";
            }
            $stmt->close();
        }
    }

    if (isset($_POST['update_product'])) {
        $productId = intval($_POST['product_id'] ?? 0);
        $price = trim($_POST['price'] ?? '');
        $stock = trim($_POST['stock'] ?? '');
        $image = trim($_POST['image'] ?? '');

        if ($productId <= 0) {
            $errors[] = "Invalid product selected.";
        }

        if ($price === '' || !is_numeric($price) || floatval($price) < 0) {
            $errors[] = "Enter a valid price.";
        }

        if ($stock === '' || !is_numeric($stock) || intval($stock) < 0) {
            $errors[] = "Enter a valid stock quantity.";
        }

        if (empty($errors)) {
            $priceValue = number_format(floatval($price), 2, '.', '');
            $stockValue = intval($stock);
            $stmt = $conn->prepare("UPDATE products SET price = ?, image = ?, stock = ? WHERE productid = ?");
            $stmt->bind_param("dsii", $priceValue, $image, $stockValue, $productId);
            if ($stmt->execute()) {
                $_SESSION['flash_message'] = "Product updated successfully.";
                $stmt->close();
                header("Location: admin.php#current-products");
                exit();
            } else {
                $errors[] = "Unable to update product. Please try again.";
            }
            $stmt->close();
        }
    }

    if (isset($_POST['delete_product'])) {
        $productId = intval($_POST['product_id'] ?? 0);

        if ($productId <= 0) {
            $errors[] = "Invalid product selected.";
        } else {
            $stmt = $conn->prepare("DELETE FROM products WHERE productid = ?");
            $stmt->bind_param("i", $productId);
            if ($stmt->execute()) {
                $_SESSION['flash_message'] = "Product deleted successfully.";
                $stmt->close();
                header("Location: admin.php#current-products");
                exit();
            } else {
                $errors[] = "Unable to delete product. Please try again.";
            }
            $stmt->close();
        }
    }

    // Update order status
    if (isset($_POST['update_order_status'])) {
        $orderId = intval($_POST['order_id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';
        $validStatuses = ['Pending', 'Preparing', 'Out for Delivery', 'Delivered', 'Cancelled'];

        if ($orderId <= 0) {
            $errors[] = "Invalid order selected.";
        } elseif (!in_array($newStatus, $validStatuses, true)) {
            $errors[] = "Invalid status selected.";
        } else {
            // Use 'id' instead of 'order_id' based on database schema
            $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->bind_param("si", $newStatus, $orderId);
            if ($stmt->execute()) {
                // Get user_id for this order to create notification
                $userResult = $conn->prepare("SELECT user_id FROM orders WHERE id = ?");
                $userResult->bind_param("i", $orderId);
                $userResult->execute();
                $userRow = $userResult->get_result()->fetch_assoc();
                $userResult->close();

                if ($userRow) {
                    $notificationMsg = "";
                    if ($newStatus === 'Preparing') {
                        $notificationMsg = "Your order #{$orderId} is now being prepared.";
                    } elseif ($newStatus === 'Out for Delivery') {
                        $notificationMsg = "Your order #{$orderId} is out for delivery!";
                    } elseif ($newStatus === 'Delivered') {
                        $notificationMsg = "Your order #{$orderId} has been delivered. Thank you!";
                    } elseif ($newStatus === 'Cancelled') {
                        $notificationMsg = "Your order #{$orderId} has been cancelled.";
                    }

                    if (!empty($notificationMsg)) {
                        $notifStmt = $conn->prepare("INSERT INTO order_notifications (order_id, user_id, message, status) VALUES (?, ?, ?, 'unread')");
                        $notifStmt->bind_param("iis", $orderId, $userRow['user_id'], $notificationMsg);
                        $notifStmt->execute();
                        $notifStmt->close();
                    }
                }

                $_SESSION['flash_message'] = "Order #{$orderId} status updated to {$newStatus}.";
                $stmt->close();
                header("Location: admin.php#orders");
                exit();
            } else {
                $errors[] = "Unable to update order status.";
            }
            $stmt->close();
        }
    }
}

$products = [];
$result = $conn->query("SELECT * FROM products ORDER BY name");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

$totalProducts = count($products);
$totalStock = 0;
$lowStockCount = 0;
$productCountByCategory = [];
$stockByCategory = [];
$mostExpensive = null;
$cheapest = null;

foreach ($products as $product) {
    $stock = intval($product['stock']);
    $price = floatval($product['price']);
    $category = $product['category'];

    $totalStock += $stock;
    if ($stock <= 5) {
        $lowStockCount++;
    }

    if (!isset($productCountByCategory[$category])) {
        $productCountByCategory[$category] = 0;
        $stockByCategory[$category] = 0;
    }
    $productCountByCategory[$category]++;
    $stockByCategory[$category] += $stock;

    if ($mostExpensive === null || $price > floatval($mostExpensive['price'])) {
        $mostExpensive = $product;
    }
    if ($cheapest === null || $price < floatval($cheapest['price'])) {
        $cheapest = $product;
    }
}

$topSellingProduct = null;
$leastSellingProduct = null;
$topSellingQuery = "SELECT p.productid, p.name, SUM(oi.quantity) AS total_quantity FROM order_items oi JOIN products p ON oi.product_id = p.productid GROUP BY p.productid ORDER BY total_quantity DESC LIMIT 1";
$leastSellingQuery = "SELECT p.productid, p.name, SUM(oi.quantity) AS total_quantity FROM order_items oi JOIN products p ON oi.product_id = p.productid GROUP BY p.productid ORDER BY total_quantity ASC LIMIT 1";

// Top 10 selling products for expanded analytics
$topTenProducts = [];
$topTenQuery = "SELECT p.productid, p.name, SUM(oi.quantity) AS total_quantity FROM order_items oi JOIN products p ON oi.product_id = p.productid GROUP BY p.productid ORDER BY total_quantity DESC LIMIT 10";

if ($result = $conn->query($topSellingQuery)) {
    $topSellingProduct = $result->fetch_assoc();
}
if ($result = $conn->query($leastSellingQuery)) {
    $leastSellingProduct = $result->fetch_assoc();
}
if ($result = $conn->query($topTenQuery)) {
  while ($row = $result->fetch_assoc()) {
    $topTenProducts[] = $row;
  }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Admin Panel - Community Bar & Cafe</title>
  <link rel="stylesheet" href="common.css">
  <?php if (isset($site_css)): ?><style><?= $site_css ?></style><?php endif; ?>
</head>
<body class="admin-page">
  <header>
    <div class="Logo">
      <?php if (!empty($settings['logo_path'])): ?>
        <img src="<?= htmlspecialchars($settings['logo_path']) ?>" alt="<?= htmlspecialchars($settings['website_name']) ?> Logo">
      <?php endif; ?>
      <h1><?= htmlspecialchars($settings['website_name']) ?></h1>
    </div>
    <nav class="navbar">
      <ul>
        <li><a href="index.html">Home</a></li>
        <li><a href="Menu.php">Menu</a></li>
        <li><a href="about.html">About Us</a></li>
        <li><a href="gallery.html">Gallery</a></li>
        <li><a href="Visit_us.html">Visit us</a></li>
        <li><a href="contact.html">Contact</a></li>
      </ul>
    </nav>
    <div class="admin-logout-container">
      <a href="site_settings.php" class="login-btn">Site Settings</a>
      <a href="logout.php" class="login-btn">Logout</a>
    </div>
  </header>

  <main class="admin-container">
    <div class="admin-header">
      <h1>Admin Dashboard</h1>
      <p>Welcome Admin, <strong><?= htmlspecialchars($_SESSION['user']) ?></strong></p>
    </div>

    <?php if (!empty($flash)): ?>
      <div class="message-box message-success"><?= htmlspecialchars($flash) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
      <div class="message-box message-error">
        <?php foreach ($errors as $error): ?>
          <p><?= htmlspecialchars($error) ?></p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="admin-panels">
      <section id="add-product" class="admin-panel">
        <h2>Add Product</h2>
        <form method="POST">
          <label>
            Product name
            <input type="text" name="name" required>
          </label>
          <label>
            Category
            <select name="category" required>
              <option value="">Select a category</option>
              <?php foreach ($categories as $categoryOption): ?>
                <option value="<?= htmlspecialchars($categoryOption) ?>"><?= htmlspecialchars($categoryOption) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>
            Price
            <input type="number" name="price" step="0.01" min="0" required>
          </label>
          <label>
            Stock quantity
            <input type="number" name="stock" min="0" value="0" required>
          </label>
          <label>
            Image path
            <input type="text" name="image" placeholder="upload/coffee.jpg">
          </label>
          <button type="submit" name="add_product">Add Product</button>
        </form>
      </section>

      <section class="admin-panel">
        <h2>Menu Analytics</h2>
        <div class="analytics-grid">
          <div class="analytics-card">
            <p>Total products</p>
            <strong><?= $totalProducts ?></strong>
          </div>
          <div class="analytics-card">
            <p>Total inventory</p>
            <strong><?= $totalStock ?></strong>
          </div>
          <div class="analytics-card">
            <p>Low stock items</p>
            <strong><?= $lowStockCount ?></strong>
          </div>
          <div class="analytics-card">
            <p>Categories</p>
            <strong><?= count($productCountByCategory) ?></strong>
          </div>
        </div>
        <div class="analytics-summary">
          <p><strong>Most expensive item:</strong> <?= $mostExpensive ? htmlspecialchars($mostExpensive['name']) . ' (₱' . number_format($mostExpensive['price'], 2) . ')' : 'N/A' ?></p>
          <p><strong>Cheapest item:</strong> <?= $cheapest ? htmlspecialchars($cheapest['name']) . ' (₱' . number_format($cheapest['price'], 2) . ')' : 'N/A' ?></p>
          <p><strong>Top selling product:</strong> <?= $topSellingProduct ? htmlspecialchars($topSellingProduct['name']) . ' (' . intval($topSellingProduct['total_quantity']) . ' sold)' : 'N/A' ?></p>
          <p><strong>Least selling product:</strong> <?= $leastSellingProduct ? htmlspecialchars($leastSellingProduct['name']) . ' (' . intval($leastSellingProduct['total_quantity']) . ' sold)' : 'N/A' ?></p>
        </div>
        <div class="analytics-table">
          <table>
            <thead>
              <tr>
                <th>Category</th>
                <th>Products</th>
                <th>Total Stock</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($productCountByCategory as $category => $count): ?>
                <tr>
                  <td><?= htmlspecialchars($category) ?></td>
                  <td><?= $count ?></td>
                  <td><?= $stockByCategory[$category] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <!-- Expandable Top 10 Analytics -->
        <div style="margin-top:1.25rem;">
          <button id="toggle-top10" class="btn-preset-load">Show Top 10 Sold</button>
          <div id="top10-panel" style="display:none; margin-top:0.75rem;">
            <div style="overflow-x:auto;">
              <table class="top10-table">
                <thead>
                  <tr><th>#</th><th>Product</th><th>Quantity Sold</th></tr>
                </thead>
                <tbody>
                <?php if (empty($topTenProducts)): ?>
                  <tr><td colspan="3">No sales data available.</td></tr>
                <?php else: ?>
                  <?php $rank = 1; foreach ($topTenProducts as $p): ?>
                    <tr>
                      <td><?= $rank++ ?></td>
                      <td><?= htmlspecialchars($p['name']) ?></td>
                      <td><?= intval($p['total_quantity']) ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <section id="current-products" class="admin-panel">
        <h2>Current Products</h2>
        <div class="product-table">
          <table>
            <thead>
              <tr>
                <th>Image</th>
                <th>Name</th>
                <th>Category</th>
                <th>Price</th>
                <th>Stock</th>
                <th>Edit</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($products)): ?>
                <tr><td colspan="6">No products found.</td></tr>
              <?php else: ?>
                <?php foreach ($products as $product): ?>
                  <tr>
                    <td>
                      <?php if (!empty($product['image'])): ?>
                        <img src="<?= htmlspecialchars($product['image']) ?>" alt="<?= htmlspecialchars($product['name']) ?>">
                      <?php else: ?>
                        <span class="no-image">No image</span>
                      <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($product['name']) ?></td>
                    <td><?= htmlspecialchars($product['category']) ?></td>
                    <td>₱<?= number_format($product['price'], 2) ?></td>
                    <td><?= (int)$product['stock'] ?></td>
                    <td>
                      <form method="POST" class="table-form">
                        <input type="hidden" name="product_id" value="<?= (int)$product['productid'] ?>">
                        <input type="number" name="price" value="<?= number_format($product['price'], 2) ?>" step="0.01" min="0" required placeholder="Price">
                        <input type="text" name="image" value="<?= htmlspecialchars($product['image']) ?>" placeholder="Image path">
                        <input type="number" name="stock" value="<?= (int)$product['stock'] ?>" min="0" required>
                        <button type="submit" name="update_product">Save</button>
                        <button type="submit" name="delete_product" class="btn-delete" onclick="return confirm('Are you sure you want to delete this product? This cannot be undone.');">Delete</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section id="orders" class="admin-panel">
        <h2>Recent Orders</h2>
        <?php
        $orders = [];
        
        // Use 'id' as the column name (not 'order_id') based on database schema
        $columnName = 'id';
        
        // Build query with correct column name
        $ordersQuery = "SELECT {$columnName}, user_id, total, status, payment_method, receipt_image, created_at 
                       FROM orders  
                       ORDER BY created_at DESC 
                       LIMIT 20";
        $ordersResult = $conn->query($ordersQuery);
        
        if ($ordersResult) {
            while ($row = $ordersResult->fetch_assoc()) {
                // Normalize order_id column name for consistent usage
                $row['order_id'] = $row['id'] ?? null;
                $orders[] = $row;
            }
        }
        
        // Get user details for each order
        foreach ($orders as &$order) {
            $userStmt = $conn->prepare("SELECT username, email, address FROM users WHERE id = ?");
            $userStmt->bind_param("i", $order['user_id']);
            $userStmt->execute();
            $userResult = $userStmt->get_result()->fetch_assoc();
            $userStmt->close();
            if ($userResult) {
                $order['username'] = $userResult['username'];
                $order['email'] = $userResult['email'];
                $order['address'] = $userResult['address'];
            }
        }
        ?>
        <div class="orders-table">
          <table>
            <thead>
              <tr>
                <th>User</th>
                <th>Customer</th>
                <th>Email</th>
                <th>Delivery Address</th>
                <th>Items</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Receipt</th>
                <th>Status</th>
                <th>Date</th>
                <th>Update Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($orders)): ?>
                <tr><td colspan="11">No orders found.</td></tr>
              <?php else: ?>
                <?php foreach ($orders as $order): ?>
                  <?php
                  $orderItemsQuery = "SELECT oi.quantity, p.name, oi.price FROM order_items oi JOIN products p ON oi.product_id = p.productid WHERE oi.order_id = ?";
                  $stmt = $conn->prepare($orderItemsQuery);
                  $stmt->bind_param("i", $order['order_id']);
                  $stmt->execute();
                  $itemsResult = $stmt->get_result();
                  $orderItems = [];
                  while ($itemRow = $itemsResult->fetch_assoc()) {
                      $orderItems[] = $itemRow;
                  }
                  $stmt->close();
                  ?>
                  <tr>
                    <td><?= htmlspecialchars($order['username']) ?> (ID: <?= (int)$order['user_id'] ?>)</td>
                    <td><?= htmlspecialchars($order['username']) ?></td>
                    <td><?= htmlspecialchars($order['email']) ?></td>
                    <td><?= htmlspecialchars($order['address'] ?? 'N/A') ?></td>
                    <td>
                      <ul class="order-items-list">
                        <?php foreach ($orderItems as $oi): ?>
                          <li><?= htmlspecialchars($oi['name']) ?> x<?= (int)$oi['quantity'] ?> (₱<?= number_format($oi['price'], 2) ?>)</li>
                        <?php endforeach; ?>
                      </ul>
                    </td>
                    <td>₱<?= number_format($order['total'], 2) ?></td>
                    <td><?= htmlspecialchars($order['payment_method'] ?? 'N/A') ?></td>
                    <td>
                      <?php if (!empty($order['receipt_image'])): ?>
                        <a href="<?= htmlspecialchars($order['receipt_image']) ?>" target="_blank" class="receipt-view-btn">View Receipt</a>
                      <?php else: ?>
                        <span class="no-receipt">Cash on Delivery</span>
                      <?php endif; ?>
                    </td>
                    <td><span class="status-badge status-<?= strtolower(str_replace(' ', '-', $order['status'] ?? 'pending')) ?>"><?= htmlspecialchars($order['status'] ?? 'Pending') ?></span></td>
                    <td><?= date('M d, Y h:i A', strtotime($order['created_at'])) ?></td>
                    <td>
                      <form method="POST" class="status-update-form">
                        <input type="hidden" name="order_id" value="<?= (int)$order['order_id'] ?>">
                        <select name="status">
                          <option value="Pending" <?= ($order['status'] ?? 'Pending') === 'Pending' ? 'selected' : '' ?>>Pending</option>
                          <option value="Preparing" <?= ($order['status'] ?? 'Pending') === 'Preparing' ? 'selected' : '' ?>>Preparing</option>
                          <option value="Out for Delivery" <?= ($order['status'] ?? 'Pending') === 'Out for Delivery' ? 'selected' : '' ?>>Out for Delivery</option>
                          <option value="Delivered" <?= ($order['status'] ?? 'Pending') === 'Delivered' ? 'selected' : '' ?>>Delivered</option>
                          <option value="Cancelled" <?= ($order['status'] ?? 'Pending') === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                        <button type="submit" name="update_order_status">Update</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>

  <footer>
    <p>&copy; 2025 Community Bar & Café | Your All-Day Hangout</p>
  </footer>
  <script>
    (function(){
      var btn = document.getElementById('toggle-top10');
      var panel = document.getElementById('top10-panel');
      if (!btn || !panel) return;
      btn.addEventListener('click', function(){
        var showing = panel.style.display !== 'none';
        panel.style.display = showing ? 'none' : 'block';
        btn.textContent = showing ? 'Show Top 10 Sold' : 'Hide Top 10 Sold';
      });
    })();
  </script>
</body>
</html>
