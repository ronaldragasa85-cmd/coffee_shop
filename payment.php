
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$order_id = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

if (!$order_id || $order_id < 1) {
    exit("Invalid order.");
}

$stmt = $conn->prepare("
    SELECT
        id,
        total_amount,
        status,
        order_type,
        payment_status,
        payment_reference,
        payment_proof,
        payment_rejection_reason,
        payment_verified_at
    FROM orders
    WHERE id = ? AND user_id = ?
    LIMIT 1
");

if (!$stmt) {
    exit("Database error.");
}

$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    http_response_code(404);
    exit("Order not found.");
}

$message = '';
$error = '';

if (isset($_GET['submitted'])) {
    $message = "Your payment was submitted successfully! Please wait for admin verification.";
}

$paymentStatus = $order['payment_status'] ?? 'Pending';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reference = trim($_POST['payment_reference'] ?? '');

    if (in_array(strtolower((string)$order['status']), ['cancelled', 'canceled'], true)) {
        $error = "Payment cannot be submitted because this order has been cancelled.";

    } elseif ($paymentStatus === 'Verified') {
        $error = "This order has already been paid and verified.";

    } elseif ($paymentStatus === 'Pending Verification') {
        $error = "Your payment is already submitted. Please wait for admin verification.";

    } elseif (!in_array($paymentStatus, ['Pending', 'Unpaid', 'Rejected'], true)) {
        $error = "This payment cannot be submitted.";

    } elseif ($reference === '' || !isset($_FILES['payment_proof'])) {
        $error = "Please provide your reference number and payment screenshot.";

    } elseif (!preg_match('/^[A-Za-z0-9-]{6,100}$/', $reference)) {
        $error = "Reference number must contain 6 to 100 letters, numbers, or hyphens.";

    } elseif ($_FILES['payment_proof']['error'] !== UPLOAD_ERR_OK) {
        $error = "Please upload a valid payment screenshot.";

    } elseif ($_FILES['payment_proof']['size'] > 5 * 1024 * 1024) {
        $error = "Screenshot must not exceed 5MB.";

    } else {
        $tmp = $_FILES['payment_proof']['tmp_name'];
        $imageInfo = @getimagesize($tmp);

        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        if (!$imageInfo || !isset($extensions[$imageInfo['mime']])) {
            $error = "Only valid JPG, PNG, and WEBP images are accepted.";

        } else {
            $uploadDir = __DIR__ . '/uploads/payments/';

            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                $error = "Unable to create payment upload folder.";
            }

            if (!$error) {
                $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$imageInfo['mime']];
                $destination = $uploadDir . $filename;

                if (!move_uploaded_file($tmp, $destination)) {
                    $error = "Unable to upload your screenshot.";

                } else {
                    $proofPath = 'uploads/payments/' . $filename;

                    $updateStmt = $conn->prepare("
                        UPDATE orders
                        SET
                            payment_reference = ?,
                            payment_proof = ?,
                            payment_status = 'Pending Verification',
                            payment_submitted_at = NOW(),
                            payment_verified_at = NULL,
                            payment_rejection_reason = NULL
                        WHERE id = ?
                        AND user_id = ?
                        AND payment_status IN ('Pending', 'Unpaid', 'Rejected')
                        AND status NOT IN ('Cancelled', 'Canceled')
                    ");

                    if (!$updateStmt) {
                        unlink($destination);
                        $error = "Database error. Please try again.";

                    } else {
                        $updateStmt->bind_param(
                            "ssii",
                            $reference,
                            $proofPath,
                            $order_id,
                            $user_id
                        );

                        $updateStmt->execute();

                        if ($updateStmt->affected_rows === 1) {
                            $updateStmt->close();

                            header(
                                "Location: payment.php?order_id=" .
                                $order_id . "&submitted=1"
                            );
                            exit();

                        } else {
                            $updateStmt->close();
                            unlink($destination);
                            $error = "Unable to submit payment. Please refresh and try again.";
                        }
                    }
                }
            }
        }
    }
}

$stmt = $conn->prepare("
    SELECT
        payment_status,
        payment_reference,
        payment_rejection_reason,
        payment_verified_at
    FROM orders
    WHERE id = ? AND user_id = ?
    LIMIT 1
");

if (!$stmt) {
    exit("Database error.");
}

$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();
$currentPayment = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$currentPayment) {
    exit("Order not found.");
}

$paymentStatus = $currentPayment['payment_status'] ?? 'Pending';
$rejectionReason = $currentPayment['payment_rejection_reason'] ?? '';

$isVerified = $paymentStatus === 'Verified';
$isRejected = $paymentStatus === 'Rejected';
$isPendingVerification = $paymentStatus === 'Pending Verification';
$canSubmit = in_array($paymentStatus, ['Pending', 'Unpaid', 'Rejected'], true)
    && !in_array(strtolower((string)$order['status']), ['cancelled', 'canceled'], true);

$statusClass = 'status-pending';

if ($isVerified) {
    $statusClass = 'status-verified';
} elseif ($isRejected) {
    $statusClass = 'status-rejected';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bean & Brew | Payment Checkout</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: 'Segoe UI', sans-serif;
    background: #fffaf3;
    color: #4e342e;
    padding: 30px 15px;
}

header {
    max-width: 700px;
    margin: 0 auto 25px;
    background: #4e342e;
    color: white;
    padding: 20px 25px;
    border-radius: 12px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

header a {
    color: white;
    text-decoration: none;
}

.container {
    max-width: 600px;
    margin: auto;
    background: white;
    padding: 30px;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(0,0,0,.08);
}

h1 {
    font-size: 28px;
    margin-bottom: 8px;
}

h2 {
    margin-bottom: 15px;
}

.subtitle {
    color: #795548;
    margin-bottom: 20px;
    line-height: 1.6;
}

.demo-label {
    display: inline-block;
    background: #fff3cd;
    color: #856404;
    padding: 8px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    margin: 15px 0;
}

.amount {
    background: #f5eee7;
    padding: 22px;
    border-radius: 12px;
    text-align: center;
    margin: 20px 0;
}

.amount strong {
    display: block;
    font-size: 32px;
    margin-top: 8px;
}

.qr-section {
    text-align: center;
    padding: 20px;
    border: 1px solid #eee;
    border-radius: 12px;
    margin: 20px 0;
}

.qr {
    display: block;
    width: 250px;
    height: auto;
    max-width: 100%;
    margin: 20px auto;
    border-radius: 10px;
}

.qr-note {
    font-size: 13px;
    color: #795548;
    line-height: 1.6;
}

label {
    display: block;
    font-weight: bold;
    margin: 18px 0 8px;
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font-size: 15px;
}

input:focus {
    outline: none;
    border-color: #795548;
}

button,
.receipt-btn {
    display: inline-block;
    padding: 13px 20px;
    background: #4e342e;
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    text-decoration: none;
    text-align: center;
}

button {
    width: 100%;
    margin-top: 22px;
}

button:hover,
.receipt-btn:hover {
    background: #795548;
}

.receipt-btn {
    margin: 8px 0 15px;
}

.message {
    background: #d1fae5;
    color: #065f46;
    padding: 13px;
    border-radius: 8px;
    margin: 15px 0;
    line-height: 1.6;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 13px;
    border-radius: 8px;
    margin: 15px 0;
    line-height: 1.6;
}

.status {
    background: #f5eee7;
    padding: 16px;
    border-radius: 8px;
    margin: 20px 0;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.status-pending {
    color: #856404;
}

.status-verified {
    color: #065f46;
}

.status-rejected {
    color: #991b1b;
}

.rejection-box {
    background: #fff0f0;
    border: 1px solid #f1caca;
    color: #991b1b;
    padding: 15px;
    border-radius: 8px;
    margin: 15px 0;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.back {
    display: block;
    text-align: center;
    margin-top: 18px;
    color: #795548;
    text-decoration: none;
}

.back:hover {
    text-decoration: underline;
}

footer {
    text-align: center;
    color: #795548;
    margin-top: 30px;
    font-size: 13px;
}

@media(max-width: 600px) {
    .container {
        padding: 20px;
    }

    header {
        padding: 17px;
    }

    h1 {
        font-size: 23px;
    }

    .amount strong {
        font-size: 27px;
    }
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew</h2>
    <a href="orders.php">My Orders</a>
</header>

<div class="container">

    <h1>Payment Checkout</h1>

    <p class="subtitle">
        Complete your Bean & Brew order payment.
    </p>

    <span class="demo-label">DEMO PAYMENT ONLY</span>

    <?php if ($isVerified): ?>
        <a href="receipt.php?order_id=<?= (int)$order_id ?>" class="receipt-btn">
            View Official Payment Receipt
        </a>
    <?php else: ?>
        <a href="receipt.php?order_id=<?= (int)$order_id ?>" class="receipt-btn">
            View Order Receipt
        </a>
    <?php endif; ?>

    <?php if ($message): ?>
        <div class="message">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <div class="amount">
        <p>Order #<?= (int)$order_id ?></p>
        <strong>₱<?= number_format((float)$order['total_amount'], 2) ?></strong>
        <p>Order Total</p>
    </div>

    <div class="status">
        <strong>Payment Status:</strong>
        <strong class="<?= $statusClass ?>">
            <?= htmlspecialchars($paymentStatus, ENT_QUOTES, 'UTF-8') ?>
        </strong>

        <?php if (!empty($currentPayment['payment_reference'])): ?>
            <br>
            <strong>Reference:</strong>
            <?= htmlspecialchars($currentPayment['payment_reference'], ENT_QUOTES, 'UTF-8') ?>
        <?php endif; ?>

        <?php if ($isVerified && !empty($currentPayment['payment_verified_at'])): ?>
            <br>
            <strong>Verified Date:</strong>
            <?= htmlspecialchars(
                date('M d, Y h:i A', strtotime($currentPayment['payment_verified_at'])),
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        <?php endif; ?>
    </div>

    <?php if ($isRejected): ?>
        <div class="rejection-box">
            <strong>Payment Rejected</strong>
            <p>
                <?= nl2br(htmlspecialchars(
                    $rejectionReason ?: 'No rejection reason provided.',
                    ENT_QUOTES,
                    'UTF-8'
                )) ?>
            </p>
            <p>Please review the reason and submit your payment again.</p>
        </div>
    <?php endif; ?>

    <?php if ($isVerified): ?>

        <div class="message">
            Your payment has been verified successfully!
            Your Official Payment Receipt is now available. Thank you for ordering at Bean & Brew. ☕
        </div>

    <?php elseif ($isPendingVerification): ?>

        <div class="message">
            Your demo payment has been submitted successfully.
            Please wait for the administrator to verify it.
        </div>

    <?php elseif ($canSubmit): ?>

        <div class="qr-section">
            <h2>☕ Bean & Brew Demo QR</h2>
            <p>Scan this QR code for your payment demonstration.</p>

            <img
                src="uploads/qr.jpg"
                alt="Bean and Brew Demo QR Code"
                class="qr"
            >

            <p class="qr-note">
                This QR code is for demonstration purposes only.
                No real payment will be processed.
            </p>
        </div>

        <form method="POST" enctype="multipart/form-data">

            <label>Demo Transaction Reference Number</label>

            <input
                type="text"
                name="payment_reference"
                placeholder="Enter your demo reference number"
                maxlength="100"
                pattern="[A-Za-z0-9-]{6,100}"
                required
            >

            <label>Upload Demo Payment Screenshot</label>

            <input
                type="file"
                name="payment_proof"
                accept=".jpg,.jpeg,.png,.webp"
                required
            >

            <button type="submit">Submit Demo Payment</button>

        </form>

    <?php endif; ?>

    <?php if ($order['order_type'] === 'Delivery'): ?>
        <a href="delivery_tracking.php?order_id=<?= (int)$order_id ?>" class="back">
            Track This Order →
        </a>
    <?php endif; ?>

    <a href="orders.php" class="back">
        ← Back to My Orders
    </a>

</div>

<footer>
    <p>&copy; <?= date('Y') ?> Bean & Brew. Fresh coffee, fresh beginnings. ☕</p>
</footer>

</body>
</html>

<?php
$conn->close();
?>
