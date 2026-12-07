
<?php
require_once 'db.php';

$message = '';
$validToken = false;
$token = $_GET['token'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
}

if (is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $tokenHash = hash('sha256', $token);

    $stmt = $conn->prepare("
        SELECT id, user_id
        FROM password_resets
        WHERE token_hash = ?
        AND expires_at > NOW()
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param("s", $tokenHash);
        $stmt->execute();

        $reset = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($reset) {
            $validToken = true;
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validToken) {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (strlen($password) < 8) {
            $message = "Password must be at least 8 characters.";

        } elseif ($password !== $confirm) {
            $message = "Passwords do not match.";

        } else {
            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $conn->begin_transaction();

            try {
                $update = $conn->prepare("
                    UPDATE users
                    SET password = ?
                    WHERE id = ?
                ");

                if (!$update) {
                    throw new Exception("Unable to update password.");
                }

                $update->bind_param(
                    "si",
                    $hashedPassword,
                    $reset['user_id']
                );

                if (!$update->execute()) {
                    throw new Exception("Unable to update password.");
                }

                $update->close();

                $delete = $conn->prepare("
                    DELETE FROM password_resets
                    WHERE user_id = ?
                ");

                if (!$delete) {
                    throw new Exception("Unable to remove reset token.");
                }

                $delete->bind_param("i", $reset['user_id']);

                if (!$delete->execute()) {
                    throw new Exception("Unable to remove reset token.");
                }

                $delete->close();

                $conn->commit();

                header("Location: login.php?reset=success");
                exit();

            } catch (Throwable $e) {
                $conn->rollback();
                error_log($e->getMessage());

                $message = "Unable to reset password. Please try again.";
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
    <title>Reset Password | Bean & Brew</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

<video autoplay muted loop playsinline id="bg-video">
    <source src="videos/coffee.mp4" type="video/mp4">
</video>

<div class="login-container">
    <div class="login-card">

        <div class="logo">☕</div>

        <h1>Bean & Brew</h1>

        <p class="subtitle">Create your new password</p>

        <?php if ($message): ?>
            <p style="color: red; margin-bottom: 15px;">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <?php if ($validToken): ?>

            <form method="POST" action="reset_password.php">

                <input
                    type="hidden"
                    name="token"
                    value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="input-group">
                    <label>New Password</label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Enter new password"
                        minlength="8"
                        required
                    >
                </div>

                <div class="input-group">
                    <label>Confirm Password</label>

                    <input
                        type="password"
                        name="confirm_password"
                        placeholder="Confirm new password"
                        minlength="8"
                        required
                    >
                </div>

                <button type="submit" class="login-btn">
                    Reset Password
                </button>

            </form>

        <?php else: ?>

            <p>This reset link is invalid or has expired.</p>

            <div class="register">
                <a href="forgot_password.php">Request Another Reset Link</a>
            </div>

        <?php endif; ?>

    </div>
</div>

</body>
</html>

