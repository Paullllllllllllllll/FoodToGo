<?php
session_start();
include 'firebase_init.php';
include 'conn.php'; // Include database connection

$idTokenString = $_POST['idToken'] ?? '';

try {
    $verifiedIdToken = $auth->verifyIdToken($idTokenString);
    $uid = $verifiedIdToken->claims()->get('sub');
    $email = $verifiedIdToken->claims()->get('email');
    $name = $verifiedIdToken->claims()->get('name') ?? $email;
    
    $_SESSION['uid'] = $uid;
    
    // Save/update user in database
    $stmt = $conn->prepare("INSERT INTO users (firebase_uid, email, fullname) VALUES (?, ?, ?) 
                           ON DUPLICATE KEY UPDATE email = VALUES(email), fullname = VALUES(fullname), updated_at = CURRENT_TIMESTAMP");
    $stmt->bind_param("sss", $uid, $email, $name);
    $stmt->execute();
    
    // Get user data from database
    $user_stmt = $conn->prepare("SELECT * FROM users WHERE firebase_uid = ?");
    $user_stmt->bind_param("s", $uid);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user_data = $user_result->fetch_assoc();
    
    $_SESSION['currentUser'] = $user_data;
    
    echo "success";
} catch (Exception $e) {
    http_response_code(401);
    echo 'Invalid token: ' . $e->getMessage();
}
?>