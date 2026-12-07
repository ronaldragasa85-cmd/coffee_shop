<?php
session_start();

unset(
    $_SESSION['rider_id'],
    $_SESSION['rider_name'],
    $_SESSION['rider_role'],
    $_SESSION['delivery_token']
);

session_regenerate_id(true);

header("Location: rider_login.php");
exit();
?>