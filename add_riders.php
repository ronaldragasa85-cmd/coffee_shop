
<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

if (empty($_SESSION['rider_token'])) {
    $_SESSION['rider_token'] = bin2hex(random_bytes(32));
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['rider_token'] ?? '';

    if (!hash_equals($_SESSION['rider_token'], $token)) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $fullname = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $status = $_POST['status'] ?? 'Available';

        $allowedStatuses = ['Available', 'Inactive'];

        if ($fullname === '' || $phone === '') {
            $error = "Please fill in all required fields.";

        } elseif (!in_array($status, $allowedStatuses, true)) {
            $error = "Invalid rider status.";

        } else {

            $stmt = $conn->prepare("
                INSERT INTO delivery_riders
                (fullname, phone, status)
                VALUES (?, ?, ?)
            ");

            if (!$stmt) {
                $error = "Database error: " . $conn->error;

            } else {

                $stmt->bind_param(
                    "sss",
                    $fullname,
                    $phone,
                    $status
                );

                if ($stmt->execute()) {
                    $stmt->close();

                    header("Location: delivery_riders.php?added=1");
                    exit();

                } else {
                    $error = "Unable to add rider: " . $stmt->error;
                    $stmt->close();
                }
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

<title>Bean & Brew | Add Rider</title>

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
}

.container {
    max-width: 650px;
    margin: 40px auto;
    padding: 30px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,.07);
}

h2 {
    margin-bottom: 25px;
}

label {
    display: block;
    margin: 15px 0 7px;
    font-weight: bold;
}

input, textarea, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 7px;
    font-size: 15px;
}

textarea {
    resize: vertical;
    min-height: 85px;
}

button, .back {
    display: inline-block;
    padding: 12px 18px;
    border: none;
    border-radius: 7px;
    background: #6f4e37;
    color: white;
    text-decoration: none;
    cursor: pointer;
    margin-top: 22px;
    font-size: 15px;
}

button:hover, .back:hover {
    background: #4e342e;
}

.back {
    background: #795548;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 15px;
}

small {
    color: #795548;
}

</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew Admin</h2>
</header>

<div class="container">

    <h2>🛵 Add New Delivery Rider</h2>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    
<form method="POST">

    <input
        type="hidden"
        name="rider_token"
        value="<?= htmlspecialchars($_SESSION['rider_token']) ?>"
    >

    <label>Full Name *</label>
    <input
        type="text"
        name="full_name"
        placeholder="Enter rider's full name"
        value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
        required
    >

    <label>Phone Number *</label>
    <input
        type="text"
        name="phone"
        placeholder="Enter phone number"
        value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
        required
    >

    <label>Rider Status</label>
    <select name="status">
        <option value="Available">Available</option>
        <option value="Inactive">Inactive</option>
    </select>

    <button type="submit">Save Delivery Rider</button>

    <a href="delivery_riders.php" class="back">Back</a>

</form>


</div>

</body>
</html>
