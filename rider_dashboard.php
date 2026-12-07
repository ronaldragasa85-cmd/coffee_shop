
<?php
session_start();
require_once '../db.php';

// Rider authentication
if (
    !isset($_SESSION['rider_id']) ||
    ($_SESSION['rider_role'] ?? '') !== 'rider'
) {
    header("Location: rider_login.php");
    exit();
}

$rider_id = (int) $_SESSION['rider_id'];

// Get assigned delivery orders
$stmt = $conn->prepare("
    SELECT id, delivery_address, delivery_status,
           total_amount, created_at
    FROM orders
    WHERE rider_id = ?
      AND order_type = 'Delivery'
    ORDER BY created_at DESC
");

$stmt->bind_param("i", $rider_id);
$stmt->execute();
$orders = $stmt->get_result();

// Security tokens
if (empty($_SESSION['delivery_token'])) {
    $_SESSION['delivery_token'] = bin2hex(random_bytes(32));
}

if (empty($_SESSION['gps_token'])) {
    $_SESSION['gps_token'] = bin2hex(random_bytes(32));
}

$deliveryToken = $_SESSION['delivery_token'];
$gpsToken = $_SESSION['gps_token'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | Rider Dashboard</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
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
    flex-wrap: wrap;
    gap: 10px;
}

header a {
    color: white;
    text-decoration: none;
}

.container {
    max-width: 1000px;
    margin: 35px auto;
    padding: 20px;
}

.order-card, .gps-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 22px;
    box-shadow: 0 5px 15px rgba(0,0,0,.07);
}

.order-card p {
    line-height: 1.6;
}

select, input[type="file"] {
    padding: 12px;
    width: 100%;
    margin-top: 10px;
    margin-bottom: 15px;
    border: 1px solid #ddd;
    border-radius: 7px;
}

button {
    background: #6f4e37;
    color: white;
    padding: 12px 20px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    margin-top: 15px;
}

button:disabled {
    opacity: .6;
    cursor: not-allowed;
}

.gps-button {
    background: #287a45;
}

.stop-button {
    background: #a83232;
}

.status {
    background: #dbeafe;
    color: #1e40af;
    padding: 7px 12px;
    border-radius: 20px;
}

.empty {
    background: white;
    padding: 35px;
    text-align: center;
    border-radius: 12px;
}

#gpsMessage {
    margin-top: 12px;
    font-size: 14px;
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew Rider</h2>
    <a href="rider_logout.php">Logout</a>
</header>

<div class="container">

    <h1>
        Welcome,
        <?= htmlspecialchars($_SESSION['rider_name'] ?? 'Rider', ENT_QUOTES, 'UTF-8') ?>!
    </h1>

    <p>Your assigned delivery orders are shown below.</p>

    <!-- GPS TRACKING -->
    <div class="gps-card">

        <h2>📍 Rider GPS Tracking</h2>

        <p>Share your current location while delivering orders.</p>

        <button type="button" id="startGps" class="gps-button">
            Start GPS Tracking
        </button>

        <button type="button" id="stopGps" class="stop-button" disabled>
            Stop GPS Tracking
        </button>

        <p id="gpsMessage">GPS tracking is currently stopped.</p>

    </div>

    <!-- ASSIGNED ORDERS -->
    <?php if ($orders->num_rows === 0): ?>

        <div class="empty">
            <h2>No assigned deliveries yet.</h2>
            <p>Please wait for the admin to assign an order.</p>
        </div>

    <?php else: ?>

        <?php while ($order = $orders->fetch_assoc()): ?>

            <div class="order-card">

                <h2>Order #<?= (int)$order['id'] ?></h2>

                <p>
                    <strong>Delivery Address:</strong><br>
                    <?= htmlspecialchars($order['delivery_address'] ?? 'Not provided', ENT_QUOTES, 'UTF-8') ?>
                </p>

                <p>
                    <strong>Total:</strong>
                    ₱<?= number_format((float)$order['total_amount'], 2) ?>
                </p>

                <p>
                    <strong>Order Date:</strong>
                    <?= htmlspecialchars($order['created_at'], ENT_QUOTES, 'UTF-8') ?>
                </p>

                <p>
                    <strong>Delivery Status:</strong>
                    <span class="status">
                        <?= htmlspecialchars($order['delivery_status'] ?? 'Pending', ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </p>

                <?php if ($order['delivery_status'] !== 'Delivered'): ?>

                    <form action="update_delivery.php"
                          method="POST"
                          enctype="multipart/form-data">

                        <input type="hidden"
                               name="delivery_token"
                               value="<?= htmlspecialchars($deliveryToken, ENT_QUOTES, 'UTF-8') ?>">

                        <input type="hidden"
                               name="order_id"
                               value="<?= (int)$order['id'] ?>">

                        <label>
                            <strong>Update Delivery Status</strong>
                        </label>

                        <select name="delivery_status" required>

                            <option value="Out for Delivery">
                                Out for Delivery
                            </option>

                            <?php if ($order['delivery_status'] === 'Out for Delivery'): ?>

                                <option value="Delivered">
                                    Delivered
                                </option>

                            <?php endif; ?>

                        </select>

                        <label>
                            <strong>Delivery Proof Photo</strong>
                        </label>

                        <input type="file"
                               name="delivery_proof"
                               accept="image/jpeg,image/png,image/webp"
                               required>

                        <button type="submit">
                            Update Delivery
                        </button>

                    </form>

                <?php else: ?>

                    <p style="color:green;">
                        ✓ Delivery completed!
                    </p>

                <?php endif; ?>

            </div>

        <?php endwhile; ?>

    <?php endif; ?>

</div>

<script>
let gpsWatch = null;
let gpsTimer = null;
let latestPosition = null;

const startButton = document.getElementById('startGps');
const stopButton = document.getElementById('stopGps');
const gpsMessage = document.getElementById('gpsMessage');

const gpsToken = <?= json_encode($gpsToken) ?>;

async function sendLocation(position) {

    const latitude = position.coords.latitude;
    const longitude = position.coords.longitude;

    const data = new URLSearchParams();

    data.append('latitude', latitude);
    data.append('longitude', longitude);
    data.append('gps_token', gpsToken);

    try {

        const response = await fetch('update_location.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: data.toString()
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Unable to save location.');
        }

        gpsMessage.textContent =
            'GPS active. Last location updated successfully.';

    } catch (error) {

        gpsMessage.textContent =
            'GPS update failed: ' + error.message;

    }
}

startButton.addEventListener('click', function () {

    if (!navigator.geolocation) {
        gpsMessage.textContent =
            'Your browser does not support GPS.';
        return;
    }

    if (!window.isSecureContext) {
        gpsMessage.textContent =
            'GPS requires HTTPS or localhost.';
        return;
    }

    if (gpsWatch !== null) {
        return;
    }

    gpsMessage.textContent =
        'Requesting location permission...';

    gpsWatch = navigator.geolocation.watchPosition(

        function (position) {

            latestPosition = position;
            sendLocation(position);

        },

        function (error) {

            gpsMessage.textContent =
                'GPS error: ' + error.message;

            if (error.code === error.PERMISSION_DENIED) {
                stopTracking();
            }

        },

        {
            enableHighAccuracy: true,
            maximumAge: 5000,
            timeout: 15000
        }

    );

    startButton.disabled = true;
    stopButton.disabled = false;

    gpsMessage.textContent =
        'Waiting for GPS location...';

    gpsTimer = setInterval(function () {

        if (latestPosition) {
            sendLocation(latestPosition);
        }

    }, 10000);

});

function stopTracking() {

    if (gpsWatch !== null) {
        navigator.geolocation.clearWatch(gpsWatch);
        gpsWatch = null;
    }

    if (gpsTimer !== null) {
        clearInterval(gpsTimer);
        gpsTimer = null;
    }

    latestPosition = null;

    startButton.disabled = false;
    stopButton.disabled = true;

    gpsMessage.textContent =
        'GPS tracking is stopped.';

}

stopButton.addEventListener('click', stopTracking);
</script>

</body>
</html>

<?php
$stmt->close();
?>
