
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$fullname = $_SESSION['fullname'] ?? 'Customer';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart']) || empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit();
}

$cart = $_SESSION['cart'];
$products = [];
$total = 0;
$cartCount = 0;
$error = '';

$priceColumns = [
    'S' => 'price_small',
    'M' => 'price_medium',
    'L' => 'price_large'
];

$sizeNames = [
    'S' => 'Small',
    'M' => 'Medium',
    'L' => 'Large'
];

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
        $validCart[$productId . '_' . $size] = min($quantity, 99);
        $productIds[] = $productId;
    }
}

$_SESSION['cart'] = $validCart;
$cart = $validCart;
$productIds = array_values(array_unique($productIds));

if (empty($cart) || empty($productIds)) {
    $_SESSION['cart'] = [];
    header("Location: cart.php");
    exit();
}

$placeholders = implode(',', array_fill(0, count($productIds), '?'));

$sql = "
    SELECT id, product_name, price_small, price_medium,
           price_large, stock, image
    FROM products
    WHERE id IN ($placeholders)
    AND is_available = 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database error: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

$types = str_repeat('i', count($productIds));
$stmt->bind_param($types, ...$productIds);
$stmt->execute();

$result = $stmt->get_result();

while ($product = $result->fetch_assoc()) {
    $products[(int)$product['id']] = $product;
}

$stmt->close();

foreach ($cart as $cartKey => $quantity) {
    preg_match('/^([1-9][0-9]*)_(S|M|L)$/', $cartKey, $matches);

    $productId = (int)$matches[1];
    $size = $matches[2];

    if (!isset($products[$productId])) {
        $error = "One or more products are unavailable. Please update your cart.";
        break;
    }

    $product = $products[$productId];
    $price = $product[$priceColumns[$size]];

    if ($price === null || !is_numeric($price) || (float)$price < 0) {
        $error = "One or more selected cup sizes are unavailable.";
        break;
    }

    $price = (float)$price;
    $quantity = (int)$quantity;
    $subtotal = $price * $quantity;

    if (!isset($products[$productId]['cart_lines'])) {
        $products[$productId]['cart_lines'] = [];
        $products[$productId]['required_quantity'] = 0;
    }

    $products[$productId]['cart_lines'][] = [
        'cart_key' => $cartKey,
        'size' => $size,
        'quantity' => $quantity,
        'price' => $price,
        'subtotal' => $subtotal
    ];

    $products[$productId]['required_quantity'] += $quantity;

    $total += $subtotal;
    $cartCount += $quantity;
}

if (empty($error) && count($products) !== count($productIds)) {
    $error = "One or more products are unavailable. Please update your cart.";
}

if (empty($error)) {
    foreach ($products as $product) {
        if ((int)$product['stock'] < (int)$product['required_quantity']) {
            $error = "Not enough stock for " . $product['product_name'] .
                ". Available stock: " . (int)$product['stock'] . ".";
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($error)) {
    $payment_method = $_POST['payment_method'] ?? '';
    $order_type = $_POST['order_type'] ?? '';
    $delivery_address = trim($_POST['delivery_address'] ?? '');

    if (!in_array($payment_method, ['GCash', 'Cash'], true)) {
        $error = "Please select a valid payment method.";
    } elseif (!in_array($order_type, ['Pickup', 'Delivery'], true)) {
        $error = "Please select Pickup or Delivery.";
    } elseif ($order_type === 'Delivery' && mb_strlen($delivery_address) < 10) {
        $error = "Please enter a complete delivery address.";
    } else {
        $conn->begin_transaction();

        try {
            foreach ($products as $productId => $product) {
                $stockStmt = $conn->prepare("
                    SELECT stock, is_available
                    FROM products
                    WHERE id = ?
                    FOR UPDATE
                ");

                if (!$stockStmt) {
                    throw new Exception("Unable to check product stock.");
                }

                $stockStmt->bind_param("i", $productId);
                $stockStmt->execute();

                $stockData = $stockStmt->get_result()->fetch_assoc();
                $stockStmt->close();

                if (!$stockData || (int)$stockData['is_available'] !== 1) {
                    throw new RuntimeException(
                        $product['product_name'] . " is no longer available."
                    );
                }

                if ((int)$stockData['stock'] < (int)$product['required_quantity']) {
                    throw new RuntimeException(
                        "Not enough stock for " . $product['product_name'] .
                        ". Available stock: " . (int)$stockData['stock'] . "."
                    );
                }
            }

            $initialPaymentStatus = $payment_method === 'GCash'
                ? 'Pending'
                : 'Pending';

            $stmt = $conn->prepare("
                INSERT INTO orders
                (
                    user_id,
                    total_amount,
                    status,
                    order_type,
                    delivery_address,
                    delivery_status,
                    payment_status
                )
                VALUES (?, ?, 'Pending', ?, ?, 'Order Placed', ?)
            ");

            if (!$stmt) {
                throw new Exception("Unable to create order.");
            }

            $stmt->bind_param(
                "idsss",
                $user_id,
                $total,
                $order_type,
                $delivery_address,
                $initialPaymentStatus
            );

            if (!$stmt->execute()) {
                throw new Exception("Unable to save order.");
            }

            $order_id = $conn->insert_id;
            $stmt->close();

            $detailStmt = $conn->prepare("
                INSERT INTO order_items
                (order_id, product_id, quantity, price, size)
                VALUES (?, ?, ?, ?, ?)
            ");

            if (!$detailStmt) {
                throw new Exception("Unable to save order details.");
            }

            $stockUpdateStmt = $conn->prepare("
                UPDATE products
                SET stock = stock - ?
                WHERE id = ? AND stock >= ?
            ");

            if (!$stockUpdateStmt) {
                throw new Exception("Unable to update product stock.");
            }

            foreach ($products as $productId => $product) {
                foreach ($product['cart_lines'] as $line) {
                    $quantity = (int)$line['quantity'];
                    $price = (float)$line['price'];
                    $size = $line['size'];

                    $detailStmt->bind_param(
                        "iiids",
                        $order_id,
                        $productId,
                        $quantity,
                        $price,
                        $size
                    );

                    if (!$detailStmt->execute() || $detailStmt->affected_rows !== 1) {
                        throw new Exception("Unable to save an order item.");
                    }
                }

                $requiredQuantity = (int)$product['required_quantity'];

                $stockUpdateStmt->bind_param(
                    "iii",
                    $requiredQuantity,
                    $productId,
                    $requiredQuantity
                );

                if (!$stockUpdateStmt->execute() || $stockUpdateStmt->affected_rows !== 1) {
                    throw new RuntimeException(
                        "Unable to deduct stock for " . $product['product_name'] . "."
                    );
                }
            }

            $detailStmt->close();
            $stockUpdateStmt->close();

            if ($payment_method === 'GCash') {
                $paymentStmt = $conn->prepare("
                    UPDATE orders
                    SET payment_status = 'Pending Verification'
                    WHERE id = ?
                ");

                if (!$paymentStmt) {
                    throw new Exception("Unable to update payment status.");
                }

                $paymentStmt->bind_param("i", $order_id);

                if (!$paymentStmt->execute()) {
                    throw new Exception("Unable to update payment status.");
                }

                $paymentStmt->close();
            }

            $conn->commit();

            $_SESSION['cart'] = [];

            if ($payment_method === 'GCash') {
                header("Location: payment.php?order_id=" . $order_id);
                exit();
            }

            header("Location: receipt.php?order_id=" . $order_id);
            exit();

        } catch (Throwable $e) {
            $conn->rollback();

            if ($e instanceof RuntimeException) {
                $error = $e->getMessage();
            } else {
                $error = "Unable to create your order. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bean & Brew | Checkout</title>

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
}

header a {
    color: white;
    text-decoration: none;
}

.container {
    max-width: 1050px;
    margin: 40px auto;
    padding: 20px;
}

.heading {
    margin-bottom: 30px;
}

.heading h1 {
    margin-bottom: 8px;
}

.heading p {
    color: #795548;
}

.checkout-layout {
    display: grid;
    grid-template-columns: 1fr 350px;
    gap: 25px;
    align-items: start;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 13px;
    box-shadow: 0 5px 18px rgba(0,0,0,.06);
}

.card h2 {
    margin-bottom: 20px;
}

.order-item {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #eee;
}

.order-item p {
    color: #795548;
    margin-top: 5px;
}

.size-badge {
    display: inline-block;
    background: #f1e5d8;
    color: #4e342e;
    padding: 5px 10px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: bold;
    margin-top: 8px;
}

.total {
    display: flex;
    justify-content: space-between;
    padding-top: 20px;
    margin-top: 15px;
    border-top: 2px solid #eee;
    font-size: 21px;
    font-weight: bold;
}

.payment-option {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 17px;
    border: 1px solid #e0d5cc;
    border-radius: 9px;
    margin-bottom: 13px;
    cursor: pointer;
}

.payment-option:hover {
    background: #fffaf3;
    border-color: #795548;
}

#delivery_address {
    width: 100%;
    margin-top: 8px;
    padding: 12px;
    border: 1px solid #d8c8bc;
    border-radius: 8px;
    font: inherit;
    resize: vertical;
}

.payment-option input {
    accent-color: #795548;
    width: 18px;
    height: 18px;
}

.payment-option strong {
    display: block;
    margin-bottom: 4px;
}

.payment-option small {
    color: #795548;
}

.checkout-btn {
    display: block;
    width: 100%;
    border: none;
    background: #4e342e;
    color: white;
    padding: 15px;
    border-radius: 8px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    margin-top: 20px;
}

.checkout-btn:hover {
    background: #795548;
}

.back {
    display: block;
    text-align: center;
    color: #795548;
    text-decoration: none;
    margin-top: 18px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 20px;
}

footer {
    background: #4e342e;
    color: white;
    text-align: center;
    padding: 22px;
    margin-top: 60px;
}

@media(max-width: 800px) {
    .checkout-layout {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 600px) {
    header {
        padding: 18px;
    }

    .container {
        padding: 15px;
    }

    .card {
        padding: 18px;
    }
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew</h2>
    <a href="cart.php">Back to Cart</a>
</header>

<main class="container">

    <div class="heading">
        <h1>Checkout</h1>
        <p>
            Hello, <?= htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8') ?>!
            Review your order and select your payment method.
        </p>
    </div>

    <?php if (!empty($error)): ?>
        <div class="error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="checkout.php">

        <div class="checkout-layout">

            <section class="card">

                <h2>Order Details</h2>

                <?php foreach ($products as $product): ?>
                    <?php foreach ($product['cart_lines'] ?? [] as $line): ?>

                        <div class="order-item">

                            <div>
                                <strong>
                                    <?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                </strong>

                                <p>
                                    Cup Size:
                                    <?= htmlspecialchars($sizeNames[$line['size']], ENT_QUOTES, 'UTF-8') ?>
                                </p>

                                <span class="size-badge">
                                    <?= htmlspecialchars($line['size'], ENT_QUOTES, 'UTF-8') ?>
                                </span>

                                <p>
                                    Quantity: <?= (int)$line['quantity'] ?>
                                </p>

                                <p>
                                    Price: ₱<?= number_format($line['price'], 2) ?>
                                </p>
                            </div>

                            <strong>
                                ₱<?= number_format($line['subtotal'], 2) ?>
                            </strong>

                        </div>

                    <?php endforeach; ?>
                <?php endforeach; ?>

                <div class="total">
                    <span>Total Amount</span>
                    <span>₱<?= number_format($total, 2) ?></span>
                </div>

            </section>

            <section class="card">

                <h2>Order Method</h2>

                <label class="payment-option">
                    <input type="radio" name="order_type" value="Pickup" checked required>
                    <span>
                        <strong>Store Pickup</strong>
                        <small>Collect your order at Bean &amp; Brew.</small>
                    </span>
                </label>

                <label class="payment-option">
                    <input type="radio" name="order_type" value="Delivery" required>
                    <span>
                        <strong>Home Delivery</strong>
                        <small>Have your coffee delivered to your address.</small>
                    </span>
                </label>

                <div id="delivery-address-wrap" style="display:none; margin: 12px 0 22px;">

                    <label for="delivery_address">
                        <strong>Delivery Address</strong>
                    </label>

                    <textarea
                        id="delivery_address"
                        name="delivery_address"
                        rows="3"
                        maxlength="1000"
                        placeholder="House number, street, barangay, city/municipality"
                    ></textarea>

                </div>

                <h2>Payment Method</h2>

                <label class="payment-option">
                    <input type="radio" name="payment_method" value="GCash" required>
                    <span>
                        <strong>GCash Business QR</strong>
                        <small>Scan the merchant QR code to pay.</small>
                    </span>
                </label>

                <label class="payment-option">
                    <input type="radio" name="payment_method" value="Cash" required>
                    <span>
                        <strong>Cash Payment</strong>
                        <small>Pay at the coffee shop.</small>
                    </span>
                </label>

                <button type="submit" class="checkout-btn">
                    Place Order →
                </button>

                <a href="cart.php" class="back">
                    ← Return to Cart
                </a>

            </section>

        </div>

    </form>

</main>

<footer>
    <p>
        &copy; <?= date('Y') ?> Bean & Brew.
        Fresh coffee, fresh beginnings. ☕
    </p>
</footer>

<script>
document.querySelectorAll('input[name="order_type"]').forEach(function(input) {
    input.addEventListener('change', function() {
        const isDelivery = this.value === 'Delivery' && this.checked;
        const wrap = document.getElementById('delivery-address-wrap');
        const address = document.getElementById('delivery_address');

        wrap.style.display = isDelivery ? 'block' : 'none';
        address.required = isDelivery;
    });
});
</script>

</body>
</html>
