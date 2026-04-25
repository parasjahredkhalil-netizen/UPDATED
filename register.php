<?php
session_start();
include "db.php";
include 'site_config.php';

// PHPMailer setup
require 'vendor/PHPMailer/Exception.php';
require 'vendor/PHPMailer/PHPMailer.php';
require 'vendor/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (isset($_POST['register'])) {
    // Verify CAPTCHA
    $recaptcha_secret = '6LfQUb8sAAAAAPFoZCSCsv5pJ7GHe8VgnQhQBY5a';
    $recaptcha_response = $_POST['g-recaptcha-response'];

    $url = 'https://www.google.com/recaptcha/api/siteverify';
    $data = array('secret' => $recaptcha_secret, 'response' => $recaptcha_response);

    $options = array(
        'http' => array(
            'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
            'method'  => 'POST',
            'content' => http_build_query($data),
        ),
    );

    $context  = stream_context_create($options);
    $result = file_get_contents($url, false, $context);

    if ($result === FALSE) {
        echo "CAPTCHA verification failed. Please try again.";
        exit();
    }

    $result = json_decode($result);
    if (!$result->success) {
        echo "CAPTCHA verification failed. Please try again.";
        exit();
    }

    $username = $_POST['username'];
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = "user"; // force user only

    $check = $conn->prepare("SELECT * FROM users WHERE username=? OR email=?");
    $check->bind_param("ss", $username, $email);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows > 0) {
        echo "Username or email already exists!";
    } else {
        // Generate verification code
        $code = rand(100000, 999999);
        
        // Store in session
        $_SESSION['pending_user'] = [
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'role' => $role,
            'address' => $_POST['address'],
            'code' => $code
        ];
        
        // Send email using PHPMailer

        $mail = new PHPMailer(true);

        try {
            //Server settings
            $mail->SMTPDebug = 0;                      //Enable verbose debug output
            $mail->isSMTP();                                            //Send using SMTP
            $mail->Host       = 'smtp.gmail.com';                     //Set the SMTP server to send through
            $mail->SMTPAuth   = true;                                   //Enable SMTP authentication
            $mail->Username   = 'brylepaulino04@gmail.com';                     //SMTP username
            $mail->Password   = 'lpuy usip djcf eurg';                               //SMTP password
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;            //Enable implicit TLS encryption
            $mail->Port       = 587;                                    //TCP port to connect to; use 587 if you have set `SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS`

            //Recipients
            $mail->setFrom('brylepaulino04@gmail.com', 'Community Bar & Cafe');
            $mail->addAddress($email);     //Add a recipient

            //Content
            $mail->isHTML(true);                                  //Set email format to HTML
            $mail->Subject = 'Email Verification Code';
            $mail->Body    = 'Your verification code is: <b>' . $code . '</b>';

            $mail->send();
            header("Location: verify.php");
            exit();
        } catch (Exception $e) {
            echo "Message could not be sent. Mailer Error: {$mail->ErrorInfo}";
        }
      }
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Register - <?= htmlspecialchars($settings['website_name']) ?></title>
  <link rel="stylesheet" href="common.css">
  <?php if (isset($site_css)): ?><style><?= $site_css ?></style><?php endif; ?>
  <script src="https://www.google.com/recaptcha/api.js" async defer></script>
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

  <div class="register-container">
    <h2>Register</h2>

    <form method="POST">
        <input type="text" name="username" placeholder="Username" required>
        <input type="email" name="email" placeholder="Email" required>
        <input type="password" name="password" placeholder="Password" required>
        <textarea name="address" placeholder="Delivery Address (optional)" rows="3"></textarea>
        <div class="g-recaptcha" data-sitekey="6LfQUb8sAAAAAOw_VdPenTXyMFNVM6ModiBMZRW-"></div>
        <button name="register">Register</button>
    </form>

    <p>Already have an account? <a href="login.php">Login</a></p>
    <p><a href="index.html">Back to Home</a></p>
  </div>

  <footer>
    <p>&copy; <?= date('Y') ?> <?= htmlspecialchars($settings['website_name']) ?> | <?= htmlspecialchars($settings['footer_tagline']) ?></p>
  </footer>
</body>
</html>
