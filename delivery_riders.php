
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

$message = "";
$messageType = "success";


if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['delete_rider'])) {

    $token = $_POST['rider_token'] ?? '';
    $riderId = filter_input(
        INPUT_POST,
        'rider_id',
        FILTER_VALIDATE_INT
    );

    if (!hash_equals($_SESSION['rider_token'], $token)) {
        $message = "Invalid request. Please refresh the page.";
        $messageType = "error";

    } elseif (!$riderId) {
        $message = "Invalid rider ID.";
        $messageType = "error";

    } else {
        $stmt = $conn->prepare(
             "DELETE FROM delivery_riders
              WHERE id = ?"
        );

        $stmt->bind_param("i", $riderId);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $message = "Rider deleted successfully!";
        } else {
            $message = "Rider could not be deleted. The rider may not exist or may already be assigned to an order.";
            $messageType = "error";
        }

        $stmt->close();
    }
}


$result = $conn->query(
    "SELECT id, fullname, phone, status, created_at
     FROM delivery_riders
     ORDER BY id DESC"
);

if (!$result) {
    die("Unable to load riders: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Bean & Brew | Delivery Riders</title>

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
    background: #795548;
    padding: 10px 18px;
    border-radius: 7px;
}

.container {
    max-width: 1200px;
    margin: auto;
    padding: 35px 20px;
}

.top-section {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.add-btn {
    background: #6f4e37;
    color: white;
    text-decoration: none;
    padding: 12px 18px;
    border-radius: 7px;
}

.add-btn:hover {
    background: #4e342e;
}

.table-container {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,.07);
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
    min-width: 850px;
}

th, td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

th {
    background: #f5eee7;
}

.status {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.available {
    background: #d1fae5;
    color: #065f46;
}

.on-delivery {
    background: #dbeafe;
    color: #1e40af;
}

.inactive {
    background: #fee2e2;
    color: #991b1b;
}

.edit-btn, .delete-btn {
    border: none;
    padding: 8px 12px;
    border-radius: 5px;
    color: white;
    cursor: pointer;
    text-decoration: none;
    font-size: 13px;
}

.edit-btn {
    background: #795548;
}

.delete-btn {
    background: #c62828;
}

.message {
    padding: 13px;
    margin-bottom: 20px;
    border-radius: 7px;
    background: #d1fae5;
    color: #065f46;
}

.message.error {
    background: #fee2e2;
    color: #991b1b;
}

.empty {
    text-align: center;
    padding: 25px;
}

@media(max-width: 600px) {
    header {
        padding: 18px;
    }

    .container {
        padding: 20px 12px;
    }
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew Admin</h2>
    <a href="dashboard.php">Back to Dashboard</a>
</header>

<div class="container">

    <div class="top-section">
        <div>
            <h1>🛵 Delivery Rider Management</h1>
            <p>Manage your coffee shop delivery riders.</p>
        </div>

        <a href="add_riders.php" class="add-btn">
            + Add New Rider
        </a>
    </div>

    <?php if ($message): ?>
        <div class="message <?= $messageType === 'error' ? 'error' : '' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="table-container">

        <h2>Registered Delivery Riders</h2>

        <table>

            <thead>
    <tr>
        <th>ID</th>
        <th>Full Name</th>
        <th>Phone</th>
        <th>Status</th>
        <th>Date Added</th>
        <th>Actions</th>
    </tr>
</thead>

           
<tbody>

<?php if ($result->num_rows > 0): ?>

    <?php while ($rider = $result->fetch_assoc()): ?>

        <?php
        $status = $rider['status'];

        $statusClass = [
            'Available' => 'available',
            'On Delivery' => 'on-delivery',
            'Inactive' => 'inactive'
        ][$status] ?? 'inactive';
        ?>

        <tr>
            <td><?= (int)$rider['id'] ?></td>

            <td>
                <?= htmlspecialchars($rider['fullname']) ?>
            </td>

            <td>
                <?= htmlspecialchars($rider['phone']) ?>
            </td>

            <td>
                <span class="status <?= $statusClass ?>">
                    <?= htmlspecialchars($status) ?>
                </span>
            </td>

            <td>
                <?= htmlspecialchars($rider['created_at']) ?>
            </td>

            <td>
                <a class="edit-btn"
                   href="edit_rider.php?id=<?= (int)$rider['id'] ?>">
                    Edit
                </a>

                <form method="POST"
                      style="display:inline"
                      onsubmit="return confirm('Are you sure you want to delete this rider?');">

                    <input type="hidden"
                           name="rider_token"
                           value="<?= htmlspecialchars($_SESSION['rider_token']) ?>">

                    <input type="hidden"
                           name="rider_id"
                           value="<?= (int)$rider['id'] ?>">

                    <button type="submit"
                            name="delete_rider"
                            class="delete-btn">
                        Delete
                    </button>
                </form>
            </td>
        </tr>

    <?php endwhile; ?>

<?php else: ?>

    <tr>
        <td colspan="6" class="empty">
            No delivery riders registered yet.
        </td>
    </tr>

<?php endif; ?>

</tbody>


        </table>

    </div>

</div>

</body>
</html>
