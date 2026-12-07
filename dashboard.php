
<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../menu.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Administrator';

$totalOrders = 0;
$totalSales = 0;
$pendingOrders = 0;
$totalProducts = 0;
$pendingSales = 0;
$pendingPayments = 0;

$result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM orders
     WHERE payment_status = 'Pending Verification'"
);

if ($result) {
    $pendingPayments = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query(
    "SELECT COUNT(*) AS total FROM orders"
);

if ($result) {
    $totalOrders = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query(
    "SELECT COALESCE(SUM(total_amount), 0) AS total
     FROM orders
     WHERE payment_status = 'Verified'
     AND status = 'Completed'"
);

if ($result) {
    $totalSales = (float)$result->fetch_assoc()['total'];
}

$result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM orders
     WHERE status = 'Pending'"
);

if ($result) {
    $pendingOrders = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query(
    "SELECT COUNT(*) AS total FROM products"
);

if ($result) {
    $totalProducts = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query(
    "SELECT COALESCE(SUM(total_amount), 0) AS total
     FROM orders
     WHERE status = 'Pending'"
);

if ($result) {
    $pendingSales = (float)$result->fetch_assoc()['total'];
}

$lowStockProducts = $conn->query(
    "SELECT id, product_name, stock
     FROM products
     WHERE stock > 0 AND stock <= 10
     ORDER BY stock ASC, product_name ASC"
);

$outOfStockProducts = $conn->query(
    "SELECT id, product_name, stock
     FROM products
     WHERE stock <= 0
     ORDER BY product_name ASC"
);

$lowStockCount = $lowStockProducts ? $lowStockProducts->num_rows : 0;
$outOfStockCount = $outOfStockProducts ? $outOfStockProducts->num_rows : 0;

$recentOrders = $conn->query(
    "SELECT
        orders.id,
        orders.order_type,
        orders.total_amount,
        orders.status,
        orders.payment_status,
        orders.created_at,
        users.fullname
     FROM orders
     LEFT JOIN users
     ON orders.user_id = users.id
     ORDER BY orders.id DESC
     LIMIT 5"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | Admin Dashboard</title>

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
    background: #795548;
    padding: 10px 18px;
    border-radius: 7px;
}

.layout {
    display: flex;
    min-height: calc(100vh - 70px);
}

.sidebar {
    width: 240px;
    min-width: 240px;
    background: #5d4037;
    padding: 30px 15px;
}

.sidebar h3 {
    color: #d7ccc8;
    padding: 0 12px;
    margin-bottom: 25px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 10px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #8d6e63;
}

.main {
    flex: 1;
    padding: 35px;
    min-width: 0;
}

.welcome {
    margin-bottom: 30px;
}

.welcome h1 {
    margin-bottom: 8px;
}

.welcome p {
    color: #795548;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 35px;
}

.stat-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.07);
    border-left: 5px solid #795548;
}

.stat-card h3 {
    color: #795548;
    font-size: 15px;
    margin-bottom: 12px;
}

.stat-card p {
    font-size: 27px;
    font-weight: bold;
}

.sales-card {
    border-left-color: #388e3c;
}

.pending-card {
    border-left-color: #e0a126;
}

.products-card {
    border-left-color: #8d6e63;
}

.low-stock-card {
    border-left-color: #e0a126;
}

.out-stock-card {
    border-left-color: #c62828;
}

.inventory-container,
.table-container {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.07);
    margin-bottom: 30px;
}

.inventory-container h2,
.table-container h2 {
    margin-bottom: 10px;
}

.section-description {
    color: #795548;
    font-size: 14px;
    margin-bottom: 20px;
}

.inventory-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.inventory-box {
    border-radius: 10px;
    padding: 20px;
    background: #fffaf3;
}

.inventory-box.low {
    border: 1px solid #f0c36d;
}

.inventory-box.out {
    border: 1px solid #e7a5a5;
}

.inventory-box h3 {
    margin-bottom: 15px;
    font-size: 17px;
}

.inventory-box.low h3 {
    color: #9a6700;
}

.inventory-box.out h3 {
    color: #b71c1c;
}

.inventory-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 12px 0;
    border-bottom: 1px solid #eee;
}

.inventory-item:last-child {
    border-bottom: none;
}

.product-name {
    font-weight: 600;
    overflow-wrap: anywhere;
}

.stock-label {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    white-space: nowrap;
}

.low-label {
    background: #fff3cd;
    color: #856404;
}

.out-label {
    background: #fee2e2;
    color: #991b1b;
}

.empty-message {
    color: #795548;
    padding: 10px 0;
}

.manage-link {
    display: inline-block;
    margin-top: 15px;
    color: #6d4c41;
    font-weight: bold;
    text-decoration: none;
}

.manage-link:hover {
    text-decoration: underline;
}

.table-container {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
    min-width: 700px;
}

th, td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

th {
    background: #f5eee7;
}

.status {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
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

.verified {
    background: #d1fae5;
    color: #065f46;
}

.rejected {
    background: #fee2e2;
    color: #991b1b;
}

.unverified {
    background: #fff3cd;
    color: #856404;
}

@media(max-width: 1000px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 750px) {
    .inventory-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 650px) {
    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
    }

    .main {
        padding: 20px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    header {
        padding: 18px;
    }
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew Admin</h2>
    <a href="../logout.php">Logout</a>
</header>

<div class="layout">

<aside class="sidebar">
    
    <a href="reports.php">📊 Sales Reports</a>

    <h3>ADMIN PANEL</h3>

    <a href="dashboard.php" class="active">Dashboard</a>

    <a href="manage_orders.php">Manage Orders</a>

    <a href="manage_products.php">Manage Products</a>

    <a href="verify_payments.php">
        Verify Payments (<?php echo $pendingPayments; ?>)
    </a>

    <a href="delivery_riders.php">🛵 Delivery Riders</a>

    <a href="../menu.php">View Customer Menu</a>

</aside>

<main class="main">

    <div class="welcome">
        <h1>
            Welcome, <?php echo htmlspecialchars($fullname); ?>!
        </h1>
        <p>Here's what's happening at Bean & Brew today. ☕</p>
    </div>

    <div class="stats">

        <div class="stat-card pending-card">
            <h3>Pending Payments</h3>
            <p><?php echo number_format($pendingPayments); ?></p>
        </div>

        <div class="stat-card">
            <h3>Total Orders</h3>
            <p><?php echo number_format($totalOrders); ?></p>
        </div>

        <div class="stat-card sales-card">
            <h3>Total Sales</h3>
            <p>₱<?php echo number_format($totalSales, 2); ?></p>
        </div>

        <div class="stat-card pending-card">
            <h3>Pending Orders</h3>
            <p><?php echo number_format($pendingOrders); ?></p>
        </div>

        <div class="stat-card products-card">
            <h3>Total Products</h3>
            <p><?php echo number_format($totalProducts); ?></p>
        </div>

        <div class="stat-card pending-card">
            <h3>Pending Sales</h3>
            <p>₱<?php echo number_format($pendingSales, 2); ?></p>
        </div>

        <div class="stat-card low-stock-card">
            <h3>Low Stock Products</h3>
            <p><?php echo number_format($lowStockCount); ?></p>
        </div>

        <div class="stat-card out-stock-card">
            <h3>Out of Stock Products</h3>
            <p><?php echo number_format($outOfStockCount); ?></p>
        </div>

    </div>

    <div class="inventory-container">

        <h2>📦 Inventory Alerts</h2>

        <p class="section-description">
            Monitor products that need restocking.
        </p>

        <div class="inventory-grid">

            <div class="inventory-box low">

                <h3>⚠️ Low Stock (10 or below)</h3>

                <?php if ($lowStockCount > 0): ?>

                    <?php while ($product = $lowStockProducts->fetch_assoc()): ?>

                        <div class="inventory-item">
                            <span class="product-name">
                                <?php echo htmlspecialchars($product['product_name']); ?>
                            </span>

                            <span class="stock-label low-label">
                                <?php echo (int)$product['stock']; ?> left
                            </span>
                        </div>

                    <?php endwhile; ?>

                <?php else: ?>

                    <p class="empty-message">
                        All products have sufficient stock.
                    </p>

                <?php endif; ?>

                <a href="manage_products.php" class="manage-link">
                    Manage Products →
                </a>

            </div>

            <div class="inventory-box out">

                <h3>🚫 Out of Stock</h3>

                <?php if ($outOfStockCount > 0): ?>

                    <?php while ($product = $outOfStockProducts->fetch_assoc()): ?>

                        <div class="inventory-item">
                            <span class="product-name">
                                <?php echo htmlspecialchars($product['product_name']); ?>
                            </span>

                            <span class="stock-label out-label">
                                Out of Stock
                            </span>
                        </div>

                    <?php endwhile; ?>

                <?php else: ?>

                    <p class="empty-message">
                        No products are currently out of stock.
                    </p>

                <?php endif; ?>

                <a href="manage_products.php" class="manage-link">
                    Manage Products →
                </a>

            </div>

        </div>

    </div>

    <div class="table-container">

        <h2>Recent Orders</h2>

        <table>

            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Customer</th>
                    <th>Order Type</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($recentOrders && $recentOrders->num_rows > 0): ?>

                <?php while ($order = $recentOrders->fetch_assoc()): ?>

                    <?php
                    $status = strtolower(trim($order['status'] ?? 'pending'));

                    $statusClass = in_array(
                        $status,
                        ['pending', 'preparing', 'ready', 'completed', 'cancelled'],
                        true
                    ) ? $status : 'pending';

                    $paymentStatus = strtolower(
                        trim($order['payment_status'] ?? 'unverified')
                    );

                    $paymentClass = $paymentStatus === 'verified'
                        ? 'verified'
                        : ($paymentStatus === 'rejected'
                            ? 'rejected'
                            : 'unverified');
                    ?>

                    <tr>
                        <td>#<?php echo (int)$order['id']; ?></td>

                        <td>
                            <?php echo htmlspecialchars($order['fullname'] ?? 'Unknown'); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($order['order_type'] ?? 'N/A'); ?>
                        </td>

                        <td>
                            ₱<?php echo number_format((float)$order['total_amount'], 2); ?>
                        </td>

                        <td>
                            <span class="status <?php echo $paymentClass; ?>">
                                <?php
                                echo htmlspecialchars(
                                    ucwords(str_replace('_', ' ', $order['payment_status'] ?? 'Pending'))
                                );
                                ?>
                            </span>
                        </td>

                        <td>
                            <span class="status <?php echo $statusClass; ?>">
                                <?php echo htmlspecialchars(ucfirst($status)); ?>
                            </span>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="6" style="text-align:center;">
                        No orders yet.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</main>

</div>

</body>
</html>
