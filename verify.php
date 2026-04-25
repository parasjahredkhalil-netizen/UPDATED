<?php
session_start();
include "db.php";
include 'site_config.php';

if (!isset($_SESSION['pending_user'])) {
    header("Location: register.php");
    exit();
}

if (isset($_POST['verify'])) {
    $entered_code = $_POST['code'];
    $stored_code = $_SESSION['pending_user']['code'];
    
    if ($entered_code == $stored_code) {
        $user = $_SESSION['pending_user'];
        
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, address) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $user['username'], $user['email'], $user['password'], $user['role'], $user['address']);
        
        if ($stmt->execute()) {
            $_SESSION['user'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            unset($_SESSION['pending_user']);
            header("Location: index.html");
            exit();
        } else {
            echo "Registration failed. Please try again.";
        }
    } else {
        echo "Invalid verification code.";
    }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Verify Email - <?= htmlspecialchars($settings['website_name']) ?></title>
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
    <div class="header-actions"><a href="index.html" class="login-btn">Back to Home</a></div>
  </header>

  <div class="register-container">
    <h2>Verify Your Email</h2>
    <p>Enter the 6-digit code sent to your email.</p>

    <form method="POST">
        <input type="text" name="code" placeholder="Verification Code" required maxlength="6">
        <button name="verify">Verify</button>
    </form>

    <p><a href="register.php">Back to Register</a></p>
  </div>

  <footer>
    <p>&copy; <?= date('Y') ?> <?= htmlspecialchars($settings['website_name']) ?> | <?= htmlspecialchars($settings['footer_tagline']) ?></p>
  </footer>
</body>
</html>