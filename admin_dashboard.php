<?php
/**
 * admin_dashboard.php
 * Personal Trainer / Administrator Portal Overview
 * Forma Wellbeing - COM6011 Web Application Development
 */

require_once 'includes/admin_guard.php';
require_once 'includes/db.php';

try {
    $stmtClients = $pdo->prepare("SELECT COUNT(*) AS total FROM User WHERE role = 'CLIENT' AND active = 1");
    $stmtClients->execute();
    $totalClients = $stmtClients->fetch()['total'] ?? 0;

    $stmtPlans = $pdo->prepare("SELECT COUNT(*) AS total FROM Exercise_Plan WHERE active = 1");
    $stmtPlans->execute();
    $totalPlans = $stmtPlans->fetch()['total'] ?? 0;

    $stmtAssignments = $pdo->prepare("SELECT COUNT(*) AS total FROM Plan_Assignment WHERE active = 1");
    $stmtAssignments->execute();
    $totalAssignments = $stmtAssignments->fetch()['total'] ?? 0;

    $stmtBlogs = $pdo->prepare("SELECT COUNT(*) AS total FROM Blog_Post WHERE status = 'Published'");
    $stmtBlogs->execute();
    $totalBlogs = $stmtBlogs->fetch()['total'] ?? 0;

    $stmtRecentAssignments = $pdo->prepare("
        SELECT 
            pa.assignment_id,
            pa.date_assigned,
            pa.start_date,
            u.first_name AS client_first,
            u.last_name AS client_last,
            u.email AS client_email,
            ep.name AS plan_name,
            ep.duration_weeks
        FROM Plan_Assignment pa
        JOIN User u ON pa.user_id = u.user_id
        JOIN Exercise_Plan ep ON pa.plan_id = ep.plan_id
        WHERE pa.active = 1
        ORDER BY pa.date_assigned DESC
        LIMIT 5
    ");
    $stmtRecentAssignments->execute();
    $recentAssignments = $stmtRecentAssignments->fetchAll();

} catch (PDOException $e) {
    error_log("Admin Dashboard Query Error: " . $e->getMessage());
    $dbError = "Unable to fetch dashboard overview metrics.";
}

$pageTitle = "Admin Dashboard";
require_once 'includes/header.php';
?>

<div class="page-intro">
    <h1>Administrator Portal</h1>
    <p>Welcome back, <?= htmlspecialchars($_SESSION['first_name']); ?>. Manage client plans, exercise library, and wellbeing content.</p>
</div>

<?php if (isset($dbError)): ?>
    <div class="error-message"><?= htmlspecialchars($dbError); ?></div>
<?php endif; ?>

<!-- Overview Statistics Grid -->
<section class="grid-4 mb-xl">
    <div class="card stats-card">
        <span class="stats-value"><?= htmlspecialchars($totalClients); ?></span>
        <span class="stats-label">Active Clients</span>
    </div>

    <div class="card stats-card">
        <span class="stats-value"><?= htmlspecialchars($totalPlans); ?></span>
        <span class="stats-label">Workout Plans</span>
    </div>

    <div class="card stats-card">
        <span class="stats-value"><?= htmlspecialchars($totalAssignments); ?></span>
        <span class="stats-label">Active Assignments</span>
    </div>

    <div class="card stats-card">
        <span class="stats-value"><?= htmlspecialchars($totalBlogs); ?></span>
        <span class="stats-label">Published Articles</span>
    </div>
</section>

<!-- Quick Action Cards Grid -->
<section class="mb-xl">
    <h2 class="section-title mb-md">Quick Actions</h2>
    <div class="grid-3">
        <div class="card">
            <h3 class="card-title mb-xs">Workout Plans</h3>
            <p class="text-muted mb-md fs-095">
                Create new structured exercise templates, configure exercise groupings, or modify active routines.
            </p>
            <a href="workout_plans.php" class="btn btn-primary btn-sm">Manage Plans &rarr;</a>
        </div>

        <div class="card">
            <h3 class="card-title mb-xs">Assign to Client</h3>
            <p class="text-muted mb-md fs-095">
                Assign exercise plan templates to specific client accounts and set start dates for active schedules.
            </p>
            <a href="assign_plan.php" class="btn btn-primary btn-sm">Assign Plan &rarr;</a>
        </div>

        <div class="card">
            <h3 class="card-title mb-xs">Exercise Library</h3>
            <p class="text-muted mb-md fs-095">
                Add new exercises, update movement instructions, set target muscle groups, or manage existing movements.
            </p>
            <a href="exercises.php" class="btn btn-primary btn-sm">View Library &rarr;</a>
        </div>
    </div>
</section>

<!-- Recent Plan Assignments Table -->
<section class="card">
    <div class="card-header">
        <h3 class="card-title">Recent Client Plan Assignments</h3>
        <a href="assign_plan.php" class="btn btn-secondary btn-sm">+ Assign New Plan</a>
    </div>

    <?php if (!empty($recentAssignments)): ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Client Name</th>
                        <th>Assigned Plan</th>
                        <th>Difficulty</th>
                        <th>Date Assigned</th>
                        <th>Start Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentAssignments as $assignment): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($assignment['client_first'] . ' ' . $assignment['client_last']); ?></strong>
                                <br>
                                <small class="text-muted"><?= htmlspecialchars($assignment['client_email']); ?></small>
                            </td>
                            <td><?= htmlspecialchars($assignment['plan_name']); ?></td>
                            <td>
                                <span class="role-pill client"><?= (int)$assignment['duration_weeks']; ?> Weeks</span>
                            </td>
                            <td class="text-muted"><?= htmlspecialchars(date('M j, Y', strtotime($assignment['date_assigned']))); ?></td>
                            <td class="text-muted"><?= htmlspecialchars(date('M j, Y', strtotime($assignment['start_date']))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="text-muted">No active plan assignments found.</p>
    <?php endif; ?>
</section>

<?php 
require_once 'includes/footer.php'; 
?>