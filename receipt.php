
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$order_id = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

if (!$order_id || $order_id < 1) {
    die("Invalid order number.");
}

$stmt = $conn->prepare("
    SELECT
        o.id,
        o.total_amount,
        o.status,
        o.order_type,
        o.delivery_address,
        o.payment_status,
        o.payment_reference,
        o.payment_verified_at,
        o.payment_rejection_reason,
        o.created_at,
        u.fullname,
        u.email
    FROM orders o
    INNER JOIN users u ON o.user_id = u.id
    WHERE o.id = ? AND o.user_id = ?
    LIMIT 1
");

if (!$stmt) {
    die("Database error: " . htmlspecialchars($conn->error));
}

$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();

$order = $stmt->get_result()->fetch_assoc();

if (!$order) {
    die("Order not found.");
}

$itemStmt = $conn->prepare("
    SELECT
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
    die("Database error: " . htmlspecialchars($conn->error));
}

$itemStmt->bind_param("i", $order_id);
$itemStmt->execute();
$items = $itemStmt->get_result();

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function receiptSize($size) {
    return match (strtoupper((string)$size)) {
        'S' => 'Small',
        'M' => 'Medium',
        'L' => 'Large',
        default => 'Not specified'
    };
}

$paymentStatus = $order['payment_status'] ?? 'Pending';
$isVerified = $paymentStatus === 'Verified';

$receiptTitle = $isVerified
    ? 'OFFICIAL PAYMENT RECEIPT'
    : 'ORDER RECEIPT';

$receiptNumber = 'BB-' . date('Y', strtotime($order['created_at'])) .
    '-' . str_pad((string)$order_id, 6, '0', STR_PAD_LEFT);

$paymentMethod = (
    !empty($order['payment_reference']) ||
    in_array($paymentStatus, ['Pending Verification', 'Verified', 'Rejected'], true)
) ? 'GCash' : 'Cash';

$orderDate = date('M d, Y h:i A', strtotime($order['created_at']));
$verifiedDate = !empty($order['payment_verified_at'])
    ? date('M d, Y h:i A', strtotime($order['payment_verified_at']))
    : '';

$cartCount = array_sum(array_map('intval', $_SESSION['cart'] ?? []));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($receiptTitle) ?> | Bean & Brew</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: #faf6ef;
    color: #35251d;
    padding: 35px 15px;
}

.receipt {
    width: 100%;
    max-width: 650px;
    margin: auto;
    background: white;
    padding: 42px;
    border: 1px solid #eadfd3;
    border-radius: 12px;
    box-shadow: 0 10px 35px rgba(59,36,25,0.08);
}

.receipt-header {
    text-align: center;
    padding-bottom: 25px;
    border-bottom: 2px dashed #d8c5b3;
}

.logo {
    font-family: 'Playfair Display', serif;
    font-size: 31px;
    font-weight: 800;
    color: #3b2419;
}

.logo span {
    color: #c59a5b;
}

.tagline {
    color: #88786d;
    font-size: 12px;
    margin-top: 5px;
}

.receipt-title {
    margin-top: 24px;
    color: #654331;
    font-size: 17px;
    font-weight: 800;
    letter-spacing: 2px;
}

.receipt-number {
    color: #88786d;
    font-size: 12px;
    margin-top: 8px;
}

.status {
    display: inline-block;
    margin-top: 15px;
    padding: 8px 15px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 800;
    background: #fff1dc;
    color: #a65a12;
}

.status.verified {
    background: #e5f4e8;
    color: #28733b;
}

.status.rejected {
    background: #ffebee;
    color: #b71c1c;
}

.details {
    padding: 24px 0;
    border-bottom: 1px dashed #d8c5b3;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 7px 0;
    font-size: 13px;
}

.detail-row span:first-child {
    color: #88786d;
}

.detail-row strong {
    color: #3b2419;
    text-align: right;
    overflow-wrap: anywhere;
}

.section-title {
    font-family: 'Playfair Display', serif;
    font-size: 20px;
    color: #3b2419;
    margin: 25px 0 12px;
}

.item {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #f0e9e2;
    font-size: 13px;
}

.item-name {
    font-weight: 800;
    color: #3b2419;
}

.item-description {
    color: #88786d;
    font-size: 11px;
    margin-top: 5px;
}

.item-price {
    font-weight: 800;
    color: #654331;
    white-space: nowrap;
}

.total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 22px 0;
    margin-top: 10px;
    border-top: 2px dashed #d8c5b3;
}

.total span:first-child {
    font-size: 14px;
    font-weight: 800;
    color: #654331;
}

.total strong {
    font-size: 25px;
    color: #8b5e43;
}

.notice {
    background: #fff8eb;
    border: 1px solid #f0dfbd;
    color: #8a5a1c;
    border-radius: 8px;
    padding: 14px;
    font-size: 12px;
    line-height: 1.7;
    margin-top: 15px;
}

.notice.rejection {
    background: #fff0f0;
    border-color: #f1caca;
    color: #a32626;
}

.receipt-footer {
    text-align: center;
    padding-top: 25px;
    border-top: 1px dashed #d8c5b3;
    margin-top: 25px;
}

.receipt-footer h3 {
    font-family: 'Playfair Display', serif;
    color: #3b2419;
    font-size: 19px;
}

.receipt-footer p {
    color: #88786d;
    font-size: 11px;
    margin-top: 7px;
}

.actions {
    max-width: 650px;
    margin: 20px auto 0;
    display: flex;
    justify-content: center;
    gap: 12px;
    flex-wrap: wrap;
}

.button {
    display: inline-block;
    padding: 12px 20px;
    border: none;
    border-radius: 7px;
    background: #3b2419;
    color: white;
    text-decoration: none;
    font-family: inherit;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
}

.button:hover {
    background: #8b5e43;
}

.button.secondary {
    background: #c59a5b;
    color: #3b2419;
}

@media(max-width: 500px) {
    .receipt {
        padding: 25px 18px;
    }

    .logo {
        font-size: 26px;
    }

    .detail-row {
        font-size: 12px;
    }
}

@media print {
    @page {
        size: A4;
        margin: 12mm;
    }

    body {
        background: white;
        padding: 0;
    }

    .receipt {
        max-width: 100%;
        border: none;
        box-shadow: none;
        padding: 15px;
    }

    .actions {
        display: none;
    }
}
</style>
</head>

<body>

<main class="receipt">

    <div class="receipt-header">
        <div class="logo">☕ Bean <span>&</span> Brew</div>
        <p class="tagline">Fresh Coffee, Fresh Beginnings.</p>

        <h1 class="receipt-title"><?= h($receiptTitle) ?></h1>
        <p class="receipt-number">Receipt No: <?= h($receiptNumber) ?></p>

        <span class="status <?= $isVerified ? 'verified' : ($paymentStatus === 'Rejected' ? 'rejected' : '') ?>">
            <?= h($paymentStatus) ?>
        </span>
    </div>

    <div class="details">
        <div class="detail-row">
            <span>Order Number</span>
            <strong>#<?= $order_id ?></strong>
        </div>

        <div class="detail-row">
            <span>Customer</span>
            <strong><?= h($order['fullname']) ?></strong>
        </div>

        <div class="detail-row">
            <span>Email</span>
            <strong><?= h($order['email']) ?></strong>
        </div>

        <div class="detail-row">
            <span>Order Date</span>
            <strong><?= h($orderDate) ?></strong>
        </div>

        <div class="detail-row">
            <span>Order Type</span>
            <strong><?= h($order['order_type']) ?></strong>
        </div>

        <?php if ($order['order_type'] === 'Delivery'): ?>
            <div class="detail-row">
                <span>Delivery Address</span>
                <strong><?= h($order['delivery_address']) ?></strong>
            </div>
        <?php endif; ?>

        <div class="detail-row">
            <span>Payment Method</span>
            <strong><?= h($paymentMethod) ?></strong>
        </div>

        <?php if (!empty($order['payment_reference'])): ?>
            <div class="detail-row">
                <span>Payment Reference</span>
                <strong><?= h($order['payment_reference']) ?></strong>
            </div>
        <?php endif; ?>

        <?php if ($isVerified && $verifiedDate): ?>
            <div class="detail-row">
                <span>Payment Verified</span>
                <strong><?= h($verifiedDate) ?></strong>
            </div>
        <?php endif; ?>
    </div>

    <h2 class="section-title">Order Summary</h2>

    <?php if ($items->num_rows > 0): ?>
        <?php while ($item = $items->fetch_assoc()): ?>
            <div class="item">
                <div>
                    <div class="item-name">
                        <?= h($item['product_name'] ?? 'Product unavailable') ?>
                    </div>

                    <div class="item-description">
                        <?= h(receiptSize($item['size'])) ?> Cup
                        × <?= (int)$item['quantity'] ?>
                        <br>
                        ₱<?= number_format((float)$item['price'], 2) ?> each
                    </div>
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
        <p>No order items found.</p>
    <?php endif; ?>

    <div class="total">
        <span>TOTAL AMOUNT</span>
        <strong>₱<?= number_format((float)$order['total_amount'], 2) ?></strong>
    </div>

    <?php if ($paymentStatus === 'Rejected'): ?>
        <div class="notice rejection">
            <strong>Payment Rejected</strong><br>
            Reason: <?= h($order['payment_rejection_reason'] ?: 'No reason provided.') ?>
        </div>
    <?php elseif ($isVerified): ?>
        <div class="notice">
            Your payment has been successfully verified by Bean & Brew.
            This is your official payment receipt.
        </div>
    <?php else: ?>
        <div class="notice">
            This is your order receipt. Your payment has not yet been
            officially verified. Please wait for the admin to review
            your payment.
        </div>
    <?php endif; ?>

    <div class="receipt-footer">
        <h3>Thank You for Choosing Bean & Brew!</h3>
        <p>We appreciate your order. Have a wonderful coffee experience.</p>
        <p>Bean & Brew Coffee Shop</p>
    </div>

</main>

<div class="actions">
    <button class="button" onclick="window.print()">Print / Save as PDF</button>
    <a href="orders.php" class="button secondary">Back to My Orders</a>
</div>

</body>
</html>

<?php
$itemStmt->close();
$stmt->close();
$conn->close();
?>
