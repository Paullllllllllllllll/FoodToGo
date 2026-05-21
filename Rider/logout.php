<?php
// Handles rider logout and redirects back to the main login session page
session_start();

// Clear rider-related session data while keeping other session keys optional
$_SESSION['currentUser'] = null;
$_SESSION['loggedin'] = false;

// Optionally reset other shared session keys if they exist
if (isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}
if (isset($_SESSION['selectedAddress'])) {
    $_SESSION['selectedAddress'] = null;
}

// Ensure the session is persisted with cleared values
session_write_close();

// Redirect to the customer menu login section
header('Location: ../Customer/Menu.php#login');
exit;

