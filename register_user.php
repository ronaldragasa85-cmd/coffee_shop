<?php
include 'db.php';

$username = "admin";
$password = "admin123";

$hashedPassword = password_hash(
    $password,
    PASSWORD_DEFAULT
);

$stmt = $conn->prepare(
    "INSERT INTO users (username, password) VALUES (?, ?)"
);

$stmt->bind_param("ss", $username, $hashedPassword);

if ($stmt->execute()) {
    echo "User successfully registered!";
} else {
    echo "Error creating user.";
}
?>
