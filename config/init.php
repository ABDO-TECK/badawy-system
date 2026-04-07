<?php
/**
 * System Initialization
 * 
 * This file is included at the beginning of every page to set up
 * the application environment, start sessions, and include required files.
 */

// Define constant to prevent direct access to config files
define('SYSTEM_INIT', true);

// Define base path (parent directory of config folder)
define('BASE_PATH', dirname(__DIR__));

// Include required files
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Handle Language Switch
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'ar'])) {
    $_SESSION['lang'] = $_GET['lang'];

    // Update user preference if logged in
    if (isset($_SESSION['user_id'])) {
        try {
            // We use direct DB connection here since functions might not be loaded yet
            $db = getDB();
            $stmt = $db->prepare("UPDATE users SET language = ? WHERE id = ?");
            $stmt->execute([$_GET['lang'], $_SESSION['user_id']]);
        } catch (Exception $e) {
            // Ignore errors (e.g. if column doesn't exist yet)
        }
    }
}

// Default Language
if (!isset($_SESSION['lang'])) {
    $_SESSION['lang'] = 'en'; // Default to English
}

// Error reporting for development (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);


// Set timezone
date_default_timezone_set('Africa/Cairo');

