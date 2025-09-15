<?php
session_start();
require_once 'connection.php';

// Check if user is logged in and has admin role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("HTTP/1.1 403 Forbidden");
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Check if user_id is provided
if (!isset($_GET['user_id'])) {
    header("HTTP/1.1 400 Bad Request");
    echo json_encode(['error' => 'User ID required']);
    exit();
}

$user_id = $_GET['user_id'];

try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        // Remove sensitive data
        unset($user['password_hash']);
        header('Content-Type: application/json');
        echo json_encode($user);
    } else {
        header("HTTP/1.1 404 Not Found");
        echo json_encode(['error' => 'User not found']);
    }
} catch (PDOException $e) {
    error_log("Get user data error: " . $e->getMessage());
    header("HTTP/1.1 500 Internal Server Error");
    echo json_encode(['error' => 'Database error']);
}
?>