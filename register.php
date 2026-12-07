<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: register.html");
    exit();
}

$fullname = trim($_POST['fullname'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirmPassword'] ?? '';

if ($fullname === '' || $email === '' || $password === '') {
    die("Please complete all required fields.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die("Please enter a valid email address.");
}

if (strlen($password) < 8) {
    die("Password must be at least 8 characters.");
}

if ($password !== $confirmPassword) {
    die("Passwords do not match.");
}

$stmt = $conn->prepare(
    "SELECT id FROM users WHERE email = ?"
);

if (!$stmt) {
    die("Database query failed: " . $conn->error);
}

$stmt->bind_param("s", $email);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    $stmt->close();
    die("This email is already registered. Please log in.");
}

$stmt->close();

$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

$role = 'customer';

$stmt = $conn->prepare(
    "INSERT INTO users (fullname, email, password, role)
     VALUES (?, ?, ?, ?)"
);

if (!$stmt) {
    die("Registration query failed: " . $conn->error);
}

if (($_POST['agree'] ?? '') !== 'yes') {
    die("Please agree to the Terms and Conditions.");
}

$stmt->bind_param(
    "ssss",
    $fullname,
    $email,
    $hashedPassword,
    $role
);

if ($stmt->execute()) {
    $stmt->close();

    header("Location: login.php?registered=1");
    exit();
} else {
    echo "Registration failed. Please try again.";
}

$stmt->close();
?>
