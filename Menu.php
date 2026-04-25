<?php
session_start();
include "db.php";
include "site_config.php";
include_once "ai_recommender.php";

$flash = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);
$errors = [];

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    if (!isset($_SESSION['user'])) {
        $errors[] = "Please log in first to add items to your cart.";
    } else {
        $product_id = intval($_POST['product_id']);
        $quantity = max(1, intval($_POST['quantity']));

        $stmt = $conn->prepare("SELECT productid, name, price, stock, image FROM products WHERE productid = ? LIMIT 1");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $product = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$product) {
            $errors[] = "Product not found.";
        } elseif ($product['stock'] <= 0) {
            $errors[] = "Sorry, {$product['name']} is out of stock.";
        } elseif ($quantity > $product['stock']) {
            $errors[] = "Only {$product['stock']} left for {$product['name']}.";
        } else {
            $cart =& $_SESSION['cart'];
            if (!isset($cart[$product_id])) {
                $cart[$product_id] = [
                    'productid' => $product['productid'],
                    'name' => $product['name'],
                    'price' => $product['price'],
                    'quantity' => $quantity,
                    'image' => $product['image'],
                ];
            } else {
                $cart[$product_id]['quantity'] = min($product['stock'], $cart[$product_id]['quantity'] + $quantity);
            }

            $_SESSION['flash_message'] = "Added {$quantity} × {$product['name']} to your cart.";
            header("Location: Menu.php#menu-header");
            exit();
        }
    }
}

$categories = [
    'Sandwiches',
    'Snacks & Sides',
    'Meals',
    'Cold Coffee',
    'Cold Drinks'
];

$selectedCategory = isset($_GET['category']) ? $_GET['category'] : 'All';

$products = [];
$result = $conn->query("SELECT * FROM products ORDER BY FIELD(category, 'Sandwiches', 'Snacks & Sides', 'Meals', 'Cold Coffee', 'Cold Drinks'), name");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
        if (!in_array($row['category'], $categories, true)) {
            $categories[] = $row['category'];
        }
    }
}

$groupedProducts = array_fill_keys($categories, []);
foreach ($products as $product) {
    $groupedProducts[$product['category']][] = $product;
}

$aiRecommendations = [];
$recommendationSource = "none";
if (isset($_SESSION['user'])) {
    if (class_exists('AIRecommender')) {
        $recommender = new AIRecommender();
        if ($recommender->isAPIAvailable()) {
            // Cache user ID in session to avoid repeated database lookups
            if (!isset($_SESSION['user_id'])) {
                $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
                $stmt->bind_param("s", $_SESSION['user']);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($user) {
                    $_SESSION['user_id'] = $user['id'];
                }
            }

            if (isset($_SESSION['user_id'])) {
                $aiRecommendations = $recommender->getRecommendations($_SESSION['user_id'], $conn);
                $recommendationSource = "personalized";
            } else {
                $aiRecommendations = $recommender->getSimpleRecommendations();
                $recommendationSource = "time_based";
            }
        } else {
            $aiRecommendations = $recommender->getSimpleRecommendations();
            $recommendationSource = "time_based";
        }
    }

    if (empty($aiRecommendations)) {
        $hour = (int)date('H');
        if ($hour >= 5 && $hour < 12) {
            $aiRecommendations = ['Bacon Sandwich', 'Iced Americano', 'French Fries'];
            $recommendationSource = "morning_picks";
        } elseif ($hour >= 12 && $hour < 18) {
            $aiRecommendations = ['Iced Spanish Latte', 'Beef Quesadilla', 'Nachos and Cheese'];
            $recommendationSource = "afternoon_favorites";
        } else {
            $aiRecommendations = ['Smoked Bacon Carbonara', 'Iced Caramel Macchiato', 'Mango Shake'];
            $recommendationSource = "evening_specials";
        }
    }
}

$recommendedProducts = [];
if (!empty($aiRecommendations)) {
    // Build efficient lookup maps for product name matching (case-insensitive)
    $productsByNameLower = [];
    $productsWithTokens = [];
    
    foreach ($products as $product) {
        $nameLower = mb_strtolower($product['name']);
        $productsByNameLower[$nameLower] = $product;
        
        // Pre-split product name into tokens for faster token matching
        $tokens = preg_split('/\s+/', $nameLower, -1, PREG_SPLIT_NO_EMPTY);
        $productsWithTokens[$nameLower] = ['product' => $product, 'tokens' => $tokens];
    }
    
    // Match recommendations efficiently
    $matchedIds = [];
    foreach ($aiRecommendations as $recommendation) {
        $recLower = mb_strtolower($recommendation);
        
        // Direct name match
        if (isset($productsByNameLower[$recLower])) {
            $id = $productsByNameLower[$recLower]['productid'];
            if (!isset($matchedIds[$id])) {
                $recommendedProducts[] = $productsByNameLower[$recLower];
                $matchedIds[$id] = true;
            }
            continue;
        }
        
        // Substring match (recommendation in product name or vice versa)
        $foundMatch = false;
        foreach ($productsByNameLower as $nameLower => $product) {
            if (!isset($matchedIds[$product['productid']])) {
                if (strpos($nameLower, $recLower) !== false || strpos($recLower, $nameLower) !== false) {
                    $recommendedProducts[] = $product;
                    $matchedIds[$product['productid']] = true;
                    $foundMatch = true;
                    break;
                }
            }
        }
        
        if ($foundMatch) continue;
        
        // Token-based match (all recommendation tokens in product name)
        $recTokens = preg_split('/\s+/', $recLower, -1, PREG_SPLIT_NO_EMPTY);
        if (count($recTokens) > 1) {
            foreach ($productsWithTokens as $nameLower => $data) {
                if (!isset($matchedIds[$data['product']['productid']])) {
                    $allTokensFound = true;
                    foreach ($recTokens as $token) {
                        if (!in_array($token, $data['tokens'], true)) {
                            $allTokensFound = false;
                            break;
                        }
                    }
                    if ($allTokensFound) {
                        $recommendedProducts[] = $data['product'];
                        $matchedIds[$data['product']['productid']] = true;
                        break;
                    }
                }
            }
        }
    }
}
$recommendedProductIds = array_column($recommendedProducts, 'productid');

$cartCount = array_sum(array_column($_SESSION['cart'], 'quantity'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu | Community Café</title>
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
                <li><a href="Menu.php" class="active">Menu</a></li>
                <li><a href="about.html">About Us</a></li>
                <li><a href="gallery.html">Gallery</a></li>
                <li><a href="Visit_us.html">Visit us</a></li>
                <li><a href="contact.html">Contact</a></li>
            </ul>
        </nav>
        <div class="header-actions">
            <a href="cart.php" class="login-btn cart-btn">Cart</a>
            <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                <a href="admin.php" class="login-btn">Admin</a>
            <?php endif; ?>
            <?php if (isset($_SESSION['user'])): ?>
                <a href="profile.php" class="login-btn">Profile</a>
            <?php else: ?>
                <a href="login.php" class="login-btn">Log in/register</a>
            <?php endif; ?>
        </div>
    </header>
    <main id="menu-header" class="menu-container">
        <h2>Order from our Menu</h2>
        <p class="intro">Choose your favorites, then place your order. Out-of-stock items are grayed out automatically.</p>

        <?php if ($flash): ?>
            <div class="message-box message-success"><?= htmlspecialchars($flash) ?></div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="message-box message-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($recommendedProducts) && isset($_SESSION['user'])): ?>
            <section class="ai-recommendations">
                <h2>
                    <span>Recommended for You</span>
                    <span class="ai-badge">AI Powered</span>
                </h2>
                <p>
                    <?php
                    $messages = [
                        'morning_picks' => 'Perfect picks for your morning!',
                        'afternoon_favorites' => 'Our afternoon favorites just for you!',
                        'evening_specials' => 'Great evening choices based on what you love!',
                        'personalized' => 'Based on your order history and preferences',
                        'time_based' => 'Recommended for this time of day'
                    ];
                    echo $messages[$recommendationSource] ?? 'Specially picked for you!';
                    ?>
                </p>
                <div class="ai-product-grid">
                    <?php foreach ($recommendedProducts as $product): ?>
                        <?php $disabled = $product['stock'] <= 0; ?>
                        <article class="ai-product-card">
                            <?php if (!empty($product['image'])): ?>
                                <img src="<?= htmlspecialchars($product['image']) ?>" alt="<?= htmlspecialchars($product['name']) ?>">
                            <?php else: ?>
                                <div class="image-fallback">No image available</div>
                            <?php endif; ?>
                            <div class="card-body">
                                <h3><?= htmlspecialchars($product['name']) ?></h3>
                                <p class="price">₱<?= number_format($product['price'], 2) ?></p>
                                <p><strong>Stock:</strong> <?= (int)$product['stock'] ?></p>
                                <?php if (!isset($_SESSION['user'])): ?>
                                    <p>Please <a href="login.php">log in</a> to add items to your cart.</p>
                                <?php else: ?>
                                    <form method="POST">
                                        <input type="hidden" name="product_id" value="<?= (int)$product['productid'] ?>">
                                        <label>
                                            Quantity
                                            <input type="number" name="quantity" min="1" max="<?= (int)$product['stock'] ?>" value="1" <?= $disabled ? 'disabled' : '' ?>>
                                        </label>
                                        <button type="submit" name="add_to_cart" <?= $disabled ? 'disabled' : '' ?>>Add to Cart</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <div class="page-inner">
            <aside class="category-sidebar">
                <h3>Categories</h3>
                <a href="Menu.php" class="<?= $selectedCategory === 'All' ? 'active' : '' ?>">All Products</a>
                <?php foreach ($categories as $category): ?>
                    <a href="Menu.php?category=<?= urlencode($category) ?>" class="<?= $selectedCategory === $category ? 'active' : '' ?>"><?= htmlspecialchars($category) ?> </a>
                <?php endforeach; ?>
            </aside>

            <section class="category-groups">
                <?php foreach ($categories as $category): ?>
                    <?php if ($selectedCategory !== 'All' && $selectedCategory !== $category) continue; ?>
                    <section id="<?= htmlspecialchars(str_replace(' ', '-', strtolower($category))) ?>" class="category-section">
                        <h2><?= htmlspecialchars($category) ?></h2>
                        <?php if (empty($groupedProducts[$category])): ?>
                            <p>No products available in this category yet.</p>
                        <?php else: ?>
                            <div class="product-list">
                                <?php foreach ($groupedProducts[$category] as $product): ?>
                                    <?php $disabled = $product['stock'] <= 0; ?>
                                    <?php $isRecommended = in_array($product['productid'], $recommendedProductIds, true); ?>
                                    <article class="product-card<?= $disabled ? ' disabled' : '' ?><?= $isRecommended ? ' recommended' : '' ?>">
                                        <?php if (!empty($product['image'])): ?>
                                            <img src="<?= htmlspecialchars($product['image']) ?>" alt="<?= htmlspecialchars($product['name']) ?>">
                                        <?php else: ?>
                                            <div class="image-fallback">No image available</div>
                                        <?php endif; ?>
                                        <div class="product-card-body">
                                            <div class="product-card-title-row">
                                                <h3><?= htmlspecialchars($product['name']) ?></h3>
                                                <div class="recommended-meta">
                                                    <?php if ($isRecommended): ?>
                                                        <img src="graphics/recommended.png" alt="" class="recommended-icon">
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <p class="price">₱<?= number_format($product['price'], 2) ?></p>
                                            <p><strong>Stock:</strong> <?= (int)$product['stock'] ?></p>
                                            <?php if (!isset($_SESSION['user'])): ?>
                                                <p>Please <a href="login.php">log in</a> to add items to your cart.</p>
                                            <?php else: ?>
                                                <form method="POST">
                                                    <input type="hidden" name="product_id" value="<?= (int)$product['productid'] ?>">
                                                    <label>
                                                        Quantity
                                                        <input type="number" name="quantity" min="1" max="<?= (int)$product['stock'] ?>" value="1" <?= $disabled ? 'disabled' : '' ?>>
                                                    </label>
                                                    <button type="submit" name="add_to_cart" <?= $disabled ? 'disabled' : '' ?>>Add to Cart</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </section>
        </div>
    </main>

    <footer>
        <p>&copy; 2025 Community Bar & Café | Your All-Day Hangout</p>
    </footer>
</body>
</html>
