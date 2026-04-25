<?php
session_start();
include 'site_config.php';

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

include "db.php";

$user = null;
$errors = [];
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $address = trim($_POST['address'] ?? '');

        if (empty($address)) {
            $errors[] = "Address is required.";
        } else {
            $stmt = $conn->prepare("UPDATE users SET address = ? WHERE username = ?");
            $stmt->bind_param("ss", $address, $_SESSION['user']);
            if ($stmt->execute()) {
                $success = "Profile updated successfully.";
            } else {
                $errors[] = "Failed to update profile.";
            }
            $stmt->close();
        }
    }
}

$stmt = $conn->prepare("SELECT username, email, role, address FROM users WHERE username = ?");
$stmt->bind_param("s", $_SESSION['user']);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Profile - <?= htmlspecialchars($settings['website_name']) ?></title>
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
      <a href="cart.php" class="login-btn">Cart</a>
      <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
        <a href="admin.php" class="login-btn">Admin</a>
      <?php endif; ?>
      <a href="logout.php" class="login-btn">Logout</a>
    </div>
  </header>

  <main class="profile-container">
    <h2>Your Profile</h2>

    <?php if (!empty($success)): ?>
      <div class="message-box message-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
      <div class="message-box message-error">
        <?php foreach ($errors as $error): ?>
          <p><?= htmlspecialchars($error) ?></p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="profile-info">
      <p><strong>Username:</strong> <?= htmlspecialchars($user['username']) ?></p>
      <p><strong>Email:</strong> <?= htmlspecialchars($user['email']) ?></p>
    </div>

    <form method="POST" class="profile-form">
      <label for="address">Delivery Address</label>
      <textarea name="address" id="address" required><?= htmlspecialchars($user['address'] ?? '') ?></textarea>
      <button type="submit" name="update_profile">Update Profile</button>
    </form>

    <div class="profile-note">
      <a href="logout.php" class="login-btn">Logout</a>
    </div>
  </main>

  <footer>
    <p>&copy; <?= date('Y') ?> <?= htmlspecialchars($settings['website_name']) ?> | <?= htmlspecialchars($settings['footer_tagline']) ?></p>
  </footer>
</body>
</html>