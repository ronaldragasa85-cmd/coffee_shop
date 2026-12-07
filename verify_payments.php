
<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$sql = "SELECT
            orders.id,
            orders.user_id,
            orders.total_amount,
            orders.payment_reference,
            orders.payment_proof,
            orders.payment_status,
            orders.created_at,
            users.fullname
        FROM orders
        LEFT JOIN users ON orders.user_id = users.id
        WHERE orders.payment_status = 'Pending Verification'
        ORDER BY orders.created_at DESC";
        
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify Payments | Bean & Brew</title>

<style>
* {
    box-sizing: border-box;
}

body {
    font-family: 'Segoe UI', sans-serif;
    background: #fffaf3;
    color: #4e342e;
    padding: 30px;
}

h1 {
    margin-bottom: 25px;
}

.back {
    display: inline-block;
    margin-bottom: 20px;
    color: #795548;
    text-decoration: none;
}

.payment-card {
    background: white;
    padding: 25px;
    margin-bottom: 20px;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}

.payment-card img {
    width: 220px;
    max-width: 100%;
    border-radius: 8px;
    display: block;
    margin: 15px 0;
}

button {
    padding: 12px 20px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    color: white;
    font-weight: bold;
    margin: 5px 5px 5px 0;
}

.approve {
    background: #388e3c;
}

.reject {
    background: #c62828;
}

input {
    padding: 11px;
    width: 100%;
    max-width: 350px;
    border: 1px solid #ddd;
    border-radius: 7px;
}

@media(max-width: 600px) {
    body {
        padding: 15px;
    }
}
</style>
</head>

<body>

<a href="dashboard.php" class="back">
    ← Back to Dashboard
</a>

<h1>☕ Verify Customer Payments</h1>

<?php if ($result && $result->num_rows > 0): ?>

    <?php while ($payment = $result->fetch_assoc()): ?>

        <div class="payment-card">

            <h2>Order #<?php echo (int)$payment['id']; ?></h2>

            <p>
                Customer:
                <?php echo htmlspecialchars($payment['fullname'] ?? 'Unknown'); ?>
            </p>

            <p>
                Amount:
                ₱<?php echo number_format((float)$payment['total_amount'], 2); ?>
            </p>

            <p>
    Payment Status:
    <?php echo htmlspecialchars($payment['payment_status']); ?>
    </p>

            <p>
                Reference Number:
                <?php echo htmlspecialchars($payment['payment_reference'] ?? 'N/A'); ?>
            </p>

            <p>
    Order Date:
    <?php echo htmlspecialchars($payment['created_at'] ?? 'N/A'); ?>
</p>
            <h3>Payment Screenshot</h3>

            <?php if (!empty($payment['payment_proof'])): ?>

                <a href="../<?php echo htmlspecialchars($payment['payment_proof']); ?>"
                   target="_blank" rel="noopener">
                    <img
                        src="../<?php echo htmlspecialchars($payment['payment_proof']); ?>"
                        alt="Payment proof">
                </a>

            <?php else: ?>

                <p>No screenshot uploaded.</p>

            <?php endif; ?>

            <form action="update-payment.php" method="POST">

                <input type="hidden" name="order_id"
                       value="<?php echo (int)$payment['id']; ?>">

                <textarea
                      name="admin_note"
                      placeholder="Enter reason for rejecting payment..."
                      rows="3"
                      maxlength="2000"></textarea>

                <br><br>

                <button type="submit"
                        name="action"
                        value="Verified"
                        class="approve">
                    Approve Payment
                </button>

                <button type="submit"
                        name="action"
                        value="Rejected"
                        class="reject">
                    Reject Payment
                </button>

            </form>

        </div>

    <?php endwhile; ?>

<?php else: ?>

    <div class="payment-card">
        <h3>No Pending Payments</h3>
        <p>There are currently no payments waiting for verification.</p>
    </div>

<?php endif; ?>

</body>
</html>
