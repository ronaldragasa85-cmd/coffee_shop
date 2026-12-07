
<?php
session_start();
require_once '../db.php';

if (isset($_SESSION['rider_id'])) {
    header("Location: rider_dashboard.php");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("
        SELECT id, fullname, username, password, status
        FROM delivery_riders
        WHERE username = ?
        LIMIT 1
    ");

    $stmt->bind_param("s", $username);
    $stmt->execute();

    $rider = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (
        $rider &&
        !empty($rider['password']) &&
        password_verify($password, $rider['password']) &&
        $rider['status'] !== 'Inactive'
    ) {

        session_regenerate_id(true);

        $_SESSION['rider_id'] = (int)$rider['id'];
        $_SESSION['rider_name'] = $rider['fullname'];
        $_SESSION['rider_role'] = 'rider';

        header("Location: rider_dashboard.php");
        exit();

    } else {
        $error = "Invalid username or password, or account is inactive.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bean & Brew | Rider Login</title>

<style>
body {
    font-family: 'Segoe UI', sans-serif;
    background: #fffaf3;
    color: #4e342e;
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 100vh;
    margin: 0;
}

.login-box {
    background: white;
    padding: 35px;
    width: 90%;
    max-width: 400px;
    border-radius: 13px;
    box-shadow: 0 5px 20px rgba(0,0,0,.08);
}

input {
    width: 100%;
    padding: 13px;
    margin: 10px 0;
    border: 1px solid #ddd;
    border-radius: 7px;
    box-sizing: border-box;
}

button {
    width: 100%;
    padding: 13px;
    background: #6f4e37;
    color: white;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    margin-top: 15px;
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

<div class="login-box">

    <h2>🛵 Rider Login</h2>
    <p>Welcome to Bean & Brew Delivery!</p>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input type="text"
               name="username"
               placeholder="Username"
               required>

        <input type="password"
               name="password"
               placeholder="Password"
               required>

        <button type="submit">Login</button>

    </form>

</div>

</body>
</html>
