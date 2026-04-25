<?php session_start(); include 'site_config.php'; ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Login/Register - <?= htmlspecialchars($settings['website_name']) ?></title>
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
      <?php $cartCount = isset($_SESSION['cart']) ? array_sum(array_column($_SESSION['cart'], 'quantity')) : 0; ?>
      <a href="cart.php" class="login-btn cart-btn">Cart<?php if ($cartCount > 0): ?><span class="cart-badge"><?= $cartCount ?></span><?php endif; ?></a>
      <a href="index.html" class="login-btn">Back to Home</a>
    </div>
  </header>

  <div class="login-container">
    <h2>Login</h2>

    <form method="POST">
        <input type="text" name="username" placeholder="Username" required>
        <input type="password" name="password" placeholder="Password" required>
        <button name="login">Login</button>
    </form>

    <p>No account? <a href="register.php">Register</a></p>
    <p><a href="index.html">Back to Home</a></p>
  </div>

  <footer>
    <p>&copy; <?= date('Y') ?> <?= htmlspecialchars($settings['website_name']) ?> | <?= htmlspecialchars($settings['footer_tagline']) ?></p>
  </footer>
</body>
</html>
<?php
include "db.php";

if (isset($_POST['login'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT * FROM users WHERE username=?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $user = $result->fetch_assoc();

        if (password_verify($password, $user['password'])) {

            $_SESSION['user'] = $user['username'];
            $_SESSION['role'] = $user['role'];

            // 🔥 REDIRECTION BASED ON ROLE
            if ($user['role'] == 'admin') {
                header("Location: admin.php");
            } else {
                header("Location: index.html");
            }
            exit();

        } else {
            echo "Wrong password!";
        }
    } else {
        echo "User not found!";
    }
}
?>