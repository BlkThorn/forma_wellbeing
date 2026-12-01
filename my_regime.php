<?php
/**
 * my_regime.php
 * Client Interactive Workout Regime & Self-Scheduling Calendar
 * Forma Wellbeing - COM6011 Web Application Development
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Restrict access to logged-in users
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php?error=unauthorized");
    exit;
}

require_once 'includes/db.php';
$userId = $_SESSION['user_id'];
$successMsg = '';
$errorMsg   = '';

// ============================================================================
// 1. ENSURE USER HAS A WORKOUT CALENDAR & HANDLE CLIENT SELF-SCHEDULING (INSERT)
// ============================================================================
try {
    // Check if user has an active Workout_Calendar row
    $stmtCal = $pdo->prepare("SELECT calendar_id FROM Workout_Calendar WHERE user_id = :user_id LIMIT 1");
    $stmtCal->execute(['user_id' => $userId]);
    $calendar = $stmtCal->fetch();

    // If no calendar exists yet, create one automatically
    if (!$calendar) {
        $stmtCreateCal = $pdo->prepare("INSERT INTO Workout_Calendar (user_id, created_date) VALUES (:user_id, CURDATE())");
        $stmtCreateCal->execute(['user_id' => $userId]);
        $calendarId = $pdo->lastInsertId();
    } else {
        $calendarId = $calendar['calendar_id'];
    }

    // Handle Client Self-Scheduling Form Submission (INSERT)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'schedule_activity') {
        $itemType     = $_POST['item_type'] ?? 'exercise'; // 'exercise' or 'group'
        $itemId       = (int)($_POST['item_id'] ?? 0);
        $activityDate = $_POST['activity_date'] ?? '';

        if ($itemId > 0 && !empty($activityDate)) {
            $exerciseId = ($itemType === 'exercise') ? $itemId : null;
            $groupId    = ($itemType === 'group') ? $itemId : null;

            $stmtAddAct = $pdo->prepare("
                INSERT INTO Scheduled_Activity (calendar_id, activity_date, exercise_id, group_id, status) 
                VALUES (:calendar_id, :activity_date, :exercise_id, :group_id, 'Planned')
            ");
            $stmtAddAct->execute([
                'calendar_id'   => $calendarId,
                'activity_date' => $activityDate,
                'exercise_id'   => $exerciseId,
                'group_id'      => $groupId
            ]);

            $successMsg = "New workout scheduled successfully for " . htmlspecialchars(date('M j, Y', strtotime($activityDate))) . "!";
        } else {
            $errorMsg = "Please select a valid exercise/routine and date.";
        }
    }

} catch (PDOException $e) {
    error_log("Calendar Setup/Insert Error: " . $e->getMessage());
    $errorMsg = "Unable to process schedule request.";
}

// ============================================================================
// 2. FETCH ASSIGNED PLAN, SCHEDULED ACTIVITIES & DROPDOWN OPTIONS
// ============================================================================
// Initialize defaults so the page still renders even if one query fails
$assignedPlan    = null;
$activities      = [];
$exerciseOptions = [];
$groupOptions    = [];
$totalCount      = 0;
$completedCount  = 0;
$pendingCount    = 0;

// --- 2a. Fetch Active Assigned Plan Details ---
// FIXED: Exercise_Plan has no difficulty_level column (difficulty lives on
// Exercise_Detail); select duration_weeks instead to avoid a PDO exception.
try {
    $stmtPlan = $pdo->prepare("
        SELECT ep.name AS plan_name, ep.description, ep.duration_weeks, pa.start_date, pa.date_assigned
        FROM Plan_Assignment pa
        JOIN Exercise_Plan ep ON pa.plan_id = ep.plan_id
        WHERE pa.user_id = :user_id AND pa.active = 1
        ORDER BY pa.date_assigned DESC
        LIMIT 1
    ");
    $stmtPlan->execute(['user_id' => $userId]);
    $assignedPlan = $stmtPlan->fetch() ?: null;
} catch (PDOException $e) {
    error_log("Assigned Plan Load Error: " . $e->getMessage());
    $errorMsg = "Unable to load your assigned plan at this time.";
}

// --- 2b. Fetch Weekly Scheduled Activities ---
try {
    $stmtSchedule = $pdo->prepare("
        SELECT 
            sa.activity_id,
            sa.activity_date,
            sa.status,
            ed.name AS exercise_name,
            ed.muscle_group,
            ed.equipment,
            ed.instructions,
            eg.name AS group_name
        FROM Scheduled_Activity sa
        JOIN Workout_Calendar wc ON sa.calendar_id = wc.calendar_id
        LEFT JOIN Exercise_Detail ed ON sa.exercise_id = ed.exercise_id
        LEFT JOIN Exercise_Group eg ON sa.group_id = eg.group_id
        WHERE wc.user_id = :user_id
        ORDER BY sa.activity_date ASC
    ");
    $stmtSchedule->execute(['user_id' => $userId]);
    $activities = $stmtSchedule->fetchAll();

    // Group activities by their calendar date (Y-m-d) for the calendar view
    $activitiesByDate = [];
    foreach ($activities as $a) {
        $activitiesByDate[$a['activity_date']][] = $a;
    }

    // Compute Progress Metrics
    $totalCount = count($activities);
    foreach ($activities as $act) {
        if ($act['status'] === 'Completed') {
            $completedCount++;
        } else {
            $pendingCount++;
        }
    }
} catch (PDOException $e) {
    error_log("Schedule Load Error: " . $e->getMessage());
    $errorMsg = "Unable to load your regime schedule at this time.";
}

// --- 2c. Fetch Library Options for Client Dropdowns ---
// Isolated in its own try-catch so the dropdowns always populate correctly,
// even if the plan or schedule queries above fail.
try {
    $stmtExList = $pdo->query("SELECT exercise_id, name, muscle_group FROM Exercise_Detail WHERE active = 1 ORDER BY name ASC");
    $exerciseOptions = $stmtExList->fetchAll();

    $stmtGrList = $pdo->query("SELECT group_id, name FROM Exercise_Group WHERE active = 1 ORDER BY name ASC");
    $groupOptions = $stmtGrList->fetchAll();
} catch (PDOException $e) {
    error_log("Dropdown Options Load Error: " . $e->getMessage());
    $errorMsg = "Unable to load the exercise library for scheduling.";
}

// ============================================================================
// 3. CALENDAR MONTH STATE (for the monthly grid view)
// ============================================================================
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$year  = isset($_GET['year'])  ? (int)$_GET['year']  : (int)date('Y');

// Clamp / roll the month within valid bounds
if ($month < 1)  { $month = 12; $year--; }
if ($month > 12) { $month = 1;  $year++; }

$firstOfMonth   = new DateTime(sprintf('%04d-%02d-01', $year, $month));
$daysInMonth    = (int)$firstOfMonth->format('t');
$startWeekday   = (int)$firstOfMonth->format('N'); // 1 (Mon) - 7 (Sun)
$monthLabel     = $firstOfMonth->format('F Y');
$todayStr       = date('Y-m-d');

// Previous / next month links
$prevMonth = $month - 1; $prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }
$nextMonth = $month + 1; $nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

$pageTitle = "My Regime";
require_once 'includes/header.php';
?>

<!-- Page Introduction -->
<div class="page-intro">
    <h1>My Training Regime</h1>
    <p>Track your assigned workouts, schedule new exercises, and mark completed sessions.</p>
</div>

<?php if (!empty($successMsg)): ?>
    <div class="card mb-lg alert-success">
        <?= htmlspecialchars($successMsg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($errorMsg)): ?>
    <div class="error-message"><?= htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>

<!-- Scheduled Activities Calendar (now the primary/top section) -->
<section class="mb-xl">
    <div class="section-header">
        <h2 class="section-title">Workout Calendar (<?= $totalCount; ?> scheduled)</h2>
    </div>

    <div class="card">
        <!-- Month navigation -->
        <div class="calendar-nav">
            <a href="my_regime.php?month=<?= $prevMonth; ?>&year=<?= $prevYear; ?>" class="btn btn-secondary btn-sm">&larr; Prev</a>
            <span class="cal-month-label"><?= htmlspecialchars($monthLabel); ?></span>
            <a href="my_regime.php?month=<?= $nextMonth; ?>&year=<?= $nextYear; ?>" class="btn btn-secondary btn-sm">Next &rarr;</a>
        </div>

        <!-- Weekday headers -->
        <div class="calendar-grid">
            <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $wd): ?>
                <div class="cal-weekday"><?= $wd; ?></div>
            <?php endforeach; ?>

            <!-- Leading blank days before the 1st of the month -->
            <?php for ($i = 1; $i < $startWeekday; $i++): ?>
                <div class="cal-day cal-outside"></div>
            <?php endfor; ?>

            <!-- Actual days of the month -->
            <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                <?php
                    $dateStr  = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    $dayActs  = $activitiesByDate[$dateStr] ?? [];
                    $isToday  = ($dateStr === $todayStr);
                ?>
                <div class="cal-day <?= $isToday ? 'cal-today' : ''; ?>">
                    <span class="cal-day-num"><?= $day; ?></span>

                    <?php foreach ($dayActs as $act): ?>
                        <?php
                            $isCompleted  = ($act['status'] === 'Completed');
                            $activityName = $act['exercise_name'] ?? $act['group_name'] ?? 'Scheduled Activity';
                        ?>
                        <div class="cal-event <?= $isCompleted ? 'is-completed' : ''; ?>" 
                             title="<?= htmlspecialchars($activityName); ?> (<?= htmlspecialchars($act['status']); ?>)">
                            <span class="cal-event-name"><?= htmlspecialchars($activityName); ?></span>
                            <span class="cal-event-status"><?= htmlspecialchars($act['status']); ?></span>
                            <button
                                type="button"
                                class="btn <?= $isCompleted ? 'btn-secondary' : 'btn-primary'; ?> btn-sm toggle-status-btn w-full mt-05"
                                data-activity-id="<?= (int)$act['activity_id']; ?>"
                                data-current-status="<?= htmlspecialchars($act['status']); ?>"
                            >
                                <?= $isCompleted ? '✓ Done' : 'Complete'; ?>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endfor; ?>
        </div>

        <?php if (empty($activities)): ?>
            <p class="text-muted text-center" style="margin-top: var(--space-lg);">
                No workouts scheduled yet. Use the form below to add your first session.
            </p>
        <?php endif; ?>
    </div>
</section>

<!-- Assigned Plan Overview Header -->
<section class="card mb-xl">
    <div class="card-header mb-sm">
        <div>
            <span class="role-pill client mb-xs">
                <?= $assignedPlan ? (int)$assignedPlan['duration_weeks'] . '-Week' : 'Custom'; ?> Regime
            </span>
            <h2 class="card-title fs-15">
                <?= htmlspecialchars($assignedPlan['plan_name'] ?? 'Personalized Fitness Plan'); ?>
            </h2>
        </div>
        <?php if (isset($assignedPlan['date_assigned'])): ?>
            <small class="text-muted">
                Assigned: <?= htmlspecialchars(date('M j, Y', strtotime($assignedPlan['date_assigned']))); ?>
            </small>
        <?php endif; ?>
    </div>
    <p class="text-muted">
        <?= htmlspecialchars($assignedPlan['description'] ?? 'Your active regime schedule. Complete assigned sessions or add custom workouts below.'); ?>
    </p>
</section>

<!-- CLIENT SELF-SCHEDULING FORM (USER PERSPECTIVE INSERT) -->
<section class="card mb-xl card-accent">
    <div class="card-header">
        <h2 class="card-title">+ Schedule an Exercise / Workout</h2>
        <span class="role-pill client">Add to My Calendar</span>
    </div>
    <form action="my_regime.php" method="POST">
        <input type="hidden" name="action" value="schedule_activity">
        
        <div class="grid-3 mb-md">
            <div class="form-group mb-0">
                <label for="item_type">Type of Activity</label>
                <select name="item_type" id="item_type" class="form-control" onchange="toggleActivityType(this.value)">
                    <option value="exercise">Single Exercise Movement</option>
                    <option value="group">Exercise Routine Group</option>
                </select>
            </div>

            <!-- Single Exercise Select -->
            <div class="form-group mb-0" id="exercise_select_group">
                <label for="exercise_item_id">Select Exercise *</label>
                <select name="item_id" id="exercise_item_id" class="form-control">
                    <?php foreach ($exerciseOptions as $exOpt): ?>
                        <option value="<?= (int)$exOpt['exercise_id']; ?>">
                            <?= htmlspecialchars($exOpt['name']); ?> (<?= htmlspecialchars($exOpt['muscle_group']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Exercise Group Select (Hidden by default) -->
            <div class="form-group mb-0 hidden" id="group_select_group">
                <label for="group_item_id">Select Routine Group *</label>
                <select name="item_id" id="group_item_id" class="form-control" disabled>
                    <?php foreach ($groupOptions as $grOpt): ?>
                        <option value="<?= (int)$grOpt['group_id']; ?>">
                            <?= htmlspecialchars($grOpt['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="activity_date">Scheduled Date *</label>
                <input 
                    type="date" 
                    id="activity_date" 
                    name="activity_date" 
                    class="form-control" 
                    value="<?= date('Y-m-d'); ?>" 
                    required
                >
            </div>
        </div>

        <button type="submit" class="btn btn-primary">+ Add to My Schedule</button>
    </form>
</section>

<!-- Weekly Progress Stats Widget -->
<section class="mb-xl">
    <div class="section-header">
        <h2 class="section-title">Schedule Progress</h2>
    </div>
    <div class="grid-3">
        <div class="card stats-card">
            <span class="stats-value" id="stat-completed"><?= $completedCount; ?></span>
            <span class="stats-label">Completed Sessions</span>
        </div>

        <div class="card stats-card">
            <span class="stats-value text-warning" id="stat-pending"><?= $pendingCount; ?></span>
            <span class="stats-label">Pending Sessions</span>
        </div>

        <div class="card stats-card">
            <span class="stats-value text-brand" id="stat-total"><?= $totalCount; ?></span>
            <span class="stats-label">Total Activities</span>
        </div>
    </div>
</section>

<!-- Toggle Script for Self-Scheduling Form Dropdowns -->
<script>
function toggleActivityType(type) {
    const exSelectGroup = document.getElementById('exercise_select_group');
    const grSelectGroup = document.getElementById('group_select_group');
    const exInput = document.getElementById('exercise_item_id');
    const grInput = document.getElementById('group_item_id');

    if (type === 'group') {
        exSelectGroup.style.display = 'none';
        exInput.disabled = true;
        grSelectGroup.style.display = 'block';
        grInput.disabled = false;
    } else {
        grSelectGroup.style.display = 'none';
        grInput.disabled = true;
        exSelectGroup.style.display = 'block';
        exInput.disabled = false;
    }
}
</script>

<?php 
require_once 'includes/footer.php'; 
?>
