
<?php
session_start();
require_once '../db.php';

// Run this setup only once.
$riders = [
    [
        'id' => 1,
        'username' => 'johnsantos',
        'password' => 'John@12345'
    ],
    [
        'id' => 2,
        'username' => 'markreyes',
        'password' => 'Mark@12345'
    ],
    [
        'id' => 3,
        'username' => 'jamescruz',
        'password' => 'James@12345'
    ],
    [
        'id' => 4,
        'username' => 'felixjr',
        'password' => 'Felix@12345'
    ]
];

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        UPDATE delivery_riders
        SET username = ?, password = ?
        WHERE id = ?
          AND username IS NULL
          AND password IS NULL
    ");

    foreach ($riders as $rider) {
        $username = $rider['username'];
        $password = password_hash(
            $rider['password'],
            PASSWORD_DEFAULT
        );
        $id = $rider['id'];

        $stmt->bind_param(
            "ssi",
            $username,
            $password,
            $id
        );

        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            throw new Exception(
                "Rider ID {$id} was not updated. Check if credentials already exist."
            );
        }
    }

    $stmt->close();
    $conn->commit();

    echo "Rider accounts successfully created!";

} catch (Throwable $e) {
    $conn->rollback();

    echo "Setup failed: " .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}
?>
