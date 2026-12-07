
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
    http_response_code(400);
    exit("Invalid order number.");
}

$sql = "SELECT
            o.id,
            o.user_id,
            o.order_type,
            o.delivery_address,
            o.delivery_status,
            o.delivery_updated_at,
            o.status,
            o.payment_status,
            o.total_amount,
            o.created_at,
            o.rider_id,
            o.delivery_proof,
            r.fullname AS rider_name,
            r.phone AS rider_phone,
            r.current_lat AS rider_lat,
            r.current_lng AS rider_lng,
            r.last_location_at AS rider_location_updated
        FROM orders o
        LEFT JOIN delivery_riders r
            ON o.rider_id = r.id
        WHERE o.id = ?
          AND o.user_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    exit("Unable to load order information.");
}

$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();

$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    http_response_code(404);
    exit("Order not found. Please check your account and order number.");
}

if ($order['order_type'] !== 'Delivery') {
    http_response_code(400);
    exit("This order is not a delivery order.");
}

$riderLat = $order['rider_lat'];
$riderLng = $order['rider_lng'];

$hasGPS = (
    $riderLat !== null &&
    $riderLng !== null &&
    $order['rider_location_updated'] !== null &&
    is_numeric($riderLat) &&
    is_numeric($riderLng) &&
    (float)$riderLat >= -90 &&
    (float)$riderLat <= 90 &&
    (float)$riderLng >= -180 &&
    (float)$riderLng <= 180
);

$gpsUpdated = $hasGPS
    ? date('M d, Y h:i A', strtotime($order['rider_location_updated']))
    : 'Waiting for rider GPS';

$steps = [
    'Order Placed',
    'Preparing',
    'Ready for Pickup',
    'Out for Delivery',
    'Delivered'
];

$current = $order['delivery_status'] ?: 'Order Placed';
$currentIndex = array_search($current, $steps, true);

if ($currentIndex === false) {
    $currentIndex = 0;
}

$isDelivered = $current === 'Delivered';

$updatedAt = !empty($order['delivery_updated_at'])
    ? date('M d, Y h:i A', strtotime($order['delivery_updated_at']))
    : 'Awaiting update';

$createdAt = !empty($order['created_at'])
    ? date('M d, Y h:i A', strtotime($order['created_at']))
    : 'Not available';

$paymentStatus = $order['payment_status'] ?? 'Unpaid';

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function statusClass($status) {
    $value = strtolower(trim((string)$status));

    if (in_array($value, ['completed', 'delivered', 'verified', 'paid', 'approved'], true)) {
        return 'success';
    }

    if (in_array($value, ['cancelled', 'canceled', 'rejected', 'failed'], true)) {
        return 'danger';
    }

    if (in_array($value, ['pending', 'unpaid', 'preparing', 'order placed'], true)) {
        return 'pending';
    }

    return 'neutral';
}

$paymentClass = statusClass($paymentStatus);

$mapUrl = $hasGPS
    ? 'https://www.google.com/maps?q=' . urlencode((string)$riderLat . ',' . (string)$riderLng) . '&z=16&output=embed'
    : '';

$mapLink = $hasGPS
    ? 'https://www.google.com/maps?q=' . urlencode((string)$riderLat . ',' . (string)$riderLng)
    : '';

$dashboardUrl = (($_SESSION['role'] ?? '') === 'admin')
    ? 'admin/dashboard.php'
    : 'dashboard.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="refresh" content="10">

<title>Bean & Brew | Track Delivery</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --brown: #3b2419;
    --brown-light: #654331;
    --coffee: #8b5e43;
    --cream: #faf6ef;
    --gold: #c59a5b;
    --text: #35251d;
    --muted: #88786d;
    --white: #ffffff;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--cream);
    color: var(--text);
    line-height: 1.6;
}

header {
    background: var(--brown);
    color: white;
    padding: 19px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    box-shadow: 0 4px 20px rgba(0,0,0,0.12);
}

.brand {
    font-family: 'Playfair Display', serif;
    font-size: 26px;
    font-weight: 800;
}

.brand span {
    color: var(--gold);
}

nav {
    display: flex;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
}

nav a {
    color: #f5eee7;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

nav a:hover {
    color: var(--gold);
}

.hero {
    background:
        linear-gradient(90deg, rgba(35,20,13,0.93), rgba(35,20,13,0.55)),
        url('https://images.unsplash.com/photo-1442512595331-e89e73853f31?auto=format&fit=crop&w=1800&q=85');
    background-size: cover;
    background-position: center;
    padding: 60px 8%;
    color: white;
}

.hero-content {
    max-width: 700px;
}

.eyebrow {
    color: var(--gold);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 3px;
    text-transform: uppercase;
    margin-bottom: 13px;
}

.hero h1 {
    font-family: 'Playfair Display', serif;
    font-size: clamp(36px, 5vw, 52px);
    margin-bottom: 12px;
}

.hero p {
    color: #e8dbcf;
    font-size: 14px;
    line-height: 1.8;
}

.container {
    max-width: 1150px;
    margin: auto;
    padding: 45px 6%;
}

.panel {
    background: white;
    border: 1px solid #eee4d9;
    border-radius: 15px;
    padding: 27px;
    margin-bottom: 25px;
    box-shadow: 0 8px 25px rgba(59,36,25,0.055);
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.panel-heading h2 {
    font-family: 'Playfair Display', serif;
    font-size: 23px;
    color: var(--brown);
}

.panel-heading p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 5px;
}

.order-number {
    background: #f5eee6;
    border-radius: 9px;
    padding: 12px 16px;
    color: var(--brown);
    font-weight: 800;
    font-size: 13px;
}

.status-overview {
    background: linear-gradient(135deg, #4a2c1e, #79533b);
    color: white;
    padding: 25px;
    border-radius: 13px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.status-overview small {
    display: block;
    color: #e4d4c5;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 7px;
}

.status-overview h2 {
    font-family: 'Playfair Display', serif;
    font-size: 25px;
}

.status-badge {
    display: inline-block;
    padding: 8px 13px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.success {
    background: #e5f4e8;
    color: #28733b;
}

.pending {
    background: #fff1dc;
    color: #a65a12;
}

.danger {
    background: #ffebee;
    color: #b71c1c;
}

.neutral {
    background: #eee8e2;
    color: #66564c;
}

.status-overview .status-badge {
    background: var(--gold);
    color: var(--brown);
}

.steps {
    list-style: none;
    margin-top: 25px;
}

.steps li {
    display: flex;
    gap: 16px;
    position: relative;
    padding-bottom: 27px;
    min-height: 67px;
}

.steps li:not(:last-child)::before {
    content: '';
    position: absolute;
    left: 15px;
    top: 34px;
    width: 3px;
    height: calc(100% - 20px);
    background: #e5ddd5;
}

.steps li.done:not(:last-child)::before {
    background: var(--coffee);
}

.dot {
    width: 33px;
    height: 33px;
    border-radius: 50%;
    background: #eee6de;
    color: var(--brown-light);
    display: grid;
    place-items: center;
    font-size: 12px;
    font-weight: 800;
    flex-shrink: 0;
    z-index: 1;
}

.steps li.done .dot {
    background: var(--coffee);
    color: white;
}

.steps li.active .dot {
    background: var(--gold);
    color: var(--brown);
    box-shadow: 0 0 0 5px rgba(197,154,91,0.17);
}

.step-copy strong {
    display: block;
    color: var(--brown);
    font-size: 14px;
}

.steps li.active .step-copy strong {
    color: var(--coffee);
}

.step-copy small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-top: 3px;
}

.map-container {
    width: 100%;
    height: 380px;
    border-radius: 12px;
    overflow: hidden;
    background: #f1e7dc;
    margin-top: 15px;
    border: 1px solid #e8ddd2;
}

.map {
    width: 100%;
    height: 100%;
    border: 0;
}

.gps-waiting {
    min-height: 250px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    text-align: center;
    padding: 25px;
}

.gps-icon {
    font-size: 48px;
    margin-bottom: 13px;
}

.gps-waiting h3 {
    font-family: 'Playfair Display', serif;
    color: var(--brown);
    font-size: 22px;
    margin-bottom: 8px;
}

.gps-waiting p {
    color: var(--muted);
    font-size: 13px;
    max-width: 420px;
}

.map-link {
    display: inline-block;
    margin-top: 15px;
    color: var(--coffee);
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
}

.map-link:hover {
    text-decoration: underline;
}

.gps-time {
    color: var(--muted);
    font-size: 12px;
    margin-top: 12px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
}

.info-box {
    background: #fcfaf7;
    border: 1px solid #eee6dd;
    border-radius: 10px;
    padding: 16px;
    overflow-wrap: anywhere;
}

.info-box small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.7px;
    margin-bottom: 7px;
}

.info-box strong {
    color: var(--brown);
    font-size: 13px;
}

.rider-card {
    display: flex;
    align-items: center;
    gap: 17px;
    background: #fcfaf7;
    border: 1px solid #eee6dd;
    border-radius: 12px;
    padding: 20px;
    margin-top: 15px;
}

.rider-icon {
    width: 55px;
    height: 55px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #efe2d7;
    font-size: 27px;
    flex-shrink: 0;
}

.rider-details h3 {
    font-family: 'Playfair Display', serif;
    color: var(--brown);
    font-size: 19px;
}

.rider-details p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 4px;
    overflow-wrap: anywhere;
}

.rider-details a {
    color: var(--coffee);
    font-weight: 800;
    text-decoration: none;
}

.proof-image {
    width: 100%;
    max-width: 550px;
    max-height: 450px;
    object-fit: contain;
    display: block;
    margin-top: 15px;
    border-radius: 12px;
    border: 1px solid #eaded3;
    background: #fcfaf7;
}

.proof-message {
    background: #fcfaf7;
    border: 1px solid #eee6dd;
    padding: 17px;
    border-radius: 9px;
    color: var(--brown-light);
    font-size: 13px;
}

.note {
    color: var(--muted);
    font-size: 11px;
    margin-top: 15px;
    line-height: 1.7;
}

.button {
    display: inline-block;
    background: var(--brown);
    color: white;
    text-decoration: none;
    padding: 12px 19px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 800;
    margin-top: 20px;
    transition: 0.2s;
}

.button:hover {
    background: var(--coffee);
    transform: translateY(-2px);
}

footer {
    background: #29180f;
    color: #d9c9bb;
    text-align: center;
    padding: 25px 15px;
    font-size: 12px;
    line-height: 1.8;
}

@media(max-width: 650px) {
    header {
        padding: 18px 5%;
        flex-direction: column;
        align-items: flex-start;
    }

    nav {
        gap: 14px;
    }

    nav a {
        font-size: 12px;
    }

    .hero {
        padding: 45px 6%;
    }

    .container {
        padding: 30px 5%;
    }

    .panel {
        padding: 19px;
    }

    .info-grid {
        grid-template-columns: 1fr;
    }

    .map-container {
        height: 300px;
    }

    .status-overview h2 {
        font-size: 21px;
    }

    .rider-card {
        align-items: flex-start;
    }
}
</style>
</head>

<body>

<header>
    <div class="brand">☕ Bean <span>&</span> Brew</div>

    <nav>
        <a href="<?= h($dashboardUrl) ?>">Dashboard</a>
        <a href="menu.php">Coffee Menu</a>
        <a href="cart.php">My Cart</a>
        <a href="orders.php">My Orders</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<section class="hero">
    <div class="hero-content">
        <div class="eyebrow">Bean & Brew Delivery Service</div>
        <h1>Track Your Delivery</h1>
        <p>
            Your favorite coffee is on its way. Follow your order progress
            and check your rider's latest available location.
        </p>
    </div>
</section>

<main class="container">

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h2>Delivery Overview</h2>
                <p>Your latest order information and delivery progress.</p>
            </div>

            <div class="order-number">
                ORDER #<?= (int)$order['id'] ?>
            </div>
        </div>

        <div class="status-overview">
            <div>
                <small>Current Delivery Status</small>
                <h2><?= h($current) ?></h2>
            </div>

            <span class="status-badge">
                <?= h($current) ?>
            </span>
        </div>

        <div class="eyebrow">Delivery Progress</div>

        <ol class="steps">

            <?php foreach ($steps as $index => $step): ?>

                <li class="<?= $index <= $currentIndex ? 'done' : '' ?> <?= $index === $currentIndex ? 'active' : '' ?>">

                    <span class="dot">
                        <?= $index < $currentIndex ? '✓' : ($index + 1) ?>
                    </span>

                    <span class="step-copy">
                        <strong><?= h($step) ?></strong>

                        <small>
                            <?= $index === $currentIndex
                                ? 'Current status'
                                : ($index < $currentIndex
                                    ? 'Completed'
                                    : 'Waiting') ?>
                        </small>
                    </span>

                </li>

            <?php endforeach; ?>

        </ol>

        <p class="note">
            Last delivery update: <?= h($updatedAt) ?>
        </p>

    </section>

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h2>📍 Live Rider Location</h2>
                <p>Check the latest GPS location shared by your rider.</p>
            </div>

            <?php if ($hasGPS): ?>
                <span class="status-badge success">GPS Available</span>
            <?php else: ?>
                <span class="status-badge pending">Waiting for GPS</span>
            <?php endif; ?>
        </div>

        <?php if ($hasGPS): ?>

            <div class="map-container">
                <iframe
                    class="map"
                    loading="lazy"
                    src="<?= h($mapUrl) ?>"
                    allowfullscreen
                    referrerpolicy="no-referrer-when-downgrade">
                </iframe>
            </div>

            <p class="gps-time">
                Last GPS update: <?= h($gpsUpdated) ?>
            </p>

            <a class="map-link" href="<?= h($mapLink) ?>" target="_blank" rel="noopener noreferrer">
                Open rider location in Google Maps
            </a>

        <?php else: ?>

            <div class="gps-waiting">
                <div class="gps-icon">📍</div>
                <h3>Waiting for Rider Location</h3>
                <p>
                    Your rider's GPS location will appear here once the rider
                    starts sharing their location.
                </p>
            </div>

        <?php endif; ?>

        <p class="note">
            This page refreshes automatically every 10 seconds to check for new rider location updates.
        </p>

    </section>

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h2>Delivery Rider</h2>
                <p>Information about your assigned delivery rider.</p>
            </div>
        </div>

        <div class="rider-card">

            <div class="rider-icon">🛵</div>

            <div class="rider-details">

                <h3><?= h($order['rider_name'] ?: 'Not assigned yet') ?></h3>

                <?php if (!empty($order['rider_phone'])): ?>

                    <p>
                        Contact:
                        <a href="tel:<?= h($order['rider_phone']) ?>">
                            <?= h($order['rider_phone']) ?>
                        </a>
                    </p>

                <?php else: ?>

                    <p>Rider contact information is not available yet.</p>

                <?php endif; ?>

            </div>

        </div>

    </section>

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h2>Order Information</h2>
                <p>Details of your Bean & Brew purchase.</p>
            </div>
        </div>

        <div class="info-grid">

            <div class="info-box">
                <small>Order Number</small>
                <strong>#<?= (int)$order['id'] ?></strong>
            </div>

            <div class="info-box">
                <small>Order Type</small>
                <strong><?= h($order['order_type']) ?></strong>
            </div>

            <div class="info-box">
                <small>Payment Status</small>
                <strong>
                    <span class="status-badge <?= h($paymentClass) ?>">
                        <?= h($paymentStatus) ?>
                    </span>
                </strong>
            </div>

            <div class="info-box">
                <small>Order Status</small>
                <strong>
                    <span class="status-badge <?= h(statusClass($order['status'])) ?>">
                        <?= h($order['status']) ?>
                    </span>
                </strong>
            </div>

            <div class="info-box">
                <small>Delivery Address</small>
                <strong><?= nl2br(h($order['delivery_address'] ?? 'No address provided')) ?></strong>
            </div>

            <div class="info-box">
                <small>Total Amount</small>
                <strong>₱<?= number_format((float)$order['total_amount'], 2) ?></strong>
            </div>

            <div class="info-box">
                <small>Order Date</small>
                <strong><?= h($createdAt) ?></strong>
            </div>

            <div class="info-box">
                <small>Assigned Rider ID</small>
                <strong>
                    <?= $order['rider_id'] !== null
                        ? '#' . (int)$order['rider_id']
                        : 'Not assigned yet' ?>
                </strong>
            </div>

        </div>

    </section>

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h2>📸 Delivery Proof</h2>
                <p>Confirmation photo uploaded by your rider.</p>
            </div>
        </div>

        <?php if ($isDelivered && !empty($order['delivery_proof'])): ?>

            <div class="proof-message">
                Your order has been successfully delivered!
            </div>

            <img
                src="<?= h($order['delivery_proof']) ?>"
                alt="Delivery Proof Photo"
                class="proof-image"
                loading="lazy"
            >

            <p class="note">
                This photo was uploaded by your delivery rider as confirmation of delivery.
            </p>

        <?php elseif ($isDelivered): ?>

            <div class="proof-message">
                Your order is marked as delivered, but no photo proof is available.
            </div>

        <?php else: ?>

            <div class="proof-message">
                Your delivery proof photo will appear here once your rider completes the delivery.
            </div>

        <?php endif; ?>

    </section>

    <a href="orders.php" class="button">← Back to My Orders</a>

</main>

<footer>
    <p>&copy; <?= date('Y') ?> Bean & Brew Coffee Shop.</p>
    <p>Fresh coffee, fresh beginnings. ☕</p>
</footer>

</body>
</html>
