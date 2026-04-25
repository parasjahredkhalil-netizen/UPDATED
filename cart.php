<?php
session_start();
include "db.php";
include 'site_config.php';

$user_data = null;
if (isset($_SESSION['user'])) {
    $stmt = $conn->prepare("SELECT id, username, email, address FROM users WHERE username = ?");
    $stmt->bind_param("s", $_SESSION['user']);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    $user_id = $user_data['id'];
    $user_address = $user_data['address'] ?? '';
    $stmt->close();
}

$cart = $_SESSION['cart'] ?? [];
$errors = [];
$success = "";

// Fetch notifications for logged-in user (show both unread and read)
$notifications = [];
if (isset($_SESSION['user'])) {
    $notifStmt = $conn->prepare("SELECT id, order_id, message, status, created_at FROM order_notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $notifStmt->bind_param("i", $user_id);
    $notifStmt->execute();
    $notifResult = $notifStmt->get_result();
    while ($row = $notifResult->fetch_assoc()) {
        $notifications[] = $row;
    }
    $notifStmt->close();

    // Mark only unread notifications as read (keep history visible)
    if (!empty($notifications)) {
        $unreadIds = [];
        foreach ($notifications as $n) {
            if ($n['status'] === 'unread') {
                $unreadIds[] = $n['id'];
            }
        }
        if (!empty($unreadIds)) {
            $placeholders = implode(',', array_fill(0, count($unreadIds), '?'));
            $updateNotif = $conn->prepare("UPDATE order_notifications SET status = 'read' WHERE id IN ($placeholders)");
            $updateNotif->bind_param(str_repeat('i', count($unreadIds)), ...$unreadIds);
            $updateNotif->execute();
            $updateNotif->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['remove_id'])) {
        $remove_id = intval($_POST['remove_id']);
        if (isset($cart[$remove_id])) {
            unset($cart[$remove_id]);
            $_SESSION['cart'] = $cart;
        }
        header("Location: cart.php#cart-header");
        exit();
    }
    // Handle notification deletion
    if (isset($_POST['delete_notification_id'])) {
        $notif_id = intval($_POST['delete_notification_id']);
        if ($notif_id > 0 && isset($_SESSION['user'])) {
            $delStmt = $conn->prepare("DELETE FROM order_notifications WHERE id = ? AND user_id = ?");
            $delStmt->bind_param("ii", $notif_id, $user_id);
            $delStmt->execute();
            $delStmt->close();
        }
        header("Location: cart.php#cart-header");
        exit();
    }

    if (isset($_POST['place_order'])) {
        if (!isset($_SESSION['user'])) {
            $errors[] = "Please log in to place an order.";
        } elseif (empty($user_address)) {
            $errors[] = "Please add your delivery address in your <a href='profile.php'>profile</a> before placing an order.";
        } elseif (empty($cart)) {
            $errors[] = "Your cart is empty.";
        } elseif (empty($_POST['payment_method'])) {
            $errors[] = "Please select a payment method.";
        } else {
            $payment_method = $_POST['payment_method'];
            if (!in_array($payment_method, ['Cash', 'GCash', 'PayMaya'], true)) {
                $errors[] = "Invalid payment method selected.";
            } else {
                // Only require/upload receipt for GCash or PayMaya
                $receipt_image = null;
                if (in_array($payment_method, ['GCash', 'PayMaya'])) {
                    if (!isset($_FILES['receipt_image']) || $_FILES['receipt_image']['error'] === UPLOAD_ERR_NO_FILE) {
                        $errors[] = "Please upload a screenshot of your payment receipt for {$payment_method}.";
                    } else {
                        $file = $_FILES['receipt_image'];
                        if ($file['error'] !== UPLOAD_ERR_OK) {
                            $errors[] = "Error uploading receipt. Please try again.";
                        } else {
                            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                            $finfo = new finfo(FILEINFO_MIME_TYPE);
                            $mime_type = $finfo->file($file['tmp_name']);
                            
                            if (!in_array($mime_type, $allowed_types)) {
                                $errors[] = "Please upload a valid image file (JPEG, PNG, GIF, or WebP).";
                            } elseif ($file['size'] > 5 * 1024 * 1024) {
                                $errors[] = "Receipt image must be less than 5MB.";
                            } else {
                                $upload_dir = 'upload/receipts/';
                                if (!is_dir($upload_dir)) {
                                    mkdir($upload_dir, 0755, true);
                                }
                                $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                                $new_filename = 'receipt_' . $user_id . '_' . time() . '.' . $ext;
                                $target_path = $upload_dir . $new_filename;
                                if (move_uploaded_file($file['tmp_name'], $target_path)) {
                                    $receipt_image = $target_path;
                                } else {
                                    $errors[] = "Failed to save receipt image. Please try again.";
                                }
                            }
                        }
                    }
                }
                // For Cash, $receipt_image remains null and no error is added
                if (empty($errors)) {
            $conn->begin_transaction();
            try {
                $total = 0;
                $items = [];
                $selectStmt = $conn->prepare("SELECT name, stock, price FROM products WHERE productid = ? FOR UPDATE");

                foreach ($cart as $product_id => $item) {
                    $selectStmt->bind_param("i", $product_id);
                    $selectStmt->execute();
                    $product = $selectStmt->get_result()->fetch_assoc();

                    if (!$product) {
                        throw new Exception("Product not found: " . htmlspecialchars($item['name']));
                    }

                    $quantity = intval($item['quantity']);
                    if ($product['stock'] < $quantity) {
                        throw new Exception("Insufficient stock for {$product['name']}.");
                    }

                    $price = floatval($product['price']);
                    $lineTotal = $price * $quantity;
                    $total += $lineTotal;
                    $items[] = [
                        'product_id' => $product_id,
                        'quantity' => $quantity,
                        'price' => $price,
                    ];
                }

                $insertOrder = $conn->prepare("INSERT INTO orders (total, user_id, payment_method, receipt_image, status) VALUES (?, ?, ?, ?, 'Pending')");
                $insertOrder->bind_param("diss", $total, $user_id, $payment_method, $receipt_image);
                $insertOrder->execute();
                $order_id = $conn->insert_id;

                $insertItem = $conn->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
                $updateStock = $conn->prepare("UPDATE products SET stock = stock - ? WHERE productid = ?");

                foreach ($items as $itemData) {
                    $insertItem->bind_param("iiid", $order_id, $itemData['product_id'], $itemData['quantity'], $itemData['price']);
                    $insertItem->execute();

                    $updateStock->bind_param("ii", $itemData['quantity'], $itemData['product_id']);
                    $updateStock->execute();
                }

                $conn->commit();
                $_SESSION['cart'] = [];
                $cart = [];
                $success = "Order #{$order_id} placed successfully.";
            } catch (Exception $e) {
                $conn->rollback();
                $errors[] = $e->getMessage();
            }
            }
        }
    }
}
}

$cartCount = array_sum(array_column($cart, 'quantity'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Cart | <?= htmlspecialchars($settings['website_name']) ?></title>
    <link rel="stylesheet" href="common.css">
    <?php if (isset($site_css)): ?><style><?= $site_css ?></style><?php endif; ?>
</head>
<body>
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

        <div class="header-actions">
            <a href="Menu.php" class="login-btn">Back to Menu</a>
            <?php if (isset($_SESSION['user']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                <a href="admin.php" class="login-btn">Admin</a>
            <?php endif; ?>
            <?php if (isset($_SESSION['user'])): ?>
                <a href="profile.php" class="login-btn">Profile</a>
            <?php else: ?>
                <a href="login.php" class="login-btn">Log in/register</a>
            <?php endif; ?>
        </div>
    </header>

    <main id="cart-header" class="menu-container cart-container">
        <h2>Your Cart</h2>
        <p class="intro">Review your items before placing the order.</p>

        <?php if ($success): ?>
            <div class="message-box message-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if (!empty($notifications)): ?>
            <div class="notifications-banner">
                <h3>📢 Order Updates</h3>
                <ul class="notifications-list">
                    <?php foreach ($notifications as $notif): ?>
                        <li class="notification-item <?= $notif['status'] ?>">
                            <span class="notif-message"><?= htmlspecialchars($notif['message']) ?></span>
                            <span class="notif-time"><?= date('M d, h:i A', strtotime($notif['created_at'])) ?></span>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="delete_notification_id" value="<?= (int)$notif['id'] ?>">
                                <button type="submit" class="btn-delete-notif" title="Delete notification" onclick="return confirm('Delete this notification?');">✖</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="message-box message-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($cart)): ?>
            <p>Your cart is empty. Add items from the menu.</p>
        <?php else: ?>
            <div class="cart-product-list">
                <?php foreach ($cart as $item): ?>
                    <article class="cart-product-card">
                        <?php if (!empty($item['image'])): ?>
                            <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                        <?php else: ?>
                            <div class="cart-image-fallback">No image available</div>
                        <?php endif; ?>
                        <div class="cart-product-body">
                            <h3><?= htmlspecialchars($item['name']) ?></h3>
                            <p class="price">₱<?= number_format($item['price'], 2) ?></p>
                            <p><strong>Quantity:</strong> <?= (int)$item['quantity'] ?></p>
                            <p><strong>Subtotal:</strong> ₱<?= number_format($item['price'] * $item['quantity'], 2) ?></p>
                            <form method="POST">
                                <input type="hidden" name="remove_id" value="<?= (int)$item['productid'] ?>">
                                <button type="submit" class="btn-delete">Remove</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="cart-summary">
                <p><strong>Total Items:</strong> <?= $cartCount ?></p>
                <p><strong>Estimated Total:</strong> ₱<?= number_format(array_reduce($cart, fn($sum, $item) => $sum + ($item['price'] * $item['quantity']), 0), 2) ?></p>
                <form method="POST" enctype="multipart/form-data">
                    <div class="payment-method-selection">
                        <label><strong>Select Payment Method:</strong></label>
                        <div class="payment-options">
                            <label class="payment-option">
                                <input type="radio" name="payment_method" value="Cash" required onchange="toggleReceiptUpload('Cash')">
                                <span>Cash on Delivery</span>
                            </label>
                            <label class="payment-option">
                                <input type="radio" name="payment_method" value="GCash" onchange="toggleReceiptUpload('GCash')">
                                <span>GCash</span>
                            </label>
                            <label class="payment-option">
                                <input type="radio" name="payment_method" value="PayMaya" onchange="toggleReceiptUpload('PayMaya')">
                                <span>PayMaya</span>
                            </label>
                        </div>
                    </div>
                    <div id="receipt-upload-section" class="receipt-upload-section" style="display: none;">
                        <label><strong>Upload Payment Receipt:</strong></label>
                        <p class="receipt-instructions">Please upload a screenshot of your <?= isset($_POST['payment_method']) ? htmlspecialchars($_POST['payment_method']) : 'payment' ?> payment receipt.</p>
                        <input type="file" name="receipt_image" accept="image/jpeg,image/png,image/gif,image/webp" id="receipt-input">
                        <p class="file-info">Accepted formats: JPEG, PNG, GIF, WebP (Max 5MB)</p>
                    </div>
                    <button type="submit" name="place_order">Proceed to Checkout</button>
                </form>
            </div>
        <?php endif; ?>
    </main>

    <footer>
        <p>&copy; <?= date('Y') ?> <?= htmlspecialchars($settings['website_name']) ?> | <?= htmlspecialchars($settings['footer_tagline']) ?></p>
    </footer>
    <script>
        function toggleReceiptUpload(method) {
            var receiptSection = document.getElementById('receipt-upload-section');
            var receiptInput = document.getElementById('receipt-input');
            var instructions = receiptSection.querySelector('.receipt-instructions');
            
            if (method === 'Cash') {
                receiptSection.style.display = 'none';
                receiptInput.removeAttribute('required');
            } else {
                receiptSection.style.display = 'block';
                instructions.textContent = 'Please upload a screenshot of your ' + method + ' payment receipt.';
                receiptInput.setAttribute('required', 'required');
            }
        }
    </script>
</body>
</html>
