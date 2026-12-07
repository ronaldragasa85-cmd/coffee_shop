
<?php
session_start();
require_once '../db.php';

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Get rider ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: delivery_riders.php");
    exit;
}

$id = (int) $_GET['id'];
$message = "";

// Get current rider information
$stmt = $conn->prepare(
    "SELECT id, fullname, phone, status
     FROM delivery_riders
     WHERE id = ?"
);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$rider = $result->fetch_assoc();
$stmt->close();

if (!$rider) {
    die("Rider not found.");
}

// Update rider information
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $status = $_POST['status'] ?? '';

    $allowed_status = ['Available', 'On Delivery', 'Inactive'];

    if ($fullname === '' || $phone === '' || !in_array($status, $allowed_status, true)) {
        $message = "Please complete all fields correctly.";
    } else {
        $update = $conn->prepare(
            "UPDATE delivery_riders
             SET fullname = ?, phone = ?, status = ?
             WHERE id = ?"
        );
        $update->bind_param("sssi", $fullname, $phone, $status, $id);

        if ($update->execute()) {
            $update->close();
            header("Location: delivery_riders.php?updated=1");
            exit;
        } else {
            $message = "Failed to update rider.";
        }

        $update->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Delivery Rider</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f4f4;
            padding: 30px;
        }

        .container {
            max-width: 450px;
            margin: auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        h2 {
            text-align: center;
        }

        label {
            display: block;
            margin-top: 15px;
        }

        input, select {
            width: 100%;
            padding: 10px;
            margin-top: 6px;
            box-sizing: border-box;
        }

        button, .back {
            display: inline-block;
            margin-top: 20px;
            padding: 10px 15px;
            border: none;
            border-radius: 5px;
            background: #6b4226;
            color: white;
            text-decoration: none;
            cursor: pointer;
        }

        .message {
            color: red;
        }
    </style>
</head>
<body>

<div class="container">
    <h2>Edit Delivery Rider</h2>

    <?php if ($message !== ''): ?>
        <p class="message">
            <?= htmlspecialchars($message) ?>
        </p>
    <?php endif; ?>

    <form method="POST">
        <label>Full Name</label>
        <input
            type="text"
            name="fullname"
            value="<?= htmlspecialchars($rider['fullname']) ?>"
            required
        >

        <label>Phone Number</label>
        <input
            type="text"
            name="phone"
            value="<?= htmlspecialchars($rider['phone']) ?>"
            required
        >

        <label>Rider Status</label>
        <select name="status" required>
            <?php foreach (['Available', 'On Delivery', 'Inactive'] as $status): ?>
                <option value="<?= $status ?>"
                    <?= $rider['status'] === $status ? 'selected' : '' ?>>
                    <?= $status ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Update Rider</button>
        <a class="back" href="delivery_riders.php">Back</a>
    </form>
</div>

</body>
</html>
