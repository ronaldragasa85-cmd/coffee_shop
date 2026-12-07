
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: menu.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$product_id = (int) ($_POST['product_id'] ?? 0);
$order_id = (int) ($_POST['order_id'] ?? 0);
$rating = (int) ($_POST['rating'] ?? 0);
$comment = trim($_POST['comment'] ?? '');

if ($product_id <= 0 || $order_id <= 0 || $rating < 1 || $rating > 5) {
    $_SESSION['review_message'] = "Invalid review information.";
    header("Location: my_orders.php");
    exit();
}

$stmt = $conn->prepare("
    SELECT id
    FROM orders
    WHERE id = ?
    AND user_id = ?
    AND status = 'Completed'
    LIMIT 1
");
$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    $_SESSION['review_message'] = "You can only review completed orders.";
    header("Location: my_orders.php");
    exit();
}

$stmt = $conn->prepare("
    SELECT id
    FROM order_items
    WHERE order_id = ? AND product_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $order_id, $product_id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$item) {
    $_SESSION['review_message'] = "Product not found in this order.";
    header("Location: my_orders.php");
    exit();
}

$stmt = $conn->prepare("
    SELECT id
    FROM product_reviews
    WHERE user_id = ? AND product_id = ? AND order_id = ?
    LIMIT 1
");
$stmt->bind_param("iii", $user_id, $product_id, $order_id);
$stmt->execute();
$existing = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($existing) {
    $_SESSION['review_message'] = "You have already reviewed this product.";
    header("Location: my_orders.php");
    exit();
}

$stmt = $conn->prepare("
    INSERT INTO product_reviews
    (user_id, product_id, order_id, rating, comment)
    VALUES (?, ?, ?, ?, ?)
");
$stmt->bind_param(
    "iiiis",
    $user_id,
    $product_id,
    $order_id,
    $rating,
    $comment
);

if ($stmt->execute()) {
    $_SESSION['review_message'] = "Your review was submitted successfully!";
} else {
    $_SESSION['review_message'] = "Unable to submit your review.";
}

$stmt->close();

header("Location: orders.php");
exit();
