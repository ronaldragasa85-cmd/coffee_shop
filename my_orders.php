
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$fullname = $_SESSION['fullname'] ?? 'Customer';

$sql = "SELECT
            id,
            order_type,
            table_number,
            total_amount,
            status,
            created_at
        FROM orders
        WHERE user_id = ?
        ORDER BY created_at DESC, id DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Database error: " . $conn->error);
}

$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$orders = [];

while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}

$stmt->close();

$itemStmt = $conn->prepare(
    "SELECT
        oi.product_id,
        oi.quantity,
        oi.price,
        p.product_name
     FROM order_items oi
     LEFT JOIN products p ON oi.product_id = p.id
     WHERE oi.order_id = ?
     ORDER BY oi.id ASC"
);

$reviewStmt = $conn->prepare(
    "SELECT rating, comment, created_at
     FROM product_reviews
     WHERE user_id = ?
     AND product_id = ?
     AND order_id = ?
     LIMIT 1"
);

if (!$itemStmt || !$reviewStmt) {
    die("Database error: " . $conn->error);
}

$reviewMessage = $_SESSION['review_message'] ?? '';
unset($_SESSION['review_message']);

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | My Orders</title>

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
    max-width: 1000px;
    margin: 40px auto;
    padding: 20px;
}

.container h1 {
    margin-bottom: 10px;
}

.subtitle {
    color: #795548;
    margin-bottom: 30px;
}

.message {
    background: #e8f5e9;
    color: #2e7d32;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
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
    margin-bottom: 15px;
}

.order-header h3 {
    margin-bottom: 6px;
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

.order-info {
    display: flex;
    gap: 25px;
    flex-wrap: wrap;
    margin-bottom: 20px;
    color: #795548;
}

.items-title {
    margin-bottom: 12px;
}

.item-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 10px 0;
    border-bottom: 1px solid #f0e9e3;
}

.item-row p {
    color: #795548;
    font-size: 14px;
    margin-top: 5px;
}

.order-total {
    text-align: right;
    font-size: 21px;
    font-weight: bold;
    margin-top: 20px;
}

.review-box {
    background: #fffaf3;
    border: 1px solid #eaded3;
    border-radius: 10px;
    padding: 15px;
    margin-top: 15px;
}

.review-box h4 {
    margin-bottom: 10px;
}

.review-box label {
    display: block;
    margin: 10px 0 6px;
    font-weight: 600;
}

.review-box select,
.review-box textarea {
    width: 100%;
    padding: 11px;
    border: 1px solid #d7ccc8;
    border-radius: 7px;
    font-family: inherit;
    font-size: 14px;
}

.review-box textarea {
    resize: vertical;
    min-height: 85px;
}

.review-button {
    background: #795548;
    color: white;
    border: none;
    padding: 11px 18px;
    border-radius: 7px;
    margin-top: 12px;
    cursor: pointer;
}

.review-button:hover {
    background: #4e342e;
}

.review-display {
    background: white;
    border-radius: 8px;
    padding: 12px;
    margin-top: 10px;
}

.review-stars {
    color: #e6a700;
    font-size: 20px;
    letter-spacing: 2px;
}

.review-comment {
    color: #795548;
    margin-top: 7px;
    overflow-wrap: anywhere;
}

.empty {
    background: white;
    padding: 45px 20px;
    text-align: center;
    border-radius: 13px;
}

.empty h2 {
    margin-bottom: 12px;
}

.empty a {
    display: inline-block;
    background: #795548;
    color: white;
    text-decoration: none;
    padding: 12px 20px;
    border-radius: 7px;
    margin-top: 20px;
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
        padding: 20px 5%;
    }

    .order-card {
        padding: 18px;
    }
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew</h2>

    <nav>
        <a href="menu.php">Coffee Menu</a>
        <a href="cart.php">My Cart</a>
        <a href="orders.php">My Orders</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<div class="container">

    <h1>My Orders ☕</h1>

    <p class="subtitle">
        Hello,
        <?php echo htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8'); ?>!
        Here you can track your coffee orders.
    </p>

    <?php if ($reviewMessage): ?>
        <div class="message">
            <?php echo htmlspecialchars($reviewMessage, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <?php if (empty($orders)): ?>

        <div class="empty">
            <h2>You don't have any orders yet.</h2>
            <p>Your coffee journey starts with your first order!</p>
            <a href="menu.php">Browse Coffee Menu</a>
        </div>

    <?php else: ?>

        <?php foreach ($orders as $order): ?>

            <?php
            $order_id = (int)$order['id'];

            $status = strtolower(trim($order['status'] ?? 'pending'));

            $statusClass = match ($status) {
                'pending' => 'pending',
                'preparing' => 'preparing',
                'ready' => 'ready',
                'completed' => 'completed',
                'cancelled' => 'cancelled',
                default => 'pending'
            };
            ?>

            <div class="order-card">

                <div class="order-header">
                    <div>
                        <h3>Order #<?php echo $order_id; ?></h3>

                        <p>
                            <?php
                            echo date(
                                'M d, Y h:i A',
                                strtotime($order['created_at'])
                            );
                            ?>
                        </p>
                    </div>

                    <span class="status <?php echo $statusClass; ?>">
                        <?php
                        echo htmlspecialchars(
                            ucfirst($status),
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>
                    </span>
                </div>

                <div class="order-info">
                    <p>
                        <strong>Order Type:</strong>
                        <?php echo htmlspecialchars($order['order_type'] ?? ''); ?>
                    </p>

                    <?php if ($order['order_type'] === 'Dine-in'): ?>
                        <p>
                            <strong>Table:</strong>
                            <?php
                            echo htmlspecialchars(
                                $order['table_number'] ?? 'Not specified'
                            );
                            ?>
                        </p>
                    <?php endif; ?>
                </div>

                <h4 class="items-title">Ordered Products</h4>

                <?php
                $itemStmt->bind_param("i", $order_id);
                $itemStmt->execute();
                $items = $itemStmt->get_result();
                ?>

                <?php while ($item = $items->fetch_assoc()): ?>

                    <?php
                    $product_id = (int)$item['product_id'];

                    $reviewStmt->bind_param(
                        "iii",
                        $user_id,
                        $product_id,
                        $order_id
                    );

                    $reviewStmt->execute();
                    $review = $reviewStmt->get_result()->fetch_assoc();
                    ?>

                    <div class="item-row">
                        <div>
                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $item['product_name'] ?? 'Product unavailable',
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                                ?>
                            </strong>

                            <p>
                                Quantity:
                                <?php echo (int)$item['quantity']; ?>
                                ×
                                ₱<?php echo number_format((float)$item['price'], 2); ?>
                            </p>
                        </div>

                        <strong>
                            ₱<?php
                            echo number_format(
                                (float)$item['price'] * (int)$item['quantity'],
                                2
                            );
                            ?>
                        </strong>
                    </div>

                    <?php if ($status === 'completed' && $product_id > 0): ?>

                        <div class="review-box">

                            <?php if ($review): ?>

                                <h4>Your Review</h4>

                                <div class="review-stars">
                                    <?php
                                    echo str_repeat('★', (int)$review['rating']);
                                    echo str_repeat('☆', 5 - (int)$review['rating']);
                                    ?>
                                </div>

                                <?php if (!empty($review['comment'])): ?>
                                    <p class="review-comment">
                                        <?php
                                        echo nl2br(
                                            htmlspecialchars(
                                                $review['comment'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            )
                                        );
                                        ?>
                                    </p>
                                <?php endif; ?>

                            <?php else: ?>

                                <h4>Rate This Product ⭐</h4>

                                <form action="submit_review.php" method="POST">

                                    <input
                                        type="hidden"
                                        name="product_id"
                                        value="<?php echo $product_id; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="order_id"
                                        value="<?php echo $order_id; ?>"
                                    >

                                    <label>Rating</label>

                                    <select name="rating" required>
                                        <option value="">Select your rating</option>
                                        <option value="5">★★★★★ - Excellent</option>
                                        <option value="4">★★★★☆ - Very Good</option>
                                        <option value="3">★★★☆☆ - Good</option>
                                        <option value="2">★★☆☆☆ - Fair</option>
                                        <option value="1">★☆☆☆☆ - Poor</option>
                                    </select>

                                    <label>Your Comment</label>

                                    <textarea
                                        name="comment"
                                        maxlength="1000"
                                        placeholder="Share your experience with this product..."
                                    ></textarea>

                                    <button
                                        type="submit"
                                        class="review-button"
                                    >
                                        Submit Review
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                <?php endwhile; ?>

                <div class="order-total">
                    Total:
                    ₱<?php echo number_format((float)$order['total_amount'], 2); ?>
                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<footer>
    <p>
        &copy; <?php echo date('Y'); ?> Bean & Brew.
        Fresh coffee, fresh beginnings. ☕
    </p>
</footer>

</body>
</html>

<?php
$itemStmt->close();
$reviewStmt->close();
?>
