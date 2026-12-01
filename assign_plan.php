<?php
/**
 * assign_plan.php
 * Admin Interface: Assign Exercise Plans to Clients
 * Forma Wellbeing - COM6011 Web Application Development
 */

require_once 'includes/admin_guard.php';
require_once 'includes/db.php';

$successMsg = '';
$errorMsg   = '';

// Handle Plan Assignment Form Submission (INSERT)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientId  = (int)($_POST['user_id'] ?? 0);
    $planId    = (int)($_POST['plan_id'] ?? 0);
    $startDate = $_POST['start_date'] ?? '';

    if ($clientId > 0 && $planId > 0 && !empty($startDate)) {
        try {
            $pdo->beginTransaction();

            // Deactivate previous active plan assignments for this client
            $stmtDeactivate = $pdo->prepare("UPDATE Plan_Assignment SET active = 0 WHERE user_id = :user_id");
            $stmtDeactivate->execute(['user_id' => $clientId]);

            // Insert new Plan_Assignment
            $stmtAssign = $pdo->prepare("
                INSERT INTO Plan_Assignment (plan_id, user_id, date_assigned, start_date, active)
                VALUES (:plan_id, :user_id, CURDATE(), :start_date, 1)
            ");
            $stmtAssign->execute([
                'plan_id'    => $planId,
                'user_id'    => $clientId,
                'start_date' => $startDate
            ]);

            // ---------------------------------------------------------------
            // Generate the client's Scheduled_Activity rows from Plan_Activity
            // so the assigned plan actually appears on their calendar.
            // ---------------------------------------------------------------

            // 1. Ensure the client has a Workout_Calendar
            $stmtCal = $pdo->prepare("SELECT calendar_id FROM Workout_Calendar WHERE user_id = :user_id LIMIT 1");
            $stmtCal->execute(['user_id' => $clientId]);
            $calendar = $stmtCal->fetch();

            if ($calendar) {
                $calendarId = (int)$calendar['calendar_id'];
            } else {
                $stmtNewCal = $pdo->prepare("INSERT INTO Workout_Calendar (user_id, created_date) VALUES (:user_id, CURDATE())");
                $stmtNewCal->execute(['user_id' => $clientId]);
                $calendarId = (int)$pdo->lastInsertId();
            }

            // 2. Pull the plan's scheduled sessions
            $stmtPlanActs = $pdo->prepare("
                SELECT week_number, day_number, exercise_id, group_id
                FROM Plan_Activity
                WHERE plan_id = :plan_id
            ");
            $stmtPlanActs->execute(['plan_id' => $planId]);
            $planActivities = $stmtPlanActs->fetchAll();

            // 3. Insert a Scheduled_Activity for each, offset from start_date
            if (!empty($planActivities)) {
                $start = new DateTime($startDate);
                $stmtAddAct = $pdo->prepare("
                    INSERT INTO Scheduled_Activity (calendar_id, activity_date, exercise_id, group_id, status)
                    VALUES (:calendar_id, :activity_date, :exercise_id, :group_id, 'Planned')
                ");

                foreach ($planActivities as $pa) {
                    // Week 1 = start week; day_number 1-7 = offset within that week
                    $offsetDays = ((int)$pa['week_number'] - 1) * 7 + ((int)$pa['day_number'] - 1);
                    $actDate = (clone $start)->modify("+{$offsetDays} days")->format('Y-m-d');

                    $stmtAddAct->execute([
                        'calendar_id'   => $calendarId,
                        'activity_date' => $actDate,
                        'exercise_id'   => $pa['exercise_id'],
                        'group_id'      => $pa['group_id']
                    ]);
                }
            }

            $pdo->commit();

            $count = count($planActivities);
            $successMsg = "Exercise plan assigned to client" . ($count > 0 ? " ({$count} sessions added to their calendar)." : " — note: this plan has no scheduled sessions yet.");
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log("Assign Plan Error: " . $e->getMessage());
            $errorMsg = "Failed to assign plan to client.";
        }
    } else {
        $errorMsg = "Please select a client, an exercise plan, and a valid start date.";
    }
}

// Fetch Active Clients & Plans for Dropdowns
try {
    $stmtClients = $pdo->query("SELECT user_id, first_name, last_name, email FROM User WHERE role = 'CLIENT' AND active = 1 ORDER BY first_name ASC");
    $clients = $stmtClients->fetchAll();

    $stmtPlans = $pdo->query("SELECT plan_id, name, duration_weeks FROM Exercise_Plan WHERE active = 1 ORDER BY name ASC");
    $plans = $stmtPlans->fetchAll();

    // Fetch Recent Plan Assignments with Client and Plan details
    $stmtHistory = $pdo->query("
        SELECT 
            pa.assignment_id,
            pa.date_assigned,
            pa.start_date,
            pa.active,
            u.first_name,
            u.last_name,
            u.email,
            ep.name AS plan_name
        FROM Plan_Assignment pa
        JOIN User u ON pa.user_id = u.user_id
        JOIN Exercise_Plan ep ON pa.plan_id = ep.plan_id
        ORDER BY pa.date_assigned DESC
    ");
    $assignmentHistory = $stmtHistory->fetchAll();

} catch (PDOException $e) {
    error_log("Assign Plan Fetch Error: " . $e->getMessage());
    $errorMsg = "Unable to load client and plan selection options.";
    $clients = [];
    $plans   = [];
    $assignmentHistory = [];
}

$pageTitle = "Assign Plan";
require_once 'includes/header.php';
?>

<div class="page-intro">
    <h1>Assign Exercise Plan</h1>
    <p>Select a client account, choose an exercise plan template, and configure active schedule dates.</p>
</div>

<?php if (!empty($successMsg)): ?>
    <div class="card mb-lg alert-success">
        <?= htmlspecialchars($successMsg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($errorMsg)): ?>
    <div class="error-message"><?= htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>

<!-- Plan Assignment Form Card -->
<section class="card mb-xl card-accent">
    <div class="card-header">
        <h2 class="card-title">+ Assign New Plan</h2>
        <span class="role-pill pt">PT Control</span>
    </div>

    <form action="assign_plan.php" method="POST">
        <div class="grid-3 mb-md">
            <div class="form-group mb-0">
                <label for="user_id">Select Client *</label>
                <select name="user_id" id="user_id" class="form-control" required>
                    <option value="">-- Choose Client --</option>
                    <?php foreach ($clients as $c): ?>
                        <option value="<?= (int)$c['user_id']; ?>">
                            <?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name']); ?> (<?= htmlspecialchars($c['email']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="plan_id">Select Exercise Plan *</label>
                <select name="plan_id" id="plan_id" class="form-control" required>
                    <option value="">-- Choose Plan Template --</option>
                    <?php foreach ($plans as $p): ?>
                        <option value="<?= (int)$p['plan_id']; ?>">
                            <?= htmlspecialchars($p['name']); ?> (<?= (int)$p['duration_weeks']; ?> Weeks)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="start_date">Regime Start Date *</label>
                <input type="date" id="start_date" name="start_date" class="form-control" value="<?= date('Y-m-d'); ?>" required>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">+ Assign Plan to Client</button>
    </form>
</section>

<!-- Assignment History Table -->
<section class="card">
    <div class="card-header">
        <h3 class="card-title">Client Assignment History</h3>
    </div>

    <?php if (!empty($assignmentHistory)): ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Assigned Plan</th>
                        <th>Date Assigned</th>
                        <th>Start Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignmentHistory as $h): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($h['first_name'] . ' ' . $h['last_name']); ?></strong>
                                <br>
                                <small class="text-muted"><?= htmlspecialchars($h['email']); ?></small>
                            </td>
                            <td><?= htmlspecialchars($h['plan_name']); ?></td>
                            <td class="text-muted"><?= htmlspecialchars(date('M j, Y', strtotime($h['date_assigned']))); ?></td>
                            <td class="text-muted"><?= htmlspecialchars(date('M j, Y', strtotime($h['start_date']))); ?></td>
                            <td>
                                <span class="role-pill <?= $h['active'] ? 'client' : 'pt'; ?>">
                                    <?= $h['active'] ? 'Active' : 'Archived'; ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php 
require_once 'includes/footer.php'; 
?>