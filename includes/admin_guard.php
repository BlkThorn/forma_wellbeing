<?php
/**
 * includes/admin_guard.php
 * Security Middleware: Restricts page access to Admin / PT roles only
 * Forma Wellbeing - COM6011 Web Application Development
 */

// Initialize session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if the user is NOT logged in OR does NOT have the 'PT' (Personal Trainer/Admin) role
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'PT') {
    
    // Redirect unauthorized attempts back to login with a error flag
    header("Location: login.php?error=unauthorized");
    exit; // Stop execution immediately
}