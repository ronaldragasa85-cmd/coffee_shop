
<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$sql = "SELECT payment_id, order_id, customer_id,
               amount, reference_number, proof_image, payment_date
        FROM payments
        WHERE payment_status = 'Pending'
        ORDER BY payment_date DESC";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Approval | Bean & Brew</title>
</head>
<body>

<h1>Payment Approval</h1>
<h2>Pending Customer Payments</h2>

<?php if ($result && $result->num_rows > 0): ?>

    <?php while ($payment = $result->fetch_assoc()): ?>

        <div style="border:1px solid #ccc; padding:20px; margin:15px;">

            <h3>Order #<?php echo $payment['order_id']; ?></h3>

            <p>Customer ID:
                <?php echo $payment['customer_id']; ?>
            </p>

            <p>Amount:
                ₱<?php echo number_format($payment['amount'], 2); ?>
            </p>

            <p>Reference Number:
                <?php echo htmlspecialchars($payment['reference_number']); ?>
            </p>

            <p>Payment Date:
                <?php echo htmlspecialchars($payment['payment_date']); ?>
            </p>

            <p>Payment Screenshot:</p>

            <a href="view-payment-proof.php?id=<?php echo $payment['payment_id']; ?>">
                View Payment Proof
            </a>

            <form action="update-payment.php" method="POST">

                <input type="hidden" name="payment_id"
                       value="<?php echo $payment['payment_id']; ?>">

                <input type="text" name="admin_note"
                       placeholder="Admin remarks">

                <button type="submit" name="action" value="Approved">
                    Approve Payment
                </button>

                <button type="submit" name="action" value="Rejected">
                    Reject Payment
                </button>

            </form>

        </div>

    <?php endwhile; ?>

<?php else: ?>

    <p>No pending payments.</p>

<?php endif; ?>

</body>
</html>
