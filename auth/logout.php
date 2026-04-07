<?php
/**
 * Logout Page
 * 
 * Destroys user session and redirects to login.
 */

require_once __DIR__ . '/../config/init.php';

// Logout user
logoutUser();

// Set message and redirect
session_start();
setFlashMessage('success', 'You have been logged out successfully.');
redirect('/auth/login.php');
