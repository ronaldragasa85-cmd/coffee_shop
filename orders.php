
<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_order') {
    $order_id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);

    if (!$order_id) {
        header("Location: orders.php?error=invalid");
        exit();
    }

    $conn->begin_transaction();

    try {
        $stmt = $conn->prepare("
            SELECT id, status, stock_restored
            FROM orders
            WHERE id = ?
            FOR UPDATE
        ");

        if (!$stmt) {
            throw new Exception("Unable to check order.");
        }

        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$order) {
            throw new Exception("Order not found.");
        }

        if (strtolower($order['status']) === 'completed') {
            throw new Exception("Completed orders cannot be cancelled.");
        }

        if (strtolower($order['status']) === 'cancelled') {
            throw new Exception("This order is already cancelled.");
        }

        if ((int)$order['stock_restored'] === 0) {
            $itemStmt = $conn->prepare("
                SELECT product_id, SUM(quantity) AS total_quantity
                FROM order_items
                WHERE order_id = ?
                GROUP BY product_id
            ");

            if (!$itemStmt) {
                throw new Exception("Unable to retrieve ordered products.");
            }

            $itemStmt->bind_param("i", $order_id);
            $itemStmt->execute();
            $items = $itemStmt->get_result();

            $stockStmt = $conn->prepare("
                UPDATE products
                SET stock = stock + ?
                WHERE id = ?
            ");

            if (!$stockStmt) {
                throw new Exception("Unable to restore product stock.");
            }

            while ($item = $items->fetch_assoc()) {
                $quantity = (int)$item['total_quantity'];
                $product_id = (int)$item['product_id'];

                $stockStmt->bind_param("ii", $quantity, $product_id);
                $stockStmt->execute();
            }

            $stockStmt->close();
            $itemStmt->close();
        }

        $stmt = $conn->prepare("
            UPDATE orders
            SET status = 'Cancelled',
                stock_restored = 1
            WHERE id = ?
        ");

        if (!$stmt) {
            throw new Exception("Unable to cancel order.");
        }

        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        header("Location: orders.php?success=cancelled");
        exit();

    } catch (Throwable $e) {
        $conn->rollback();
        header("Location: orders.php?error=cancel_failed");
        exit();
    }
}

$sql = "
    SELECT
        o.id,
        o.user_id,
        o.total_amount,
        o.status,
        o.order_type,
        o.delivery_address,
        o.delivery_status,
        o.table_number,
        o.payment_status,
        o.payment_reference,
        o.created_at,
        o.stock_restored,
        u.fullname AS customer_name,
        u.email AS customer_email,
        r.fullname AS rider_name,
        r.phone AS rider_phone
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    LEFT JOIN delivery_riders r ON o.rider_id = r.id
    ORDER BY o.created_at DESC, o.id DESC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database error: " . $conn->error);
}

$stmt->execute();
$result = $stmt->get_result();

$orders = [];

while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}

$stmt->close();

$itemStmt = $conn->prepare("
    SELECT
        oi.product_id,
        oi.quantity,
        oi.price,
        oi.size,
        p.product_name
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
    ORDER BY oi.id ASC
");

if (!$itemStmt) {
    die("Database error: " . $conn->error);
}

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function sizeName($size) {
    return match (strtoupper((string)$size)) {
        'S' => 'Small',
        'M' => 'Medium',
        'L' => 'Large',
        default => 'Not specified'
    };
}

function statusClass($status) {
    return match (strtolower(trim((string)$status))) {
        'pending' => 'pending',
        'preparing' => 'preparing',
        'ready' => 'ready',
        'completed' => 'completed',
        'cancelled' => 'cancelled',
        default => 'default'
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bean & Brew | Admin Orders</title>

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
    padding: 20px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

header h2 {
    font-size: 25px;
}

nav {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
}

nav a {
    color: white;
    text-decoration: none;
}

nav a:hover {
    color: #d7ccc8;
}

.container {
    max-width: 1150px;
    margin: 35px auto;
    padding: 20px;
}

.container h1 {
    margin-bottom: 8px;
}

.subtitle {
    color: #795548;
    margin-bottom: 25px;
}

.notice {
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    background: #d1fae5;
    color: #065f46;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.order-card {
    background: white;
    padding: 25px;
    margin-bottom: 25px;
    border-radius: 13px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.07);
}

.order-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    border-bottom: 1px solid #eee;
    padding-bottom: 15px;
    margin-bottom: 18px;
}

.order-header p {
    color: #795548;
    margin-top: 6px;
}

.status {
    padding: 8px 14px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: bold;
}

.pending {
    background: #fff3cd;
    color: #856404;
}

.preparing {
    background: #dbeafe;
    color: #1e40af;
}

.ready {
    background: #d1fae5;
    color: #065f46;
}

.completed {
    background: #e8eaf6;
    color: #283593;
}

.cancelled {
    background: #fee2e2;
    color: #991b1b;
}

.default {
    background: #eee;
    color: #555;
}

.order-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 12px;
    margin-bottom: 22px;
}

.order-info p {
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.section-title {
    margin: 20px 0 12px;
}

.item-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 14px 0;
    border-bottom: 1px solid #eee;
}

.item-details p {
    color: #795548;
    font-size: 14px;
    margin-top: 5px;
}

.size-badge {
    display: inline-block;
    background: #efebe9;
    color: #5d4037;
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: bold;
    margin-top: 7px;
}

.item-price {
    font-weight: bold;
    white-space: nowrap;
}

.order-total {
    text-align: right;
    font-size: 21px;
    font-weight: bold;
    margin-top: 20px;
    padding-top: 15px;
    border-top: 2px solid #eee;
}

.cancel-form {
    margin-top: 20px;
    text-align: right;
}

.cancel-btn {
    background: #b91c1c;
    color: white;
    border: none;
    padding: 11px 18px;
    border-radius: 7px;
    font-weight: bold;
    cursor: pointer;
}

.cancel-btn:hover {
    background: #991b1b;
}

.restored-label {
    display: inline-block;
    margin-top: 12px;
    color: #065f46;
    font-size: 13px;
    font-weight: bold;
}

.empty {
    background: white;
    padding: 45px 20px;
    text-align: center;
    border-radius: 13px;
}

footer {
    background: #4e342e;
    color: white;
    text-align: center;
    padding: 20px;
    margin-top: 50px;
}

@media(max-width: 600px) {
    header {
        padding: 18px 5%;
    }

    .container {
        padding: 15px;
    }

    .order-card {
        padding: 18px;
    }

    .item-row {
        align-items: flex-start;
    }
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew Admin</h2>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="orders.php">Orders</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<div class="container">

    <h1>Customer Orders ☕</h1>
    <p class="subtitle">View customer orders, cup sizes, prices, and delivery information.</p>

    <?php if (($_GET['success'] ?? '') === 'cancelled'): ?>
        <div class="notice success">Order cancelled successfully. Product stock has been restored.</div>
    <?php elseif (isset($_GET['error'])): ?>
        <div class="notice error">Unable to cancel the order. It may already be completed or cancelled.</div>
    <?php endif; ?>

    <?php if (empty($orders)): ?>

        <div class="empty">
            <h2>No orders found.</h2>
            <p>Customer orders will appear here.</p>
        </div>

    <?php else: ?>

        <?php foreach ($orders as $order): ?>
            <?php $order_id = (int)$order['id']; ?>

            <div class="order-card">

                <div class="order-header">
                    <div>
                        <h3>Order #<?= $order_id ?></h3>
                        <p><?= h(date('M d, Y h:i A', strtotime($order['created_at']))) ?></p>
                    </div>

                    <span class="status <?= h(statusClass($order['status'])) ?>">
                        <?= h(ucwords($order['status'] ?? 'Pending')) ?>
                    </span>
                </div>

                <div class="order-info">

                    <p>
                        <strong>Customer:</strong><br>
                        <?= h($order['customer_name'] ?? 'Unknown Customer') ?>
                    </p>

                    <p>
                        <strong>Email:</strong><br>
                        <?= h($order['customer_email'] ?? 'Not available') ?>
                    </p>

                    <p>
                        <strong>Order Type:</strong><br>
                        <?= h($order['order_type']) ?>
                    </p>

                    <p>
                        <strong>Payment Status:</strong><br>
                        <?= h($order['payment_status'] ?? 'Not available') ?>
                    </p>

                    <?php if (!empty($order['payment_reference'])): ?>
                        <p>
                            <strong>Payment Reference:</strong><br>
                            <?= h($order['payment_reference']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($order['order_type'] === 'Delivery'): ?>
                        <p>
                            <strong>Delivery Address:</strong><br>
                            <?= h($order['delivery_address'] ?? 'Not provided') ?>
                        </p>

                        <p>
                            <strong>Delivery Status:</strong><br>
                            <?= h($order['delivery_status'] ?? 'Order Placed') ?>
                        </p>

                        <p>
                            <strong>Assigned Rider:</strong><br>
                            <?= h($order['rider_name'] ?? 'Not yet assigned') ?>
                        </p>

                        <p>
                            <strong>Rider Phone:</strong><br>
                            <?= h($order['rider_phone'] ?? 'Not available') ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($order['order_type'] === 'Dine-in'): ?>
                        <p>
                            <strong>Table Number:</strong><br>
                            <?= h($order['table_number'] ?? 'Not specified') ?>
                        </p>
                    <?php endif; ?>

                </div>

                <h4 class="section-title">Ordered Products</h4>

                <?php
                $itemStmt->bind_param("i", $order_id);
                $itemStmt->execute();
                $items = $itemStmt->get_result();
                ?>

                <?php if ($items->num_rows > 0): ?>

                    <?php while ($item = $items->fetch_assoc()): ?>
                        <div class="item-row">

                            <div class="item-details">
                                <strong><?= h($item['product_name'] ?? 'Product unavailable') ?></strong>

                                <p>
                                    Quantity:
                                    <?= (int)$item['quantity'] ?>
                                    × ₱<?= number_format((float)$item['price'], 2) ?>
                                </p>

                                <span class="size-badge">
                                    Cup Size: <?= h(sizeName($item['size'])) ?>
                                </span>
                            </div>

                            <div class="item-price">
                                ₱<?= number_format(
                                    (float)$item['price'] * (int)$item['quantity'],
                                    2
                                ) ?>
                            </div>

                        </div>
                    <?php endwhile; ?>

                <?php else: ?>
                    <p>No products found for this order.</p>
                <?php endif; ?>

                <div class="order-total">
                    Total: ₱<?= number_format((float)$order['total_amount'], 2) ?>
                </div>

                <?php if ((int)$order['stock_restored'] === 1): ?>
                    <div class="restored-label">Stock already restored</div>
                <?php endif; ?>

                <?php if (
                    strtolower((string)$order['status']) !== 'completed' &&
                    strtolower((string)$order['status']) !== 'cancelled'
                ): ?>
                    <form method="POST" action="orders.php" class="cancel-form"
                          onsubmit="return confirm('Are you sure you want to cancel this order and restore its stock?');">

                        <input type="hidden" name="action" value="cancel_order">
                        <input type="hidden" name="order_id" value="<?= $order_id ?>">

                        <button type="submit" class="cancel-btn">
                            Cancel Order
                        </button>
                    </form>
                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<footer>
    <p>&copy; <?= date('Y') ?> Bean & Brew. Fresh coffee, fresh beginnings. ☕</p>
</footer>

</body>
</html>

<?php
$itemStmt->close();
?>
