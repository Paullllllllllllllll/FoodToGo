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
                           ON DUPLICATE KEY UPDATE email = VALUES(email), fullname = VALUES(fullname)");
    $stmt->bind_param("sss", $uid, $email, $name);
    $stmt->execute();
    
    // Get all user data from database to ensure profile information persists
    $user_stmt = $conn->prepare("SELECT * FROM users WHERE firebase_uid = ?");
    $user_stmt->bind_param("s", $uid);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user_data = $user_result->fetch_assoc();
    
    // Store all user data in session to ensure profile information persists
    $_SESSION['currentUser'] = [
        'id' => $user_data['id'],
        'fullname' => isset($user_data['fullname']) ? $user_data['fullname'] : $name,
        'email' => $user_data['email'],
        'phone' => isset($user_data['phone']) ? $user_data['phone'] : '',
        'role' => isset($user_data['role']) ? $user_data['role'] : 'customer',
        'type' => isset($user_data['role']) ? $user_data['role'] : 'customer',
        'firebase_uid' => $user_data['firebase_uid']
    ];
    
    echo "success";
} catch (Exception $e) {
    http_response_code(401);
    echo 'Invalid token: ' . $e->getMessage();
}