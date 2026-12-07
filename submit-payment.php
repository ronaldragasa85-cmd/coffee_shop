
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit();
}

$customer_id = (int)$_SESSION['user_id'];
$order_id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
$reference = trim($_POST['reference_number'] ?? '');

if (!$order_id || $reference === '' || strlen($reference) > 100) {
    exit("Invalid payment information.");
}

$stmt = $conn->prepare(
    "SELECT total_amount FROM orders
     WHERE id = ? AND customer_id = ?"
);
$stmt->bind_param("ii", $order_id, $customer_id);
$stmt->execute();
$stmt->bind_result($amount);

if (!$stmt->fetch()) {
    $stmt->close();
    exit("Order not found.");
}
$stmt->close();

if (!isset($_FILES['proof_image']) ||
    $_FILES['proof_image']['error'] !== UPLOAD_ERR_OK) {
    exit("Please upload a payment screenshot.");
}

$file = $_FILES['proof_image'];

if ($file['size'] > 5 * 1024 * 1024) {
    exit("Image must be 5MB or smaller.");
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

if (!isset($allowed[$mime]) ||
    @getimagesize($file['tmp_name']) === false) {
    exit("Only valid JPG, PNG, or WEBP images are allowed.");
}

$directory = __DIR__ . '/payment_proofs/';

if (!is_dir($directory) &&
    !mkdir($directory, 0755, true)) {
    exit("Could not create upload folder.");
}

$filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
$destination = $directory . $filename;

if (!move_uploaded_file($file['tmp_name'], $destination)) {
    exit("Could not upload payment screenshot.");
}

$proof_path = 'payment_proofs/' . $filename;

$stmt = $conn->prepare(
    "INSERT INTO payments
    (order_id, customer_id, amount, reference_number, proof_image)
    VALUES (?, ?, ?, ?, ?)"
);

$stmt->bind_param(
    "iidss",
    $order_id,
    $customer_id,
    $amount,
    $reference,
    $proof_path
);

if (!$stmt->execute()) {
    unlink($destination);
    $stmt->close();
    exit("Payment submission failed. Please check if this order already has a payment.");
}

$stmt->close();

header("Location: my-payments.php?submitted=1");
exit();
?>
