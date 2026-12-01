<?php
/**
 * workout_plans.php
 * Exercise Plan Management Interface (Admin / PT)
 * Forma Wellbeing - COM6011 Web Application Development
 */

// 1. Enforce Admin Security & Database Connection
require_once 'includes/admin_guard.php';
require_once 'includes/db.php';

$successMsg = '';
$errorMsg   = '';

// ============================================================================
// 1. HANDLE ADMIN CRUD POST ACTIONS (INSERT, UPDATE, DELETE, ADD ACTIVITY)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // A. INSERT NEW EXERCISE PLAN
    if ($action === 'add_plan') {
        $name          = trim($_POST['name'] ?? '');
        $description   = trim($_POST['description'] ?? '');
        $durationWeeks = (int)($_POST['duration_weeks'] ?? 4);
        $authorId      = (int)$_SESSION['user_id']; // live table has user_id NOT NULL, no default

        if (!empty($name) && $durationWeeks > 0) {
            try {
                $stmtAdd = $pdo->prepare("
                    INSERT INTO Exercise_Plan (name, description, user_id, duration_weeks, date_created, active)
                    VALUES (:name, :description, :user_id, :duration_weeks, CURDATE(), 1)
                ");
                $stmtAdd->execute([
                    'name'           => $name,
                    'description'    => $description,
                    'user_id'        => $authorId,
                    'duration_weeks' => $durationWeeks
                ]);
                $successMsg = "New exercise plan '" . htmlspecialchars($name) . "' created successfully!";
            } catch (PDOException $e) {
                error_log("Add Plan Error: " . $e->getMessage());
                $errorMsg = "Failed to create new exercise plan.";
            }
        } else {
            $errorMsg = "Please provide a valid plan name and duration.";
        }
    }

    // B. UPDATE EXISTING EXERCISE PLAN
    if ($action === 'edit_plan') {
        $planId        = (int)($_POST['plan_id'] ?? 0);
        $name          = trim($_POST['name'] ?? '');
        $description   = trim($_POST['description'] ?? '');
        $durationWeeks = (int)($_POST['duration_weeks'] ?? 4);

        if ($planId > 0 && !empty($name) && $durationWeeks > 0) {
            try {
                $stmtEdit = $pdo->prepare("
                    UPDATE Exercise_Plan
                    SET name = :name, description = :description, duration_weeks = :duration_weeks
                    WHERE plan_id = :plan_id
                ");
                $stmtEdit->execute([
                    'name'           => $name,
                    'description'    => $description,
                    'duration_weeks' => $durationWeeks,
                    'plan_id'        => $planId
                ]);
                $successMsg = "Exercise plan updated successfully!";
            } catch (PDOException $e) {
                error_log("Edit Plan Error: " . $e->getMessage());
                $errorMsg = "Failed to update exercise plan details.";
            }
        } else {
            $errorMsg = "Invalid update parameters provided.";
        }
    }

    // C. DELETE (SOFT DELETE) EXERCISE PLAN
    if ($action === 'delete_plan') {
        $planId = (int)($_POST['plan_id'] ?? 0);

        if ($planId > 0) {
            try {
                $stmtDelete = $pdo->prepare("UPDATE Exercise_Plan SET active = 0 WHERE plan_id = :plan_id");
                $stmtDelete->execute(['plan_id' => $planId]);
                $successMsg = "Exercise plan deactivated successfully.";
            } catch (PDOException $e) {
                error_log("Delete Plan Error: " . $e->getMessage());
                $errorMsg = "Unable to deactivate plan.";
            }
        }
    }

    // D. ADD ACTIVITY SESSION TO A PLAN (INSERT INTO Plan_Activity)
    if ($action === 'add_activity') {
        $planId     = (int)($_POST['plan_id'] ?? 0);
        $weekNumber = (int)($_POST['week_number'] ?? 1);
        $dayNumber  = (int)($_POST['day_number'] ?? 1);
        $itemType   = $_POST['item_type'] ?? 'group';
        $itemId     = (int)($_POST['item_id'] ?? 0);

        if ($planId > 0 && $itemId > 0) {
            $exerciseId = ($itemType === 'exercise') ? $itemId : null;
            $groupId    = ($itemType === 'group') ? $itemId : null;

            try {
                $stmtAddAct = $pdo->prepare("
                    INSERT INTO Plan_Activity (plan_id, week_number, day_number, exercise_id, group_id)
                    VALUES (:plan_id, :week_number, :day_number, :exercise_id, :group_id)
                ");
                $stmtAddAct->execute([
                    'plan_id'     => $planId,
                    'week_number' => $weekNumber,
                    'day_number'  => $dayNumber,
                    'exercise_id' => $exerciseId,
                    'group_id'    => $groupId
                ]);
                $successMsg = "Activity added to Week {$weekNumber}, Day {$dayNumber}!";
            } catch (PDOException $e) {
                error_log("Add Plan Activity Error: " . $e->getMessage());
                $errorMsg = "Failed to add activity to plan.";
            }
        } else {
            $errorMsg = "Please select a valid exercise or routine group.";
        }
    }
}

// ============================================================================
// 2. FETCH PLANS AND ASSOCIATED ACTIVITIES (SELECT)
// ============================================================================
try {
    // Fetch All Active Plans with author name (live table has user_id column)
    $stmtPlans = $pdo->query("
        SELECT ep.plan_id, ep.name AS plan_name, ep.description, ep.duration_weeks, ep.date_created,
               u.first_name AS author_first, u.last_name AS author_last
        FROM Exercise_Plan ep
        JOIN User u ON ep.user_id = u.user_id
        WHERE ep.active = 1
        ORDER BY ep.date_created DESC
    ");
    $plans = $stmtPlans->fetchAll();

    // Fetch Plan Activities mapped by plan_id
    $stmtActivities = $pdo->query("
        SELECT 
            pa.plan_activity_id,
            pa.plan_id,
            pa.week_number,
            `pa`.`day_number`,
            `ed`.`name` AS exercise_name,
            `eg`.`name` AS group_name
        FROM Plan_Activity pa
        LEFT JOIN Exercise_Detail ed ON pa.exercise_id = ed.exercise_id
        LEFT JOIN Exercise_Group eg ON `pa`.`group_id` = `eg`.`group_id`
        ORDER BY pa.plan_id, pa.week_number, `pa`.`day_number`
    ");
    $rawActivities = $stmtActivities->fetchAll();

    $planActivities = [];
    foreach ($rawActivities as $act) {
        $planActivities[$act['plan_id']][] = $act;
    }

    // Fetch Exercises and Groups for dropdown options
    $stmtExList = $pdo->query("SELECT exercise_id, name, muscle_group FROM Exercise_Detail WHERE active = 1 ORDER BY name ASC");
    $exerciseOptions = $stmtExList->fetchAll();

    $stmtGrList = $pdo->query("SELECT group_id, name FROM Exercise_Group WHERE active = 1 ORDER BY name ASC");
    $groupOptions = $stmtGrList->fetchAll();

} catch (PDOException $e) {
    error_log("Workout Plans Load Error: " . $e->getMessage());
    $errorMsg = "Unable to load exercise plans catalog.";
    $plans = [];
    $planActivities = [];
}

$pageTitle = "Workout Plans";
require_once 'includes/header.php';
?>

<!-- Page Intro -->
<div class="page-intro">
    <h1>Workout Plans & Program Templates</h1>
    <p>Design structured training programs, schedule weekly workout sessions, and assign them to clients.</p>
</div>

<?php if (!empty($successMsg)): ?>
    <div class="card mb-lg alert-success">
        <?= htmlspecialchars($successMsg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($errorMsg)): ?>
    <div class="error-message"><?= htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>

<!-- CREATE NEW EXERCISE PLAN FORM (INSERT) -->
<section class="card mb-xl card-accent">
    <div class="card-header">
        <h2 class="card-title">+ Create New Exercise Plan Template</h2>
        <span class="role-pill pt">PT Control</span>
    </div>

    <form action="workout_plans.php" method="POST">
        <input type="hidden" name="action" value="add_plan">
        
        <div class="grid-2 mb-md">
            <div class="form-group mb-0">
                <label for="name">Program Name *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Hypertrophy & Conditioning Phase 1" required>
            </div>

            <div class="form-group mb-0">
                <label for="duration_weeks">Program Duration (Weeks) *</label>
                <input type="number" id="duration_weeks" name="duration_weeks" class="form-control" value="4" min="1" max="52" required>
            </div>
        </div>

        <div class="form-group">
            <label for="description">Program Overview & Objectives</label>
            <textarea id="description" name="description" class="form-control" rows="3" placeholder="Describe target goals, training volume, and recommended client experience level..."></textarea>
        </div>

        <button type="submit" class="btn btn-primary">+ Save Program Template</button>
    </form>
</section>

<!-- ACTIVE EXERCISE PLANS CATALOG -->
<section class="mb-xl">
    <div class="section-header">
        <h2 class="section-title">Active Program Templates (<?= count($plans); ?>)</h2>
    </div>

    <?php if (!empty($plans)): ?>
        <div class="grid-2 align-start">
            <?php foreach ($plans as $plan): ?>
                <?php $pId = (int)$plan['plan_id']; ?>
                <article class="card">
                    <div class="section-header section-header-plain">
                        <span class="role-pill client"><?= (int)$plan['duration_weeks']; ?> Weeks Duration</span>
                        <small class="text-muted">Author: <?= htmlspecialchars($plan['author_first'] . ' ' . $plan['author_last']); ?> &middot; Created: <?= htmlspecialchars(date('M j, Y', strtotime($plan['date_created']))); ?></small>
                    </div>

                    <h3 class="card-title mb-xs fs-13">
                        <?= htmlspecialchars($plan['name']); ?>
                    </h3>

                    <p class="text-muted mb-md fs-09">
                        <?= htmlspecialchars($plan['description'] ?? ''); ?>
                    </p>

                    <!-- Scheduled Program Activities Breakdown -->
                    <div class="card mb-md card-alt p-1">
                        <h4 class="text-brand fs-095 mb-sm">
                            Program Schedule Breakdown
                        </h4>

                        <?php if (!empty($planActivities[$pId])): ?>
                            <ul class="schedule-list">
                                <?php foreach ($planActivities[$pId] as $act): ?>
                                    <li class="schedule-item">
                                        <span>
                                            <strong>W<?= (int)$act['week_number']; ?>, Day <?= (int)$act['day_number']; ?>:</strong> 
                                            <?= htmlspecialchars($act['group_name'] ?? $act['exercise_name'] ?? 'Scheduled Activity'); ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="text-muted m-0 fs-085">No sessions added to this plan schedule yet.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Add Activity Session Form to this Plan -->
                    <details class="mb-md">
                        <summary class="btn btn-secondary btn-sm summary-btn inline-block">+ Add Session to Plan</summary>
                        <form action="workout_plans.php" method="POST" class="inline-panel mt-1">
                            <input type="hidden" name="action" value="add_activity">
                            <input type="hidden" name="plan_id" value="<?= $pId; ?>">

                            <div class="grid-2 mb-sm">
                                <div class="form-group mb-0">
                                    <label>Week #</label>
                                    <input type="number" name="week_number" class="form-control" value="1" min="1" max="<?= (int)$plan['duration_weeks']; ?>" required>
                                </div>
                                <div class="form-group mb-0">
                                    <label>Day # (1-7)</label>
                                    <input type="number" name="day_number" class="form-control" value="1" min="1" max="7" required>
                                </div>
                            </div>

                            <div class="form-group mb-sm">
                                <label>Activity Type</label>
                                <select name="item_type" class="form-control" onchange="togglePlanItemType(this, <?= $pId; ?>)">
                                    <option value="group">Exercise Routine Group</option>
                                    <option value="exercise">Single Exercise Movement</option>
                                </select>
                            </div>

                            <div class="form-group mb-md" id="group_select_<?= $pId; ?>">
                                <label>Select Routine Group</label>
                                <select name="item_id" class="form-control">
                                    <?php foreach ($groupOptions as $gOpt): ?>
                                        <option value="<?= (int)$gOpt['group_id']; ?>"><?= htmlspecialchars($gOpt['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group mb-md hidden" id="exercise_select_<?= $pId; ?>">
                                <label>Select Exercise</label>
                                <select name="item_id" class="form-control" disabled>
                                    <?php foreach ($exerciseOptions as $eOpt): ?>
                                        <option value="<?= (int)$eOpt['exercise_id']; ?>"><?= htmlspecialchars($eOpt['name']); ?> (<?= htmlspecialchars($eOpt['muscle_group']); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-primary btn-sm w-full">Save Session to Plan</button>
                        </form>
                    </details>

                    <!-- Admin Edit / Delete Actions -->
                    <div class="card-footer">
                        <details style="width: 100%;">
                            <summary class="btn btn-secondary btn-sm summary-btn inline-block">Edit Template</summary>
                            <form action="workout_plans.php" method="POST" class="inline-panel mt-1">
                                <input type="hidden" name="action" value="edit_plan">
                                <input type="hidden" name="plan_id" value="<?= $pId; ?>">

                                <div class="form-group">
                                    <label>Program Name</label>
                                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($plan['name']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Duration (Weeks)</label>
                                    <input type="number" name="duration_weeks" class="form-control" value="<?= (int)$plan['duration_weeks']; ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Description</label>
                                    <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($plan['description'] ?? ''); ?></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm w-full">Save Template Edits</button>
                            </form>
                        </details>

                        <form action="workout_plans.php" method="POST" onsubmit="return confirm('Deactivate this exercise plan template?');">
                            <input type="hidden" name="action" value="delete_plan">
                            <input type="hidden" name="plan_id" value="<?= $pId; ?>">
                            <button type="submit" class="btn btn-secondary btn-sm btn-danger">Deactivate</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted">No active exercise plan templates found.</p>
    <?php endif; ?>
</section>

<!-- Toggle Script for Activity Dropdowns -->
<script>
function togglePlanItemType(selectElem, planId) {
    const grDiv = document.getElementById('group_select_' + planId);
    const exDiv = document.getElementById('exercise_select_' + planId);
    const grSelect = grDiv.querySelector('select');
    const exSelect = exDiv.querySelector('select');

    if (selectElem.value === 'exercise') {
        grDiv['style'].display = 'none';
        grSelect.disabled = true;
        exDiv['style'].display = 'block';
        exSelect.disabled = false;
    } else {
        exDiv['style'].display = 'none';
        exSelect.disabled = true;
        grDiv['style'].display = 'block';
        grSelect.disabled = false;
    }
}
</script>

<?php 
require_once 'includes/footer.php'; 
?>