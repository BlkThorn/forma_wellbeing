<?php
/**
 * exercise_groups.php
 * Routine Group Management Interface
 * Forma Wellbeing - COM6011 Web Application Development
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enforce login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php?error=unauthorized");
    exit;
}

require_once 'includes/db.php';

$isAdmin    = isset($_SESSION['role']) && $_SESSION['role'] === 'PT';
$userId     = (int)$_SESSION['user_id'];
$successMsg = '';
$errorMsg   = '';

// ============================================================================
// 1. HANDLE CRUD POST ACTIONS (INSERT & DELETE EXERCISE GROUPS)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // A. INSERT NEW EXERCISE GROUP & LINK MOVEMENTS
    if ($action === 'add_group') {
        $name              = trim($_POST['name'] ?? '');
        $description       = trim($_POST['description'] ?? '');
        $selectedExercises = $_POST['exercises'] ?? [];

        if (!empty($name) && !empty($selectedExercises) && is_array($selectedExercises)) {
            try {
                $pdo->beginTransaction();

                // 1. Insert Routine Group
                $stmtAddGroup = $pdo->prepare("
                    INSERT INTO Exercise_Group (name, description, user_id, date_created, active)
                    VALUES (:name, :description, :user_id, CURDATE(), 1)
                ");
                $stmtAddGroup->execute([
                    'name'        => $name,
                    'description' => $description,
                    'user_id'     => $userId
                ]);
                $groupId = $pdo->lastInsertId();

                // 2. Insert Group_Exercise Junction Rows
                $stmtLinkEx = $pdo->prepare("
                    INSERT INTO Group_Exercise (group_id, exercise_id, exercise_order)
                    VALUES (:group_id, :exercise_id, :exercise_order)
                ");

                $order = 1;
                foreach ($selectedExercises as $exId) {
                    $stmtLinkEx->execute([
                        'group_id'       => $groupId,
                        'exercise_id'    => (int)$exId,
                        'exercise_order' => $order++
                    ]);
                }

                $pdo->commit();
                $successMsg = "Routine Group '" . htmlspecialchars($name) . "' created with " . count($selectedExercises) . " exercises!";
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Add Exercise Group Error: " . $e->getMessage());
                $errorMsg = "Failed to create new exercise group.";
            }
        } else {
            $errorMsg = "Please provide a group name and select at least one exercise.";
        }
    }

    // B. DELETE (SOFT DELETE) EXERCISE GROUP
    if ($action === 'delete_group') {
        $groupId = (int)($_POST['group_id'] ?? 0);

        if ($groupId > 0) {
            try {
                $stmtDelete = $pdo->prepare("UPDATE Exercise_Group SET active = 0 WHERE group_id = :group_id");
                $stmtDelete->execute(['group_id' => $groupId]);

                // Return to the exercises tab if the request came from there
                $redirect = $_POST['redirect'] ?? '';
                if ($redirect === 'exercises.php?tab=groups') {
                    header("Location: exercises.php?tab=groups&deactivated=1");
                    exit;
                }

                $successMsg = "Routine group deactivated successfully.";
            } catch (PDOException $e) {
                error_log("Delete Exercise Group Error: " . $e->getMessage());
                $errorMsg = "Unable to deactivate routine group.";
            }
        }
    }
}

// ============================================================================
// 2. FETCH GROUPS AND LINKED EXERCISES (SELECT)
// ============================================================================
try {
    // Fetch Active Groups visible to this user (own + PT/admin-created)
    $stmtGroups = $pdo->prepare("
        SELECT `eg`.`group_id`, `eg`.`name`, eg.description, `eg`.`date_created`, `eg`.`user_id`, u.first_name, u.last_name
        FROM Exercise_Group eg
        JOIN User u ON eg.user_id = u.user_id
        WHERE eg.active = 1
          AND (eg.user_id = :current_user OR u.role = 'PT')
        ORDER BY `eg`.`date_created` DESC
    ");
    $stmtGroups->execute(['current_user' => $userId]);
    $groups = $stmtGroups->fetchAll();

    // Fetch Linked Exercises for each visible Group
    $stmtLinked = $pdo->prepare("
        SELECT `ge`.`group_id`, `ed`.`name` AS exercise_name, ed.muscle_group, ge.exercise_order
        FROM Group_Exercise ge
        JOIN Exercise_Detail ed ON ge.exercise_id = ed.exercise_id
        JOIN Exercise_Group eg ON ge.group_id = eg.group_id
        JOIN User gu ON eg.user_id = gu.user_id
        WHERE ed.active = 1
          AND eg.active = 1
          AND (eg.user_id = :current_user OR gu.role = 'PT')
        ORDER BY `ge`.`group_id`, ge.exercise_order ASC
    ");
    $stmtLinked->execute(['current_user' => $userId]);
    $rawLinked = $stmtLinked->fetchAll();

    $linkedExercises = [];
    foreach ($rawLinked as $item) {
        $linkedExercises[$item['group_id']][] = $item;
    }

    // Fetch Active Exercises for Checkbox Selection
    $stmtExList = $pdo->query("SELECT exercise_id, name, muscle_group, difficulty FROM Exercise_Detail WHERE active = 1 ORDER BY muscle_group, name ASC");
    $availableExercises = $stmtExList->fetchAll();

} catch (PDOException $e) {
    error_log("Fetch Groups Error: " . $e->getMessage());
    $errorMsg = "Unable to load exercise groups.";
    $groups = [];
    $linkedExercises = [];
    $availableExercises = [];
}

$pageTitle = "Routine Groups";
require_once 'includes/header.php';
?>

<div class="page-intro">
    <h1>Exercise Routine Groups</h1>
    <p>Combine individual exercises into structured workout routines (e.g. Leg Day, Upper Body, Core & Cardio).</p>
</div>

<?php if (!empty($successMsg)): ?>
    <div class="card mb-lg alert-success">
        <?= htmlspecialchars($successMsg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($errorMsg)): ?>
    <div class="error-message"><?= htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>

<!-- CREATE NEW EXERCISE GROUP FORM (INSERT) -->
<section class="card mb-xl card-accent">
    <div class="card-header">
        <h2 class="card-title">+ Create New Routine Group</h2>
        <span class="role-pill client">Custom Routine Builder</span>
    </div>

    <form action="exercise_groups.php" method="POST">
        <input type="hidden" name="action" value="add_group">

        <div class="grid-2 mb-md">
            <div class="form-group mb-0">
                <label for="name">Routine Group Name *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Full Body Conditioning" required>
            </div>

            <div class="form-group mb-0">
                <label for="description">Overview Description</label>
                <input type="text" id="description" name="description" class="form-control" placeholder="Target focus, intensity, or rest intervals">
            </div>
        </div>

        <div class="form-group mb-md">
            <label>Select Exercises to Include in Group *</label>
            <?php if (!empty($availableExercises)): ?>
                <div class="checkbox-grid">
                    <?php foreach ($availableExercises as $ex): ?>
                        <label class="checkbox-item">
                            <input type="checkbox" name="exercises[]" value="<?= (int)$ex['exercise_id']; ?>">
                            <span>
                                <strong><?= htmlspecialchars($ex['name']); ?></strong><br>
                                <small class="text-muted"><?= htmlspecialchars($ex['muscle_group']); ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">No exercises available in library.</p>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary">+ Build Routine Group</button>
    </form>
</section>

<!-- ACTIVE ROUTINE GROUPS CATALOG -->
<section class="mb-xl">
    <div class="section-header">
        <h2 class="section-title">Active Routine Groups (<?= count($groups); ?>)</h2>
    </div>

    <?php if (!empty($groups)): ?>
        <div class="grid-2 align-start">
            <?php foreach ($groups as $g): ?>
                <?php $gId = (int)$g['group_id']; ?>
                <article class="card">
                    <div class="section-header section-header-plain">
                        <span class="role-pill pt">Routine Group</span>
                        <small class="text-muted">Created by <?= htmlspecialchars($g['first_name'] . ' ' . $g['last_name']); ?></small>
                    </div>

                    <h3 class="card-title mb-xs fs-13">
                        <?= htmlspecialchars($g['name']); ?>
                    </h3>

                    <p class="text-muted mb-md fs-09">
                        <?= htmlspecialchars($g['description'] ?? ''); ?>
                    </p>

                    <!-- Included Exercises List -->
                    <div class="card mb-md card-alt p-085">
                        <strong class="heading-block-sm fs-085">
                            Included Exercises:
                        </strong>
                        <?php if (!empty($linkedExercises[$gId])): ?>
                            <ol class="text-muted pl-list fs-085">
                                <?php foreach ($linkedExercises[$gId] as $item): ?>
                                    <li class="list-item-spaced">
                                        <strong class="text-brand"><?= htmlspecialchars($item['exercise_name']); ?></strong> 
                                        (<?= htmlspecialchars($item['muscle_group']); ?>)
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php else: ?>
                            <p class="text-muted m-0 fs-085">No individual movements linked to this group.</p>
                        <?php endif; ?>
                    </div>

                    <?php if ($isAdmin || (int)$g['user_id'] === $userId): ?>
                        <div class="card-footer-compact">
                            <form action="exercise_groups.php" method="POST" onsubmit="return confirm('Deactivate this routine group?');">
                                <input type="hidden" name="action" value="delete_group">
                                <input type="hidden" name="group_id" value="<?= $gId; ?>">
                                <button type="submit" class="btn btn-secondary btn-sm w-full btn-danger">
                                    Deactivate Group
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted">No routine groups available. Groups you create, or those shared by your trainer, will appear here.</p>
    <?php endif; ?>
</section>

<?php 
require_once 'includes/footer.php'; 
?>