
<?php
session_start();
require_once '../db.php';

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: verify_payments.php");
    exit();
}

$order_id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';
$admin_note = trim($_POST['admin_note'] ?? '');

if (
    !$order_id ||
    !in_array($action, ['Verified', 'Rejected'], true)
) {
    exit("Invalid payment information.");
}

if ($action === 'Rejected' && $admin_note === '') {
    exit("Please provide a reason for rejecting the payment.");
}

if (strlen($admin_note) > 2000) {
    exit("Admin remarks are too long.");
}

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("
        SELECT id, payment_status, stock_restored
        FROM orders
        WHERE id = ?
        FOR UPDATE
    ");

    if (!$stmt) {
        throw new Exception("Unable to retrieve order.");
    }

    $stmt->bind_param("i", $order_id);

    if (!$stmt->execute()) {
        throw new Exception("Unable to retrieve order.");
    }

    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (
        !$order ||
        $order['payment_status'] !== 'Pending Verification'
    ) {
        throw new Exception("Payment not found or already reviewed.");
    }

    if ($action === 'Rejected' && (int)$order['stock_restored'] === 0) {
        $itemStmt = $conn->prepare("
            SELECT product_id, SUM(quantity) AS total_quantity
            FROM order_items
            WHERE order_id = ?
            GROUP BY product_id
        ");

        if (!$itemStmt) {
            throw new Exception("Unable to retrieve ordered products.");
        }

        $itemStmt->bind_param("i", $order_id);

        if (!$itemStmt->execute()) {
            throw new Exception("Unable to retrieve ordered products.");
        }

        $items = $itemStmt->get_result();

        $stockStmt = $conn->prepare("
            UPDATE products
            SET stock = stock + ?
            WHERE id = ?
        ");

        if (!$stockStmt) {
            throw new Exception("Unable to prepare stock restoration.");
        }

        while ($item = $items->fetch_assoc()) {
            $quantity = (int)$item['total_quantity'];
            $product_id = (int)$item['product_id'];

            $stockStmt->bind_param("ii", $quantity, $product_id);

            if (!$stockStmt->execute()) {
                throw new Exception("Unable to restore product stock.");
            }
        }

        $stockStmt->close();
        $itemStmt->close();

        $restoreStmt = $conn->prepare("
            UPDATE orders
            SET stock_restored = 1
            WHERE id = ?
        ");

        if (!$restoreStmt) {
            throw new Exception("Unable to update stock restoration status.");
        }

        $restoreStmt->bind_param("i", $order_id);

        if (!$restoreStmt->execute()) {
            throw new Exception("Unable to update stock restoration status.");
        }

        $restoreStmt->close();
    }

    if ($action === 'Rejected') {
        $stmt = $conn->prepare("
            UPDATE orders
            SET payment_status = 'Rejected',
                payment_rejection_reason = ?,
                payment_verified_at = NULL
            WHERE id = ?
        ");

        if (!$stmt) {
            throw new Exception("Unable to prepare payment rejection.");
        }

        $stmt->bind_param("si", $admin_note, $order_id);

    } else {
        $stmt = $conn->prepare("
            UPDATE orders
            SET payment_status = 'Verified',
                payment_rejection_reason = NULL,
                payment_verified_at = NOW()
            WHERE id = ?
        ");

        if (!$stmt) {
            throw new Exception("Unable to prepare payment verification.");
        }

        $stmt->bind_param("i", $order_id);
    }

    if (!$stmt->execute()) {
        throw new Exception("Unable to update payment status.");
    }

    $stmt->close();

    $conn->commit();

    header("Location: verify_payments.php?success=" . strtolower($action));
    exit();

} catch (Throwable $e) {
    $conn->rollback();

    exit(
        "Payment update failed: " .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
    );
}
?>
