<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../menu.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Administrator';
$message = '';
$error = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* Make a rider Available if they have no other active delivery orders. */
function releaseRiderIfFree($conn, $riderId)
{
    if (!$riderId) {
        return;
    }

    $check = $conn->prepare("
        SELECT COUNT(*) AS active_count
        FROM orders
        WHERE rider_id = ?
          AND COALESCE(delivery_status, 'Order Placed') <> 'Delivered'
          AND COALESCE(status, '') <> 'Cancelled'
    ");

    if (!$check) {
        throw new Exception($conn->error);
    }

    $check->bind_param("i", $riderId);
    $check->execute();
    $active = $check->get_result()->fetch_assoc();
    $check->close();

    if ((int)$active['active_count'] === 0) {
        $update = $conn->prepare("
            UPDATE delivery_riders
            SET status = 'Available'
            WHERE id = ?
        ");

        if (!$update) {
            throw new Exception($conn->error);
        }

        $update->bind_param("i", $riderId);
        $update->execute();
        $update->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $order_id = filter_input(
            INPUT_POST,
            'order_id',
            FILTER_VALIDATE_INT
        );

        try {
            if (!$order_id || $order_id < 1) {
                throw new Exception("Invalid order number.");
            }

            /* ASSIGN OR REMOVE A RIDER */
            if (isset($_POST['assign_rider'])) {
                $rider_id = filter_input(
                    INPUT_POST,
                    'rider_id',
                    FILTER_VALIDATE_INT
                );

                if ($rider_id === false || $rider_id === null) {
                    throw new Exception("Please select a valid rider.");
                }

                $conn->begin_transaction();

                $orderStmt = $conn->prepare("
                    SELECT order_type, rider_id
                    FROM orders
                    WHERE id = ?
                    FOR UPDATE
                ");

                $orderStmt->bind_param("i", $order_id);
                $orderStmt->execute();
                $order = $orderStmt->get_result()->fetch_assoc();
                $orderStmt->close();

                if (!$order || $order['order_type'] !== 'Delivery') {
                    throw new Exception("This is not a delivery order.");
                }

                $oldRiderId = $order['rider_id']
                    ? (int)$order['rider_id']
                    : null;

                if ($rider_id > 0) {
                    $riderStmt = $conn->prepare("
                        SELECT status
                        FROM delivery_riders
                        WHERE id = ?
                        FOR UPDATE
                    ");

                    $riderStmt->bind_param("i", $rider_id);
                    $riderStmt->execute();
                    $rider = $riderStmt->get_result()->fetch_assoc();
                    $riderStmt->close();

                    if (!$rider) {
                        throw new Exception("Selected rider does not exist.");
                    }

                    if (
                        $rider['status'] !== 'Available' &&
                        $oldRiderId !== $rider_id
                    ) {
                        throw new Exception("This rider is not available.");
                    }

                    $assignStmt = $conn->prepare("
                        UPDATE orders
                        SET rider_id = ?
                        WHERE id = ? AND order_type = 'Delivery'
                    ");

                    $assignStmt->bind_param("ii", $rider_id, $order_id);
                    $assignStmt->execute();
                    $assignStmt->close();

                    $riderUpdate = $conn->prepare("
                        UPDATE delivery_riders
                        SET status = 'On Delivery'
                        WHERE id = ?
                    ");

                    $riderUpdate->bind_param("i", $rider_id);
                    $riderUpdate->execute();
                    $riderUpdate->close();

                    if ($oldRiderId && $oldRiderId !== $rider_id) {
                        releaseRiderIfFree($conn, $oldRiderId);
                    }

                    $message = "Rider assigned to Order #$order_id successfully.";

                } else {
                    $removeStmt = $conn->prepare("
                        UPDATE orders
                        SET rider_id = NULL
                        WHERE id = ? AND order_type = 'Delivery'
                    ");

                    $removeStmt->bind_param("i", $order_id);
                    $removeStmt->execute();
                    $removeStmt->close();

                    if ($oldRiderId) {
                        releaseRiderIfFree($conn, $oldRiderId);
                    }

                    $message = "Rider removed from Order #$order_id.";
                }

                $conn->commit();
            }

            /* UPDATE DELIVERY PROGRESS */
            elseif (isset($_POST['update_delivery'])) {
                $delivery_status = $_POST['delivery_status'] ?? '';

                $allowed_delivery_statuses = [
                    'Order Placed',
                    'Preparing',
                    'Ready for Pickup',
                    'Out for Delivery',
                    'Delivered'
                ];

                if (!in_array($delivery_status, $allowed_delivery_statuses, true)) {
                    throw new Exception("Invalid delivery status.");
                }

                $conn->begin_transaction();

                $findRider = $conn->prepare("
                    SELECT rider_id
                    FROM orders
                    WHERE id = ? AND order_type = 'Delivery'
                    FOR UPDATE
                ");

                $findRider->bind_param("i", $order_id);
                $findRider->execute();
                $deliveryOrder = $findRider->get_result()->fetch_assoc();
                $findRider->close();

                if (!$deliveryOrder) {
                    throw new Exception("Delivery order not found.");
                }

                $deliveryStmt = $conn->prepare("
                    UPDATE orders
                    SET delivery_status = ?,
                        delivery_updated_at = NOW()
                    WHERE id = ? AND order_type = 'Delivery'
                ");

                $deliveryStmt->bind_param(
                    "si",
                    $delivery_status,
                    $order_id
                );

                $deliveryStmt->execute();
                $deliveryStmt->close();

                if (
                    $delivery_status === 'Delivered' &&
                    !empty($deliveryOrder['rider_id'])
                ) {
                    releaseRiderIfFree(
                        $conn,
                        (int)$deliveryOrder['rider_id']
                    );
                }

                $conn->commit();
                $message = "Delivery status for Order #$order_id updated.";
            }

            /* UPDATE NORMAL ORDER STATUS */
            else {
                $new_status = $_POST['status'] ?? '';

                $allowed_statuses = [
                    'Pending',
                    'Preparing',
                    'Ready',
                    'Completed',
                    'Cancelled'
                ];

                if (!in_array($new_status, $allowed_statuses, true)) {
                    throw new Exception("Invalid order status.");
                }

                $conn->begin_transaction();

                $findOrder = $conn->prepare("
                    SELECT rider_id
                    FROM orders
                    WHERE id = ?
                    FOR UPDATE
                ");

                $findOrder->bind_param("i", $order_id);
                $findOrder->execute();
                $existingOrder = $findOrder->get_result()->fetch_assoc();
                $findOrder->close();

                if (!$existingOrder) {
                    throw new Exception("Order not found.");
                }

                $statusStmt = $conn->prepare("
                    UPDATE orders
                    SET status = ?
                    WHERE id = ?
                ");

                $statusStmt->bind_param("si", $new_status, $order_id);
                $statusStmt->execute();
                $statusStmt->close();

                if (
                    $new_status === 'Cancelled' &&
                    !empty($existingOrder['rider_id'])
                ) {
                    releaseRiderIfFree(
                        $conn,
                        (int)$existingOrder['rider_id']
                    );
                }

                $conn->commit();
                $message = "Order #$order_id status updated successfully!";
            }

        } catch (Throwable $e) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                // No active transaction to roll back.
            }

            $error = $e->getMessage();
        }
    }
}

/* LOAD ORDERS AND ASSIGNED RIDER DETAILS */
$sql = "
    SELECT
        o.id,
        o.user_id,
        o.order_type,
        o.table_number,
        o.delivery_address,
        o.delivery_status,
        o.rider_id,
        o.total_amount,
        o.status,
        o.created_at,
        u.fullname,
        u.email,
        r.fullname AS rider_name,
        r.phone AS rider_phone
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    LEFT JOIN delivery_riders r ON o.rider_id = r.id
    ORDER BY o.created_at DESC, o.id DESC
";

$result = $conn->query($sql);

if (!$result) {
    die("Unable to load orders: " . $conn->error);
}

$orders = [];

while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}

/* LOAD AVAILABLE RIDERS */
$riders = [];
$riderResult = $conn->query("
    SELECT id, fullname, phone
    FROM delivery_riders
    WHERE status = 'Available'
    ORDER BY fullname ASC
");

if (!$riderResult) {
    die("Unable to load riders: " . $conn->error);
}

while ($rider = $riderResult->fetch_assoc()) {
    $riders[] = $rider;
}

/* LOAD ORDER ITEMS */
$itemStmt = $conn->prepare("
    SELECT
        oi.product_id,
        oi.quantity,
        oi.price,
        p.product_name
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
    ORDER BY oi.id ASC
");

if (!$itemStmt) {
    die("Database error: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | Manage Orders</title>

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
}

header a {
    color: white;
    text-decoration: none;
}

.layout {
    display: flex;
    min-height: calc(100vh - 70px);
}

.sidebar {
    width: 240px;
    background: #5d4037;
    padding: 30px 15px;
    flex-shrink: 0;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 10px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #8d6e63;
}

.main {
    flex: 1;
    padding: 35px;
    min-width: 0;
}

.main h1 {
    margin-bottom: 10px;
}

.subtitle {
    color: #795548;
    margin-bottom: 25px;
}

.message {
    background: #d1fae5;
    color: #065f46;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.order-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.07);
}

.order-header {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 15px;
    border-bottom: 1px solid #eee;
    padding-bottom: 15px;
    margin-bottom: 18px;
}

.order-header p {
    color: #795548;
    margin-top: 5px;
}

.order-info {
    display: flex;
    flex-wrap: wrap;
    gap: 25px;
    margin-bottom: 20px;
}

.order-info p {
    color: #795548;
}

.items-title {
    margin-bottom: 10px;
}

.item-row {
    display: flex;
    justify-content: space-between;
    padding: 12px 0;
    border-bottom: 1px solid #eee;
    gap: 15px;
}

.item-row p {
    font-size: 14px;
    color: #795548;
    margin-top: 5px;
}

.order-total {
    text-align: right;
    font-size: 20px;
    font-weight: bold;
    margin: 20px 0;
}

.status {
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 12px;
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

.update-form {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    border-top: 1px solid #eee;
    padding-top: 20px;
}

select {
    padding: 11px;
    border: 1px solid #d7ccc8;
    border-radius: 7px;
    min-width: 160px;
}

button {
    background: #795548;
    color: white;
    padding: 11px 20px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
}

button:hover {
    background: #4e342e;
}

.empty {
    background: white;
    padding: 40px;
    text-align: center;
    border-radius: 12px;
}

@media(max-width: 750px) {

    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
    }

    .main {
        padding: 20px;
    }

    header {
        padding: 18px;
    }

}

</style>

</head>

<body>

<header>

    <h2>☕ Bean & Brew Admin</h2>

    <a href="../logout.php">Logout</a>

</header>

<div class="layout">

    <aside class="sidebar">

        <a href="dashboard.php">
            Dashboard
        </a>

        <a href="manage_orders.php" class="active">
            Manage Orders
        </a>

        <a href="manage_products.php">
            Manage Products
        </a>

        <a href="../menu.php">
            View Customer Menu
        </a>

    </aside>

    <main class="main">

        <h1>Manage Orders 📋</h1>

        <p class="subtitle">
            Welcome, <?php echo htmlspecialchars($fullname); ?>!
            Manage and update customer orders here.
        </p>

        <?php if ($message): ?>

            <div class="message">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <?php if (empty($orders)): ?>

            <div class="empty">
                <h2>No orders yet.</h2>
                <p>Customer orders will appear here.</p>
            </div>

        <?php else: ?>

            <?php foreach ($orders as $order): ?>

                <?php

                $order_id = (int)$order['id'];

                $status = trim($order['status'] ?? 'Pending');

                $statusClass = strtolower($status);

                if (!in_array(
                    $statusClass,
                    ['pending', 'preparing', 'ready', 'completed', 'cancelled'],
                    true
                )) {
                    $statusClass = 'pending';
                }

                ?>

                <div class="order-card">

                    <div class="order-header">

                        <div>

                            <h2>
                                Order #<?php echo $order_id; ?>
                            </h2>

                            <p>
                                <?php echo date(
                                    'M d, Y h:i A',
                                    strtotime($order['created_at'])
                                ); ?>
                            </p>

                        </div>

                        <span class="status <?php echo $statusClass; ?>">

                            <?php echo htmlspecialchars($status); ?>

                        </span>

                    </div>

                    <div class="order-info">

                        <p>
                            <strong>Customer:</strong>
                            <?php echo htmlspecialchars($order['fullname'] ?? 'Unknown'); ?>
                        </p>

                        <p>
                            <strong>Email:</strong>
                            <?php echo htmlspecialchars($order['email'] ?? 'N/A'); ?>
                        </p>

                        <p>
                            <strong>Order Type:</strong>
                            <?php echo htmlspecialchars($order['order_type']); ?>
                        </p>

                        <?php if ($order['order_type'] === 'Dine-in'): ?>

                            <p>
                                <strong>Table:</strong>
                                <?php echo htmlspecialchars($order['table_number'] ?? 'N/A'); ?>
                            </p>

                        <?php endif; ?>

                        <?php if ($order['order_type'] === 'Delivery'): ?>

    <p>
        <strong>Delivery Address:</strong>
        <?php echo htmlspecialchars($order['delivery_address'] ?? 'Not provided'); ?>
    </p>

    <p>
        <strong>Delivery Status:</strong>
        <?php echo htmlspecialchars($order['delivery_status'] ?? 'Order Placed'); ?>
    </p>

    <p>
        <strong>Assigned Rider:</strong>
        <?php echo htmlspecialchars($order['rider_name'] ?? 'Not yet assigned'); ?>
    </p>

    <p>
        <strong>Rider Phone:</strong>
        <?php echo htmlspecialchars($order['rider_phone'] ?? 'Not available'); ?>
    </p>

<?php endif; ?>
                    </div>

                    <h3 class="items-title">
                        Ordered Products
                    </h3>

                    <?php

                    $itemStmt->bind_param("i", $order_id);
                    $itemStmt->execute();

                    $items = $itemStmt->get_result();

                    ?>

                    <?php while ($item = $items->fetch_assoc()): ?>

                        <div class="item-row">

                            <div>

                                <strong>
                                    <?php echo htmlspecialchars(
                                        $item['product_name'] ?? 'Product unavailable'
                                    ); ?>
                                </strong>

                                <p>
                                    Quantity:
                                    <?php echo (int)$item['quantity']; ?>
                                    × ₱<?php echo number_format(
                                        (float)$item['price'],
                                        2
                                    ); ?>
                                </p>

                            </div>

                            <strong>
                                ₱<?php echo number_format(
                                    (float)$item['price'] *
                                    (int)$item['quantity'],
                                    2
                                ); ?>
                            </strong>

                        </div>

                    <?php endwhile; ?>

                    <div class="order-total">

                        Total:
                        ₱<?php echo number_format(
                            (float)$order['total_amount'],
                            2
                        ); ?>

                    </div>

                    <form method="POST" class="update-form">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                        >

                        <input
                            type="hidden"
                            name="order_id"
                            value="<?php echo $order_id; ?>"
                        >

                        <label for="status-<?php echo $order_id; ?>">
                            Update Status:
                        </label>

                        <select
                            name="status"
                            id="status-<?php echo $order_id; ?>"
                            required
                        >

                            <?php foreach (
                                ['Pending', 'Preparing', 'Ready', 'Completed', 'Cancelled']
                                as $option
                            ): ?>

                                <option
                                    value="<?php echo $option; ?>"
                                    <?php echo $status === $option ? 'selected' : ''; ?>
                                >
                                    <?php echo $option; ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button type="submit">
                            Update Order
                        </button>

                    </form>

                    <?php if ($order['order_type'] === 'Delivery'): ?>

    <form method="POST" class="update-form" style="margin-top:14px;">

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
        >

        <input
            type="hidden"
            name="order_id"
            value="<?php echo $order_id; ?>"
        >

        <label for="rider-<?php echo $order_id; ?>">
            Assign Delivery Rider:
        </label>

        <select
            name="rider_id"
            id="rider-<?php echo $order_id; ?>"
            required
        >

            <option value="0">Remove / No Rider</option>

            <?php if (!empty($order['rider_id'])): ?>
                <option
                    value="<?php echo (int)$order['rider_id']; ?>"
                    selected
                >
                    <?php echo htmlspecialchars($order['rider_name']); ?>
                    (Currently Assigned)
                </option>
            <?php endif; ?>

            <?php foreach ($riders as $rider): ?>

                <?php if ((int)$rider['id'] !== (int)($order['rider_id'] ?? 0)): ?>

                    <option value="<?php echo (int)$rider['id']; ?>">
                        <?php echo htmlspecialchars($rider['fullname']); ?>
                        - <?php echo htmlspecialchars($rider['phone']); ?>
                    </option>

                <?php endif; ?>

            <?php endforeach; ?>

        </select>

        <button
            type="submit"
            name="assign_rider"
            value="1"
        >
            Assign Rider
        </button>

    </form>

<?php endif; ?>

                </div> <!-- Close order-card -->

            <?php endforeach; ?>

        <?php endif; ?>

    </main>
    

</div>

</body>
</html>

<?php
$itemStmt->close();
?>
