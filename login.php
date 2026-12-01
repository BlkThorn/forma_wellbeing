<?php
/**
 * login.php
 * Authentication Handler & Login Interface
 * Forma Wellbeing - COM6011 Web Application Development
 */

// Initialize session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect logged-in users away from the login page
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'PT') {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: index.php");
    }
    exit;
}

// Include database connection
require_once 'includes/db.php';

$errorMessage = '';
// Check for unauthorized access redirect parameter
if (isset($_GET['error']) && $_GET['error'] === 'unauthorized') {
    $errorMessage = "Access restricted. Please sign in with an Administrator (PT) account.";
}
// Handle POST Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validate non-empty inputs
    if (!empty($email) && !empty($password)) {
        try {
            // Fetch user using PDO prepared statement (Protects against SQL Injection)
            $stmt = $pdo->prepare("
                SELECT user_id, first_name, last_name, email, password_hash, role, active 
                FROM User 
                WHERE email = :email AND active = 1 
                LIMIT 1
            ");
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            // Verify account exists and password matches hash
            
            if ($user && password_verify($password, $user['password_hash']))  {
                
                // Regenerate session ID to prevent session fixation attacks
                session_regenerate_id(true);

                // Store essential user metadata in session
                $_SESSION['user_id']    = $user['user_id'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['last_name']  = $user['last_name'];
                $_SESSION['email']      = $user['email'];
                $_SESSION['role']       = $user['role'];

                // Redirect based on user role
                if ($user['role'] === 'PT') {
                    header("Location: admin_dashboard.php");
                } else {
                    header("Location: index.php");
                }
                exit;

            } else {
                $errorMessage = "Invalid email address or password.";
            }

        } catch (PDOException $e) {
            error_log("Login Query Error: " . $e->getMessage());
            $errorMessage = "An unexpected error occurred. Please try again later.";
        }
    } else {
        $errorMessage = "Please enter both your email address and password.";
    }
}

// Set Page Title and Include Shared Header
$pageTitle = "Sign In";
require_once 'includes/header.php';
?>

<!-- Login Form Card -->
<div class="form-card">
    <div class="page-intro text-center mb-lg">
        <h1>Sign In</h1>
        <p>Access your personal workout regime and fitness stats</p>
    </div>

    <?php if (!empty($errorMessage)): ?>
        <div class="error-message">
            <?= htmlspecialchars($errorMessage); ?>
        </div>
    <?php endif; ?>

    <form action="login.php" method="POST" novalidate>
        <div class="form-group">
            <label for="email">Email Address</label>
            <input 
                type="email" 
                id="email" 
                name="email" 
                class="form-control" 
                value="<?= htmlspecialchars($_POST['email'] ?? ''); ?>" 
                placeholder="e.g. sarah.pt@example.com" 
                required
            >
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <input 
                type="password" 
                id="password" 
                name="password" 
                class="form-control" 
                placeholder="••••••••" 
                required
            >
        </div>

        <button type="submit" class="btn btn-primary w-full">Sign In</button>
    </form>
</div>

<?php 
// Include Shared Footer
require_once 'includes/footer.php'; 
?>