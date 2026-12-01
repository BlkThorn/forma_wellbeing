<?php
/**
 * includes/header.php
 * Shared Header & Dynamic Navigation Template
 * Forma Wellbeing - COM6011 Web Application Development
 */

// Initialize session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Determine active page for navigation highlight styling
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle) . " | Forma Wellbeing" : "Forma Wellbeing"; ?></title>
    
    <!-- Main Custom Stylesheet (Local Asset, versioned to bust cache) -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
</head>
<body>

    <!-- Main Navigation Header -->
    <header class="site-header">
        <div class="header-container">
            <!-- Brand Logo / Title -->
            <a href="index.php" class="brand-logo">
                <span class="logo-accent">Forma</span> Wellbeing
            </a>

            <!-- Navigation Links -->
            <nav class="main-nav">
                <ul>
                    <li>
                        <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : ''; ?>">Home</a>
                    </li>
                    <li>
                        <a href="exercises.php" class="<?= $currentPage === 'exercises.php' ? 'active' : ''; ?>">Exercises</a>
                    </li>

                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php if ($_SESSION['role'] === 'PT'): ?>
                            <!-- Admin / PT Specific Navigation -->
                            <li>
                                <a href="workout_plans.php" class="<?= $currentPage === 'workout_plans.php' ? 'active' : ''; ?>">Workout Plans</a>
                            </li>
                            <li>
                                <a href="assign_plan.php" class="<?= $currentPage === 'assign_plan.php' ? 'active' : ''; ?>">Assign Plan</a>
                            </li>
                            <li>
                                <a href="admin_regimes.php" class="<?= $currentPage === 'admin_regimes.php' ? 'active' : ''; ?>">Workout Regimes</a>
                            </li>
                        <?php else: ?>
                            <!-- Regular Client Navigation -->
                            <li>
                                <a href="my_regime.php" class="<?= $currentPage === 'my_regime.php' ? 'active' : ''; ?>">My Regime</a>
                            </li>
                        <?php endif; ?>
                    <?php endif; ?>

                    <li>
                        <a href="blog.php" class="<?= $currentPage === 'blog.php' ? 'active' : ''; ?>">Blog</a>
                    </li>
                </ul>
            </nav>

            <!-- User Auth Controls & Welcome Badge -->
            <div class="header-auth">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <div class="user-badge">
                        <span class="user-name">Hi, <?= htmlspecialchars($_SESSION['first_name'] ?? 'User'); ?></span>
                        <span class="role-pill <?= strtolower($_SESSION['role']); ?>">
                            <?= $_SESSION['role'] === 'PT' ? 'Admin / PT' : 'Client'; ?>
                        </span>
                    </div>
                    <a href="logout.php" class="btn btn-secondary">Log Out</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-primary">Log In</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Main Content Container Wrapper Opens Here -->
    <main class="main-wrapper">