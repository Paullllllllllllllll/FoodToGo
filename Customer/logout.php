<?php
include 'conn.php';
session_start();

// Handle logout action from POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'logout') {
    // Clear session variables
    $_SESSION['currentUser'] = null;
    $_SESSION['loggedin'] = false;
    $_SESSION['cart'] = [];
    $_SESSION['selectedAddress'] = null;
    $_SESSION['login_error'] = null;
    
    // Destroy session
    session_destroy();
    
    // Redirect to Menu
    header('Location: Menu.php');
    exit();
}

// If accessed directly without POST, just redirect to Menu
header('Location: Menu.php');
exit();
?>