<?php
/**
 * index.php
 * User Dashboard & Main Home Page
 * Forma Wellbeing - COM6011 Web Application Development
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/db.php';

$isLoggedIn     = isset($_SESSION['user_id']);
$userId         = $_SESSION['user_id'] ?? null;
$assignedPlan   = null;
$scheduledTasks = [];
$recentBlogs    = [];
$stats          = [
    'week'      => 0,
    'month'     => 0,
    'year'      => 0,
    'overall'   => 0
];

if ($isLoggedIn) {
    try {
        // Fetch Active Assigned Plan
        $stmtPlan = $pdo->prepare("
            SELECT ep.name, ep.description, ep.duration_weeks, pa.start_date 
            FROM Plan_Assignment pa
            JOIN Exercise_Plan ep ON pa.plan_id = ep.plan_id
            WHERE pa.user_id = :user_id AND pa.active = 1
            ORDER BY pa.date_assigned DESC
            LIMIT 1
        ");
        $stmtPlan->execute(['user_id' => $userId]);
        $assignedPlan = $stmtPlan->fetch();

        // Fetch Upcoming Sessions: all activities on the NEXT day that has any
        // 1. Find the soonest upcoming date with at least one non-completed activity
        $stmtNextDay = $pdo->prepare("
            SELECT MIN(sa.activity_date) AS next_date
            FROM Scheduled_Activity sa
            JOIN Workout_Calendar wc ON sa.calendar_id = wc.calendar_id
            WHERE wc.user_id = :user_id
              AND sa.activity_date >= CURDATE()
              AND sa.status != 'Completed'
        ");
        $stmtNextDay->execute(['user_id' => $userId]);
        $nextDate = $stmtNextDay->fetch()['next_date'] ?? null;

        // 2. Pull all activities for that specific date
        if ($nextDate) {
            $stmtUpcoming = $pdo->prepare("
                SELECT 
                    sa.activity_id,
                    sa.activity_date,
                    sa.status,
                    ed.name AS exercise_name,
                    eg.name AS group_name
                FROM Scheduled_Activity sa
                JOIN Workout_Calendar wc ON sa.calendar_id = wc.calendar_id
                LEFT JOIN Exercise_Detail ed ON sa.exercise_id = ed.exercise_id
                LEFT JOIN Exercise_Group eg ON sa.group_id = eg.group_id
                WHERE wc.user_id = :user_id
                  AND sa.activity_date = :next_date
                ORDER BY sa.activity_date ASC
            ");
            $stmtUpcoming->execute(['user_id' => $userId, 'next_date' => $nextDate]);
            $scheduledTasks = $stmtUpcoming->fetchAll();
        } else {
            $scheduledTasks = [];
        }

        // My Stats: completed workouts for this week, month, year, and overall
        $stmtMyStats = $pdo->prepare("
            SELECT
                SUM(CASE WHEN YEARWEEK(sa.activity_date, 1) = YEARWEEK(CURDATE(), 1) THEN 1 ELSE 0 END) AS week_count,
                SUM(CASE WHEN YEAR(sa.activity_date) = YEAR(CURDATE()) AND MONTH(sa.activity_date) = MONTH(CURDATE()) THEN 1 ELSE 0 END) AS month_count,
                SUM(CASE WHEN YEAR(sa.activity_date) = YEAR(CURDATE()) THEN 1 ELSE 0 END) AS year_count,
                COUNT(*) AS overall_count
            FROM Scheduled_Activity sa
            JOIN Workout_Calendar wc ON sa.calendar_id = wc.calendar_id
            WHERE wc.user_id = :user_id
              AND sa.status = 'Completed'
        ");
        $stmtMyStats->execute(['user_id' => $userId]);
        $myStats = $stmtMyStats->fetch() ?: [];
        $stats['week']    = (int)($myStats['week_count']    ?? 0);
        $stats['month']   = (int)($myStats['month_count']   ?? 0);
        $stats['year']    = (int)($myStats['year_count']    ?? 0);
        $stats['overall'] = (int)($myStats['overall_count'] ?? 0);

    } catch (PDOException $e) {
        error_log("Index Dashboard Error: " . $e->getMessage());
        $dbError = "Unable to load dashboard metrics.";
    }
}

// Fetch Published Blog Posts (use real columns: date_published + content excerpt)
try {
    $stmtBlog = $pdo->prepare("
        SELECT post_id, title, LEFT(content, 160) AS summary, date_published AS date_created
        FROM Blog_Post 
        WHERE status = 'Published' 
        ORDER BY date_published DESC 
        LIMIT 3
    ");
    $stmtBlog->execute();
    $recentBlogs = $stmtBlog->fetchAll();
} catch (PDOException $e) {
    error_log("Index Blog Fetch Error: " . $e->getMessage());
}

// Fetch Exercise of the Week (admin-featured; fallback to first active exercise)
$featuredExercise = null;
try {
    $stmtFeat = $pdo->query("
        SELECT exercise_id, name, description, muscle_group, difficulty, equipment, instructions
        FROM Exercise_Detail
        WHERE active = 1 AND featured_week = 1
        LIMIT 1
    ");
    $featuredExercise = $stmtFeat->fetch();

    if (!$featuredExercise) {
        $stmtFirst = $pdo->query("
            SELECT exercise_id, name, description, muscle_group, difficulty, equipment, instructions
            FROM Exercise_Detail
            WHERE active = 1
            ORDER BY exercise_id ASC
            LIMIT 1
        ");
        $featuredExercise = $stmtFirst->fetch();
    }
} catch (PDOException $e) {
    error_log("Index Featured Exercise Error: " . $e->getMessage());
}

$pageTitle = $isLoggedIn ? "Dashboard" : "Welcome";
require_once 'includes/header.php';
?>

<!-- ==================================================================== -->
<!-- HERO BANNER SECTION                                                  -->
<!-- ==================================================================== -->
<section class="hero-banner">
    <p class="hero-subheading">Your Training. Your Progress.</p>
    <h1 class="hero-title">
        <?= $isLoggedIn ? "Keep showing up, " . htmlspecialchars($_SESSION['first_name']) . "." : "Form Before Weight.<br>Consistency Over Intensity."; ?>
    </h1>
    <p class="hero-description">
        <?= $isLoggedIn 
            ? "A stronger week starts here. Let’s make every session count with structured movement and recovery." 
            : "Forma Wellbeing is your personal fitness portal. Access structured workout plans, exercise guides, and habit logs crafted for physical health."; 
        ?>
    </p>
    <div class="hero-actions">
        <?php if ($isLoggedIn): ?>
            <a href="my_regime.php" class="btn btn-primary">My Workout Regime &rarr;</a>
            <a href="exercises.php" class="btn btn-hero">Browse Exercises</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-primary">Sign In to Portal</a>
            <a href="exercises.php" class="btn btn-hero">Browse Exercises</a>
        <?php endif; ?>
    </div>
</section>

<?php if (isset($dbError)): ?>
    <div class="error-message"><?= htmlspecialchars($dbError); ?></div>
<?php endif; ?>

<?php if ($isLoggedIn): ?>
    <!-- ==================================================================== -->
    <!-- LOGGED-IN CLIENT DASHBOARD: 1fr (EOTW) | 2fr (Stats) | 1fr (Blog)   -->
    <!-- ==================================================================== -->
    <div class="dashboard-3col mb-xl">

        <!-- LEFT COLUMN (1fr): Exercise of the Week -->
        <section>
            <?php if ($featuredExercise): ?>
                <div class="section-header">
                    <h2 class="section-title">Exercise of the Week</h2>
                </div>
                <div class="exercise-week-card">
                    <?php
                        $featDiffClass = [
                            'Beginner'     => 'diff-beginner',
                            'Intermediate' => 'diff-intermediate',
                            'Advanced'     => 'diff-advanced',
                        ][$featuredExercise['difficulty']] ?? 'pt';
                    ?>
                    <span class="role-pill <?= $featDiffClass; ?> mb-xs"><?= htmlspecialchars($featuredExercise['difficulty']); ?></span>
                    <h2 class="card-title mb-xs fs-15">
                        <?= htmlspecialchars($featuredExercise['name']); ?>
                        <small class="text-muted" style="font-weight: var(--fw-regular);"> &middot; <?= htmlspecialchars($featuredExercise['muscle_group']); ?></small>
                    </h2>
                    <p class="text-muted mb-md">
                        <?= htmlspecialchars($featuredExercise['description']); ?>
                    </p>

                    <p class="text-muted mb-md fs-09">
                        <strong>Equipment:</strong> <?= htmlspecialchars($featuredExercise['equipment'] ?: 'None'); ?>
                    </p>

                    <?php if (!empty($featuredExercise['instructions'])): ?>
                        <p class="text-muted mb-md fs-09">
                            <strong>Key Technique:</strong> <?= htmlspecialchars($featuredExercise['instructions']); ?>
                        </p>
                    <?php endif; ?>

                    <a href="exercises.php" class="btn btn-secondary w-full">View Exercise Guide &rarr;</a>
                </div>
            <?php else: ?>
                <div class="section-header">
                    <h2 class="section-title">Exercise of the Week</h2>
                </div>
                <div class="exercise-week-card">
                    <p class="text-muted mb-md">No exercise featured yet. Your trainer will highlight a weekly movement soon.</p>
                    <a href="exercises.php" class="btn btn-secondary w-full">Browse Exercises &rarr;</a>
                </div>
            <?php endif; ?>
        </section>

        <!-- MIDDLE COLUMN (2fr): Weekly Stats + Active Regime -->
        <div>
            <!-- My Stats Widget -->
            <section class="mb-lg">
                <div class="section-header">
                    <h2 class="section-title">My Stats</h2>
                    <span class="role-pill client">Workouts Completed</span>
                </div>
                <div class="grid-4">
                    <div class="card stats-card">
                        <span class="stats-value"><?= $stats['week']; ?></span>
                        <span class="stats-label">This Week</span>
                    </div>

                    <div class="card stats-card">
                        <span class="stats-value"><?= $stats['month']; ?></span>
                        <span class="stats-label">This Month</span>
                    </div>

                    <div class="card stats-card">
                        <span class="stats-value"><?= $stats['year']; ?></span>
                        <span class="stats-label">This Year</span>
                    </div>

                    <div class="card stats-card">
                        <span class="stats-value"><?= $stats['overall']; ?></span>
                        <span class="stats-label">Overall</span>
                    </div>
                </div>
            </section>

            <!-- Active Regime / Upcoming Sessions -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Active Regime</h2>
                    <a href="my_regime.php" class="btn btn-secondary btn-sm">Full Calendar &rarr;</a>
                </div>

                <?php if ($assignedPlan): ?>
                    <div class="card mb-md card-alt">
                        <span class="role-pill client mb-xs"><?= (int)$assignedPlan['duration_weeks']; ?>-Week Plan</span>
                        <h3 class="card-title mb-xs"><?= htmlspecialchars($assignedPlan['name']); ?></h3>
                        <p class="text-muted"><?= htmlspecialchars($assignedPlan['description']); ?></p>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-md">No active workout plan assigned yet. Your personal trainer will assign your custom regime shortly.</p>
                <?php endif; ?>

                <h3 class="card-title mb-sm fs-1">
                    Next Session
                    <?php if ($nextDate): ?>
                        <small class="text-muted">— <?= htmlspecialchars(date('D, M j, Y', strtotime($nextDate))); ?></small>
                    <?php endif; ?>
                </h3>
                <?php if (!empty($scheduledTasks)): ?>
                    <ul class="task-list mb-md">
                        <?php foreach ($scheduledTasks as $task): ?>
                            <li class="task-item">
                                <div>
                                    <strong><?= htmlspecialchars($task['exercise_name'] ?? $task['group_name'] ?? 'Scheduled Activity'); ?></strong>
                                    <br>
                                    <small class="text-muted"><?= htmlspecialchars(date('D, M j, Y', strtotime($task['activity_date']))); ?></small>
                                </div>
                                <span class="role-pill <?= $task['status'] === 'Completed' ? 'client' : 'pt'; ?>">
                                    <?= htmlspecialchars($task['status']); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="text-muted mb-md">No activities scheduled for this week.</p>
                <?php endif; ?>

                <a href="my_regime.php" class="btn btn-primary w-full">View My Schedule</a>
            </section>
        </div>

        <!-- RIGHT COLUMN (1fr): Recent Blog Posts -->
        <section>
            <div class="section-header">
                <h2 class="section-title">Recent Articles</h2>
                <a href="blog.php" class="btn btn-secondary btn-sm">All &rarr;</a>
            </div>

            <?php if (!empty($recentBlogs)): ?>
                <div style="display: flex; flex-direction: column; gap: var(--space-md);">
                    <?php foreach ($recentBlogs as $blog): ?>
                        <article class="card">
                            <span class="role-pill pt mb-xs">Wellbeing</span>
                            <h3 class="card-title mb-xs fs-115">
                                <?= htmlspecialchars($blog['title']); ?>
                            </h3>
                            <p class="text-muted mb-md fs-09">
                                <?= htmlspecialchars($blog['summary']); ?>
                            </p>
                            <a href="blog.php?id=<?= (int)$blog['post_id']; ?>" class="btn btn-secondary btn-sm">Read Article</a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">No articles published yet.</p>
            <?php endif; ?>
        </section>

    </div>

<?php else: ?>
    <!-- ==================================================================== -->
    <!-- LOGGED-OUT VIEW: The Forma Approach Blog Section                     -->
    <!-- ==================================================================== -->
    <section class="mb-xl">
        <div class="section-header">
            <div>
                <h2 class="section-title">The Forma Approach</h2>
                <p class="text-muted">Train with intent. Recover with purpose. Repeat.</p>
            </div>
            <a href="blog.php" class="btn btn-secondary btn-sm">All Articles &rarr;</a>
        </div>

        <?php if (!empty($recentBlogs)): ?>
            <div class="grid-3">
                <?php foreach ($recentBlogs as $blog): ?>
                    <article class="card">
                        <span class="role-pill pt mb-xs">Wellbeing</span>
                        <h3 class="card-title mb-xs fs-115">
                            <?= htmlspecialchars($blog['title']); ?>
                        </h3>
                        <p class="text-muted mb-md fs-09">
                            <?= htmlspecialchars($blog['summary']); ?>
                        </p>
                        <a href="blog.php?id=<?= (int)$blog['post_id']; ?>" class="btn btn-secondary btn-sm">Read Article</a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php 
require_once 'includes/footer.php'; 
?>
