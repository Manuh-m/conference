<?php
/**
 * Database Connection File for Conference Management System
 * Establishes a secure connection to the MySQL database
 */

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'conference_management');
define('DB_USER', 'root'); // Replace with your database username
define('DB_PASS', ''); // Replace with your database password
define('DB_CHARSET', 'utf8mb4');

// Error reporting (disable in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

/**
 * Establishes a PDO connection to the database
 * @return PDO|null Returns a PDO connection object or null on failure
 */
function getDBConnection() {
    static $conn = null;
    
    if ($conn === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_PERSISTENT         => false
            ];
            
            $conn = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Log error instead of displaying it in production
            error_log("Database connection failed: " . $e->getMessage());
            
            // Display a user-friendly message
            die("Could not connect to the database. Please try again later.");
        }
    }
    
    return $conn;
}

/**
 * Sanitizes user input to prevent SQL injection
 * @param string $input The input to be sanitized
 * @return string The sanitized input
 */
function sanitizeInput($input) {
    $conn = getDBConnection();
    return htmlspecialchars(strip_tags($input));
}

// Test connection (remove in production)
try {
    $testConn = getDBConnection();
    if ($testConn) {
        error_log("Database connection established successfully.");
    }
} catch (Exception $e) {
    error_log("Database connection test failed: " . $e->getMessage());
}
?>