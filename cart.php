
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Customer';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $cartKey = $_POST['cart_key'] ?? '';
    $action = $_POST['action'] ?? '';

    if (
        preg_match('/^([1-9][0-9]*)_(S|M|L)$/', $cartKey) &&
        isset($_SESSION['cart'][$cartKey]) &&
        in_array($action, ['increase', 'decrease', 'remove'], true)
    ) {

        if ($action === 'increase') {
            $_SESSION['cart'][$cartKey] = min(
                (int)$_SESSION['cart'][$cartKey] + 1,
                99
            );

        } elseif ($action === 'decrease') {
            $_SESSION['cart'][$cartKey]--;

            if ($_SESSION['cart'][$cartKey] <= 0) {
                unset($_SESSION['cart'][$cartKey]);
            }

        } elseif ($action === 'remove') {
            unset($_SESSION['cart'][$cartKey]);
        }
    }

    header("Location: cart.php");
    exit();
}

$cart = $_SESSION['cart'];
$products = [];
$cartItems = [];
$total = 0;
$cartCount = 0;

$validCart = [];
$productIds = [];

foreach ($cart as $cartKey => $quantity) {

    if (!preg_match('/^([1-9][0-9]*)_(S|M|L)$/', (string)$cartKey, $matches)) {
        continue;
    }

    $productId = (int)$matches[1];
    $size = $matches[2];
    $quantity = filter_var($quantity, FILTER_VALIDATE_INT);

    if ($productId > 0 && $quantity !== false && $quantity > 0) {
        $validCart[$cartKey] = min($quantity, 99);
        $productIds[] = $productId;
    }
}

$_SESSION['cart'] = $validCart;
$cart = $validCart;

$productIds = array_values(array_unique($productIds));

if (!empty($productIds)) {

    $placeholders = implode(',', array_fill(0, count($productIds), '?'));

    $sql = "SELECT id, product_name, description, image,
                   is_available, price_small, price_medium, price_large
            FROM products
            WHERE id IN ($placeholders)
            AND is_available = 1";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        die("Database error: " . $conn->error);
    }

    $types = str_repeat('i', count($productIds));
    $stmt->bind_param($types, ...$productIds);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $products[(int)$row['id']] = $row;
    }

    $stmt->close();
}

foreach ($cart as $cartKey => $quantity) {

    preg_match('/^([1-9][0-9]*)_(S|M|L)$/', $cartKey, $matches);

    $productId = (int)$matches[1];
    $size = $matches[2];

    if (!isset($products[$productId])) {
        unset($_SESSION['cart'][$cartKey]);
        continue;
    }

    $product = $products[$productId];

    $priceColumns = [
        'S' => 'price_small',
        'M' => 'price_medium',
        'L' => 'price_large'
    ];

    $price = $product[$priceColumns[$size]];

    if ($price === null || !is_numeric($price)) {
        unset($_SESSION['cart'][$cartKey]);
        continue;
    }

    $price = (float)$price;
    $quantity = (int)$quantity;
    $subtotal = $price * $quantity;

    $cartItems[] = [
        'cart_key' => $cartKey,
        'id' => $productId,
        'product_name' => $product['product_name'],
        'description' => $product['description'],
        'image' => $product['image'],
        'size' => $size,
        'price' => $price,
        'quantity' => $quantity,
        'subtotal' => $subtotal
    ];

    $total += $subtotal;
    $cartCount += $quantity;
}

$sizeNames = [
    'S' => 'Small',
    'M' => 'Medium',
    'L' => 'Large'
];
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | My Shopping Cart</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Segoe UI', sans-serif;
    background: #fffaf3;
    color: #4e342e;
}

header {
    background: #4e342e;
    color: white;
    padding: 20px 8%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.logo {
    font-size: 25px;
    font-weight: bold;
}

nav {
    display: flex;
    align-items: center;
    gap: 22px;
    flex-wrap: wrap;
}

nav a {
    color: white;
    text-decoration: none;
    font-size: 15px;
    transition: 0.3s;
}

nav a:hover {
    color: #d7ccc8;
}

.cart-badge {
    background: #8d6e63;
    padding: 5px 10px;
    border-radius: 20px;
}

.container {
    max-width: 1150px;
    margin: 40px auto;
    padding: 20px;
}

.page-heading {
    margin-bottom: 30px;
}

.page-heading h1 {
    font-size: 32px;
    margin-bottom: 10px;
}

.page-heading p {
    color: #795548;
    line-height: 1.6;
}

.cart-layout {
    display: grid;
    grid-template-columns: 1fr 330px;
    gap: 25px;
    align-items: start;
}

.cart-products {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.cart-item {
    background: white;
    padding: 22px;
    border-radius: 13px;
    box-shadow: 0 5px 18px rgba(0,0,0,0.06);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.product-info {
    display: flex;
    align-items: center;
    gap: 18px;
    min-width: 0;
    flex: 1;
}

.product-image {
    width: 105px;
    height: 105px;
    object-fit: cover;
    border-radius: 12px;
    background: #f5eee7;
    flex-shrink: 0;
}

.image-placeholder {
    width: 105px;
    height: 105px;
    background: #f5eee7;
    border-radius: 12px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 42px;
    flex-shrink: 0;
}

.product-details h3 {
    font-size: 19px;
    margin-bottom: 8px;
}

.description {
    color: #8d6e63;
    font-size: 13px;
    margin-bottom: 8px;
}

.price {
    color: #795548;
    font-weight: 600;
}

.size-badge {
    display: inline-block;
    background: #f1e5d8;
    color: #4e342e;
    padding: 5px 10px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 9px;
}

.item-subtotal {
    margin-top: 8px;
    font-weight: bold;
    color: #4e342e;
}

.item-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
}

.quantity {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #f5eee7;
    padding: 5px;
    border-radius: 8px;
}

.quantity button {
    width: 30px;
    height: 30px;
    border: none;
    border-radius: 6px;
    background: #795548;
    color: white;
    font-size: 18px;
    cursor: pointer;
}

.quantity button:hover {
    background: #4e342e;
}

.quantity span {
    min-width: 20px;
    text-align: center;
    font-weight: bold;
}

.remove-btn {
    border: none;
    background: #fce8e6;
    color: #a33b32;
    padding: 10px 12px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: 600;
}

.remove-btn:hover {
    background: #f5d0cc;
}

.summary {
    background: white;
    padding: 25px;
    border-radius: 13px;
    box-shadow: 0 5px 18px rgba(0,0,0,0.06);
    position: sticky;
    top: 20px;
}

.summary h2 {
    font-size: 22px;
    margin-bottom: 22px;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 17px;
    color: #795548;
}

.summary-total {
    border-top: 1px solid #eee;
    padding-top: 18px;
    margin-top: 18px;
    display: flex;
    justify-content: space-between;
    font-size: 21px;
    font-weight: bold;
}

.checkout-btn {
    display: block;
    text-align: center;
    text-decoration: none;
    background: #4e342e;
    color: white;
    padding: 15px;
    border-radius: 8px;
    margin-top: 25px;
    font-weight: bold;
    transition: 0.3s;
}

.checkout-btn:hover {
    background: #795548;
}

.continue-shopping {
    display: block;
    text-align: center;
    color: #795548;
    text-decoration: none;
    margin-top: 18px;
    font-weight: 600;
}

.empty-cart {
    background: white;
    padding: 65px 20px;
    text-align: center;
    border-radius: 15px;
    box-shadow: 0 5px 18px rgba(0,0,0,0.06);
}

.empty-icon {
    font-size: 65px;
    margin-bottom: 18px;
}

.empty-cart h2 {
    margin-bottom: 12px;
}

.empty-cart p {
    color: #795548;
}

.browse-btn {
    display: inline-block;
    margin-top: 25px;
    background: #795548;
    color: white;
    padding: 13px 23px;
    border-radius: 8px;
    text-decoration: none;
}

footer {
    background: #4e342e;
    color: white;
    text-align: center;
    padding: 22px;
    margin-top: 60px;
}

@media(max-width: 900px) {
    .cart-layout {
        grid-template-columns: 1fr;
    }

    .summary {
        position: static;
    }
}

@media(max-width: 600px) {
    header {
        padding: 18px 5%;
        flex-direction: column;
        align-items: flex-start;
    }

    nav {
        gap: 14px;
    }

    .container {
        padding: 15px;
        margin: 25px auto;
    }

    .page-heading h1 {
        font-size: 26px;
    }

    .cart-item {
        flex-direction: column;
        align-items: flex-start;
    }

    .product-info {
        width: 100%;
    }

    .product-image,
    .image-placeholder {
        width: 80px;
        height: 80px;
    }

    .item-actions {
        width: 100%;
        justify-content: space-between;
    }
}

</style>

</head>

<body>

<header>

    <div class="logo">☕ Bean & Brew</div>

    <nav>
        <a href="menu.php">Coffee Menu</a>

        <a href="cart.php" class="cart-badge">
            My Cart (<?= (int)$cartCount ?>)
        </a>

        <a href="orders.php">My Orders</a>

        <a href="logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <div class="page-heading">

        <h1>My Shopping Cart 🛒</h1>

        <p>
            Hello, <?= htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8') ?>!
            Review your favorite coffee before checkout.
        </p>

    </div>

    <?php if (empty($cartItems)): ?>

        <div class="empty-cart">

            <div class="empty-icon">☕</div>

            <h2>Your Cart is Empty</h2>

            <p>
                You haven't added any coffee products yet.
                Discover something delicious today!
            </p>

            <a href="menu.php" class="browse-btn">
                Browse Coffee Menu
            </a>

        </div>

    <?php else: ?>

        <div class="cart-layout">

            <div class="cart-products">

                <?php foreach ($cartItems as $item): ?>

                    <div class="cart-item">

                        <div class="product-info">

                            <?php if (!empty($item['image'])): ?>

                                <img
                                    src="<?= htmlspecialchars($item['image'], ENT_QUOTES, 'UTF-8') ?>"
                                    alt="<?= htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8') ?>"
                                    class="product-image"
                                >

                            <?php else: ?>

                                <div class="image-placeholder">☕</div>

                            <?php endif; ?>

                            <div class="product-details">

                                <h3>
                                    <?= htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                </h3>

                                <?php if (!empty($item['description'])): ?>

                                    <p class="description">
                                        <?= htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>

                                <?php endif; ?>

                                <span class="size-badge">
                                    <?= htmlspecialchars($sizeNames[$item['size']], ENT_QUOTES, 'UTF-8') ?>
                                    (<?= htmlspecialchars($item['size'], ENT_QUOTES, 'UTF-8') ?>)
                                </span>

                                <p class="price">
                                    ₱<?= number_format($item['price'], 2) ?> each
                                </p>

                                <p class="item-subtotal">
                                    Subtotal: ₱<?= number_format($item['subtotal'], 2) ?>
                                </p>

                            </div>

                        </div>

                        <div class="item-actions">

                            <div class="quantity">

                                <form method="POST" action="cart.php">
                                    <input type="hidden" name="cart_key" value="<?= htmlspecialchars($item['cart_key'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="decrease">
                                    <button type="submit">−</button>
                                </form>

                                <span><?= (int)$item['quantity'] ?></span>

                                <form method="POST" action="cart.php">
                                    <input type="hidden" name="cart_key" value="<?= htmlspecialchars($item['cart_key'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="increase">
                                    <button type="submit">+</button>
                                </form>

                            </div>

                            <form
                                method="POST"
                                action="cart.php"
                                onsubmit="return confirm('Remove this product from your cart?');"
                            >

                                <input type="hidden" name="cart_key" value="<?= htmlspecialchars($item['cart_key'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="remove">

                                <button type="submit" class="remove-btn">
                                    Remove
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <aside class="summary">

                <h2>Order Summary</h2>

                <div class="summary-row">
                    <span>Total Items</span>
                    <strong><?= (int)$cartCount ?></strong>
                </div>

                <div class="summary-row">
                    <span>Subtotal</span>
                    <strong>₱<?= number_format($total, 2) ?></strong>
                </div>

                <div class="summary-row">
                    <span>Delivery / Additional Fees</span>
                    <strong>₱0.00</strong>
                </div>

                <div class="summary-total">
                    <span>Total</span>
                    <span>₱<?= number_format($total, 2) ?></span>
                </div>

                <a href="checkout.php" class="checkout-btn">
                    Proceed to Checkout →
                </a>

                <a href="menu.php" class="continue-shopping">
                    ← Continue Shopping
                </a>

            </aside>

        </div>

    <?php endif; ?>

</main>

<footer>

    <p>
        &copy; <?= date('Y') ?> Bean & Brew.
        Fresh coffee, fresh beginnings. ☕
    </p>

</footer>

</body>
</html>
