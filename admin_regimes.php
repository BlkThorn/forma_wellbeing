<?php
/**
 * admin_regimes.php
 * Admin / PT Workout Regimes: own editable calendar + read-only client viewer
 * Forma Wellbeing - COM6011 Web Application Development
 */

require_once 'includes/admin_guard.php';
require_once 'includes/db.php';

$adminId    = (int)$_SESSION['user_id'];
$successMsg = '';
$errorMsg   = '';

// ============================================================================
// 1. ADMIN'S OWN CALENDAR: ensure exists + handle self-scheduling INSERT
// ============================================================================
try {
    $stmtCal = $pdo->prepare("SELECT calendar_id FROM Workout_Calendar WHERE user_id = :uid LIMIT 1");
    $stmtCal->execute(['uid' => $adminId]);
    $calendar = $stmtCal->fetch();

    if (!$calendar) {
        $stmtCreate = $pdo->prepare("INSERT INTO Workout_Calendar (user_id, created_date) VALUES (:uid, CURDATE())");
        $stmtCreate->execute(['uid' => $adminId]);
        $adminCalendarId = (int)$pdo->lastInsertId();
    } else {
        $adminCalendarId = (int)$calendar['calendar_id'];
    }

    // Handle admin scheduling an activity on their own calendar
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'schedule_activity') {
        $itemType     = $_POST['item_type'] ?? 'exercise';
        $itemId       = (int)($_POST['item_id'] ?? 0);
        $activityDate = $_POST['activity_date'] ?? '';

        if ($itemId > 0 && !empty($activityDate)) {
            $exerciseId = ($itemType === 'exercise') ? $itemId : null;
            $groupId    = ($itemType === 'group') ? $itemId : null;

            $stmtAdd = $pdo->prepare("
                INSERT INTO Scheduled_Activity (calendar_id, activity_date, exercise_id, group_id, status)
                VALUES (:cal, :adate, :exid, :gid, 'Planned')
            ");
            $stmtAdd->execute([
                'cal'   => $adminCalendarId,
                'adate' => $activityDate,
                'exid'  => $exerciseId,
                'gid'   => $groupId
            ]);
            $successMsg = "Activity scheduled for " . htmlspecialchars(date('M j, Y', strtotime($activityDate))) . ".";
        } else {
            $errorMsg = "Please select a valid exercise/routine and date.";
        }
    }
} catch (PDOException $e) {
    error_log("Admin Regime Setup Error: " . $e->getMessage());
    $errorMsg = "Unable to process scheduling request.";
}

// ============================================================================
// 2. SHARED STATE: month/year (drives both calendars) + dropdown options
// ============================================================================
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$year  = isset($_GET['year'])  ? (int)$_GET['year']  : (int)date('Y');
if ($month < 1)  { $month = 12; $year--; }
if ($month > 12) { $month = 1;  $year++; }

$firstOfMonth = new DateTime(sprintf('%04d-%02d-01', $year, $month));
$daysInMonth  = (int)$firstOfMonth->format('t');
$startWeekday = (int)$firstOfMonth->format('N'); // 1 (Mon) - 7 (Sun)
$monthLabel   = $firstOfMonth->format('F Y');
$todayStr     = date('Y-m-d');

$prevMonth = $month - 1; $prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }
$nextMonth = $month + 1; $nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

// Library options for the admin's scheduling form
$exerciseOptions = [];
$groupOptions    = [];
try {
    $exerciseOptions = $pdo->query("SELECT exercise_id, name, muscle_group FROM Exercise_Detail WHERE active = 1 ORDER BY name ASC")->fetchAll();
    $groupOptions    = $pdo->query("SELECT group_id, name FROM Exercise_Group WHERE active = 1 ORDER BY name ASC")->fetchAll();
} catch (PDOException $e) {
    error_log("Admin Regime Options Error: " . $e->getMessage());
}

// ============================================================================
// 3. ADMIN'S OWN ACTIVITIES (editable)
// ============================================================================
$adminActivities = [];
try {
    $stmtAdmin = $pdo->prepare("
        SELECT sa.activity_id, sa.activity_date, sa.status,
               ed.name AS exercise_name, eg.name AS group_name
        FROM Scheduled_Activity sa
        JOIN Workout_Calendar wc ON sa.calendar_id = wc.calendar_id
        LEFT JOIN Exercise_Detail ed ON sa.exercise_id = ed.exercise_id
        LEFT JOIN Exercise_Group eg ON sa.group_id = eg.group_id
        WHERE wc.user_id = :uid
        ORDER BY sa.activity_date ASC
    ");
    $stmtAdmin->execute(['uid' => $adminId]);
    $adminActivities = $stmtAdmin->fetchAll();
} catch (PDOException $e) {
    error_log("Admin Regime Activities Error: " . $e->getMessage());
}

$adminActsByDate = [];
foreach ($adminActivities as $a) {
    $adminActsByDate[$a['activity_date']][] = $a;
}

// ============================================================================
// 4. CLIENT VIEWER (read-only)
// ============================================================================
$clientList       = [];
$selectedClientId = (int)($_GET['client_id'] ?? 0);
$selectedClient   = null;
$clientActsByDate = [];
$clientCount      = 0;

try {
    $clientList = $pdo->query("
        SELECT user_id, first_name, last_name, email
        FROM User
        WHERE role = 'CLIENT' AND active = 1
        ORDER BY first_name ASC, last_name ASC
    ")->fetchAll();

    if ($selectedClientId > 0) {
        $stmtSel = $pdo->prepare("SELECT user_id, first_name, last_name, email FROM User WHERE user_id = :id AND role = 'CLIENT' LIMIT 1");
        $stmtSel->execute(['id' => $selectedClientId]);
        $selectedClient = $stmtSel->fetch();

        if ($selectedClient) {
            $stmtActs = $pdo->prepare("
                SELECT sa.activity_id, sa.activity_date, sa.status,
                       ed.name AS exercise_name, eg.name AS group_name
                FROM Scheduled_Activity sa
                JOIN Workout_Calendar wc ON sa.calendar_id = wc.calendar_id
                LEFT JOIN Exercise_Detail ed ON sa.exercise_id = ed.exercise_id
                LEFT JOIN Exercise_Group eg ON sa.group_id = eg.group_id
                WHERE wc.user_id = :uid
                ORDER BY sa.activity_date ASC
            ");
            $stmtActs->execute(['uid' => $selectedClientId]);
            $rows = $stmtActs->fetchAll();
            $clientCount = count($rows);
            foreach ($rows as $a) {
                $clientActsByDate[$a['activity_date']][] = $a;
            }
        }
    }
} catch (PDOException $e) {
    error_log("Admin Client Viewer Error: " . $e->getMessage());
}

$pageTitle = "Workout Regimes";
require_once 'includes/header.php';
?>

<div class="page-intro">
    <h1>Workout Regimes</h1>
    <p>View a client's schedule, then manage your own training calendar below.</p>
</div>

<?php if (!empty($successMsg)): ?>
    <div class="card mb-lg alert-success"><?= htmlspecialchars($successMsg); ?></div>
<?php endif; ?>
<?php if (!empty($errorMsg)): ?>
    <div class="error-message"><?= htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>

<!-- ==================================================================== -->
<!-- CLIENT SELECTOR (drives which calendar is shown)                     -->
<!-- ==================================================================== -->
<section class="card mb-xl">
    <div class="card-header">
        <h2 class="card-title">View Calendar</h2>
        <?php if ($selectedClient): ?><span class="role-pill pt">Read-Only</span><?php else: ?><span class="role-pill client">My Calendar</span><?php endif; ?>
    </div>

    <form method="GET" action="admin_regimes.php" class="filter-bar">
        <div class="filter-grow">
            <label for="client_id" class="form-group mb-025">Show calendar for</label>
            <select name="client_id" id="client_id" class="form-control" onchange="this.form.submit()">
                <option value="">My Calendar (<?= htmlspecialchars($_SESSION['first_name']); ?>)</option>
                <?php foreach ($clientList as $c): ?>
                    <option value="<?= (int)$c['user_id']; ?>" <?= $selectedClientId === (int)$c['user_id'] ? 'selected' : ''; ?>>
                        <?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name']); ?> (<?= htmlspecialchars($c['email']); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <input type="hidden" name="month" value="<?= $month; ?>">
        <input type="hidden" name="year" value="<?= $year; ?>">
        <noscript><button type="submit" class="btn btn-primary btn-fixed-height">View</button></noscript>
    </form>
</section>

<?php
// Decide which calendar to display: client's (if selected) replaces the admin's
$viewingClient  = (bool)$selectedClient;
$displayByDate  = $viewingClient ? $clientActsByDate : $adminActsByDate;
$displayCount   = $viewingClient ? $clientCount : count($adminActivities);
$displayOwner   = $viewingClient
    ? $selectedClient['first_name'] . ' ' . $selectedClient['last_name']
    : ($_SESSION['first_name'] . ' (You)');
?>

<!-- ==================================================================== -->
<!-- CALENDAR GRID (client read-only OR admin editable)                   -->
<!-- ==================================================================== -->
<section class="card mb-xl">
    <div class="card-header">
        <h2 class="card-title"><?= htmlspecialchars($displayOwner); ?> — <?= $displayCount; ?> scheduled</h2>
    </div>

    <div class="calendar-nav">
        <a href="admin_regimes.php?month=<?= $prevMonth; ?>&year=<?= $prevYear; ?><?= $selectedClientId ? '&client_id=' . $selectedClientId : ''; ?>" class="btn btn-secondary btn-sm">&larr; Prev</a>
        <span class="cal-month-label"><?= htmlspecialchars($monthLabel); ?></span>
        <a href="admin_regimes.php?month=<?= $nextMonth; ?>&year=<?= $nextYear; ?><?= $selectedClientId ? '&client_id=' . $selectedClientId : ''; ?>" class="btn btn-secondary btn-sm">Next &rarr;</a>
    </div>

    <div class="calendar-grid">
        <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $wd): ?>
            <div class="cal-weekday"><?= $wd; ?></div>
        <?php endforeach; ?>

        <?php for ($i = 1; $i < $startWeekday; $i++): ?>
            <div class="cal-day cal-outside"></div>
        <?php endfor; ?>

        <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
            <?php
                $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $dayActs = $displayByDate[$dateStr] ?? [];
                $isToday = ($dateStr === $todayStr);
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
                        <span class="cal-event-status"><?= $isCompleted ? 'Completed' : 'Pending'; ?></span>
                        <?php if (!$viewingClient): ?>
                            <button
                                type="button"
                                class="btn <?= $isCompleted ? 'btn-secondary' : 'btn-primary'; ?> btn-sm toggle-status-btn w-full mt-05"
                                data-activity-id="<?= (int)$act['activity_id']; ?>"
                                data-current-status="<?= htmlspecialchars($act['status']); ?>"
                            >
                                <?= $isCompleted ? '✓ Done' : 'Complete'; ?>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endfor; ?>
    </div>

    <?php if ($displayCount === 0): ?>
        <p class="text-muted text-center" style="margin-top: var(--space-lg);">
            <?= $viewingClient ? 'This client has no scheduled sessions yet.' : 'No sessions on your calendar yet. Use the form below to add one.'; ?>
        </p>
    <?php endif; ?>
</section>

<?php if (!$viewingClient): ?>
<!-- ==================================================================== -->
<!-- SCHEDULE FORM (admin's own calendar only — shown at the bottom)      -->
<!-- ==================================================================== -->
<section class="card mb-xl card-accent">
    <div class="card-header">
        <h2 class="card-title">+ Schedule on My Calendar</h2>
        <span class="role-pill pt">Editable</span>
    </div>
    <form action="admin_regimes.php" method="POST">
        <input type="hidden" name="action" value="schedule_activity">

        <div class="grid-3 mb-md">
            <div class="form-group mb-0">
                <label for="item_type">Type of Activity</label>
                <select name="item_type" id="item_type" class="form-control" onchange="toggleAdminActivityType(this.value)">
                    <option value="exercise">Single Exercise Movement</option>
                    <option value="group">Exercise Routine Group</option>
                </select>
            </div>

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

            <div class="form-group mb-0 hidden" id="group_select_group">
                <label for="group_item_id">Select Routine Group *</label>
                <select name="item_id" id="group_item_id" class="form-control" disabled>
                    <?php foreach ($groupOptions as $grOpt): ?>
                        <option value="<?= (int)$grOpt['group_id']; ?>"><?= htmlspecialchars($grOpt['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="activity_date">Scheduled Date *</label>
                <input type="date" id="activity_date" name="activity_date" class="form-control" value="<?= date('Y-m-d'); ?>" required>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">+ Add to My Calendar</button>
    </form>
</section>
<?php endif; ?>

<script>
function toggleAdminActivityType(type) {
    const exGroup = document.getElementById('exercise_select_group');
    const grGroup = document.getElementById('group_select_group');
    const exInput = document.getElementById('exercise_item_id');
    const grInput = document.getElementById('group_item_id');

    if (type === 'group') {
        exGroup.style.display = 'none';
        exInput.disabled = true;
        grGroup.style.display = 'block';
        grInput.disabled = false;
    } else {
        grGroup.style.display = 'none';
        grInput.disabled = true;
        exGroup.style.display = 'block';
        exInput.disabled = false;
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>
