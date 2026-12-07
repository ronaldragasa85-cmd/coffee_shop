
<?php
session_start();
require_once 'db.php';

$error = '';
$email = '';
$success = '';

if (isset($_GET['reset']) && $_GET['reset'] === 'success') {
    $success = "Password reset successful! You can now log in using your new password.";
}

if (isset($_GET['error']) && $_GET['error'] === 'invalid_role') {
    $error = "Invalid account role. Please contact the administrator.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = "Please enter your email and password.";

    } else {
        $sql = "
            SELECT id, fullname, email, password, role
            FROM users
            WHERE email = ?
            LIMIT 1
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            $error = "Database error. Please try again.";

        } else {
            $stmt->bind_param("s", $email);
            $stmt->execute();

            $stmt->bind_result(
                $id,
                $fullname,
                $db_email,
                $hashed_password,
                $role
            );

            if ($stmt->fetch()) {
                if (password_verify($password, $hashed_password)) {
                    $stmt->close();

                    if (!in_array($role, ['admin', 'customer'], true)) {
                        $error = "Invalid account role. Please contact the administrator.";
                    } else {
                        session_regenerate_id(true);

                        $_SESSION['user_id'] = $id;
                        $_SESSION['fullname'] = $fullname;
                        $_SESSION['email'] = $db_email;
                        $_SESSION['role'] = $role;

                        if ($role === 'admin') {
                            header("Location: admin/dashboard.php");
                            exit();
                        }

                        header("Location: dashboard.php");
                        exit();
                    }
                } else {
                    $error = "Invalid email or password.";
                    $stmt->close();
                }
            } else {
                $error = "Invalid email or password.";
                $stmt->close();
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
    <title>Bean & Brew | Login</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .success-message {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 15px;
            line-height: 1.6;
            font-size: 14px;
        }

        .error-message {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 15px;
            line-height: 1.6;
            font-size: 14px;
        }
    </style>
</head>

<body>

<video autoplay muted loop playsinline id="bg-video">
    <source src="videos/coffee.mp4" type="video/mp4">
</video>

<div class="login-container">

    <div class="login-card">

        <div class="logo">☕</div>

        <h1>Bean & Brew</h1>

        <p class="subtitle">
            Welcome back, coffee lover!
        </p>

        <?php if ($success): ?>
            <div class="success-message">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST">

            <div class="input-group">
                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter your email"
                    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >
            </div>

            <div class="input-group">
                <label>Password</label>

                <div class="password-wrapper">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                    >

                    <button type="button" id="togglePassword">
                        Show
                    </button>
                </div>
            </div>

            <button type="submit" class="login-btn">
                Login
            </button>

        </form>

        <div class="register">
            <a href="forgot_password.php">Forgot Password?</a>
        </div>

        <div class="register">
            Don't have an account?
            <a href="register.html">Sign up</a>
        </div>

        <p class="footer">
            Fresh coffee, fresh beginnings. ☕
        </p>

    </div>

</div>

<script src="login.js"></script>

</body>
</html>
