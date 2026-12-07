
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

$dailySales = 0;
$weeklySales = 0;
$monthlySales = 0;

$dailyOrders = 0;
$weeklyOrders = 0;
$monthlyOrders = 0;

$result = $conn->query("
    SELECT
        COALESCE(SUM(CASE
            WHEN DATE(created_at) = CURDATE()
            THEN total_amount ELSE 0
        END), 0) AS daily_sales,

        COALESCE(SUM(CASE
            WHEN YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)
            THEN total_amount ELSE 0
        END), 0) AS weekly_sales,

        COALESCE(SUM(CASE
            WHEN YEAR(created_at) = YEAR(CURDATE())
            AND MONTH(created_at) = MONTH(CURDATE())
            THEN total_amount ELSE 0
        END), 0) AS monthly_sales,

        SUM(CASE
            WHEN DATE(created_at) = CURDATE()
            THEN 1 ELSE 0
        END) AS daily_orders,

        SUM(CASE
            WHEN YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)
            THEN 1 ELSE 0
        END) AS weekly_orders,

        SUM(CASE
            WHEN YEAR(created_at) = YEAR(CURDATE())
            AND MONTH(created_at) = MONTH(CURDATE())
            THEN 1 ELSE 0
        END) AS monthly_orders

    FROM orders
    WHERE status = 'Completed'
    AND payment_status = 'Verified'
");

if ($result) {
    $sales = $result->fetch_assoc();

    $dailySales = (float)$sales['daily_sales'];
    $weeklySales = (float)$sales['weekly_sales'];
    $monthlySales = (float)$sales['monthly_sales'];

    $dailyOrders = (int)$sales['daily_orders'];
    $weeklyOrders = (int)$sales['weekly_orders'];
    $monthlyOrders = (int)$sales['monthly_orders'];
}

$bestSellingProducts = $conn->query("
    SELECT
        products.product_name,
        SUM(order_items.quantity) AS total_quantity,
        SUM(order_items.quantity * order_items.price) AS total_revenue
    FROM order_items
    INNER JOIN orders
        ON order_items.order_id = orders.id
    INNER JOIN products
        ON order_items.product_id = products.id
    WHERE orders.status = 'Completed'
    AND orders.payment_status = 'Verified'
    AND YEAR(orders.created_at) = YEAR(CURDATE())
    AND MONTH(orders.created_at) = MONTH(CURDATE())
    GROUP BY products.id, products.product_name
    ORDER BY total_quantity DESC
    LIMIT 10
");

$recentSales = $conn->query("
    SELECT
        orders.id,
        orders.total_amount,
        orders.created_at,
        users.fullname
    FROM orders
    LEFT JOIN users
        ON orders.user_id = users.id
    WHERE orders.status = 'Completed'
    AND orders.payment_status = 'Verified'
    ORDER BY orders.created_at DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | Sales Reports</title>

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
    margin-bottom: 20px;
}

.welcome h1 {
    margin-bottom: 8px;
}

.welcome p {
    color: #795548;
}

.print-heading {
    display: none;
}

.print-button {
    background: #5d4037;
    color: white;
    border: none;
    padding: 12px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    margin-bottom: 25px;
}

.print-button:hover {
    background: #795548;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 30px;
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

.stat-card .amount {
    font-size: 27px;
    font-weight: bold;
}

.stat-card .orders {
    color: #795548;
    font-size: 14px;
    margin-top: 10px;
}

.daily {
    border-left-color: #e0a126;
}

.weekly {
    border-left-color: #1976d2;
}

.monthly {
    border-left-color: #388e3c;
}

.report-container {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.07);
    margin-bottom: 30px;
    overflow-x: auto;
}

.report-container h2 {
    margin-bottom: 10px;
}

.description {
    color: #795548;
    font-size: 14px;
    margin-bottom: 15px;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
    min-width: 550px;
}

th, td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

th {
    background: #f5eee7;
}

.empty {
    text-align: center;
    color: #795548;
    padding: 25px;
}

@media(max-width: 1000px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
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

@media print {
    @page {
        size: A4;
        margin: 15mm;
    }

    body {
        background: white;
        color: black;
    }

    header,
    .sidebar,
    .print-button {
        display: none !important;
    }

    .layout {
        display: block;
    }

    .main {
        padding: 0;
        width: 100%;
    }

    .welcome {
        display: none;
    }

    .print-heading {
        display: block;
        text-align: center;
        margin-bottom: 25px;
    }

    .print-heading h1 {
        margin-bottom: 8px;
    }

    .stats {
        grid-template-columns: repeat(3, 1fr);
        gap: 10px;
    }

    .stat-card,
    .report-container {
        box-shadow: none;
        border: 1px solid #ddd;
        break-inside: avoid;
    }

    .report-container {
        margin-bottom: 20px;
        padding: 15px;
    }

    table {
        min-width: 0;
        width: 100%;
        font-size: 11px;
    }

    th, td {
        padding: 8px;
    }

    .description {
        color: black;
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

    <h3>ADMIN PANEL</h3>

    <a href="dashboard.php">Dashboard</a>

    <a href="manage_orders.php">Manage Orders</a>

    <a href="manage_products.php">Manage Products</a>

    <a href="verify_payments.php">Verify Payments</a>

    <a href="delivery_riders.php">🛵 Delivery Riders</a>

    <a href="reports.php" class="active">📊 Sales Reports</a>

    <a href="../menu.php">View Customer Menu</a>

</aside>

<main class="main">

    <div class="welcome">
        <h1>Sales Reports & Analytics 📊</h1>
        <p>
            Welcome, <?php echo htmlspecialchars($fullname); ?>!
            Here's the sales performance of Bean & Brew.
        </p>
    </div>

    <div class="print-heading">
        <h1>☕ Bean & Brew</h1>
        <h2>Sales Report</h2>
        <p>Generated: <?php echo date('F d, Y h:i A'); ?></p>
        <p>Completed Orders with Verified Payments</p>
    </div>

    <button class="print-button" onclick="window.print()">
        🖨️ Print / Download PDF
    </button>

    <div class="stats">

        <div class="stat-card daily">
            <h3>Daily Sales</h3>
            <p class="amount">
                ₱<?php echo number_format($dailySales, 2); ?>
            </p>
            <p class="orders">
                <?php echo number_format($dailyOrders); ?> completed orders today
            </p>
        </div>

        <div class="stat-card weekly">
            <h3>Weekly Sales</h3>
            <p class="amount">
                ₱<?php echo number_format($weeklySales, 2); ?>
            </p>
            <p class="orders">
                <?php echo number_format($weeklyOrders); ?> completed orders this week
            </p>
        </div>

        <div class="stat-card monthly">
            <h3>Monthly Sales</h3>
            <p class="amount">
                ₱<?php echo number_format($monthlySales, 2); ?>
            </p>
            <p class="orders">
                <?php echo number_format($monthlyOrders); ?> completed orders this month
            </p>
        </div>

    </div>

    <div class="report-container">

        <h2>🏆 Best-Selling Products</h2>

        <p class="description">
            Top 10 products based on quantity sold this month.
        </p>

        <table>

            <thead>
                <tr>
                    <th>Rank</th>
                    <th>Product Name</th>
                    <th>Quantity Sold</th>
                    <th>Total Revenue</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($bestSellingProducts && $bestSellingProducts->num_rows > 0): ?>

                <?php $rank = 1; ?>

                <?php while ($product = $bestSellingProducts->fetch_assoc()): ?>

                    <tr>
                        <td>#<?php echo $rank++; ?></td>

                        <td>
                            <?php echo htmlspecialchars($product['product_name']); ?>
                        </td>

                        <td>
                            <?php echo number_format((int)$product['total_quantity']); ?>
                        </td>

                        <td>
                            ₱<?php echo number_format((float)$product['total_revenue'], 2); ?>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="4" class="empty">
                        No completed sales this month yet.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

    <div class="report-container">

        <h2>🧾 Recent Completed Sales</h2>

        <p class="description">
            Latest 10 orders with verified payments and completed status.
        </p>

        <table>

            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Total Sales</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($recentSales && $recentSales->num_rows > 0): ?>

                <?php while ($sale = $recentSales->fetch_assoc()): ?>

                    <tr>
                        <td>#<?php echo (int)$sale['id']; ?></td>

                        <td>
                            <?php echo htmlspecialchars($sale['fullname'] ?? 'Unknown'); ?>
                        </td>

                        <td>
                            <?php echo date('M d, Y h:i A', strtotime($sale['created_at'])); ?>
                        </td>

                        <td>
                            ₱<?php echo number_format((float)$sale['total_amount'], 2); ?>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="4" class="empty">
                        No completed sales yet.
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
