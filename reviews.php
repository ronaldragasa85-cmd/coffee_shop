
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

$summaryQuery = $conn->query("
    SELECT
        COUNT(*) AS total_reviews,
        COALESCE(AVG(rating), 0) AS average_rating,
        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) AS five_star_reviews
    FROM product_reviews
");

if (!$summaryQuery) {
    die("Database error: " . $conn->error);
}

$summary = $summaryQuery->fetch_assoc();

$reviewsQuery = $conn->query("
    SELECT
        pr.id,
        pr.rating,
        pr.comment,
        pr.created_at,
        pr.order_id,
        u.fullname,
        p.product_name
    FROM product_reviews pr
    LEFT JOIN users u ON pr.user_id = u.id
    LEFT JOIN products p ON pr.product_id = p.id
    ORDER BY pr.created_at DESC, pr.id DESC
");

if (!$reviewsQuery) {
    die("Database error: " . $conn->error);
}

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Customer Reviews | Bean & Brew Admin</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f5f1ed;
    color: #4e342e;
}

header {
    background: #4e342e;
    color: white;
    padding: 18px 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

header h2 {
    font-size: 23px;
}

header a {
    color: white;
    text-decoration: none;
}

.layout {
    display: flex;
    min-height: calc(100vh - 65px);
}

.sidebar {
    width: 230px;
    background: #3e2723;
    padding: 25px 15px;
    flex-shrink: 0;
}

.sidebar h3 {
    color: #d7ccc8;
    margin: 0 10px 20px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 13px 12px;
    border-radius: 7px;
    margin-bottom: 7px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #795548;
}

.main {
    flex: 1;
    padding: 30px;
    min-width: 0;
}

.welcome {
    margin-bottom: 25px;
}

.welcome h1 {
    margin-bottom: 8px;
}

.welcome p {
    color: #795548;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.stat-card p {
    color: #795548;
    font-size: 14px;
    margin-bottom: 12px;
}

.stat-card h2 {
    font-size: 28px;
}

.stars {
    color: #e6a700;
    letter-spacing: 2px;
}

.review-section {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.review-section h2 {
    margin-bottom: 20px;
}

.review-table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th,
td {
    padding: 14px 12px;
    border-bottom: 1px solid #eee;
    text-align: left;
    vertical-align: top;
    font-size: 14px;
}

th {
    background: #f5f1ed;
    color: #4e342e;
}

.rating {
    color: #e6a700;
    font-size: 17px;
    white-space: nowrap;
}

.comment {
    max-width: 280px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.empty {
    text-align: center;
    padding: 35px 15px;
    color: #795548;
}

@media(max-width: 800px) {
    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
    }

    .main {
        padding: 20px 15px;
    }

    .stats {
        grid-template-columns: 1fr;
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
        <h3>Admin Panel</h3>

        <a href="dashboard.php">Dashboard</a>
        <a href="manage_orders.php">Manage Orders</a>
        <a href="manage_products.php">Manage Products</a>
        <a href="verify_payments.php">Verify Payments</a>
        <a href="delivery_riders.php">Delivery Riders</a>
        <a href="reports.php">Sales Reports</a>
        <a href="reviews.php" class="active">Customer Reviews</a>
        <a href="../menu.php">View Customer Menu</a>
    </aside>

    <main class="main">

        <div class="welcome">
            <h1>Customer Reviews ⭐</h1>
            <p>
                Welcome, <?= h($fullname) ?>!
                View customer ratings and feedback.
            </p>
        </div>

        <div class="stats">

            <div class="stat-card">
                <p>Total Reviews</p>
                <h2><?= (int)$summary['total_reviews'] ?></h2>
            </div>

            <div class="stat-card">
                <p>Average Rating</p>
                <h2>
                    <?= number_format((float)$summary['average_rating'], 1) ?>
                    <span class="stars">★</span>
                </h2>
            </div>

            <div class="stat-card">
                <p>5-Star Reviews</p>
                <h2><?= (int)$summary['five_star_reviews'] ?></h2>
            </div>

        </div>

        <section class="review-section">

            <h2>All Customer Feedback</h2>

            <div class="review-table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Product</th>
                            <th>Order</th>
                            <th>Rating</th>
                            <th>Comment</th>
                            <th>Date</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($reviewsQuery->num_rows > 0): ?>

                        <?php while ($review = $reviewsQuery->fetch_assoc()): ?>

                            <tr>
                                <td>
                                    <?= h($review['fullname'] ?? 'Unknown Customer') ?>
                                </td>

                                <td>
                                    <?= h($review['product_name'] ?? 'Product unavailable') ?>
                                </td>

                                <td>
                                    #<?= (int)$review['order_id'] ?>
                                </td>

                                <td>
                                    <span class="rating">
                                        <?= str_repeat('★', (int)$review['rating']) ?>
                                        <?= str_repeat('☆', 5 - (int)$review['rating']) ?>
                                    </span>
                                </td>

                                <td class="comment">
                                    <?= $review['comment'] !== null && trim($review['comment']) !== ''
                                        ? nl2br(h($review['comment']))
                                        : 'No comment'
                                    ?>
                                </td>

                                <td>
                                    <?= h(date('M d, Y h:i A', strtotime($review['created_at']))) ?>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty">
                                No customer reviews yet.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$conn->close();
?>
