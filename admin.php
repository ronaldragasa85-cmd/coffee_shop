<?php
session_start();
require_once "db.php";

error_reporting(E_ALL);
ini_set("display_errors", 1);

if (!isset($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

$checkAdmin = $pdo->prepare(
    "SELECT role FROM users WHERE id = :id LIMIT 1"
);
$checkAdmin->execute([":id" => $_SESSION["user_id"]]);
$account = $checkAdmin->fetch(PDO::FETCH_ASSOC);

if (!$account || $account["role"] !== "admin") {
    http_response_code(403);
    exit("Access denied. Admin account required.");
}

if (empty($_SESSION["admin_token"])) {
    $_SESSION["admin_token"] = bin2hex(random_bytes(32));
}

$allowedStatuses = [
    "Pending",
    "Preparing",
    "Ready",
    "Completed"
];

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["admin_token"] ?? "";
    $orderId = filter_input(
        INPUT_POST,
        "order_id",
        FILTER_VALIDATE_INT
    );
    $newStatus = $_POST["status"] ?? "";

    if (!hash_equals($_SESSION["admin_token"], $token)) {
        $message = "Invalid request. Please refresh the page.";
    } elseif (!$orderId || !in_array($newStatus, $allowedStatuses, true)) {
        $message = "Invalid order or status.";
    } else {
        $update = $pdo->prepare(
            "UPDATE orders SET status = :status WHERE id = :id"
        );

        $update->execute([
            ":status" => $newStatus,
            ":id" => $orderId
        ]);

        header("Location: admin.php?updated=1");
        exit;
    }
}

$totalOrders = $pdo->query(
    "SELECT COUNT(*) FROM orders"
)->fetchColumn();

$pendingOrders = $pdo->query(
    "SELECT COUNT(*) FROM orders WHERE status = 'Pending'"
)->fetchColumn();

$completedOrders = $pdo->query(
    "SELECT COUNT(*) FROM orders WHERE status = 'Completed'"
)->fetchColumn();

$totalSales = $pdo->query(
    "SELECT COALESCE(SUM(total_amount), 0)
     FROM orders
     WHERE status = 'Completed'"
)->fetchColumn();

$orderQuery = $pdo->query(
    "SELECT
        o.id,
        o.user_id,
        o.order_type,
        o.table_number,
        o.total_amount,
        o.status,
        o.created_at,
        u.fullname,
        u.email
     FROM orders o
     INNER JOIN users u ON o.user_id = u.id
     ORDER BY o.created_at DESC"
);

$orders = $orderQuery->fetchAll(PDO::FETCH_ASSOC);

$itemQuery = $pdo->query(
    "SELECT
        oi.order_id,
        oi.quantity,
        oi.price,
        p.product_name
     FROM order_items oi
     INNER JOIN products p ON oi.product_id = p.id
     ORDER BY oi.id ASC"
);

$allItems = $itemQuery->fetchAll(PDO::FETCH_ASSOC);

$itemsByOrder = [];

foreach ($allItems as $item) {
    $itemsByOrder[$item["order_id"]][] = $item;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | Admin Dashboard</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f5eee7;
    color: #4b2e26;
}

header {
    background: #422820;
    color: white;
    padding: 20px 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
}

header a {
    color: white;
    text-decoration: none;
}

.container {
    max-width: 1200px;
    margin: auto;
    padding: 25px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 15px;
    margin: 25px 0;
}

.card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 3px 10px #00000010;
}

.card h2 {
    font-size: 27px;
    margin: 10px 0;
}

.order-card {
    background: white;
    padding: 22px;
    margin-bottom: 20px;
    border-radius: 10px;
    box-shadow: 0 3px 10px #00000010;
}

.order-top {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    border-bottom: 1px solid #ddd;
    padding-bottom: 12px;
}

.order-items {
    padding: 10px 0;
    line-height: 1.8;
}

select {
    padding: 10px;
    border: 1px solid #ccc;
    border-radius: 6px;
}

button {
    background: #795548;
    color: white;
    padding: 10px 16px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
}

button:hover {
    background: #422820;
}

.status {
    font-weight: bold;
}

.message {
    color: #28743b;
    font-weight: bold;
}

@media (max-width: 600px) {
    .container {
        padding: 12px;
    }
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew | Admin</h2>
    <a href="dashboard.php">Customer Dashboard</a>
    <a href="manage_products.php">Manage Products</a>
</header>

<div class="container">

    <h1>Admin Dashboard</h1>
    <p>Welcome, <?= htmlspecialchars($_SESSION["fullname"] ?? "Admin") ?>!</p>

    <?php if (isset($_GET["updated"])): ?>
        <p class="message">Order status updated successfully!</p>
    <?php endif; ?>

    <?php if ($message): ?>
        <p class="message">
            <?= htmlspecialchars($message) ?>
        </p>
    <?php endif; ?>

    <div class="cards">

        <div class="card">
            <p>Total Orders</p>
            <h2><?= (int)$totalOrders ?></h2>
        </div>

        <div class="card">
            <p>Pending Orders</p>
            <h2><?= (int)$pendingOrders ?></h2>
        </div>

        <div class="card">
            <p>Completed Orders</p>
            <h2><?= (int)$completedOrders ?></h2>
        </div>

        <div class="card">
            <p>Completed Sales</p>
            <h2>₱<?= number_format((float)$totalSales, 2) ?></h2>
        </div>

    </div>

    <h2>Customer Orders</h2>

    <?php if (empty($orders)): ?>

        <p>No customer orders yet.</p>

    <?php else: ?>

        <?php foreach ($orders as $order): ?>

            <div class="order-card">

                <div class="order-top">
                    <div>
                        <h3>Order #<?= (int)$order["id"] ?></h3>

                        <p>
                            Customer:
                            <?= htmlspecialchars($order["fullname"]) ?>
                        </p>

                        <p>
                            Email:
                            <?= htmlspecialchars($order["email"]) ?>
                        </p>

                        <p>
                            Type:
                            <?= htmlspecialchars($order["order_type"]) ?>

                            <?php if ($order["order_type"] === "Dine-in"): ?>
                                | Table:
                                <?= htmlspecialchars($order["table_number"] ?? "") ?>
                            <?php endif; ?>
                        </p>

                        <small>
                            <?= htmlspecialchars(
                                date("M d, Y h:i A", strtotime($order["created_at"]))
                            ) ?>
                        </small>
                    </div>

                    <div>
                        <p class="status">
                            Status: <?= htmlspecialchars($order["status"]) ?>
                        </p>

                        <h3>
                            ₱<?= number_format((float)$order["total_amount"], 2) ?>
                        </h3>
                    </div>
                </div>

                <h4>Ordered Products</h4>

                <div class="order-items">
                    <?php foreach ($itemsByOrder[$order["id"]] ?? [] as $item): ?>

                        <div>
                            <?= htmlspecialchars($item["product_name"]) ?>
                            × <?= (int)$item["quantity"] ?>

                            — ₱<?= number_format(
                                (float)$item["price"] * (int)$item["quantity"],
                                2
                            ) ?>
                        </div>

                    <?php endforeach; ?>
                </div>

                <form method="POST" action="admin.php">

                    <input
                        type="hidden"
                        name="admin_token"
                        value="<?= htmlspecialchars($_SESSION["admin_token"]) ?>"
                    >

                    <input
                        type="hidden"
                        name="order_id"
                        value="<?= (int)$order["id"] ?>"
                    >

                    <label for="status<?= (int)$order["id"] ?>">
                        Update Order Status:
                    </label>

                    <select
                        name="status"
                        id="status<?= (int)$order["id"] ?>"
                    >
                        <?php foreach ($allowedStatuses as $status): ?>
                            <option
                                value="<?= htmlspecialchars($status) ?>"
                                <?= $order["status"] === $status ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit">Update Status</button>

                </form>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
