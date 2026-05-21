 
 <?php
// Profile.php - User Profile Page
session_start();
include("conn.php"); // Add database connection

// Function to validate customer session and check for blocked status
function validateCustomerSession() {
    global $conn;
    
    // If user is logged in, verify their status
    if (isset($_SESSION['currentUser']) && $_SESSION['currentUser'] !== null) {
        $userId = $_SESSION['currentUser']['id'];
        $userType = $_SESSION['currentUser']['type'] ?? $_SESSION['currentUser']['role'] ?? '';
        
        // If rider tries to access customer pages, redirect to rider dashboard
        if ($userType === 'rider') {
            $_SESSION['login_error'] = "❌ Riders cannot access customer pages.";
            header('Location: ../Rider/rider_dashboard.php');
            exit();
        }
        
        // Check if customer is blocked
        $check_sql = "SELECT status, role FROM users WHERE id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $userId);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result && $check_result->num_rows > 0) {
            $user_data = $check_result->fetch_assoc();
            
            // If customer is blocked, log them out and redirect
            if (isset($user_data['status']) && $user_data['status'] === 'inactive' && $user_data['role'] === 'customer') {
                // Clear session
                $_SESSION['currentUser'] = null;
                $_SESSION['loggedin'] = false;
                $_SESSION['cart'] = [];
                $_SESSION['selectedAddress'] = null;
                $_SESSION['login_error'] = "❌ Your account has been blocked. Please contact support.";
                $check_stmt->close();
                header('Location: Menu.php');
                exit();
            }
        }
        $check_stmt->close();
    }
}

// Validate customer session
validateCustomerSession();

// Ensure ratings table exists
$createRatingsTableSql = "
    CREATE TABLE IF NOT EXISTS product_ratings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        order_id INT NOT NULL,
        product_name VARCHAR(255) NOT NULL,
        rating TINYINT NOT NULL,
        review TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_order_product (user_id, order_id, product_name),
        INDEX idx_order_user (order_id, user_id),
        INDEX idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";

if (!$conn->query($createRatingsTableSql)) {
    error_log("Failed to ensure product_ratings table exists: " . $conn->error);
}

// Handle logout action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'logout') {
    $_SESSION['currentUser'] = null;
    $_SESSION['loggedin'] = false;
    $_SESSION['cart'] = [];
    $_SESSION['selectedAddress'] = null;
    $_SESSION['login_error'] = null;
    session_destroy();
    header('Location: Menu.php');
    exit;
}

// Redirect to login if user is not logged in
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser'] === null) {
    header('Location: Menu.php');
    exit;
}

// Initialize user data - refresh from database to ensure latest profile information
$user = $_SESSION['currentUser'];
if (isset($user['id'])) {
    
    try {
        // Ensure profile_picture column exists
        try {
            $check_column = $conn->query("SHOW COLUMNS FROM users LIKE 'profile_picture'");
            if ($check_column->num_rows === 0) {
                $conn->query("ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) DEFAULT NULL");
            }
            $check_column->close();
        } catch (Exception $e) {
            error_log("Error checking/adding profile_picture column: " . $e->getMessage());
        }
        
        // Fetch latest user data from database to ensure profile information persists
        $refresh_sql = "SELECT id, fullname, email, phone, role, profile_picture FROM users WHERE id = ?";
        $refresh_stmt = $conn->prepare($refresh_sql);
        $refresh_stmt->bind_param("i", $user['id']);
        $refresh_stmt->execute();
        $refresh_result = $refresh_stmt->get_result();
        
        if ($refresh_result && $refresh_result->num_rows > 0) {
            $db_user = $refresh_result->fetch_assoc();
            // Update session with latest data from database
            $_SESSION['currentUser']['fullname'] = $db_user['fullname'];
            $_SESSION['currentUser']['email'] = $db_user['email'];
            $_SESSION['currentUser']['phone'] = isset($db_user['phone']) ? $db_user['phone'] : '';
            $_SESSION['currentUser']['role'] = $db_user['role'];
            $_SESSION['currentUser']['profile_picture'] = isset($db_user['profile_picture']) ? $db_user['profile_picture'] : null;
            // Update local $user variable
            $user = $_SESSION['currentUser'];
        }
        $refresh_stmt->close();
    } catch (Exception $e) {
        error_log("Error refreshing user data: " . $e->getMessage());
        // Continue with session data if database refresh fails
    }
}

// Handle order cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    $orderId = intval($_POST['order_id']);
    $userId = $user['id'];
    $cancelReason = isset($_POST['cancel_reason']) ? trim($_POST['cancel_reason']) : '';
    
    // Validate cancellation reason
    if (empty($cancelReason)) {
        $_SESSION['error_message'] = 'Please select a reason for cancellation.';
        header('Location: profile.php#order-history');
        exit;
    }
    
    try {
        // Check if the order belongs to the user and is still pending
        $check_sql = "SELECT status FROM orders WHERE id = ? AND user_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ii", $orderId, $userId);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $order_data = $check_result->fetch_assoc();
            
            // Check if status is pending (case-insensitive, handle NULL/empty)
            $order_status_check = (isset($order_data['status']) && $order_data['status'] !== null && trim($order_data['status']) !== '') 
                ? strtolower(trim($order_data['status'])) 
                : 'pending';
            if ($order_status_check === 'pending') {
                // Prepare cancellation note with reason
                $existingNotes = '';
                $cancellationNote = "Cancellation Reason: " . htmlspecialchars($cancelReason);
                if (!empty($existingNotes)) {
                    $cancellationNote = $existingNotes . "\n\n" . $cancellationNote;
                }
                
                // Start transaction to ensure both updates happen
                $conn->begin_transaction();
                
                try {
                    // Check if cancellation record already exists
                    $check_cancel_sql = "SELECT id FROM order_cancellations WHERE order_id = ?";
                    $check_cancel_stmt = $conn->prepare($check_cancel_sql);
                    $check_cancel_stmt->bind_param("i", $orderId);
                    $check_cancel_stmt->execute();
                    $check_cancel_result = $check_cancel_stmt->get_result();
                    $check_cancel_stmt->close();
                    
                    // Create cancellation record only if it doesn't exist
                    if ($check_cancel_result->num_rows == 0) {
                        $cancel_insert_sql = "INSERT INTO order_cancellations (order_id, reason, status, requested_at) VALUES (?, ?, 'pending', NOW())";
                        $cancel_insert_stmt = $conn->prepare($cancel_insert_sql);
                        $cancel_insert_stmt->bind_param("is", $orderId, $cancelReason);
                        
                        if (!$cancel_insert_stmt->execute()) {
                            throw new Exception("Failed to create cancellation record: " . $cancel_insert_stmt->error);
                        }
                        $cancel_insert_stmt->close();
                        
                        
                        // Commit transaction
                        $conn->commit();
                        $_SESSION['success_message'] = 'Your cancellation request for Order #' . $orderId . ' has been submitted successfully! It will be reviewed by our team.';
                    } else {
                        // Cancellation record already exists
                        $conn->rollback();
                        $_SESSION['error_message'] = 'A cancellation request for this order already exists.';
                    }
                    
                } catch (Exception $e) {
                    // Rollback transaction on error
                    $conn->rollback();
                    throw $e;
                }
            } else {
                $_SESSION['error_message'] = 'Cannot cancel order. Order status is already: ' . $order_data['status'];
            }
        } else {
            $_SESSION['error_message'] = 'Order not found or you do not have permission to cancel this order.';
        }
        $check_stmt->close();
        
        header('Location: profile.php#order-history');
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = 'Error cancelling order: ' . $e->getMessage();
        header('Location: profile.php#order-history');
        exit;
    }
}

// Fetch user orders from database - optimized single query version
$user_orders = [];
try {
    // Get user ID from session
    $user_id = isset($user['id']) ? $user['id'] : 0;
    
    if ($user_id > 0) {
        $order_sql = "SELECT o.*, 
                         u.fullname as customer_name, u.email, u.phone,
                         o.order_items,
                         d.proof_of_delivery, d.rider_id, d.delivery_status,
                         r.fullname as rider_name, r.phone as rider_phone,
                         oc.id as cancellation_id, oc.status as cancellation_status
                      FROM orders o 
                      LEFT JOIN users u ON o.user_id = u.id
                      LEFT JOIN deliveries d ON o.id = d.order_id
                      LEFT JOIN users r ON d.rider_id = r.id
                      LEFT JOIN order_cancellations oc ON o.id = oc.order_id
                      WHERE o.user_id = ? 
                      ORDER BY o.order_date DESC";
        
        $stmt = $conn->prepare($order_sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while($order = $result->fetch_assoc()) {
            // Parse order_items to get individual items with images
            $order_items = [];
            if (!empty($order['order_items'])) {
                $order_text = $order['order_items'];
                $parts = explode(',', $order_text);

                foreach ($parts as $part) {
                    $part = trim($part);
                    if (preg_match('/(.+?) x(\d+) ₱([\d.]+)/', $part, $matches)) {
                        $item_name = trim($matches[1]);
                        
                        // Fetch product image, description, and PRICE from menu_items table
                        // Get the actual price from menu_items to ensure accuracy
                        $menu_query = "SELECT image_url, description, price FROM menu_items WHERE name = ? LIMIT 1";
                        $menu_stmt = $conn->prepare($menu_query);
                        $menu_stmt->bind_param("s", $item_name);
                        $menu_stmt->execute();
                        $menu_result = $menu_stmt->get_result();
                        
                        $image_url = '';
                        $description = '';
                        $menu_price = 0; // Price from menu_items table
                        
                        if ($menu_result && $menu_result->num_rows > 0) {
                            $menu_data = $menu_result->fetch_assoc();
                            $image_url = $menu_data['image_url'] ?? '';
                            $description = $menu_data['description'] ?? '';
                            $menu_price = floatval($menu_data['price'] ?? 0);
                        }
                        $menu_stmt->close();

                        $rating_value = null;
                        $rating_review = '';

                        try {
                            $rating_query = "SELECT rating, review FROM product_ratings WHERE user_id = ? AND order_id = ? AND product_name = ? LIMIT 1";
                            $rating_stmt = $conn->prepare($rating_query);
                            $rating_stmt->bind_param("iis", $user_id, $order['id'], $item_name);
                            $rating_stmt->execute();
                            $rating_result = $rating_stmt->get_result();

                            if ($rating_result && $rating_result->num_rows > 0) {
                                $rating_data = $rating_result->fetch_assoc();
                                $rating_value = isset($rating_data['rating']) ? (int)$rating_data['rating'] : null;
                                $rating_review = $rating_data['review'] ?? '';
                            }

                            $rating_stmt->close();
                        } catch (Exception $e) {
                            error_log("Error fetching rating for order {$order['id']} item {$item_name}: " . $e->getMessage());
                        }
                        
                        $item_quantity = (int)$matches[2];
                        
                        // Use price from menu_items table if available, otherwise fallback to parsed price
                        // This ensures we get the correct current price from the menu
                        if ($menu_price > 0) {
                            $item_unit_price = $menu_price;
                            $item_total_price = $menu_price * $item_quantity;
                        } else {
                            // Fallback to parsed price if menu price not found
                            $item_total_price = (float)$matches[3];
                            $item_unit_price = $item_quantity > 0 ? $item_total_price / $item_quantity : $item_total_price;
                        }
                        
                        $order_items[] = [
                            'name' => $item_name,
                            'quantity' => $item_quantity,
                            'price' => $item_unit_price,
                            'total_price' => $item_total_price,
                            'image_url' => $image_url,
                            'description' => $description,
                            'rating' => $rating_value,
                            'review' => $rating_review
                        ];
                    }
                }
            }
            
            // Calculate subtotal from items (same as Admin/orders.php)
            $calculated_subtotal = 0;
            foreach ($order_items as $item) {
                if (isset($item['total_price'])) {
                    $calculated_subtotal += floatval($item['total_price']);
                } elseif (isset($item['price']) && isset($item['quantity'])) {
                    $calculated_subtotal += floatval($item['price']) * intval($item['quantity']);
                }
            }
            
            // Use calculated subtotal if available, otherwise use database total_amount
            if ($calculated_subtotal > 0) {
                $order['display_total'] = $calculated_subtotal;
            } else {
                $order['display_total'] = floatval($order['total_amount']);
            }
            
            $order['items'] = $order_items;
            
            // Fix proof of delivery path to be accessible from Customer folder
            if (!empty($order['proof_of_delivery'])) {
                $proofPath = trim($order['proof_of_delivery']);
                // If path doesn't already include ../Rider/, add it
                // Paths from database are typically: proof_of_delivery/filename.jpg (relative to Rider folder)
                if (strpos($proofPath, '../Rider/') === false && strpos($proofPath, 'http') === false) {
                    // Remove Rider/ prefix if present, then add ../Rider/
                    $proofPath = ltrim($proofPath, 'Rider/');
                    $proofPath = ltrim($proofPath, '/');
                    $order['proof_of_delivery'] = '../Rider/' . $proofPath;
                }
            }
            
            $user_orders[] = $order;
        }
        $stmt->close();
    }
    
} catch (Exception $e) {
    error_log("Error fetching user orders: " . $e->getMessage());
}

// Separate orders into completed and cancelled
$completed_orders = [];
$cancelled_orders = [];
$other_orders = []; // Active orders (pending, preparing, etc.)
$approved_cancelled_orders = [];

foreach ($user_orders as $order) {
    // Handle NULL or empty status - default to 'pending'
    $order_status = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
        ? trim($order['status']) 
        : 'pending';
    $status = strtolower($order_status);
    
    // Check cancellation status for approved cancellations
    $cancellation_status = isset($order['cancellation_status']) ? strtolower(trim($order['cancellation_status'])) : '';
    
    if ($status === 'completed' || $status === 'delivered') {
        $completed_orders[] = $order;
    } elseif ($status === 'cancelled') {
        $cancelled_orders[] = $order;
        // If cancellation is approved by admin, count it
        if ($cancellation_status === 'approved') {
            $approved_cancelled_orders[] = $order;
        }
    } else {
        // Active orders (pending, preparing, ready for pickup, out for delivery, etc.)
        $other_orders[] = $order;
    }
}

// Calculate My Orders count: active orders only (excluding completed and cancelled orders)
$my_orders_count = count($other_orders);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_profile':
                $fullname = trim($_POST['fullname']);
                $email = trim($_POST['email']);
                $phone = trim($_POST['phone']);
                updateProfile($fullname, $email, $phone);
                break;
            case 'change_password':
                $currentPassword = $_POST['current_password'];
                $newPassword = $_POST['new_password'];
                $confirmPassword = $_POST['confirm_password'];
                changePassword($currentPassword, $newPassword, $confirmPassword);
                break;
            case 'submit_rating':
                submitRating();
                break;
            case 'logout':
                logout();
                break;
            case 'upload_profile_picture':
                uploadProfilePicture();
                break;
            case 'add_address':
                // Handle address submission
                $addressName = $_POST['address_name'];
                $street = $_POST['street'];
                $city = $_POST['city'];
                $zipcode = $_POST['zipcode'];
                $country = $_POST['country'];
                $lat = $_POST['lat'];
                $lng = $_POST['lng'];
                
                // Save address to session (in real app, save to database)
                if (!isset($_SESSION['saved_addresses'])) {
                    $_SESSION['saved_addresses'] = [];
                }
                
                $_SESSION['saved_addresses'][] = [
                    'name' => $addressName,
                    'street' => $street,
                    'city' => $city,
                    'zipcode' => $zipcode,
                    'country' => $country,
                    'lat' => $lat,
                    'lng' => $lng
                ];
                
                $_SESSION['message'] = "Address added successfully!";
                header('Location: profile.php#addresses');
                exit;
        }
    }
}

// Profile functions
function updateProfile($fullname, $email, $phone) {
    global $conn; // Add this to access database connection
    
    // Validate input
    if (empty($fullname) || empty($email)) {
        $_SESSION['profile_update_error'] = "Full name and email are required!";
        header('Location: profile.php');
        exit;
    }
    
    // Validate phone number format (basic validation)
    if (!empty($phone) && !preg_match('/^[\d\s\-\+\(\)]{10,}$/', $phone)) {
        $_SESSION['profile_update_error'] = "Please enter a valid phone number!";
        header('Location: profile.php');
        exit;
    }
    
    try {
        // Get user ID from session
        $user_id = $_SESSION['currentUser']['id'];
        
        // Check if email is already taken by another user
        $check_email_sql = "SELECT id FROM users WHERE email = ? AND id != ?";
        $check_email_stmt = $conn->prepare($check_email_sql);
        $check_email_stmt->bind_param("si", $email, $user_id);
        $check_email_stmt->execute();
        $email_result = $check_email_stmt->get_result();

        if ($email_result->num_rows > 0) {
            $_SESSION['profile_update_error'] = "Email is already taken by another user!";
            $check_email_stmt->close();
            header('Location: profile.php');
            exit;
        }
        $check_email_stmt->close();
        
        // Update user in database
        $update_sql = "UPDATE users SET fullname = ?, email = ?, phone = ? WHERE id = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("sssi", $fullname, $email, $phone, $user_id);
        
        if ($update_stmt->execute()) {
            // Update session data - FIXED: Now includes phone number
            $_SESSION['currentUser']['fullname'] = $fullname;
            $_SESSION['currentUser']['email'] = $email;
            $_SESSION['currentUser']['phone'] = $phone; // This line was likely missing
            
            $_SESSION['profile_update_success'] = "Profile updated successfully!";
        } else {
            $_SESSION['profile_update_error'] = "Failed to update profile. Please try again.";
        }
        
        $update_stmt->close();
        
    } catch (Exception $e) {
        $_SESSION['profile_update_error'] = "Error updating profile: " . $e->getMessage();
    }
    
    header('Location: profile.php');
    exit;
}

function uploadProfilePicture() {
    global $conn;
    
    if (!isset($_FILES['profile_picture']) || $_FILES['profile_picture']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['profile_update_error'] = "Please select a valid image file!";
        header('Location: profile.php');
        exit;
    }
    
    $file = $_FILES['profile_picture'];
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $max_size = 5 * 1024 * 1024; // 5MB
    
    // Validate file type
    if (!in_array($file['type'], $allowed_types)) {
        $_SESSION['profile_update_error'] = "Invalid file type! Please upload a JPEG, PNG, GIF, or WebP image.";
        header('Location: profile.php');
        exit;
    }
    
    // Validate file size
    if ($file['size'] > $max_size) {
        $_SESSION['profile_update_error'] = "File size too large! Please upload an image smaller than 5MB.";
        header('Location: profile.php');
        exit;
    }
    
    try {
        $user_id = $_SESSION['currentUser']['id'];
        
        // Create uploads directory if it doesn't exist
        $upload_dir = '../uploads/profile_pictures/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        // Generate unique filename
        $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
        $upload_path = $upload_dir . $new_filename;
        
        // Move uploaded file
        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
            // Delete old profile picture if exists
            $old_picture_sql = "SELECT profile_picture FROM users WHERE id = ?";
            $old_picture_stmt = $conn->prepare($old_picture_sql);
            $old_picture_stmt->bind_param("i", $user_id);
            $old_picture_stmt->execute();
            $old_picture_result = $old_picture_stmt->get_result();
            
            if ($old_picture_result->num_rows > 0) {
                $old_picture_data = $old_picture_result->fetch_assoc();
                if (!empty($old_picture_data['profile_picture']) && file_exists('../' . $old_picture_data['profile_picture'])) {
                    unlink('../' . $old_picture_data['profile_picture']);
                }
            }
            $old_picture_stmt->close();
            
            // Update database
            $relative_path = 'uploads/profile_pictures/' . $new_filename;
            $update_sql = "UPDATE users SET profile_picture = ? WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("si", $relative_path, $user_id);
            
            if ($update_stmt->execute()) {
                $_SESSION['currentUser']['profile_picture'] = $relative_path;
                $_SESSION['profile_update_success'] = "Profile picture uploaded successfully!";
            } else {
                $_SESSION['profile_update_error'] = "Failed to update profile picture. Please try again.";
            }
            
            $update_stmt->close();
        } else {
            $_SESSION['profile_update_error'] = "Failed to upload file. Please try again.";
        }
        
    } catch (Exception $e) {
        $_SESSION['profile_update_error'] = "Error uploading profile picture: " . $e->getMessage();
    }
    
    header('Location: profile.php');
    exit;
}

function changePassword($currentPassword, $newPassword, $confirmPassword) {
    global $conn; // Add this to access database connection
    
    // Validate input
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $_SESSION['password_error'] = "All password fields are required!";
        return;
    }
    
    if ($newPassword !== $confirmPassword) {
        $_SESSION['password_error'] = "New passwords do not match!";
        return;
    }
    
    if (strlen($newPassword) < 6) {
        $_SESSION['password_error'] = "Password must be at least 6 characters long!";
        return;
    }
    
    try {
        // Get user ID from session
        $user_id = $_SESSION['currentUser']['id'];
        
        // Get current password from database
        $check_sql = "SELECT password FROM users WHERE id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $user_data = $check_result->fetch_assoc();
            $stored_password = $user_data['password'];
            
            // Verify current password (plain text comparison)
            if ($currentPassword === $stored_password) {
                // Update password in database (store as plain text)
                $update_sql = "UPDATE users SET password = ? WHERE id = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("si", $newPassword, $user_id);
                
                if ($update_stmt->execute()) {
                    $_SESSION['password_success'] = "Password changed successfully!";
                } else {
                    $_SESSION['password_error'] = "Failed to change password. Please try again.";
                }
                
                $update_stmt->close();
            } else {
                $_SESSION['password_error'] = "Current password is incorrect!";
            }
        } else {
            $_SESSION['password_error'] = "User not found!";
        }
        
        $check_stmt->close();
        
    } catch (Exception $e) {
        $_SESSION['password_error'] = "Error changing password: " . $e->getMessage();
    }
    
    header('Location: profile.php');
    exit;
}

function submitRating() {
    global $conn;

    $redirectUrl = 'profile.php#order-history';

    if (!isset($_SESSION['currentUser']['id'])) {
        $_SESSION['error_message'] = "You must be logged in to submit a rating.";
        header("Location: {$redirectUrl}");
        exit;
    }

    $user_id = (int)$_SESSION['currentUser']['id'];
    $order_id = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
    $product_name = isset($_POST['product_name']) ? trim($_POST['product_name']) : '';
    $rating = isset($_POST['rating']) ? (int)$_POST['rating'] : 0;
    $review = isset($_POST['review']) ? trim($_POST['review']) : '';

    if ($order_id <= 0 || empty($product_name)) {
        $_SESSION['error_message'] = "Invalid rating request.";
        header("Location: {$redirectUrl}");
        exit;
    }

    if ($rating < 1 || $rating > 5) {
        $_SESSION['error_message'] = "Please select a rating between 1 and 5.";
        header("Location: {$redirectUrl}");
        exit;
    }

    try {
        $order_check_sql = "SELECT status FROM orders WHERE id = ? AND user_id = ? LIMIT 1";
        $order_stmt = $conn->prepare($order_check_sql);
        $order_stmt->bind_param("ii", $order_id, $user_id);
        $order_stmt->execute();
        $order_result = $order_stmt->get_result();

        if (!$order_result || $order_result->num_rows === 0) {
            $_SESSION['error_message'] = "Order not found or you do not have permission to rate this order.";
            $order_stmt->close();
            header("Location: {$redirectUrl}");
            exit;
        }

        $order_data = $order_result->fetch_assoc();
        $order_stmt->close();

        $status = $order_data['status'] ?? '';
        $allowedStatuses = ['Completed', 'Delivered'];

        if (!in_array($status, $allowedStatuses, true)) {
            $_SESSION['error_message'] = "You can only rate products from completed orders.";
            header("Location: {$redirectUrl}");
            exit;
        }

        $insert_sql = "
            INSERT INTO product_ratings (user_id, order_id, product_name, rating, review)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                rating = VALUES(rating),
                review = VALUES(review),
                updated_at = CURRENT_TIMESTAMP
        ";

        if (strlen($review) > 500) {
            $review = substr($review, 0, 500);
        }

        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->bind_param("iisds", $user_id, $order_id, $product_name, $rating, $review);

        if ($insert_stmt->execute()) {
            $safeProductName = htmlspecialchars($product_name, ENT_QUOTES, 'UTF-8');
            $_SESSION['success_message'] = "Thank you! Your rating for {$safeProductName} has been saved.";
        } else {
            $_SESSION['error_message'] = "Failed to save rating. Please try again.";
        }

        $insert_stmt->close();

        try {
            $avg_sql = "SELECT AVG(rating) AS avg_rating FROM product_ratings WHERE product_name = ?";
            $avg_stmt = $conn->prepare($avg_sql);
            $avg_stmt->bind_param("s", $product_name);
            $avg_stmt->execute();
            $avg_result = $avg_stmt->get_result();

            if ($avg_result && $avg_result->num_rows > 0) {
                $avg_data = $avg_result->fetch_assoc();
                if (isset($avg_data['avg_rating']) && $avg_data['avg_rating'] !== null) {
                    $averageRating = round((float)$avg_data['avg_rating'], 2);
                    $update_rating_sql = "UPDATE menu_items SET rating = ? WHERE name = ?";
                    $update_rating_stmt = $conn->prepare($update_rating_sql);
                    $update_rating_stmt->bind_param("ds", $averageRating, $product_name);
                    if (!$update_rating_stmt->execute()) {
                        error_log("Failed to update menu_items rating for {$product_name}: " . $update_rating_stmt->error);
                    }
                    $update_rating_stmt->close();
                }
            }

            $avg_stmt->close();
        } catch (Exception $e) {
            error_log("Error updating menu item rating for {$product_name}: " . $e->getMessage());
        }

    } catch (Exception $e) {
        error_log("Error submitting rating: " . $e->getMessage());
        $_SESSION['error_message'] = "An unexpected error occurred while saving your rating.";
    }

    header("Location: {$redirectUrl}");
    exit;
}

function logout() {
    session_destroy();
    header('Location: Menu.php');
    exit;
}

// Get cart count for header
$cartCount = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cartCount += $item['quantity'];
    }
}

// Get saved addresses
$savedAddresses = $_SESSION['saved_addresses'] ?? [];

// Function to format phone number for display
function formatPhoneNumber($phone) {
    if (empty($phone)) return 'Not provided';
    
    // Remove all non-digit characters
    $cleaned = preg_replace('/\D/', '', $phone);
    
    // Format based on length
    if (strlen($cleaned) === 10) {
        return preg_replace('/(\d{3})(\d{3})(\d{4})/', '($1) $2-$3', $cleaned);
    } elseif (strlen($cleaned) === 11 && substr($cleaned, 0, 1) === '1') {
        return preg_replace('/(\d{1})(\d{3})(\d{3})(\d{4})/', '+$1 ($2) $3-$4', $cleaned);
    }
    
    // Return original if doesn't match expected formats
    return $phone;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* Your existing CSS styles remain exactly the same */
        :root {
            --primary: #FF6B35;
            --primary-dark: #E55A2B;
            --secondary: #1A1A2E;
            --accent: #FF9F4D;
            --light: #F8F9FA;
            --dark: #1A1A2E;
            --gray: #6C757D;
            --light-gray: #E9ECEF;
            --white: #FFFFFF;
            --shadow: 0 4px 20px rgba(0,0,0,0.08);
            --radius: 12px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: #f8f9fa;
            color: #1A1A2E;
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header Styles */
        .header {
            background: var(--white);
            box-shadow: 0 2px 20px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 0;
        }

        .logo {
            display: flex;
            align-items: center;
            text-decoration: none;
            color: var(--secondary);
            font-weight: 700;
            font-size: 1.5em;
        }

        .logo-icon {
            color: var(--primary);
            margin-right: 10px;
            font-size: 1.8em;
        }

        .logo-text span {
            color: var(--primary);
        }

        .nav-menu {
            display: flex;
            list-style: none;
            gap: 30px;
        }

        .nav-link {
            text-decoration: none;
            color: var(--secondary);
            font-weight: 500;
            transition: color 0.3s ease;
            position: relative;
        }

        .nav-link:hover {
            color: var(--primary);
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .cart-icon {
            position: relative;
            cursor: pointer;
            font-size: 1.3em;
            color: var(--secondary);
            transition: color 0.3s ease;
        }

        .cart-icon:hover {
            color: var(--primary);
        }

        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7em;
            font-weight: 600;
        }

        .user-actions {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .profile-dropdown {
            position: relative;
        }

        .profile-btn {
            display: flex;
            align-items: center;
            gap: 8px;
            background: none;
            border: none;
            color: var(--secondary);
            font-family: inherit;
            font-size: 0.95em;
            cursor: pointer;
            padding: 8px 15px;
            border-radius: 25px;
            transition: all 0.3s ease;
        }

        .profile-btn:hover {
            background: var(--light-gray);
        }

        .dropdown-content {
            display: none;
            position: absolute;
            top: 100%;
            right: 0;
            background: var(--white);
            min-width: 200px;
            box-shadow: var(--shadow);
            border-radius: var(--radius);
            padding: 10px 0;
            z-index: 1000;
        }

        .profile-dropdown.active .dropdown-content {
            display: block;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 20px;
            text-decoration: none;
            color: var(--secondary);
            transition: all 0.3s ease;
            border: none;
            background: none;
            width: 100%;
            font-family: inherit;
            font-size: inherit;
            cursor: pointer;
        }

        .dropdown-item:hover {
            background: var(--light);
            color: var(--primary);
        }

        .dropdown-item.active {
            background: var(--primary);
            color: white;
        }

        .dropdown-divider {
            height: 1px;
            background: var(--light-gray);
            margin: 8px 0;
        }

        .logout-item {
            color: #DC3545;
        }

        .logout-item:hover {
            background: rgba(220, 53, 69, 0.1);
            color: #DC3545;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-login {
            background: transparent;
            color: var(--secondary);
            border: 2px solid var(--secondary);
        }

        .btn-login:hover {
            background: var(--secondary);
            color: white;
        }

        .btn-signup {
            background: var(--primary);
            color: white;
        }

        .btn-signup:hover {
            background: var(--primary-dark);
        }

        .hamburger {
            display: none;
            flex-direction: column;
            cursor: pointer;
            gap: 4px;
        }

        .hamburger span {
            width: 25px;
            height: 3px;
            background: var(--secondary);
            transition: all 0.3s ease;
        }

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 60px 0;
            text-align: center;
            margin-bottom: 40px;
        }

        .page-header h1 {
            font-size: 2.5em;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .page-header p {
            font-size: 1.1em;
            opacity: 0.9;
        }

        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: var(--radius);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 500;
        }

        .alert-success {
            background: rgba(40, 167, 69, 0.15);
            color: #155724;
            border: 1px solid rgba(40, 167, 69, 0.3);
        }

        .alert-error {
            background: rgba(220, 53, 69, 0.15);
            color: #721c24;
            border: 1px solid rgba(220, 53, 69, 0.3);
        }

        /* Profile Content */
        .profile-content {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 30px;
            margin-bottom: 60px;
        }

        .profile-sidebar {
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 30px;
            height: fit-content;
            position: sticky;
            top: 100px;
        }

        .user-info {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 25px;
            border-bottom: 1px solid var(--light-gray);
        }

        .user-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            color: white;
            font-size: 2em;
            overflow: hidden;
            position: relative;
        }
        
        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }
        
        .profile-picture-upload {
            margin-bottom: 30px;
            padding: 20px;
            background: var(--light);
            border-radius: var(--radius);
        }
        
        .profile-picture-preview {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            margin: 0 auto 20px;
            overflow: hidden;
            border: 3px solid var(--primary);
            background: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }
        
        .profile-picture-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .profile-picture-preview .placeholder-icon {
            font-size: 3em;
            color: var(--gray);
        }
        
        .upload-options {
            display: flex;
            gap: 15px;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        .upload-btn {
            padding: 12px 24px;
            border: none;
            border-radius: var(--radius);
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .upload-btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .upload-btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }
        
        .upload-btn-secondary {
            background: var(--secondary);
            color: white;
        }
        
        .upload-btn-secondary:hover {
            background: var(--secondary-dark);
            transform: translateY(-2px);
        }
        
        .camera-container {
            display: none;
            margin-top: 20px;
            text-align: center;
        }
        
        .camera-container.active {
            display: block;
        }
        
        #video-preview {
            width: 100%;
            max-width: 400px;
            border-radius: var(--radius);
            margin-bottom: 15px;
        }
        
        .face-detection-status {
            margin-top: 10px;
            padding: 10px;
            border-radius: var(--radius);
            font-size: 0.9em;
        }
        
        .face-detection-status.detecting {
            background: rgba(255, 193, 7, 0.15);
            color: #856404;
        }
        
        .face-detection-status.detected {
            background: rgba(40, 167, 69, 0.15);
            color: #155724;
        }
        
        .face-detection-status.no-face {
            background: rgba(220, 53, 69, 0.15);
            color: #721c24;
        }
        
        #profile-picture-input {
            display: none;
        }

        .user-name {
            font-size: 1.3em;
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--secondary);
        }

        .user-email {
            color: var(--gray);
            font-size: 0.9em;
        }

        .user-phone {
            color: var(--gray);
            font-size: 0.85em;
            margin-top: 5px;
        }

        .profile-nav {
            list-style: none;
        }

        .profile-nav-item {
            margin-bottom: 5px;
        }

        .profile-nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 15px 20px;
            text-decoration: none;
            color: var(--secondary);
            border-radius: var(--radius);
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .profile-nav-link:hover {
            background: var(--light);
            color: var(--primary);
        }

        .profile-nav-link.active {
            background: var(--primary);
            color: white;
        }

        .profile-main {
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 40px;
        }

        .section-title {
            font-size: 1.8em;
            font-weight: 700;
            margin-bottom: 25px;
            color: var(--secondary);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title::after {
            content: '';
            flex: 1;
            height: 2px;
            background: linear-gradient(90deg, var(--primary) 0%, transparent 100%);
            margin-left: 15px;
        }

        /* Form Styles */
        .profile-form {
            max-width: 500px;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--secondary);
        }

        .input-with-icon {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-with-icon i {
            position: absolute;
            left: 15px;
            color: var(--gray);
            z-index: 1;
        }

        .form-control {
            width: 100%;
            padding: 15px 15px 15px 45px;
            border: 2px solid var(--light-gray);
            border-radius: var(--radius);
            font-family: inherit;
            font-size: 1em;
            transition: all 0.3s ease;
            background: var(--white);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(255, 107, 53, 0.1);
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            background: none;
            border: none;
            color: var(--gray);
            cursor: pointer;
            z-index: 1;
            padding: 5px;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: var(--radius);
            font-family: inherit;
            font-size: 1em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(255, 107, 53, 0.3);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--gray);
        }

        .empty-state-icon {
            font-size: 4em;
            color: var(--light-gray);
            margin-bottom: 20px;
        }

        .empty-state h3 {
            font-size: 1.5em;
            margin-bottom: 10px;
            color: var(--secondary);
        }

        .empty-state p {
            margin-bottom: 25px;
            max-width: 400px;
            margin-left: auto;
            margin-right: auto;
        }

        /* Address Cards */
        .addresses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .address-card {
            background: var(--white);
            border: 2px solid var(--light-gray);
            border-radius: var(--radius);
            padding: 25px;
            transition: all 0.3s ease;
        }

        .address-card:hover {
            border-color: var(--primary);
            transform: translateY(-5px);
            box-shadow: var(--shadow);
        }

        .address-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .address-name {
            font-size: 1.2em;
            font-weight: 700;
            color: var(--secondary);
            margin: 0;
        }

        .address-badge {
            background: var(--primary);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: 600;
        }

        .address-details {
            margin-bottom: 20px;
        }

        .address-details p {
            margin: 0;
            color: var(--gray);
            line-height: 1.5;
        }

        .address-actions {
            display: flex;
            gap: 10px;
        }

        .btn-secondary {
            background: transparent;
            color: var(--secondary);
            border: 2px solid var(--secondary);
            padding: 10px 20px;
            border-radius: var(--radius);
            font-family: inherit;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-secondary:hover {
            background: var(--secondary);
            color: white;
        }

        /* Footer */
        footer {
            background: var(--secondary);
            color: white;
            padding: 50px 0 20px;
        }

        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px;
            margin-bottom: 40px;
        }

        .footer-section h3 {
            color: var(--primary);
            margin-bottom: 20px;
            font-size: 1.3em;
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 10px;
        }

        .footer-links a {
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .footer-links a:hover {
            color: var(--primary);
        }

        .social-icons {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }

        .social-icons a {
            color: white;
            font-size: 1.2em;
            transition: color 0.3s ease;
        }

        .social-icons a:hover {
            color: var(--primary);
        }

        .footer-bottom {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.6);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .profile-content {
                grid-template-columns: 1fr;
            }
            
            .profile-sidebar {
                position: static;
            }
            
            .nav-menu {
                display: none;
            }
            
            .hamburger {
                display: flex;
            }
            
            .nav-menu.active {
                display: flex;
                flex-direction: column;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                background: var(--white);
                box-shadow: var(--shadow);
                padding: 20px;
            }
            
            .profile-main {
                padding: 25px;
            }
            
            .address-actions {
                flex-direction: column;
            }
            
            .order-details {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .orders-tabs-nav {
                flex-wrap: wrap;
            }

            .orders-tab {
                padding: 12px 15px;
                font-size: 0.9em;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 0 15px;
            }
            
            .page-header {
                padding: 40px 0;
            }
            
            .page-header h1 {
                font-size: 2em;
            }
            
            .profile-main {
                padding: 20px;
            }
            
            .section-title {
                font-size: 1.5em;
            }
        }

        /* Order Details Modal Styles */
        .order-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
            box-sizing: border-box;
        }

        .order-modal.active {
            display: flex;
        }

        .order-modal-content {
            background: white;
            border-radius: 15px;
            width: 90%;
            max-width: 800px;
            max-height: 85vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: modalSlideIn 0.3s ease-out;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .order-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 25px 30px;
            border-bottom: 2px solid #f0f0f0;
            background: linear-gradient(135deg, #FF6B35 0%, #E55A2B 100%);
            color: white;
            border-radius: 15px 15px 0 0;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .order-modal-header h3 {
            margin: 0;
            font-size: 1.5em;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .order-modal-header h3 i {
            font-size: 1.2em;
        }

        .order-modal-close {
            background: rgba(255,255,255,0.2);
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            color: white;
            font-size: 1.2em;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }

        .order-modal-close:hover {
            background: rgba(255,255,255,0.3);
            transform: rotate(90deg);
        }

        .order-modal-body {
            padding: 30px;
            background: #f8f9fa;
        }

        /* UPDATED: Order Information Layout - Matching the image */
        .order-info-sections {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .order-info-section {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            border-left: 4px solid #FF6B35;
        }

        .order-info-section h4 {
            margin: 0 0 20px 0;
            color: #1A1A2E;
            font-size: 1.3em;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 2px solid #FF6B35;
        }

        .order-info-section h4 i {
            color: #FF6B35;
            font-size: 1.1em;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #f0f0f0;
        }

        .info-row:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }

        .info-label {
            font-weight: 600;
            color: #1A1A2E;
            flex: 1;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-label i {
            color: #FF6B35;
            width: 16px;
            text-align: center;
        }

        .info-value {
            color: #6C757D;
            text-align: right;
            flex: 1;
            font-weight: 500;
            padding-left: 10px;
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending {
            background: rgba(255, 193, 7, 0.15);
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .status-accepted {
            background: rgba(0, 123, 255, 0.15);
            color: #004085;
            border: 1px solid #b3d7ff;
        }

        .status-preparing {
            background: rgba(255, 107, 53, 0.15);
            color: #E55A2B;
            border: 1px solid #FF6B35;
        }

        .status-ready_for_pickup {
            background: rgba(32, 201, 151, 0.15);
            color: #0a7ea6;
            border: 1px solid #20c997;
        }

        .status-picked {
            background: rgba(111, 66, 193, 0.15);
            color: #6f42c1;
            border: 1px solid #6f42c1;
        }

        .status-out_for_delivery {
            background: rgba(111, 66, 193, 0.15);
            color: #6f42c1;
            border: 1px solid #6f42c1;
        }

        .status-completed {
            background: rgba(40, 167, 69, 0.15);
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .status-cancelled {
            background: rgba(220, 53, 69, 0.15);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .status-refunded {
            background: rgba(108, 117, 125, 0.15);
            color: #383d41;
            border: 1px solid #d6d8db;
        }

        .status-to_ship {
            background: rgba(255, 193, 7, 0.15);
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .order-items-details {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }

        .order-items-details h4 {
            margin: 0 0 20px 0;
            color: #1A1A2E;
            font-size: 1.3em;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 2px solid #FF6B35;
        }

        .order-items-details h4 i {
            color: #FF6B35;
        }

        .order-item-detail {
            display: flex;
            align-items: center;
            padding: 20px;
            border: 1px solid #e8e8e8;
            border-radius: 10px;
            margin-bottom: 15px;
            background: #fafafa;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .order-item-detail:hover {
            border-color: #FF6B35;
            transform: translateX(5px);
            box-shadow: 0 5px 15px rgba(255, 107, 53, 0.1);
        }

        .order-item-detail::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: #FF6B35;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .order-item-detail:hover::before {
            opacity: 1;
        }

        .item-image {
            width: 80px;
            height: 80px;
            border-radius: 10px;
            object-fit: cover;
            margin-right: 20px;
            border: 3px solid white;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            flex-shrink: 0;
        }

        .item-image-placeholder {
            width: 80px;
            height: 80px;
            border-radius: 10px;
            background: linear-gradient(135deg, #FF6B35 0%, #E55A2B 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 20px;
            color: white;
            font-size: 1.5em;
            flex-shrink: 0;
            border: 3px solid white;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
        }

        .item-details {
            flex: 1;
            min-width: 0;
        }

        .item-name-detail {
            font-weight: 700;
            color: #1A1A2E;
            margin-bottom: 8px;
            font-size: 1.1em;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .item-name-detail::before {
            content: '🍽️';
            font-size: 0.9em;
        }

        .item-description {
            color: #6C757D;
            font-size: 0.9em;
            margin-bottom: 10px;
            line-height: 1.4;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .item-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: #6C757D;
            font-size: 0.95em;
            flex-wrap: wrap;
            gap: 10px;
        }

        .item-meta span {
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 4px 8px;
            background: #f8f9fa;
            border-radius: 6px;
        }

        .item-meta i {
            color: #FF6B35;
            font-size: 0.9em;
        }

        .item-rating {
            margin-top: 15px;
            background: #ffffff;
            border: 1px solid #f0f0f0;
            border-radius: 10px;
            padding: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .item-rating h5 {
            margin: 0 0 10px 0;
            font-size: 1em;
            color: #1A1A2E;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .item-rating h5 i {
            color: #FF6B35;
        }

        .rating-form {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .rating-form textarea {
            resize: vertical;
            min-height: 70px;
            border-radius: 8px;
            border: 1px solid #dcdcdc;
            padding: 10px 12px;
            font-family: inherit;
            font-size: 0.95em;
            transition: border-color 0.2s ease;
        }

        .rating-form textarea:focus {
            outline: none;
            border-color: #FF6B35;
            box-shadow: 0 0 0 3px rgba(255,107,53,0.15);
        }

        .rating-note {
            font-size: 0.8em;
            color: #6C757D;
        }

        .rating-display {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.95em;
            color: #1A1A2E;
        }

        .rating-display .rating-value {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 8px;
            border-radius: 6px;
            background: rgba(255, 107, 53, 0.1);
            color: #FF6B35;
            font-weight: 600;
        }

        .rating-form .btn-primary {
            align-self: flex-start;
            padding: 10px 18px;
            font-size: 0.9em;
        }

        .rating-stars {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 1.2em;
            color: #d0d0d0;
        }

        .rating-star {
            cursor: pointer;
            transition: transform 0.15s ease, color 0.15s ease;
            display: inline-flex;
            align-items: center;
        }

        .rating-star.active {
            color: #FFB400;
        }

        .rating-star:hover {
            transform: scale(1.1);
        }

        .rating-stars.read-only .rating-star {
            cursor: default;
            pointer-events: none;
        }

        .rating-score {
            font-weight: 600;
            color: #FF6B35;
            margin-left: 6px;
            font-size: 0.9em;
        }

        @media (max-width: 768px) {
            .rating-form {
                gap: 10px;
            }

            .rating-form .btn-primary {
                width: 100%;
                justify-content: center;
            }
        }

        .item-total {
            font-weight: 700;
            color: #FF6B35;
            font-size: 1.1em;
            background: rgba(255, 107, 53, 0.1) !important;
            padding: 6px 12px !important;
        }

        .order-summary {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            border: 2px solid #FF6B35;
            margin-bottom: 25px;
        }

        .order-summary h4 {
            margin: 0 0 20px 0;
            color: #1A1A2E;
            font-size: 1.3em;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 2px solid #FF6B35;
        }

        .order-summary h4 i {
            color: #FF6B35;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding: 10px 0;
            border-bottom: 1px dashed #e0e0e0;
        }

        .summary-row:last-child {
            border-bottom: none;
        }

        .summary-total {
            border-top: 2px solid #FF6B35;
            padding-top: 15px;
            margin-top: 10px;
            font-weight: 700;
            font-size: 1.2em;
            color: #FF6B35;
            background: rgba(255, 107, 53, 0.05);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 0;
        }

        .summary-label {
            font-weight: 600;
            color: #1A1A2E;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .summary-value {
            font-weight: 600;
            color: #6C757D;
        }

        .summary-total .summary-label {
            color: #FF6B35;
            font-size: 1.1em;
        }

        .summary-total .summary-value {
            color: #FF6B35;
            font-size: 1.3em;
        }

        /* Cancel Order Modal */
        .cancel-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .cancel-modal.active {
            display: flex;
        }

        .cancel-modal-content {
            background: white;
            border-radius: 15px;
            width: 90%;
            max-width: 500px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }

        .cancel-modal-icon {
            font-size: 4em;
            color: #FF6B35;
            margin-bottom: 20px;
        }

        .cancel-modal h3 {
            margin: 0 0 15px 0;
            color: #1A1A2E;
            font-size: 1.5em;
        }

        .cancel-modal p {
            color: #6C757D;
            margin-bottom: 25px;
            line-height: 1.6;
        }

        .cancel-reason-group {
            margin-bottom: 25px;
            text-align: left;
        }

        .cancel-reason-label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: #1A1A2E;
            font-size: 0.95em;
        }

        .cancel-reason-select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #E0E0E0;
            border-radius: 8px;
            font-size: 1em;
            font-family: 'Poppins', sans-serif;
            background: white;
            color: #1A1A2E;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .cancel-reason-select:focus {
            outline: none;
            border-color: #FF6B35;
            box-shadow: 0 0 0 3px rgba(255, 107, 53, 0.1);
        }

        .cancel-reason-select option {
            padding: 10px;
        }

        .cancel-modal-actions {
            display: flex;
            gap: 15px;
            justify-content: center;
        }

        .btn-danger {
            background: #DC3545;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            font-family: 'Poppins', sans-serif;
        }

        .btn-danger:hover {
            background: #C82333;
            transform: translateY(-2px);
        }

        /* Order Timeline */
        .order-timeline {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }

        .order-timeline h4 {
            margin: 0 0 20px 0;
            color: #1A1A2E;
            font-size: 1.3em;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 2px solid #FF6B35;
        }

        .timeline-steps {
            display: flex;
            justify-content: space-between;
            position: relative;
            margin: 30px 0;
        }

        .timeline-steps::before {
            content: '';
            position: absolute;
            top: 20px;
            left: 0;
            right: 0;
            height: 3px;
            background: #e0e0e0;
            z-index: 1;
        }

        .timeline-step {
            display: flex;
            flex-direction: column;
            align-items: center;
            position: relative;
            z-index: 2;
            flex: 1;
        }

        .step-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }

        .step-active .step-icon {
            background: #FF6B35;
            transform: scale(1.1);
        }

        .step-completed .step-icon {
            background: #28a745;
        }

        .step-label {
            font-size: 0.85em;
            color: #6C757D;
            text-align: center;
            font-weight: 500;
        }

        .step-active .step-label {
            color: #FF6B35;
            font-weight: 600;
        }

        .step-completed .step-label {
            color: #28a745;
        }

        .step-date {
            font-size: 0.75em;
            color: #999;
            margin-top: 5px;
        }

        /* NEW: Proof of Delivery Modal */
        .proof-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 3000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .proof-modal.active {
            display: flex;
        }

        .proof-modal-content {
            background: white;
            border-radius: 15px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow: hidden;
            box-shadow: 0 25px 50px rgba(0,0,0,0.5);
            animation: modalSlideIn 0.3s ease-out;
        }

        .proof-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 25px;
            border-bottom: 2px solid #f0f0f0;
            background: linear-gradient(135deg, #20C997 0%, #17a2b8 100%);
            color: white;
        }

        .proof-modal-header h3 {
            margin: 0;
            font-size: 1.4em;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .proof-modal-close {
            background: rgba(255,255,255,0.2);
            border: none;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            cursor: pointer;
            color: white;
            font-size: 1.1em;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }

        .proof-modal-close:hover {
            background: rgba(255,255,255,0.3);
            transform: rotate(90deg);
        }

        .proof-modal-body {
            padding: 25px;
            text-align: center;
            background: #f8f9fa;
        }

        .proof-image-container {
            margin-bottom: 20px;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            background: white;
            padding: 10px;
        }

        .proof-image {
            max-width: 100%;
            max-height: 400px;
            border-radius: 8px;
            object-fit: contain;
        }

        .proof-info {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-top: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .proof-info p {
            margin: 8px 0;
            color: #6C757D;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .proof-info strong {
            color: #1A1A2E;
        }

        .no-proof {
            text-align: center;
            padding: 40px 20px;
            color: #6C757D;
        }

        .no-proof i {
            font-size: 4em;
            color: #e0e0e0;
            margin-bottom: 15px;
        }

        .no-proof h4 {
            color: #6C757D;
            margin-bottom: 10px;
        }

        /* Responsive design */
        @media (max-width: 768px) {
            .order-modal {
                padding: 10px;
            }
            
            .order-modal-content {
                width: 95%;
                max-height: 90vh;
            }
            
            .order-modal-header {
                padding: 20px;
            }
            
            .order-modal-header h3 {
                font-size: 1.3em;
            }
            
            .order-modal-body {
                padding: 20px;
            }
            
            .order-info-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .order-info-section {
                padding: 20px;
            }
            
            .order-items-details {
                padding: 20px;
            }
            
            .order-item-detail {
                flex-direction: column;
                text-align: center;
                padding: 15px;
            }
            
            .item-image,
            .item-image-placeholder {
                margin-right: 0;
                margin-bottom: 15px;
            }
            
            .item-meta {
                justify-content: center;
                gap: 15px;
            }
            
            .order-summary {
                padding: 20px;
            }
            
            .info-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
            }
            
            .info-value {
                text-align: left;
                padding-left: 0;
            }

            .timeline-steps {
                flex-direction: column;
                gap: 20px;
            }

            .timeline-steps::before {
                display: none;
            }

            .timeline-step {
                flex-direction: row;
                text-align: left;
                gap: 15px;
            }

            .step-icon {
                margin-bottom: 0;
            }

            .cancel-modal-actions {
                flex-direction: column;
            }

            .proof-modal-content {
                width: 95%;
            }

            .proof-modal-body {
                padding: 15px;
            }

            .proof-image {
                max-height: 300px;
            }
        }

        /* Scrollbar styling for modal */
        .order-modal-content::-webkit-scrollbar {
            width: 8px;
        }

        .order-modal-content::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 0 15px 15px 0;
        }

        .order-modal-content::-webkit-scrollbar-thumb {
            background: #FF6B35;
            border-radius: 4px;
        }

        .order-modal-content::-webkit-scrollbar-thumb:hover {
            background: #E55A2B;
        }

        /* Order card styles */
        .order-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border-left: 4px solid #FF6B35;
            transition: all 0.3s ease;
        }

        .order-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }

        .orders-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        /* Orders Tabs Styles */
        .orders-divider {
            border: none;
            border-top: 1px solid #e0e0e0;
            margin: 15px 0 25px 0;
        }

        .orders-tabs-container {
            margin-bottom: 40px;
        }

        .orders-tabs-nav {
            display: flex;
            gap: 0;
            border-bottom: 1px solid #e0e0e0;
            margin-bottom: 30px;
        }

        .orders-tab {
            background: none;
            border: none;
            padding: 15px 25px;
            font-size: 1em;
            font-weight: 500;
            color: #999;
            cursor: pointer;
            position: relative;
            transition: all 0.3s ease;
            font-family: 'Poppins', sans-serif;
            border-bottom: 3px solid transparent;
            margin-bottom: -1px;
        }

        .orders-tab:hover {
            color: #666;
        }

        .orders-tab.active {
            color: #1A1A2E;
            font-weight: 600;
            border-bottom-color: #8B4513;
        }

        .orders-tabs-content {
            position: relative;
            min-height: 300px;
        }

        .orders-tab-panel {
            display: none;
            animation: fadeIn 0.3s ease-in-out;
        }

        .orders-tab-panel.active {
            display: block;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e0e0e0;
        }

        .order-id {
            font-weight: 600;
            color: #1A1A2E;
            font-size: 1.1em;
        }

        .order-date {
            color: #6C757D;
            font-size: 0.9em;
        }

        .order-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: 600;
            text-transform: uppercase;
        }

        .order-details {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 20px;
            margin-bottom: 15px;
        }

        .order-items {
            color: #6C757D;
        }

        .order-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #f8f9fa;
        }

        .order-item:last-child {
            border-bottom: none;
        }

        .item-name {
            flex: 2;
            font-weight: 500;
            color: #1A1A2E;
        }

        .item-quantity {
            flex: 1;
            text-align: center;
            color: #6C757D;
        }

        .item-price {
            flex: 1;
            text-align: right;
            font-weight: 600;
            color: #1A1A2E;
        }

        .order-total {
            text-align: right;
            font-size: 1.1em;
            font-weight: 700;
            color: #FF6B35;
            border-top: 2px solid #F8F9FA;
            padding-top: 10px;
            margin-top: 10px;
        }

        .order-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 15px;
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 0.85em;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            font-family: 'Poppins', sans-serif;
        }

        .btn-primary {
            background: #FF6B35;
            color: white;
        }

        .btn-primary:hover {
            background: #E55A2B;
        }

        .btn-secondary {
            background: transparent;
            color: #6C757D;
            border: 1px solid #6C757D;
        }

        .btn-secondary:hover {
            background: #1A1A2E;
            color: white;
            border-color: #1A1A2E;
        }

        .btn-success {
            background: #28a745;
            color: white;
        }

        .btn-success:hover {
            background: #218838;
        }

        .items-count {
            background: #FF6B35;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8em;
            margin-left: 5px;
        }

    </style>
</head>

<body>
    <!-- Header -->
    <?php include '../navbar.php'; ?>

    <!-- Page Header -->
    <section class="page-header">
        <div class="container">
            <h1><i class="fas fa-user-circle"></i> My Profile</h1>
            <p>Manage your account settings and preferences</p>
        </div>
    </section>

    <div class="container">
        <!-- Success and Error Messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success_message']; ?>
            </div>
            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error_message']; ?>
            </div>
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['profile_update_success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $_SESSION['profile_update_success']; ?>
            </div>
            <?php unset($_SESSION['profile_update_success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['profile_update_error'])): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['profile_update_error']; ?>
            </div>
            <?php unset($_SESSION['profile_update_error']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['password_success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $_SESSION['password_success']; ?>
            </div>
            <?php unset($_SESSION['password_success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['password_error'])): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['password_error']; ?>
            </div>
            <?php unset($_SESSION['password_error']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $_SESSION['message']; ?>
            </div>
            <?php unset($_SESSION['message']); ?>
        <?php endif; ?>

        <div class="profile-content">
            <!-- Profile Sidebar -->
            <div class="profile-sidebar">
                <div class="user-info">
                    <div class="user-avatar" id="user-avatar-display">
                        <?php if (!empty($user['profile_picture'])): ?>
                            <img src="../<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                                 alt="Profile Picture" 
                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            <i class="fas fa-user" style="display: none;"></i>
                        <?php else: ?>
                            <i class="fas fa-user"></i>
                        <?php endif; ?>
                    </div>
                    <h2 class="user-name"><?php echo $user['fullname']; ?></h2>
                    <p class="user-email"><?php echo $user['email']; ?></p>
                    <p class="user-phone">
                        <i class="fas fa-phone"></i> 
                        <?php echo formatPhoneNumber($user['phone'] ?? ''); ?>
                    </p>
                </div>

                <ul class="profile-nav">
                    <li class="profile-nav-item">
                        <a href="#profile-info" class="profile-nav-link active">
                            <i class="fas fa-user-edit"></i>
                            Profile Information
                        </a>
                    </li>
                    <!-- <li class="profile-nav-item">
                        <a href="#change-password" class="profile-nav-link">
                            <i class="fas fa-lock"></i>
                            Change Password
                        </a>
                    </li> -->
                    <li class="profile-nav-item">
                        <a href="#order-history" class="profile-nav-link">
                            <i class="fas fa-history"></i>
                            My Orders
                            <?php if ($my_orders_count > 0): ?>
                                <span class="items-count"><?php echo $my_orders_count; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <!-- <li class="profile-nav-item">
                        <a href="#addresses" class="profile-nav-link">
                            <i class="fas fa-map-marker-alt"></i>
                            Saved Addresses
                        </a>
                    </li> -->
                </ul>
            </div>

            <!-- Profile Main Content -->
            <div class="profile-main">
                <!-- Profile Information Section -->
                <section id="profile-info">
                    <h2 class="section-title">Profile Information</h2>
                    
                    <!-- Profile Picture Upload Section -->
                    <div class="profile-picture-upload">
                        <h3 style="margin-bottom: 20px; color: var(--secondary); font-size: 1.2em;">
                            <i class="fas fa-camera"></i> Profile Picture
                        </h3>
                        
                        <div class="profile-picture-preview" id="profile-preview">
                            <?php if (!empty($user['profile_picture'])): ?>
                                <img src="../<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                                     alt="Profile Preview" 
                                     id="preview-image"
                                     onerror="this.style.display='none'; document.getElementById('preview-placeholder').style.display='flex';">
                                <div class="placeholder-icon" id="preview-placeholder" style="display: none;">
                                    <i class="fas fa-user"></i>
                                </div>
                            <?php else: ?>
                                <div class="placeholder-icon" id="preview-placeholder">
                                    <i class="fas fa-user"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <form method="POST" enctype="multipart/form-data" id="profile-picture-form" style="display: none;">
                            <input type="hidden" name="action" value="upload_profile_picture">
                            <input type="file" id="profile-picture-input" name="profile_picture" 
                                   accept="image/jpeg,image/jpg,image/png,image/gif,image/webp" 
                                   onchange="handleFileSelect(event)">
                        </form>
                        
                        <div class="upload-options">
                            <button type="button" class="upload-btn upload-btn-primary" onclick="document.getElementById('profile-picture-input').click()">
                                <i class="fas fa-upload"></i> Upload from Device
                            </button>
                        </div>
                        
                        <div class="camera-container" id="camera-container">
                            <video id="video-preview" autoplay playsinline></video>
                            <div class="face-detection-status" id="face-status" style="display: none;">
                                <i class="fas fa-circle-notch fa-spin"></i> <span id="face-status-text">Detecting face...</span>
                            </div>
                            <div style="display: flex; gap: 10px; justify-content: center; margin-top: 15px;">
                                <button type="button" class="upload-btn upload-btn-primary" onclick="capturePhoto()">
                                    <i class="fas fa-camera"></i> Capture Photo
                                </button>
                                <button type="button" class="upload-btn upload-btn-secondary" onclick="toggleCamera()">
                                    <i class="fas fa-times"></i> Cancel
                                </button>
                            </div>
                        </div>
                        
                        <canvas id="capture-canvas" style="display: none;"></canvas>
                    </div>
                    
                    <form method="POST" class="profile-form">
                        <input type="hidden" name="action" value="update_profile">
                        
                        <div class="form-group">
                            <label for="fullname">Full Name</label>
                            <div class="input-with-icon">
                                <i class="fas fa-user"></i>
                                <input type="text" id="fullname" name="fullname" class="form-control" 
                                       value="<?php echo $user['fullname']; ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <div class="input-with-icon">
                                <i class="fas fa-envelope"></i>
                                <input type="email" id="email" name="email" class="form-control" 
                                       value="<?php echo $user['email']; ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="phone">Phone Number</label>
                            <div class="input-with-icon">
                                <i class="fas fa-phone"></i>
                                <input type="tel" id="phone" name="phone" class="form-control" 
                                       value="<?php echo $user['phone'] ?? ''; ?>" 
                                       placeholder="e.g., 09171234567" required>
                            </div>
                            <small style="color: var(--gray); margin-top: 5px; display: block;">
                                Format: 09171234567 or +639171234567
                            </small>
                        </div>

                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Update Profile
                        </button>
                    </form>
                </section>

                <!-- Change Password Section -->
                <section id="change-password" style="display: none; margin-top: 40px;">
                    <h2 class="section-title">Change Password</h2>
                    <form method="POST" class="profile-form">
                        <input type="hidden" name="action" value="change_password">
                        
                        <div class="form-group">
                            <label for="current_password">Current Password</label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="current_password" name="current_password" class="form-control" required>
                                <button type="button" class="password-toggle" onclick="togglePassword('current_password')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="new_password" name="new_password" class="form-control" required>
                                <button type="button" class="password-toggle" onclick="togglePassword('new_password')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">Confirm New Password</label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="confirm_password" name="confirm_password" class="form-control" required>
                                <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn-primary">
                            <i class="fas fa-key"></i> Change Password
                        </button>
                    </form>
                </section>

                <!-- My Orders Section -->
                <section id="order-history" style="display: none; margin-top: 40px;">
                    <h2 class="section-title">My Orders</h2>
                    <hr class="orders-divider">
                    
                    <!-- Empty State - Show only if all order arrays are empty -->
                    <?php if (empty($other_orders) && empty($completed_orders) && empty($cancelled_orders)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">
                                <i class="fas fa-shopping-bag"></i>
                            </div>
                            <h3>No Orders Yet</h3>
                            <p>You haven't placed any orders yet. Start exploring our menu!</p>
                            <a href="Menu.php" class="btn-primary">
                                <i class="fas fa-utensils"></i> Browse Menu
                            </a>
                        </div>
                    <?php else: ?>
                        <!-- Orders Tabs Container -->
                        <div class="orders-tabs-container">
                            <!-- Tabs Navigation -->
                            <div class="orders-tabs-nav">
                                <button class="orders-tab active" onclick="switchOrdersTab(0)">
                                    All Orders
                                </button>
                                <button class="orders-tab" onclick="switchOrdersTab(1)">
                                    Completed Orders
                                </button>
                                <button class="orders-tab" onclick="switchOrdersTab(2)">
                                    Canceled Orders
                                </button>
                            </div>
                            
                            <!-- Tab Content -->
                            <div class="orders-tabs-content">
                                <!-- Tab 1: All Orders -->
                                <div class="orders-tab-panel active">
                                    <?php if (!empty($other_orders)): ?>
                                        <div class="orders-list">
                                            <?php foreach ($other_orders as $order): ?>
                                                <div class="order-card">
                                                    <div class="order-header">
                                                        <div>
                                                            <div class="order-id">Order #<?php echo $order['id']; ?></div>
                                                            <div class="order-date">
                                                                <?php echo date('F j, Y g:i A', strtotime($order['order_date'])); ?>
                                                            </div>
                                                        </div>
                                                        <div class="order-status status-<?php 
                                                            // Handle NULL or empty status - default to 'pending'
                                                            $order_status = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                                                ? trim($order['status']) 
                                                                : 'pending';
                                                            echo htmlspecialchars(strtolower(str_replace(' ', '_', $order_status))); 
                                                        ?>">
                                                            <?php 
                                                                $order_status_display = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                                                    ? ucwords(strtolower(trim($order['status']))) 
                                                                    : 'Pending';
                                                                echo htmlspecialchars($order_status_display); 
                                                            ?>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="order-actions">
                                                        <?php 
                                                            // Check if status is pending (case-insensitive)
                                                            $check_status = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                                                ? strtolower(trim($order['status'])) 
                                                                : 'pending';
                                                            // Check if cancellation request already exists
                                                            $has_cancellation = !empty($order['cancellation_id']);
                                                            
                                                            if ($check_status === 'pending'): 
                                                        ?>
                                                            <?php if ($has_cancellation): ?>
                                                                <button class="btn-danger btn-sm" disabled style="opacity: 0.6; cursor: not-allowed;" title="Cancellation request already submitted" data-has-cancellation="true" data-order-id="<?php echo $order['id']; ?>">
                                                                    <i class="fas fa-times"></i> Cancel Order
                                                                </button>
                                                            <?php else: ?>
                                                                <button class="btn-danger btn-sm" onclick="showCancelOrderModal(<?php echo $order['id']; ?>)" data-has-cancellation="false" data-order-id="<?php echo $order['id']; ?>">
                                                                    <i class="fas fa-times"></i> Cancel Order
                                                                </button>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                        
                                                        <button class="btn-secondary btn-sm" onclick="showOrderDetails(<?php echo $order['id']; ?>)">
                                                            <i class="fas fa-eye"></i> View Details
                                                        </button>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="empty-state" style="padding: 20px; text-align: center; background: white; border-radius: var(--radius);">
                                            <p style="color: var(--gray);">No active orders</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Tab 2: Completed Orders -->
                                <div class="orders-tab-panel">
                                    <?php if (!empty($completed_orders)): ?>
                                        <div class="orders-list">
                                            <?php foreach ($completed_orders as $order): ?>
                                                <div class="order-card">
                                                    <div class="order-header">
                                                        <div>
                                                            <div class="order-id">Order #<?php echo $order['id']; ?></div>
                                                            <div class="order-date">
                                                                <?php echo date('F j, Y g:i A', strtotime($order['order_date'])); ?>
                                                            </div>
                                                        </div>
                                                        <div class="order-status status-<?php 
                                                            // Handle NULL or empty status - default to 'pending'
                                                            $order_status = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                                                ? trim($order['status']) 
                                                                : 'pending';
                                                            echo htmlspecialchars(strtolower(str_replace(' ', '_', $order_status))); 
                                                        ?>">
                                                            <?php 
                                                                $order_status_display = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                                                    ? ucwords(strtolower(trim($order['status']))) 
                                                                    : 'Pending';
                                                                echo htmlspecialchars($order_status_display); 
                                                            ?>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="order-actions">
                                                        <!-- View Proof Button - Only show for completed orders with proof -->
                                                        <?php if (!empty($order['proof_of_delivery'])): ?>
                                                            <button class="btn-success btn-sm" onclick="showProofOfDelivery('<?php echo htmlspecialchars($order['proof_of_delivery'], ENT_QUOTES, 'UTF-8'); ?>', <?php echo $order['id']; ?>)">
                                                                <i class="fas fa-camera"></i> Proof of Delivery
                                                            </button>
                                                        <?php endif; ?>
                                                        
                                                        <button class="btn-secondary btn-sm" onclick="showOrderDetails(<?php echo $order['id']; ?>)">
                                                            <i class="fas fa-eye"></i> View Details
                                                        </button>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="empty-state" style="padding: 20px; text-align: center; background: white; border-radius: var(--radius);">
                                            <p style="color: var(--gray);">No completed orders yet</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Tab 3: Cancelled Orders -->
                                <div class="orders-tab-panel">
                                    <?php if (!empty($cancelled_orders)): ?>
                                        <div class="orders-list">
                                            <?php foreach ($cancelled_orders as $order): ?>
                                                <div class="order-card">
                                                    <div class="order-header">
                                                        <div>
                                                            <div class="order-id">Order #<?php echo $order['id']; ?></div>
                                                            <div class="order-date">
                                                                <?php echo date('F j, Y g:i A', strtotime($order['order_date'])); ?>
                                                            </div>
                                                        </div>
                                                        <div class="order-status status-<?php 
                                                            // Handle NULL or empty status - default to 'pending'
                                                            $order_status = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                                                ? trim($order['status']) 
                                                                : 'pending';
                                                            echo htmlspecialchars(strtolower(str_replace(' ', '_', $order_status))); 
                                                        ?>">
                                                            <?php 
                                                                $order_status_display = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                                                    ? ucwords(strtolower(trim($order['status']))) 
                                                                    : 'Pending';
                                                                echo htmlspecialchars($order_status_display); 
                                                            ?>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="order-actions">
                                                        <button class="btn-secondary btn-sm" onclick="showOrderDetails(<?php echo $order['id']; ?>)">
                                                            <i class="fas fa-eye"></i> View Details
                                                        </button>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="empty-state" style="padding: 20px; text-align: center; background: white; border-radius: var(--radius);">
                                            <p style="color: var(--gray);">No cancelled orders</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Saved Addresses Section -->
                <!-- <section id="addresses" style="display: none; margin-top: 40px;">
                    <h2 class="section-title">Saved Addresses</h2>
                    
                    <?php if (empty($savedAddresses)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">
                                <i class="fas fa-map-marker-alt"></i>
                            </div>
                            <h3>No Saved Addresses</h3>
                            <p>You haven't saved any addresses yet. Add your first address to make ordering easier!</p>
                            <button class="btn-primary" onclick="openAddAddressModal()">
                                <i class="fas fa-plus"></i> Add New Address
                            </button>
                        </div>
                    <?php else: ?>
                        <div style="margin-bottom: 25px;">
                            <button class="btn-primary" onclick="openAddAddressModal()">
                                <i class="fas fa-plus"></i> Add New Address
                            </button>
                        </div>
                        
                        <div class="addresses-grid">
                            <?php foreach ($savedAddresses as $index => $address): ?>
                                <div class="address-card">
                                    <div class="address-header">
                                        <h4 class="address-name"><?php echo htmlspecialchars($address['name']); ?></h4>
                                        <span class="address-badge"><?php echo $index === 0 ? 'Primary' : 'Secondary'; ?></span>
                                    </div>
                                    <div class="address-details">
                                        <p><i class="fas fa-map-marker-alt" style="color: var(--primary); margin-right: 8px;"></i>
                                        <?php echo htmlspecialchars($address['street']); ?>, <?php echo htmlspecialchars($address['city']); ?>, <?php echo htmlspecialchars($address['zipcode']); ?>, <?php echo htmlspecialchars($address['country']); ?></p>
                                    </div>
                                    <div class="address-actions">
                                        <button class="btn-primary" onclick="viewAddressOnMap(<?php echo $address['lat']; ?>, <?php echo $address['lng']; ?>, '<?php echo htmlspecialchars($address['name']); ?>')">
                                            <i class="fas fa-map"></i> View on Map
                                        </button>
                                        <button class="btn-secondary" onclick="editAddress(<?php echo $index; ?>)">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section> -->
            </div>
        </div>
    </div>

    <!-- Order Details Modal -->
    <div id="orderDetailsModal" class="order-modal">
        <div class="order-modal-content">
            <div class="order-modal-header">
                <h3><i class="fas fa-receipt"></i> Order Details</h3>
                <button class="order-modal-close" onclick="closeOrderDetails()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="order-modal-body">
                <!-- UPDATED: Order Information Layout -->
                <div class="order-info-sections">
                    <!-- Order Information Section -->
                    <div class="order-info-section">
                        <h4><i class="fas fa-info-circle"></i> Order Information</h4>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-hashtag"></i> Order Number:</span>
                            <span class="info-value" id="modalOrderNumber">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-tasks"></i> Status:</span>
                            <span class="info-value" id="modalOrderStatus">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-calendar"></i> Ordered On:</span>
                            <span class="info-value" id="modalOrderDate">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-truck"></i> Actual Delivery Date:</span>
                            <span class="info-value" id="modalDeliveryDate">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-credit-card"></i> Payment Method:</span>
                            <span class="info-value" id="modalPaymentMethod">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-money-bill-wave"></i> Total Amount:</span>
                            <span class="info-value" id="modalTotalAmount">-</span>
                        </div>
                    </div>
                    
                    <!-- Customer Information Section -->
                    <div class="order-info-section">
                        <h4><i class="fas fa-user"></i> Customer Information</h4>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-user"></i> Name:</span>
                            <span class="info-value" id="modalCustomerName">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-envelope"></i> Email:</span>
                            <span class="info-value" id="modalCustomerEmail">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-phone"></i> Phone:</span>
                            <span class="info-value" id="modalCustomerPhone">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-map-marker-alt"></i> Delivery Address:</span>
                            <span class="info-value" id="modalDeliveryAddress">-</span>
                        </div>
                    </div>
                    
                    <!-- Delivery Information Section -->
                    <div class="order-info-section" id="deliveryInfoSection" style="display: none;">
                        <h4><i class="fas fa-motorcycle"></i> Delivery Information</h4>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-user"></i> Rider Name:</span>
                            <span class="info-value" id="modalRiderName">-</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label"><i class="fas fa-phone"></i> Rider Contact:</span>
                            <span class="info-value" id="modalRiderContact">-</span>
                        </div>
                        <!-- NEW: Proof of Delivery Section in Order Details -->
                        <div class="info-row" id="proofOfDeliveryRow" style="display: none;">
                            <span class="info-label"><i class="fas fa-camera"></i> Proof of Delivery:</span>
                            <span class="info-value">
                                <button class="btn-success btn-sm" id="viewProofInModalBtn" style="margin: 0;">
                                    <i class="fas fa-eye"></i> View Proof
                                </button>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Order Timeline -->
                <div class="order-timeline" id="orderTimeline">
                    <h4><i class="fas fa-stream"></i> Order Timeline</h4>
                    <div class="timeline-steps" id="timelineSteps">
                        <!-- Timeline will be populated by JavaScript -->
                    </div>
                </div>
                
                <!-- Order Items -->
                <div class="order-items-details">
                    <h4><i class="fas fa-utensils"></i> Order Items</h4>
                    <div id="modalOrderItems">
                        <!-- Order items will be populated by JavaScript -->
                    </div>
                </div>
                
                <!-- Order Summary -->
                <div class="order-summary">
                    <h4><i class="fas fa-calculator"></i> Order Summary</h4>
                    <div class="summary-row">
                        <span class="summary-label">Subtotal:</span>
                        <span class="summary-value" id="modalSubtotal">₱0.00</span>
                    </div>
                    <div class="summary-row">
                        <span class="summary-label">Delivery Fee:</span>
                        <span class="summary-value" id="modalDeliveryFee">₱0.00</span>
                    </div>
                    <div class="summary-row">
                        <span class="summary-label">Tax:</span>
                        <span class="summary-value" id="modalTax">₱0.00</span>
                    </div>
                    <div class="summary-row summary-total">
                        <span class="summary-label">Total Amount:</span>
                        <span class="summary-value" id="modalSummaryTotal">₱0.00</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- NEW: Proof of Delivery Modal -->
    <div id="proofOfDeliveryModal" class="proof-modal">
        <div class="proof-modal-content">
            <div class="proof-modal-header">
                <h3><i class="fas fa-camera"></i> Proof of Delivery</h3>
                <button class="proof-modal-close" onclick="closeProofModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="proof-modal-body">
                <div id="proofContent">
                    <!-- Proof content will be populated by JavaScript -->
                </div>
            </div>
        </div>
    </div>

    <!-- Cancel Order Confirmation Modal -->
    <div id="cancelOrderModal" class="cancel-modal">
        <div class="cancel-modal-content">
            <div class="cancel-modal-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h3>Cancel Order</h3>
            <p>Are you sure you want to cancel this order? This action cannot be undone.</p>
            <form id="cancelOrderForm" method="POST" style="display: contents;">
                <input type="hidden" name="cancel_order" value="1">
                <input type="hidden" name="order_id" id="cancelOrderId">
                <div class="cancel-reason-group">
                    <label class="cancel-reason-label" for="cancelReason">Please select a reason for cancellation:</label>
                    <select name="cancel_reason" id="cancelReason" class="cancel-reason-select" required>
                        <option value="">-- Select a reason --</option>
                        <option value="Ordered by mistake">Ordered by mistake</option>
                        <option value="Duplicate order">Duplicate order</option>
                        <option value="Changed delivery address">Changed delivery address</option>
                        <option value="Personal emergency">Personal emergency</option>
                        <option value="Food allergy noticed">Food allergy noticed</option>
                        <option value="Changed mind / eating elsewhere">Changed mind / eating elsewhere</option>
                    </select>
                </div>
                <div class="cancel-modal-actions">
                    <button type="button" class="btn-secondary" onclick="closeCancelModal()">Keep Order</button>
                    <button type="submit" class="btn-danger">
                        <i class="fas fa-times"></i> Yes, Cancel Order
                    </button>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3>FOOD-2-GO</h3>
                    <p>Authentic Filipino cuisine delivered right to your doorstep. Taste the flavors of the Philippines with our carefully crafted dishes.</p>
                    <div class="social-icons">
                        <a href="#"><i class="fab fa-facebook"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-tiktok"></i></a>
                    </div>
                </div>
                <div class="footer-section">
                    <h3>Quick Links</h3>
                    <ul class="footer-links">
                        <li><a href="Menu.php">Home</a></li>
                        <li><a href="Menu.php">Menu</a></li>
                        <li><a href="CountOrder.php">Order Analytics</a></li>
                        <li><a href="#">About Us</a></li>
                        <li><a href="#">Contact</a></li>
                        <li><a href="#">Offers</a></li>
                    </ul>
                </div>
                <div class="footer-section">
                    <h3>Contact Info</h3>
                    <p><i class="fas fa-map-marker-alt"></i> 123 Filipino Street, Manila</p>
                    <p><i class="fas fa-phone"></i> (632) 1234-5678</p>
                    <p><i class="fas fa-envelope"></i> info@food2go.com</p>
                    <p><i class="fas fa-clock"></i> Open daily 10AM-10PM</p>
                </div>
            </div>
            <div class="footer-bottom">
                <p>© 2023 FOOD-2-GO - All rights reserved</p>
            </div>
        </div>
    </footer>

    <script>
        // Profile Picture Upload & Camera Handlers
        const profilePictureInput = document.getElementById('profile-picture-input');
        const profilePictureForm = document.getElementById('profile-picture-form');
        const profilePreviewContainer = document.getElementById('profile-preview');
        const previewImage = document.getElementById('preview-image');
        const previewPlaceholder = document.getElementById('preview-placeholder');
        const avatarDisplay = document.getElementById('user-avatar-display');
        const cameraContainer = document.getElementById('camera-container');
        const videoPreview = document.getElementById('video-preview');
        const captureCanvas = document.getElementById('capture-canvas');
        let cameraStream = null;
        let cameraVisible = false;

        function updateProfilePreview(dataUrl) {
            if (previewPlaceholder) {
                previewPlaceholder.style.display = 'none';
            }

            let previewImg = previewImage;
            if (!previewImg && profilePreviewContainer) {
                previewImg = document.createElement('img');
                previewImg.id = 'preview-image';
                previewImg.alt = 'Profile Preview';
                profilePreviewContainer.innerHTML = '';
                profilePreviewContainer.appendChild(previewImg);
            }

            if (previewImg) {
                previewImg.src = dataUrl;
                previewImg.style.display = 'block';
            }

            if (avatarDisplay) {
                let avatarImg = avatarDisplay.querySelector('img');
                if (!avatarImg) {
                    avatarImg = document.createElement('img');
                    avatarImg.alt = 'Profile Picture';
                    avatarDisplay.insertBefore(avatarImg, avatarDisplay.firstChild);
                }
                avatarImg.src = dataUrl;
                avatarImg.style.display = 'block';

                const avatarPlaceholder = avatarDisplay.querySelector('i');
                if (avatarPlaceholder) {
                    avatarPlaceholder.style.display = 'none';
                }
            }
        }

        function handleFileSelect(event) {
            const file = event.target.files && event.target.files[0];
            if (!file) {
                return;
            }

            if (!file.type.startsWith('image/')) {
                alert('Please select a valid image file.');
                event.target.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = function(e) {
                updateProfilePreview(e.target.result);
            };
            reader.readAsDataURL(file);

            if (profilePictureForm) {
                profilePictureForm.submit();
            }
        }

        async function startCamera() {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                alert('Camera access is not supported in this browser.');
                return;
            }

            if (cameraContainer) {
                cameraContainer.style.display = 'block';
            }
            cameraVisible = true;

            try {
                cameraStream = await navigator.mediaDevices.getUserMedia({ video: true });
                if (videoPreview) {
                    videoPreview.srcObject = cameraStream;
                }
            } catch (err) {
                console.error('Unable to access camera', err);
                alert('Unable to access the camera. Please check your permissions.');
                stopCamera();
            }
        }

        function stopCamera() {
            cameraVisible = false;
            if (cameraStream) {
                cameraStream.getTracks().forEach(track => track.stop());
                cameraStream = null;
            }
            if (cameraContainer) {
                cameraContainer.style.display = 'none';
            }
            if (videoPreview) {
                videoPreview.srcObject = null;
            }
        }

        function toggleCamera() {
            if (cameraVisible) {
                stopCamera();
            } else {
                startCamera();
            }
        }

        function capturePhoto() {
            if (!cameraStream || !videoPreview || !captureCanvas) {
                return;
            }

            const context = captureCanvas.getContext('2d');
            captureCanvas.width = videoPreview.videoWidth || 640;
            captureCanvas.height = videoPreview.videoHeight || 480;
            context.drawImage(videoPreview, 0, 0, captureCanvas.width, captureCanvas.height);

            captureCanvas.toBlob(blob => {
                if (!blob) {
                    return;
                }

                const file = new File([blob], 'profile-camera-capture.png', { type: 'image/png' });
                const dataTransfer = new DataTransfer();
                dataTransfer.items.add(file);

                if (profilePictureInput) {
                    profilePictureInput.files = dataTransfer.files;
                }

                updateProfilePreview(URL.createObjectURL(blob));

                if (profilePictureForm) {
                    profilePictureForm.submit();
                }
            }, 'image/png');

            stopCamera();
        }

        window.handleFileSelect = handleFileSelect;
        window.toggleCamera = toggleCamera;
        window.capturePhoto = capturePhoto;

        let currentOrderId = null;
        let currentProofImage = null;

        // Orders Tab Functions
        function switchOrdersTab(tabIndex) {
            const tabs = document.querySelectorAll('.orders-tab');
            const panels = document.querySelectorAll('.orders-tab-panel');
            
            if (tabs.length === 0 || panels.length === 0) return;
            if (tabIndex < 0 || tabIndex >= tabs.length) return;
            
            // Remove active class from all tabs and panels
            tabs.forEach(tab => tab.classList.remove('active'));
            panels.forEach(panel => panel.classList.remove('active'));
            
            // Add active class to selected tab and panel
            tabs[tabIndex].classList.add('active');
            panels[tabIndex].classList.add('active');
        }

        function escapeHtml(str) {
            if (typeof str !== 'string') {
                return '';
            }
            return str
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function escapeHtmlAttr(str) {
            return escapeHtml(str).replace(/"/g, '&quot;');
        }

        // NEW: Function to show proof of delivery
        function showProofOfDelivery(proofImagePath, orderId) {
            currentProofImage = proofImagePath;
            currentOrderId = orderId;
            
            const proofContent = document.getElementById('proofContent');
            
            if (proofImagePath) {
                // Create image element with error handling
                proofContent.innerHTML = `
                    <div class="proof-image-container">
                        <img src="${proofImagePath}" alt="Proof of Delivery for Order #${orderId}" 
                             class="proof-image" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNDAwIiBoZWlnaHQ9IjMwMCIgdmlld0JveD0iMCAwIDQwMCAzMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxyZWN0IHdpZHRoPSI0MDAiIGhlaWdodD0iMzAwIiBmaWxsPSIjRjBGMEYwIi8+CjxwYXRoIGQ9Ik0xMDAgMTAwSDMwMFYyMDBIMTAwVjEwMFoiIGZpbGw9IiNDQ0NDQ0MiLz4KPHBhdGggZD0iTTE1MCAxNTBWMjUwSDI1MFYxNTBIMTUwWiIgZmlsbD0iIzk5OTk5OSIvPgo8dGV4dCB4PSIyMDAiIHk9IjI3MCIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZmlsbD0iIzk5OTk5OSIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXNpemU9IjE0Ij5Qcm9vZiBvZiBEZWxpdmVyeSBJbWFnZSBub3QgYXZhaWxhYmxlPC90ZXh0Pgo8L3N2Zz4K'">
                    </div>
                    <div class="proof-info">
                        <p><i class="fas fa-hashtag"></i> <strong>Order Number:</strong> #${orderId}</p>
                        <p><i class="fas fa-camera"></i> <strong>Proof Uploaded:</strong> ${new Date().toLocaleDateString()}</p>
                        <p><i class="fas fa-info-circle"></i> This image was uploaded by the delivery rider as proof of successful delivery.</p>
                    </div>
                `;
            } else {
                proofContent.innerHTML = `
                    <div class="no-proof">
                        <i class="fas fa-camera-slash"></i>
                        <h4>No Proof of Delivery Available</h4>
                        <p>Proof of delivery image has not been uploaded yet for this order.</p>
                        <p>Please check back later or contact customer support if you have any concerns.</p>
                    </div>
                `;
            }
            
            document.getElementById('proofOfDeliveryModal').classList.add('active');
        }

        // NEW: Function to close proof modal
        function closeProofModal() {
            document.getElementById('proofOfDeliveryModal').classList.remove('active');
        }

        // Function to fetch latest order status from database
        function fetchLatestOrderStatus(orderId, callback) {
            const xhr = new XMLHttpRequest();
            xhr.open('GET', 'get_order_details.php?order_id=' + orderId, true);
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        const orderData = JSON.parse(xhr.responseText);
                        if (orderData && orderData.status) {
                            callback(orderData);
                        }
                    } catch (e) {
                        console.error('Error parsing order status:', e);
                    }
                }
            };
            xhr.send();
        }

        // Function to show order details in modal
        function showOrderDetails(orderId) {
            currentOrderId = orderId;
            
            // Find the order data from the PHP array
            const orders = <?php echo json_encode($user_orders); ?>;
            const order = orders.find(o => o.id == orderId);
            
            if (order) {
                // Fetch latest order status from database to ensure timeline is up-to-date
                fetchLatestOrderStatus(orderId, function(latestOrder) {
                    // Update order status with latest from database
                    order.status = latestOrder.status;
                    
                    // Update status badge
                    const statusElement = document.getElementById('modalOrderStatus');
                    const statusText = order.status;
                    statusElement.textContent = statusText;
                    const statusClass = order.status.toLowerCase().replace(/ /g, '_');
                    statusElement.className = 'status-badge status-' + statusClass;
                    
                    // Re-check delivery info visibility with updated status
                    const orderStatus = (order.status || '').toLowerCase().trim();
                    const statusesWithoutDeliveryInfo = [
                        'pending', 
                        'accepted', 
                        'preparing', 
                        'ready for pickup'
                    ];
                    const shouldHideDeliveryInfo = statusesWithoutDeliveryInfo.includes(orderStatus);
                    const deliveryInfoSection = document.getElementById('deliveryInfoSection');
                    if (shouldHideDeliveryInfo) {
                        deliveryInfoSection.style.display = 'none';
                    } else {
                        deliveryInfoSection.style.display = 'block';
                        fetchDeliveryInfo(orderId);
                    }
                    
                    // Update timeline with latest status from admin
                    updateOrderTimeline(order);
                });
                
                // Populate modal with order data - UPDATED to match the image layout
                document.getElementById('modalOrderNumber').textContent = order.order_number || '#' + order.id;
                
                // Set status with badge (initial display, will be updated by fetchLatestOrderStatus)
                const statusElement = document.getElementById('modalOrderStatus');
                const statusText = order.status;
                statusElement.textContent = statusText;
                const statusClass = order.status.toLowerCase().replace(/ /g, '_');
                statusElement.className = 'status-badge status-' + statusClass;
                
                document.getElementById('modalOrderDate').textContent = new Date(order.order_date).toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric'
                });
                
                // Set delivery date (you might need to get this from your database)
                const deliveryDate = order.delivery_date || order.order_date;
                document.getElementById('modalDeliveryDate').textContent = new Date(deliveryDate).toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric'
                });
                
                // Format payment method for display
                let paymentMethod = order.payment_method || 'Cash on Delivery';
                if (paymentMethod.toLowerCase() === 'paymongo') {
                    paymentMethod = 'PayMongo';
                } else if (paymentMethod.toUpperCase() === 'COD' || paymentMethod.toLowerCase() === 'cash on delivery') {
                    paymentMethod = 'COD';
                }
                document.getElementById('modalPaymentMethod').textContent = paymentMethod;
                // Note: modalTotalAmount will be updated by populateOrderItems() with calculated subtotal from items
                // Set initial value, but it will be recalculated from actual items
                const initialTotal = order.display_total || order.total_amount || 0;
                document.getElementById('modalTotalAmount').textContent = '₱' + parseFloat(initialTotal).toFixed(2);
                
                // Customer information
                document.getElementById('modalCustomerName').textContent = order.customer_name || 'N/A';
                document.getElementById('modalCustomerEmail').textContent = order.email || 'N/A';
                document.getElementById('modalCustomerPhone').textContent = order.phone || 'N/A';
                document.getElementById('modalDeliveryAddress').textContent = order.delivery_address || 'No delivery address specified';
                
                // Check order status - hide Delivery Information for early statuses
                // Hide for: pending, accepted, preparing, ready for pickup
                // Show for: Picked, Out for Delivery, Completed, Delivered, etc.
                const orderStatus = (order.status || '').toLowerCase().trim();
                const statusesWithoutDeliveryInfo = [
                    'pending', 
                    'accepted', 
                    'preparing', 
                    'ready for pickup'
                ];
                
                // Check if status should hide delivery info (pending, accepted, preparing, ready for pickup)
                const shouldHideDeliveryInfo = statusesWithoutDeliveryInfo.includes(orderStatus);
                
                const deliveryInfoSection = document.getElementById('deliveryInfoSection');
                if (shouldHideDeliveryInfo) {
                    // Hide delivery information section - wait for admin to assign rider
                    // Status is: pending, accepted, preparing, or ready for pickup
                    deliveryInfoSection.style.display = 'none';
                } else {
                    // Show delivery information section and fetch delivery info
                    // This will show rider info when admin has assigned a rider
                    deliveryInfoSection.style.display = 'block';
                    fetchDeliveryInfo(orderId);
                }
                
                // NEW: Show/hide proof of delivery section based on availability
                const proofRow = document.getElementById('proofOfDeliveryRow');
                const viewProofBtn = document.getElementById('viewProofInModalBtn');
                
                if (order.proof_of_delivery) {
                    proofRow.style.display = 'flex';
                    viewProofBtn.onclick = function() {
                        showProofOfDelivery(order.proof_of_delivery, orderId);
                    };
                } else {
                    proofRow.style.display = 'none';
                }
                
                // Update order timeline (will be updated again with latest status in fetchLatestOrderStatus callback)
                updateOrderTimeline(order);
                
                // Populate order items with images
                // Note: populateOrderItems will calculate and update the order summary totals
                // based on the actual items, matching Admin/orders.php logic
                populateOrderItems(order);
                
                // Show the modal
                document.getElementById('orderDetailsModal').classList.add('active');
            } else {
                alert('Order details not found!');
            }
        }

        // Function to fetch delivery information
        function fetchDeliveryInfo(orderId) {
            // Check current order status - don't fetch if status is pending, accepted, preparing, or ready for pickup
            const orders = <?php echo json_encode($user_orders); ?>;
            const order = orders.find(o => o.id == orderId);
            if (order) {
                const orderStatus = (order.status || '').toLowerCase().trim();
                const statusesWithoutDeliveryInfo = [
                    'pending', 
                    'accepted', 
                    'preparing', 
                    'ready for pickup'
                ];
                if (statusesWithoutDeliveryInfo.includes(orderStatus)) {
                    // Don't fetch or display delivery info for these statuses
                    return;
                }
            }
            
            // Create AJAX request to fetch delivery information
            const xhr = new XMLHttpRequest();
            xhr.open('GET', 'get_delivery_info.php?order_id=' + orderId, true);
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        const deliveryInfo = JSON.parse(xhr.responseText);
                        
                        // Double-check status before displaying (in case status changed)
                        const currentOrder = orders.find(o => o.id == orderId);
                        if (currentOrder) {
                            const currentStatus = (currentOrder.status || '').toLowerCase().trim();
                            const statusesWithoutDeliveryInfo = [
                                'pending', 
                                'accepted', 
                                'preparing', 
                                'ready for pickup'
                            ];
                            if (statusesWithoutDeliveryInfo.includes(currentStatus)) {
                                // Don't display delivery info for these statuses
                                return;
                            }
                        }
                        
                        // Populate delivery information in the modal
                        document.getElementById('modalRiderName').textContent = deliveryInfo.rider_name || 'Not assigned yet';
                        document.getElementById('modalRiderContact').textContent = deliveryInfo.rider_phone || 'N/A';
                        
                        // Update timeline if delivery status is available
                        if (deliveryInfo.delivery_status) {
                            const order = orders.find(o => o.id == orderId);
                            if (order) {
                                // Update the order object with delivery status
                                order.delivery_status = deliveryInfo.delivery_status;
                                // Update timeline with delivery status
                                updateOrderTimeline(order, deliveryInfo.delivery_status);
                            }
                        }
                    } catch (e) {
                        console.error('Error parsing delivery info:', e);
                        // Set default values if there's an error
                        document.getElementById('modalRiderName').textContent = 'Not assigned yet';
                        document.getElementById('modalRiderContact').textContent = 'N/A';
                    }
                }
            };
            xhr.send();
        }

        // Function to update order timeline
        function updateOrderTimeline(order, deliveryStatus = null) {
            const timelineContainer = document.getElementById('timelineSteps');
            const status = order.status;
            // Use delivery_status from parameter or from order object
            const riderDeliveryStatus = deliveryStatus || order.delivery_status || null;
            const orderDate = new Date(order.order_date);
            
            // Timeline steps - Complete list matching admin order statuses
            const timelineSteps = [
                { 
                    status: 'Pending', 
                    icon: 'fa-clock', 
                    label: 'Order Placed', 
                    date: orderDate 
                },
                { 
                    status: 'Accepted', 
                    icon: 'fa-check-circle', 
                    label: 'Order Accepted' 
                },
                { 
                    status: 'Preparing', 
                    icon: 'fa-utensils', 
                    label: 'Preparing Food' 
                },
                { 
                    status: 'Ready for Pickup', 
                    icon: 'fa-box', 
                    label: 'Ready for Pickup' 
                },
                { 
                    status: 'Out for Delivery', 
                    icon: 'fa-truck', 
                    label: 'Out for Delivery' 
                },
                { 
                    status: 'Picked', 
                    icon: 'fa-shopping-bag', 
                    label: 'Order Picked Up' 
                },
                { 
                    status: 'Completed', 
                    icon: 'fa-flag-checkered', 
                    label: 'Completed' 
                }
            ];

            let timelineHTML = '';
            let currentStepIndex = -1;

            // Find current step index based on actual order status (case-insensitive)
            const normalizedStatus = (status || '').trim();
            timelineSteps.forEach((step, index) => {
                if (step.status.toLowerCase() === normalizedStatus.toLowerCase()) {
                    currentStepIndex = index;
                }
            });

            // If no match found and status is pending or empty, default to "Order Placed" (index 0)
            if (currentStepIndex === -1) {
                if (!normalizedStatus || normalizedStatus.toLowerCase() === 'pending') {
                    currentStepIndex = 0; // Order Placed
                }
            }

            // If order is cancelled, show special state (case-insensitive)
            if (normalizedStatus.toLowerCase() === 'cancelled') {
                timelineHTML = `
                    <div class="timeline-step step-completed">
                        <div class="step-icon" style="background: #dc3545;">
                            <i class="fas fa-times"></i>
                        </div>
                        <div class="step-label">
                            Order Cancelled
                        </div>
                        <div class="step-date">${new Date().toLocaleDateString()}</div>
                    </div>
                `;
            } else {
                // Build normal timeline
                timelineSteps.forEach((step, index) => {
                    let stepClass = '';
                    if (index < currentStepIndex) {
                        stepClass = 'step-completed';
                    } else if (index === currentStepIndex) {
                        stepClass = 'step-active';
                    }

                    const date = step.date ? step.date.toLocaleDateString() : '';

                    timelineHTML += `
                        <div class="timeline-step ${stepClass}">
                            <div class="step-icon">
                                <i class="fas ${step.icon}"></i>
                            </div>
                            <div class="step-label">${step.label}</div>
                            ${date ? `<div class="step-date">${date}</div>` : ''}
                        </div>
                    `;
                });
            }

            timelineContainer.innerHTML = timelineHTML;
        }

        // Function to populate order items with images
        function populateOrderItems(order) {
            const orderItemsContainer = document.getElementById('modalOrderItems');
            
            if (!order.items || order.items.length === 0) {
                orderItemsContainer.innerHTML = '<p>No items found for this order.</p>';
                // Use display_total or total_amount as fallback
                const fallbackTotal = parseFloat(order.display_total || order.total_amount || 0);
                document.getElementById('modalTotalAmount').textContent = '₱' + fallbackTotal.toFixed(2);
                document.getElementById('modalSubtotal').textContent = '₱' + fallbackTotal.toFixed(2);
                document.getElementById('modalSummaryTotal').textContent = '₱' + fallbackTotal.toFixed(2);
                return;
            }
            
            let itemsHTML = '';
            let calculatedSubtotal = 0; // Calculate subtotal from items (same as Admin/orders.php)
            const canRate = ['Completed', 'Delivered'].includes(order.status);

            const buildStarMarkup = (value, options = {}) => {
                const readOnly = options.readOnly === true;
                const currentValue = Number(value) || 0;
                const stars = Array.from({ length: 5 }, (_, starIndex) => {
                    const starValue = starIndex + 1;
                    const isActive = starValue <= currentValue;
                    const iconClass = isActive ? 'fas' : 'far';
                    const activeClass = isActive ? 'active' : '';
                    const dataAttr = readOnly ? '' : ` data-value="${starValue}"`;
                    const tabIndex = readOnly ? '' : ' tabindex="0"';
                    const roleAttr = readOnly ? 'role="presentation"' : 'role="radio"';
                    return `<span class="rating-star ${activeClass}"${dataAttr}${tabIndex} ${roleAttr} aria-label="${starValue} star">
                                <i class="${iconClass} fa-star"></i>
                            </span>`;
                }).join('');
                const extraAttrs = readOnly ? '' : ' data-rating-stars role="radiogroup"';
                const extraClass = readOnly ? ' read-only' : '';
                return `<div class="rating-stars${extraClass}"${extraAttrs}>${stars}</div>`;
            };
            
            order.items.forEach((item, index) => {
                // Calculate item total - prefer total_price, otherwise calculate from price * quantity
                const itemTotal = item.total_price || (item.price * item.quantity);
                // Add to calculated subtotal (same logic as Admin/orders.php)
                calculatedSubtotal += parseFloat(itemTotal || 0);
                const hasRating = item.rating !== null && item.rating !== undefined && item.rating !== '';
                const ratingValue = hasRating ? Number(item.rating) : 0;
                const reviewValue = item.review ? escapeHtml(item.review) : '';
                const productNameAttr = escapeHtmlAttr(item.name || '');
                const interactiveStars = buildStarMarkup(ratingValue || 0);
                const staticStars = buildStarMarkup(ratingValue || 0, { readOnly: true });

                const ratingSection = canRate ? `
                    <div class="item-rating">
                        <h5><i class="fas fa-star"></i> Rate this product</h5>
                        <form method="POST" class="rating-form">
                            <input type="hidden" name="action" value="submit_rating">
                            <input type="hidden" name="order_id" value="${order.id}">
                            <input type="hidden" name="product_name" value="${productNameAttr}">
                            <input type="hidden" name="rating" value="${hasRating ? ratingValue : ''}">
                            ${interactiveStars}
                            <textarea name="review" maxlength="500" placeholder="Share your feedback (optional)">${reviewValue}</textarea>
                            <p class="rating-note">Tap or click a star to rate this product. You can update your rating anytime.</p>
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-paper-plane"></i> ${hasRating ? 'Update Rating' : 'Submit Rating'}
                            </button>
                        </form>
                    </div>
                ` : `
                    ${hasRating ? `
                        <div class="item-rating">
                            <h5><i class="fas fa-star"></i> Your rating</h5>
                            <div class="rating-display">
                                ${staticStars}
                                <span class="rating-score">${ratingValue}/5</span>
                                ${reviewValue ? `<span>${reviewValue}</span>` : ''}
                            </div>
                        </div>
                    ` : ''}
                `;
                
                itemsHTML += `
                    <div class="order-item-detail">
                        ${item.image_url ? 
                            `<img src="${item.image_url}" alt="${item.name}" class="item-image" 
                                  onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHZpZXdCb3g9IjAgMCA4MCA4MCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHJlY3Qgd2lkdGg9IjgwIiBoZWlnaHQ9IjgwIiBmaWxsPSIjRjBGMEYwIi8+CjxwYXRoIGQ9Ik0yMCAyMEg2MFY2MEgyMFYyMFoiIGZpbGw9IiNDQ0NDQ0MiLz4KPHBhdGggZD0iTTMwIDMwVjUwSDUwVjMwSDMwWiIgZmlsbD0iIzk5OTk5OSIvPgo8L3N2Zz4K'">` : 
                            `<div class="item-image-placeholder">
                                <i class="fas fa-utensils"></i>
                             </div>`
                        }
                        <div class="item-details">
                            <div class="item-name-detail">${item.name}</div>
                            ${item.description ? `<div class="item-description">${item.description}</div>` : ''}
                            <div class="item-meta">
                                <span><i class="fas fa-tag"></i> ₱${item.price.toFixed(2)}</span>
                                <span><i class="fas fa-times"></i> ${item.quantity}</span>
                                <span class="item-total">₱${itemTotal.toFixed(2)}</span>
                            </div>
                            ${ratingSection}
                        </div>
                    </div>
                `;
            });
            
            orderItemsContainer.innerHTML = itemsHTML;
            initializeRatingStarControls(orderItemsContainer);
            
            // Update order summary with calculated subtotal from items (same as Admin/orders.php)
            // Use calculated subtotal if available, otherwise fallback to display_total or total_amount
            const finalSubtotal = calculatedSubtotal > 0 ? calculatedSubtotal : parseFloat(order.display_total || order.total_amount || 0);
            
            // Update all total displays to match calculated subtotal
            document.getElementById('modalTotalAmount').textContent = '₱' + finalSubtotal.toFixed(2);
            document.getElementById('modalSubtotal').textContent = '₱' + finalSubtotal.toFixed(2);
            document.getElementById('modalDeliveryFee').textContent = 'Free';
            document.getElementById('modalTax').textContent = '₱0.00';
            document.getElementById('modalSummaryTotal').textContent = '₱' + finalSubtotal.toFixed(2);
        }

        function initializeRatingStarControls(container) {
            if (!container) return;

            const ratingForms = container.querySelectorAll('.rating-form');
            ratingForms.forEach(form => {
                const starContainer = form.querySelector('.rating-stars[data-rating-stars]');
                const hiddenInput = form.querySelector('input[name="rating"]');
                if (!starContainer || !hiddenInput) {
                    return;
                }

                const stars = starContainer.querySelectorAll('.rating-star[data-value]');
                let currentValue = parseInt(hiddenInput.value, 10);
                if (Number.isNaN(currentValue) || currentValue < 1 || currentValue > 5) {
                    currentValue = 0;
                }

                const applyRating = (value) => {
                    stars.forEach(star => {
                        const starValue = parseInt(star.getAttribute('data-value'), 10);
                        const icon = star.querySelector('i');
                        if (starValue <= value) {
                            star.classList.add('active');
                            icon.classList.remove('far');
                            icon.classList.add('fas');
                        } else {
                            star.classList.remove('active');
                            icon.classList.remove('fas');
                            icon.classList.add('far');
                        }
                    });
                };

                const setRating = (value) => {
                    const safeValue = Math.min(5, Math.max(1, value));
                    currentValue = safeValue;
                    hiddenInput.value = safeValue;
                    applyRating(safeValue);
                };

                applyRating(currentValue);

                stars.forEach(star => {
                    star.addEventListener('click', () => {
                        const value = parseInt(star.getAttribute('data-value'), 10);
                        setRating(value);
                    });

                    star.addEventListener('mouseenter', () => {
                        const value = parseInt(star.getAttribute('data-value'), 10);
                        applyRating(value);
                    });

                    star.addEventListener('keydown', (event) => {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            const value = parseInt(star.getAttribute('data-value'), 10);
                            setRating(value);
                        } else if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
                            event.preventDefault();
                            const nextValue = currentValue < 5 ? currentValue + 1 : 5;
                            setRating(nextValue || 1);
                            const nextStar = stars[Math.max(0, nextValue - 1)];
                            if (nextStar) {
                                nextStar.focus();
                            }
                        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
                            event.preventDefault();
                            const prevValue = currentValue > 1 ? currentValue - 1 : 1;
                            setRating(prevValue || 1);
                            const prevStar = stars[Math.max(0, prevValue - 1)];
                            if (prevStar) {
                                prevStar.focus();
                            }
                        }
                    });
                });

                starContainer.addEventListener('mouseleave', () => {
                    applyRating(currentValue);
                });
            });
        }

        // Function to show cancel order modal
        function showCancelOrderModal(orderId) {
            // Check if cancellation already exists by checking the button's data attribute
            const cancelButton = document.querySelector(`button[data-order-id="${orderId}"]`);
            if (cancelButton && cancelButton.getAttribute('data-has-cancellation') === 'true') {
                alert('A cancellation request for this order has already been submitted.');
                return;
            }
            
            // Additional check: if button is disabled, don't proceed
            if (cancelButton && cancelButton.disabled) {
                return;
            }
            
            document.getElementById('cancelOrderId').value = orderId;
            // Reset the cancellation reason dropdown
            document.getElementById('cancelReason').value = '';
            document.getElementById('cancelOrderModal').classList.add('active');
        }

        // Function to close cancel modal
        function closeCancelModal() {
            document.getElementById('cancelOrderModal').classList.remove('active');
            // Reset the form
            document.getElementById('cancelReason').value = '';
        }

        // Add form validation for cancel order form
        document.getElementById('cancelOrderForm').addEventListener('submit', function(e) {
            const cancelReason = document.getElementById('cancelReason').value;
            if (!cancelReason || cancelReason.trim() === '') {
                e.preventDefault();
                alert('Please select a reason for cancellation before proceeding.');
                document.getElementById('cancelReason').focus();
                return false;
            }
        });

        // Function to close order details modal
        function closeOrderDetails() {
            document.getElementById('orderDetailsModal').classList.remove('active');
        }

        // Close modals when clicking outside
        document.getElementById('orderDetailsModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeOrderDetails();
            }
        });

        document.getElementById('cancelOrderModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeCancelModal();
            }
        });

        // NEW: Close proof modal when clicking outside
        document.getElementById('proofOfDeliveryModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeProofModal();
            }
        });

        // Close modals with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeOrderDetails();
                closeCancelModal();
                closeProofModal();
            }
        });

        // Function to show order section
        function showOrderSection() {
            // Hide all sections
            document.querySelectorAll('.profile-main > section').forEach(section => {
                section.style.display = 'none';
            });
            
            // Remove active class from all nav links
            document.querySelectorAll('.profile-nav-link').forEach(link => {
                link.classList.remove('active');
            });
            
            // Show order section and activate its nav link
            document.getElementById('order-history').style.display = 'block';
            document.querySelector('a[href="#order-history"]').classList.add('active');
        }

        // Mobile menu toggle
        const hamburger = document.getElementById('hamburger');
        const navMenu = document.getElementById('navMenu');

        hamburger.addEventListener('click', () => {
            navMenu.classList.toggle('active');
            hamburger.classList.toggle('active');
        });

        // Close menu when clicking outside
        document.addEventListener('click', (e) => {
            if (!hamburger.contains(e.target) && !navMenu.contains(e.target)) {
                navMenu.classList.remove('active');
                hamburger.classList.remove('active');
            }
        });

        // Profile dropdown functionality
        document.addEventListener('DOMContentLoaded', function() {
            const profileBtn = document.getElementById('profileBtn');
            const dropdownContent = document.getElementById('dropdownContent');
            
            if (profileBtn && dropdownContent) {
                profileBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    const profileDropdown = profileBtn.closest('.profile-dropdown');
                    profileDropdown.classList.toggle('active');
                });
                
                // Close dropdown when clicking outside
                document.addEventListener('click', function() {
                    const profileDropdown = document.querySelector('.profile-dropdown');
                    if (profileDropdown) {
                        profileDropdown.classList.remove('active');
                    }
                });
                
                // Prevent dropdown from closing when clicking inside
                dropdownContent.addEventListener('click', function(e) {
                    e.stopPropagation();
                });
            }

            // Profile navigation
            const profileNavLinks = document.querySelectorAll('.profile-nav-link');
            const sections = document.querySelectorAll('.profile-main > section');

            profileNavLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    // Remove active class from all links
                    profileNavLinks.forEach(l => l.classList.remove('active'));
                    
                    // Add active class to clicked link
                    this.classList.add('active');
                    
                    // Hide all sections
                    sections.forEach(section => {
                        section.style.display = 'none';
                    });
                    
                    // Show target section
                    const targetId = this.getAttribute('href').substring(1);
                    const targetSection = document.getElementById(targetId);
                    if (targetSection) {
                        targetSection.style.display = 'block';
                    }
                });
            });
        });

        // Password toggle functionality
        function togglePassword(fieldId) {
            const passwordField = document.getElementById(fieldId);
            const toggleIcon = passwordField.parentNode.querySelector('.password-toggle i');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

    </script>
    <?php include 'modals.php'; ?>
</body>
</html>