
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$customer_id = (int)$_SESSION['user_id'];

$stmt = $conn->prepare(
    "SELECT order_id, amount, reference_number,
            payment_status, admin_note, payment_date
     FROM payments
     WHERE customer_id = ?
     ORDER BY payment_date DESC"
);

$stmt->bind_param("i", $customer_id);
$stmt->execute();

$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Payments | Bean & Brew</title>
</head>
<body>

<h1>My Payment History</h1>

<?php while ($payment = $result->fetch_assoc()): ?>

    <div style="padding:15px; border:1px solid #ccc; margin:10px;">

        <h3>Order #<?php echo $payment['order_id']; ?></h3>

        <p>Amount: ₱<?php echo number_format($payment['amount'], 2); ?></p>

        <p>Reference:
            <?php echo htmlspecialchars($payment['reference_number']); ?>
        </p>

        <p>Status:
            <strong>
                <?php echo htmlspecialchars($payment['payment_status']); ?>
            </strong>
        </p>

        <p>Admin Remarks:
            <?php echo htmlspecialchars($payment['admin_note'] ?? ''); ?>
        </p>

    </div>

<?php endwhile; ?>

</body>
</html>
