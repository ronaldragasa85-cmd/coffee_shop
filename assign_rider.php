
<?php
session_start();
require_once 'db.php';

// Admin authentication
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header("Location: login.php");
    exit();
}

// CSRF protection
if (empty($_SESSION['assign_token'])) {
    $_SESSION['assign_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['assign_token'] ?? '';

    if (!hash_equals($_SESSION['assign_token'], $token)) {

        $error = "Invalid request. Please refresh the page.";

    } else {

        $order_id = (int)($_POST['order_id'] ?? 0);
        $rider_id = (int)($_POST['rider_id'] ?? 0);

        if ($order_id <= 0 || $rider_id <= 0) {

            $error = "Please select an order and rider.";

        } else {

            try {

                $conn->begin_transaction();

                // Check and lock order
                $stmt = $conn->prepare("
                    SELECT id, order_type, rider_id, delivery_status
                    FROM orders
                    WHERE id = ?
                    FOR UPDATE
                ");

                $stmt->bind_param("i", $order_id);
                $stmt->execute();

                $order = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$order) {
                    throw new Exception("Order not found.");
                }

                if ($order['order_type'] !== 'Delivery') {
                    throw new Exception("Only delivery orders can be assigned.");
                }

                if ($order['rider_id'] !== null) {
                    throw new Exception("This order already has a rider.");
                }

                if ($order['delivery_status'] === 'Delivered') {
                    throw new Exception("This order is already delivered.");
                }

                // Check and lock rider
                $stmt = $conn->prepare("
                    SELECT id, fullname, status
                    FROM delivery_riders
                    WHERE id = ?
                    FOR UPDATE
                ");

                $stmt->bind_param("i", $rider_id);
                $stmt->execute();

                $rider = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$rider) {
                    throw new Exception("Rider not found.");
                }

                if ($rider['status'] !== 'Available') {
                    throw new Exception("Rider is not available.");
                }

                // Assign rider
                $stmt = $conn->prepare("
                    UPDATE orders
                    SET rider_id = ?
                    WHERE id = ?
                    AND rider_id IS NULL
                    AND order_type = 'Delivery'
                    AND delivery_status != 'Delivered'
                ");

                $stmt->bind_param("ii", $rider_id, $order_id);
                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    throw new Exception("Unable to assign rider.");
                }

                $stmt->close();

                // Update rider status
                $stmt = $conn->prepare("
                    UPDATE delivery_riders
                    SET status = 'On Delivery'
                    WHERE id = ?
                    AND status = 'Available'
                ");

                $stmt->bind_param("i", $rider_id);
                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    throw new Exception("Unable to update rider status.");
                }

                $stmt->close();

                $conn->commit();

                $message = "Rider successfully assigned to Order #"
                         . $order_id . "!";

            } catch (Throwable $e) {

                $conn->rollback();

                $error = $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | Assign Rider</title>

<style>
body {
    font-family: 'Segoe UI', sans-serif;
    background: #fffaf3;
    color: #4e342e;
    margin: 0;
}

header {
    background: #4e342e;
    color: white;
    padding: 20px 8%;
}

.container {
    max-width: 600px;
    margin: 40px auto;
    padding: 25px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,.07);
}

label {
    display: block;
    margin-top: 18px;
    font-weight: bold;
}

input, select {
    width: 100%;
    padding: 12px;
    margin-top: 8px;
    border: 1px solid #ddd;
    border-radius: 7px;
    box-sizing: border-box;
}

button {
    background: #6f4e37;
    color: white;
    padding: 12px 20px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    margin-top: 20px;
}

.success {
    background: #d1fae5;
    color: #065f46;
    padding: 12px;
    border-radius: 7px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 12px;
    border-radius: 7px;
}
</style>

</head>

<body>

<header>
    <h2>☕ Bean & Brew Admin</h2>
</header>

<div class="container">

    <h2>🛵 Assign Delivery Rider</h2>

    <?php if ($message): ?>
        <p class="success">
            <?= htmlspecialchars($message) ?>
        </p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="error">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php endif; ?>

    <form method="POST">

        <input type="hidden"
               name="assign_token"
               value="<?= htmlspecialchars($_SESSION['assign_token']) ?>">

        <label>Order ID</label>

        <input type="number"
               name="order_id"
               min="1"
               required>

        <label>Select Available Rider</label>

        <select name="rider_id" required>

            <option value="">Choose Rider</option>

            <?php
            $riders = $conn->query("
                SELECT id, fullname, phone
                FROM delivery_riders
                WHERE status = 'Available'
                ORDER BY fullname ASC
            ");

            while ($rider = $riders->fetch_assoc()):
            ?>

                <option value="<?= (int)$rider['id'] ?>">
                    <?= htmlspecialchars($rider['fullname']) ?>
                    - <?= htmlspecialchars($rider['phone']) ?>
                </option>

            <?php endwhile; ?>

        </select>

        <button type="submit">
            Confirm Assignment
        </button>

    </form>

</div>

</body>
</html>
