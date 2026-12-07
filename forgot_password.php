
<?php
session_start();
require_once 'db.php';

$message = '';
$demoResetLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
    } else {
        $stmt = $conn->prepare("
            SELECT id
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        if (!$stmt) {
            $message = "Unable to process your request. Please try again.";
        } else {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $message = "If that email is registered, a demo reset link has been generated.";

            if ($user) {
                $delete = $conn->prepare("
                    DELETE FROM password_resets
                    WHERE user_id = ?
                ");

                if (!$delete) {
                    $message = "Unable to generate reset link. Please try again.";
                } else {
                    $delete->bind_param("i", $user['id']);
                    $delete->execute();
                    $delete->close();

                    $token = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $token);

                    $insert = $conn->prepare("
                        INSERT INTO password_resets
                        (user_id, token_hash, expires_at)
                        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))
                    ");

                    if (!$insert) {
                        $message = "Unable to generate reset link. Please try again.";
                    } else {
                        $insert->bind_param(
                            "is",
                            $user['id'],
                            $tokenHash
                        );

                        if ($insert->execute()) {
                            $demoResetLink =
                                "http://localhost/coffee_shop/reset_password.php?token=" .
                                urlencode($token);
                        } else {
                            $message = "Unable to generate reset link. Please try again.";
                        }

                        $insert->close();
                    }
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
    <title>Forgot Password | Bean & Brew</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .demo-link-box {
            background: #f5eee7;
            border: 1px solid #d7c3b5;
            padding: 15px;
            border-radius: 10px;
            margin: 20px 0;
            overflow-wrap: anywhere;
            line-height: 1.7;
        }

        .demo-link-box a {
            color: #6d4c41;
            font-weight: bold;
        }

        .demo-label {
            display: inline-block;
            background: #fff3cd;
            color: #856404;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .success-message {
            color: #166534;
            background: #dcfce7;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 15px;
            line-height: 1.6;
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

        <p class="subtitle">Reset your password</p>

        <?php if ($message): ?>
            <div class="success-message">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($demoResetLink): ?>
            <div class="demo-link-box">
                <span class="demo-label">DEMO RESET LINK</span>

                <p>Your password reset link is ready:</p>

                <a href="<?= htmlspecialchars($demoResetLink, ENT_QUOTES, 'UTF-8') ?>">
                    Open Reset Password Page
                </a>

                <p style="margin-top: 10px; font-size: 13px;">
                    This demo link expires in 30 minutes.
                </p>
            </div>
        <?php endif; ?>

        <form method="POST" action="forgot_password.php">

            <div class="input-group">
                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter your registered email"
                    required
                >
            </div>

            <button type="submit" class="login-btn">
                Generate Demo Reset Link
            </button>

        </form>

        <div class="register">
            Remember your password?
            <a href="login.php">Back to Login</a>
        </div>

        <p class="footer">
            Fresh coffee, fresh beginnings. ☕
        </p>

    </div>
</div>

</body>
</html>
