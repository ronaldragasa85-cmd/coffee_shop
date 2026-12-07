
<?php
session_start();
require_once '../db.php';

if (
    !isset($_SESSION['rider_id']) ||
    ($_SESSION['rider_role'] ?? '') !== 'rider'
) {
    header("Location: rider_login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: rider_dashboard.php");
    exit();
}

$token = $_POST['delivery_token'] ?? '';

if (
    empty($_SESSION['delivery_token']) ||
    !hash_equals($_SESSION['delivery_token'], $token)
) {
    exit("Invalid request.");
}

$rider_id = (int) $_SESSION['rider_id'];
$order_id = (int) ($_POST['order_id'] ?? 0);
$new_status = $_POST['delivery_status'] ?? '';

if (
    $order_id <= 0 ||
    !in_array($new_status, ['Out for Delivery', 'Delivered'], true)
) {
    exit("Invalid delivery information.");
}

$proofPath = null;
$uploadedFile = null;

if ($new_status === 'Delivered') {

    if (
        !isset($_FILES['delivery_proof']) ||
        $_FILES['delivery_proof']['error'] !== UPLOAD_ERR_OK
    ) {
        exit("Please upload a delivery proof photo.");
    }

    $file = $_FILES['delivery_proof'];

    if ($file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024) {
        exit("Photo must be greater than 0 bytes and not exceed 5MB.");
    }

    $imageInfo = getimagesize($file['tmp_name']);

    if ($imageInfo === false) {
        exit("Invalid image file.");
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$imageInfo['mime']])) {
        exit("Only JPG, PNG, and WEBP photos are allowed.");
    }

    $uploadDir = '../uploads/delivery_proofs/';

    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            exit("Unable to create upload folder.");
        }
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$imageInfo['mime']];

    $uploadedFile = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $uploadedFile)) {
        $uploadedFile = null;
        exit("Unable to upload delivery photo.");
    }

    $proofPath = 'uploads/delivery_proofs/' . $filename;
}

try {

    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT id, status
        FROM delivery_riders
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->bind_param("i", $rider_id);
    $stmt->execute();
    $rider = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$rider || $rider['status'] === 'Inactive') {
        throw new Exception("Rider account is unavailable.");
    }

    $stmt = $conn->prepare("
        SELECT id, delivery_status
        FROM orders
        WHERE id = ?
          AND rider_id = ?
          AND order_type = 'Delivery'
        FOR UPDATE
    ");

    $stmt->bind_param("ii", $order_id, $rider_id);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new Exception("Assigned order not found.");
    }

    if ($order['delivery_status'] === 'Delivered') {
        throw new Exception("This order is already delivered.");
    }

    if (
        $new_status === 'Delivered' &&
        $order['delivery_status'] !== 'Out for Delivery'
    ) {
        throw new Exception("Mark the order Out for Delivery first.");
    }

    if ($new_status === 'Delivered') {

        $stmt = $conn->prepare("
            UPDATE orders
            SET delivery_status = ?,
                delivery_updated_at = NOW(),
                delivery_proof = ?
            WHERE id = ?
              AND rider_id = ?
        ");

        $stmt->bind_param(
            "ssii",
            $new_status,
            $proofPath,
            $order_id,
            $rider_id
        );

    } else {

        $stmt = $conn->prepare("
            UPDATE orders
            SET delivery_status = ?,
                delivery_updated_at = NOW()
            WHERE id = ?
              AND rider_id = ?
        ");

        $stmt->bind_param(
            "sii",
            $new_status,
            $order_id,
            $rider_id
        );
    }

    if (!$stmt->execute()) {
        throw new Exception("Unable to update delivery status.");
    }

    $stmt->close();

    if ($new_status === 'Delivered') {

        $stmt = $conn->prepare("
            SELECT COUNT(*) AS active_orders
            FROM orders
            WHERE rider_id = ?
              AND order_type = 'Delivery'
              AND delivery_status != 'Delivered'
        ");

        $stmt->bind_param("i", $rider_id);
        $stmt->execute();
        $active = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ((int) $active['active_orders'] === 0) {

            $stmt = $conn->prepare("
                UPDATE delivery_riders
                SET status = 'Available'
                WHERE id = ?
                  AND status = 'On Delivery'
            ");

            $stmt->bind_param("i", $rider_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    $conn->commit();

    header("Location: rider_dashboard.php?updated=1");
    exit();

} catch (Throwable $e) {

    try {
        $conn->rollback();
    } catch (Throwable $rollbackError) {
    }

    if ($uploadedFile && is_file($uploadedFile)) {
        unlink($uploadedFile);
    }

    error_log($e->getMessage());

    exit(
        "Delivery update failed: " .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
    );
}
