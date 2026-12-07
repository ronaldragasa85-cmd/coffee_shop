
<?php
session_start();
require_once '../db.php';

header('Content-Type: application/json; charset=utf-8');

// Check rider login
if (
    !isset($_SESSION['rider_id']) ||
    ($_SESSION['rider_role'] ?? '') !== 'rider'
) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized rider.'
    ]);
    exit();
}

// POST requests only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
    exit();
}

// Validate GPS security token
$token = $_POST['gps_token'] ?? '';

if (
    empty($_SESSION['gps_token']) ||
    !is_string($token) ||
    !hash_equals($_SESSION['gps_token'], $token)
) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid GPS request.'
    ]);
    exit();
}

$rider_id = (int) $_SESSION['rider_id'];

$latitude = filter_var(
    $_POST['latitude'] ?? null,
    FILTER_VALIDATE_FLOAT
);

$longitude = filter_var(
    $_POST['longitude'] ?? null,
    FILTER_VALIDATE_FLOAT
);

// Validate coordinates
if (
    $latitude === false ||
    $longitude === false ||
    $latitude === null ||
    $longitude === null ||
    $latitude < -90 ||
    $latitude > 90 ||
    $longitude < -180 ||
    $longitude > 180
) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid GPS coordinates.'
    ]);
    exit();
}

try {

    // Confirm rider is active and has an assigned delivery
    $stmt = $conn->prepare("
        SELECT id
        FROM delivery_riders
        WHERE id = ?
          AND status != 'Inactive'
        LIMIT 1
    ");

    $stmt->bind_param("i", $rider_id);
    $stmt->execute();

    $rider = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$rider) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Rider account is unavailable.'
        ]);
        exit();
    }

    $stmt = $conn->prepare("
        SELECT id
        FROM orders
        WHERE rider_id = ?
          AND order_type = 'Delivery'
          AND delivery_status = 'Out for Delivery'
        LIMIT 1
    ");

    $stmt->bind_param("i", $rider_id);
    $stmt->execute();

    $activeOrder = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$activeOrder) {
        echo json_encode([
            'success' => false,
            'message' => 'No active delivery assigned.'
        ]);
        exit();
    }

    // Save latest GPS location
    $stmt = $conn->prepare("
        UPDATE delivery_riders
        SET current_lat = ?,
            current_lng = ?,
            last_location_at = NOW()
        WHERE id = ?
          AND status != 'Inactive'
    ");

    $stmt->bind_param(
        "ddi",
        $latitude,
        $longitude,
        $rider_id
    );

    $stmt->execute();

    if ($stmt->affected_rows < 0) {
        throw new Exception('Unable to save GPS location.');
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'message' => 'GPS location updated.'
    ]);

} catch (Throwable $e) {

    error_log('GPS update error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to update GPS location.'
    ]);
}
?>
