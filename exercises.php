<?php
/**
 * exercises.php
 * Exercise Movement Library & Management Interface
 * Forma Wellbeing - COM6011 Web Application Development
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/db.php';

// Check if active user has Administrative (PT) privileges
$isAdmin = isset($_SESSION['role']) && $_SESSION['role'] === 'PT';
$userId  = (int)($_SESSION['user_id'] ?? 0);

$successMsg = '';
$errorMsg   = '';

// ============================================================================
// 1. HANDLE ADMIN CRUD POST ACTIONS (INSERT, UPDATE, DELETE)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
    $action = $_POST['action'] ?? '';

    // A. INSERT NEW EXERCISE
    if ($action === 'add') {
        $name        = trim($_POST['name'] ?? '');
        $muscleGroup = trim($_POST['muscle_group'] ?? '');
        $difficulty  = trim($_POST['difficulty'] ?? '');
        $equipment   = trim($_POST['equipment'] ?? 'None');
        $description = trim($_POST['description'] ?? '');
        $instructions= trim($_POST['instructions'] ?? '');
        $videoUrl    = trim($_POST['video_url'] ?? '');

        if (!empty($name) && !empty($muscleGroup) && !empty($difficulty)) {
            try {
                $stmtAdd = $pdo->prepare("
                    INSERT INTO Exercise_Detail 
                    (name, description, instructions, muscle_group, difficulty, equipment, video_url, date_added, active) 
                    VALUES (:name, :description, :instructions, :muscle_group, :difficulty, :equipment, :video_url, CURDATE(), 1)
                ");
                $stmtAdd->execute([
                    'name'         => $name,
                    'description'  => $description,
                    'instructions' => $instructions,
                    'muscle_group' => $muscleGroup,
                    'difficulty'   => $difficulty,
                    'equipment'    => $equipment,
                    'video_url'    => $videoUrl
                ]);
                $successMsg = "Exercise '" . htmlspecialchars($name) . "' added successfully!";
            } catch (PDOException $e) {
                error_log("Add Exercise Error: " . $e->getMessage());
                $errorMsg = "Failed to add new exercise. Please check your inputs.";
            }
        } else {
            $errorMsg = "Please fill in all required fields (Name, Muscle Group, Difficulty).";
        }
    }

    // B. UPDATE EXISTING EXERCISE
    if ($action === 'edit') {
        $exerciseId  = (int)($_POST['exercise_id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $muscleGroup = trim($_POST['muscle_group'] ?? '');
        $difficulty  = trim($_POST['difficulty'] ?? '');
        $equipment   = trim($_POST['equipment'] ?? 'None');
        $description = trim($_POST['description'] ?? '');
        $instructions= trim($_POST['instructions'] ?? '');
        $videoUrl    = trim($_POST['video_url'] ?? '');

        if ($exerciseId > 0 && !empty($name) && !empty($muscleGroup) && !empty($difficulty)) {
            try {
                $stmtEdit = $pdo->prepare("
                    UPDATE Exercise_Detail 
                    SET name = :name, 
                        description = :description, 
                        instructions = :instructions, 
                        muscle_group = :muscle_group, 
                        difficulty = :difficulty, 
                        equipment = :equipment,
                        video_url = :video_url
                    WHERE exercise_id = :exercise_id
                ");
                $stmtEdit->execute([
                    'name'         => $name,
                    'description'  => $description,
                    'instructions' => $instructions,
                    'muscle_group' => $muscleGroup,
                    'difficulty'   => $difficulty,
                    'equipment'    => $equipment,
                    'video_url'    => $videoUrl,
                    'exercise_id'  => $exerciseId
                ]);
                $successMsg = "Exercise details updated successfully!";
            } catch (PDOException $e) {
                error_log("Edit Exercise Error: " . $e->getMessage());
                $errorMsg = "Failed to update exercise details.";
            }
        } else {
            $errorMsg = "Invalid exercise update data provided.";
        }
    }

    // C. DELETE (SOFT DELETE) EXERCISE
    if ($action === 'delete') {
        $exerciseId = (int)($_POST['exercise_id'] ?? 0);

        if ($exerciseId > 0) {
            try {
                $stmtDelete = $pdo->prepare("UPDATE Exercise_Detail SET active = 0 WHERE exercise_id = :exercise_id");
                $stmtDelete->execute(['exercise_id' => $exerciseId]);
                $successMsg = "Exercise removed from active library.";
            } catch (PDOException $e) {
                error_log("Delete Exercise Error: " . $e->getMessage());
                $errorMsg = "Unable to delete exercise as it may be linked to active workout plans.";
            }
        }
    }

    // D. SET AS EXERCISE OF THE WEEK (feature one, clear the rest)
    if ($action === 'set_featured') {
        $exerciseId = (int)($_POST['exercise_id'] ?? 0);

        if ($exerciseId > 0) {
            try {
                $pdo->beginTransaction();
                $pdo->exec("UPDATE Exercise_Detail SET featured_week = 0");
                $stmtFeat = $pdo->prepare("UPDATE Exercise_Detail SET featured_week = 1 WHERE exercise_id = :exercise_id");
                $stmtFeat->execute(['exercise_id' => $exerciseId]);
                $pdo->commit();
                $successMsg = "Exercise of the Week updated.";
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Set Featured Exercise Error: " . $e->getMessage());
                $errorMsg = "Unable to set the Exercise of the Week.";
            }
        }
    }
}

// ============================================================================
// 2. FETCH EXERCISES WITH PDO SEARCH & FILTERING (SELECT)
// ============================================================================
$filterMuscle = trim($_GET['muscle_group'] ?? '');
$filterDiff   = trim($_GET['difficulty'] ?? '');
$searchQuery  = trim($_GET['search'] ?? '');

$sql = "SELECT * FROM Exercise_Detail WHERE active = 1";
$params = [];

if (!empty($filterMuscle)) {
    $sql .= " AND muscle_group = :muscle_group";
    $params['muscle_group'] = $filterMuscle;
}

if (!empty($filterDiff)) {
    $sql .= " AND difficulty = :difficulty";
    $params['difficulty'] = $filterDiff;
}

if (!empty($searchQuery)) {
    $sql .= " AND (name LIKE :search OR description LIKE :search)";
    $params['search'] = '%' . $searchQuery . '%';
}

$sql .= " ORDER BY name ASC";

try {
    $stmtExercises = $pdo->prepare($sql);
    $stmtExercises->execute($params);
    $exercises = $stmtExercises->fetchAll();

    // Fetch distinct muscle groups for filter dropdown
    $stmtGroups = $pdo->query("SELECT DISTINCT muscle_group FROM Exercise_Detail WHERE active = 1 ORDER BY muscle_group ASC");
    $muscleGroups = $stmtGroups->fetchAll(PDO::FETCH_COLUMN);

} catch (PDOException $e) {
    error_log("Fetch Exercises Error: " . $e->getMessage());
    $errorMsg = "Unable to load exercise catalog.";
    $exercises = [];
    $muscleGroups = [];
}

// ============================================================================
// 3. FETCH ROUTINE GROUPS FOR THE "GROUP ROUTINES" TAB (SELECT)
// ============================================================================
$groups          = [];
$linkedExercises = [];
$activeTab       = ($_GET['tab'] ?? 'movements') === 'groups' ? 'groups' : 'movements';

try {
    // Active groups created by the current user OR by any PT/admin
    $stmtGroupsTab = $pdo->prepare("
        SELECT `eg`.`group_id`, `eg`.`name`, eg.description, `eg`.`date_created`, `eg`.`user_id`, u.first_name, u.last_name
        FROM Exercise_Group eg
        JOIN User u ON eg.user_id = u.user_id
        WHERE eg.active = 1
          AND (eg.user_id = :current_user OR u.role = 'PT')
        ORDER BY `eg`.`date_created` DESC
    ");
    $stmtGroupsTab->execute(['current_user' => $userId]);
    $groups = $stmtGroupsTab->fetchAll();

    // Exercises linked into each visible group (for the per-group movement list)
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
    foreach ($stmtLinked->fetchAll() as $item) {
        $linkedExercises[$item['group_id']][] = $item;
    }
} catch (PDOException $e) {
    error_log("Fetch Groups Tab Error: " . $e->getMessage());
    $groups = [];
    $linkedExercises = [];
}

// Set Page Title and Include Shared Header
$pageTitle = "Exercise Library";
require_once 'includes/header.php';
?>

<!-- Page Heading -->
<div class="page-intro">
    <h1>Exercise Library & Movement Guide</h1>
    <p>Master execution and form. Browse movement standards, targeted muscle groups, and technical cues.</p>
</div>

<?php if (!empty($successMsg)): ?>
    <div class="card mb-lg alert-success">
        <?= htmlspecialchars($successMsg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($errorMsg)): ?>
    <div class="error-message"><?= htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>

<?php if (isset($_GET['deactivated'])): ?>
    <div class="card mb-lg alert-success">Routine group deactivated successfully.</div>
<?php endif; ?>

<!-- ==================================================================== -->
<!-- TAB BAR: Library Movements / Group Routines                          -->
<!-- ==================================================================== -->
<div class="tab-bar mb-lg">
    <a href="exercises.php?tab=movements" 
       class="tab-link <?= $activeTab === 'movements' ? 'tab-active' : ''; ?>">
        Library Movements (<?= count($exercises); ?>)
    </a>
    <a href="exercises.php?tab=groups" 
       class="tab-link <?= $activeTab === 'groups' ? 'tab-active' : ''; ?>">
        Group Routines (<?= count($groups); ?>)
    </a>
</div>

<?php if ($activeTab === 'movements'): ?>
<!-- ==================================================================== -->
<!-- TAB PANEL: LIBRARY MOVEMENTS                                         -->
<!-- ==================================================================== -->
<section class="card mb-xl">
    <form method="GET" action="exercises.php" class="filter-bar">
        <input type="hidden" name="tab" value="movements">
        <div class="filter-grow">
            <label for="search" class="form-group mb-025">Search Exercise</label>
            <input 
                type="text" 
                id="search" 
                name="search" 
                class="form-control" 
                placeholder="e.g. Goblet Squat, Push Up..." 
                value="<?= htmlspecialchars($searchQuery); ?>"
            >
        </div>

        <div class="filter-field">
            <label for="muscle_group" class="form-group mb-025">Target Muscle</label>
            <select name="muscle_group" id="muscle_group" class="form-control">
                <option value="">All Muscles</option>
                <?php foreach ($muscleGroups as $mg): ?>
                    <option value="<?= htmlspecialchars($mg); ?>" <?= $filterMuscle === $mg ? 'selected' : ''; ?>>
                        <?= htmlspecialchars($mg); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-field">
            <label for="difficulty" class="form-group mb-025">Difficulty</label>
            <select name="difficulty" id="difficulty" class="form-control">
                <option value="">All Levels</option>
                <option value="Beginner" <?= $filterDiff === 'Beginner' ? 'selected' : ''; ?>>Beginner</option>
                <option value="Intermediate" <?= $filterDiff === 'Intermediate' ? 'selected' : ''; ?>>Intermediate</option>
                <option value="Advanced" <?= $filterDiff === 'Advanced' ? 'selected' : ''; ?>>Advanced</option>
            </select>
        </div>

        <button type="submit" class="btn btn-primary btn-fixed-height">Filter</button>
        <a href="exercises.php?tab=movements" class="btn btn-secondary btn-fixed-height">Reset</a>
    </form>
</section>

<!-- ==================================================================== -->
<!-- ADMIN ONLY: ADD NEW EXERCISE FORM (INSERT)                           -->
<!-- ==================================================================== -->
<?php if ($isAdmin): ?>
    <section class="card mb-xl card-accent">
        <div class="card-header">
            <h2 class="card-title">+ Add New Exercise (Admin)</h2>
            <span class="role-pill pt">PT Control</span>
        </div>
        <form action="exercises.php" method="POST">
            <input type="hidden" name="action" value="add">
            
            <div class="grid-3 mb-md">
                <div class="form-group mb-0">
                    <label for="add_name">Exercise Name *</label>
                    <input type="text" id="add_name" name="name" class="form-control" required placeholder="e.g. Romanian Deadlift">
                </div>

                <div class="form-group mb-0">
                    <label for="add_muscle">Target Muscle Group *</label>
                    <input type="text" id="add_muscle" name="muscle_group" class="form-control" required placeholder="e.g. Hamstrings / Glutes">
                </div>

                <div class="form-group mb-0">
                    <label for="add_diff">Difficulty Level *</label>
                    <select id="add_diff" name="difficulty" class="form-control" required>
                        <option value="Beginner">Beginner</option>
                        <option value="Intermediate">Intermediate</option>
                        <option value="Advanced">Advanced</option>
                    </select>
                </div>
            </div>

            <div class="grid-2 mb-md">
                <div class="form-group mb-0">
                    <label for="add_equip">Equipment Needed</label>
                    <input type="text" id="add_equip" name="equipment" class="form-control" placeholder="e.g. Dumbbell, Barbell, None">
                </div>

                <div class="form-group mb-0">
                    <label for="add_desc">Brief Summary Description</label>
                    <input type="text" id="add_desc" name="description" class="form-control" placeholder="Key focus or movement description">
                </div>
            </div>

            <div class="form-group">
                <label for="add_video">Video URL (optional — YouTube/Vimeo/embed link)</label>
                <input type="url" id="add_video" name="video_url" class="form-control" placeholder="https://www.youtube.com/watch?v=... or embed URL">
            </div>

            <div class="form-group">
                <label for="add_inst">Technical Instructions & Execution Cues</label>
                <textarea id="add_inst" name="instructions" class="form-control" rows="3" placeholder="Step 1: Stand tall... Step 2: Hinge at hips..."></textarea>
            </div>

            <button type="submit" class="btn btn-primary">+ Save New Exercise to Library</button>
        </form>
    </section>
<?php endif; ?>

<!-- ==================================================================== -->
<!-- EXERCISES GRID CATALOG (SELECT DISPLAY)                             -->
<!-- ==================================================================== -->
<section class="mb-xl">
    <div class="section-header">
        <h2 class="section-title">Library Movements (<?= count($exercises); ?>)</h2>
    </div>

    <?php if (!empty($exercises)): ?>
        <div class="grid-3">
            <?php foreach ($exercises as $ex): ?>
                <?php
                    // Build an embeddable video URL (convert YouTube watch links)
                    $embedUrl = '';
                    if (!empty($ex['video_url'])) {
                        $v = $ex['video_url'];
                        if (preg_match('/(?:youtube\.com\/(?:watch\?v=|shorts\/)|youtu\.be\/)([\w-]{6,})/', $v, $m)) {
                            $embedUrl = 'https://www.youtube.com/embed/' . $m[1];
                        } elseif (preg_match('/vimeo\.com\/(\d+)/', $v, $m)) {
                            $embedUrl = 'https://player.vimeo.com/video/' . $m[1];
                        } else {
                            $embedUrl = $v; // assume already an embed/direct URL
                        }
                    }
                ?>
                <article 
                    class="card card-flex-col exercise-card" 
                    data-exercise='<?= htmlspecialchars(json_encode([
                        "id"           => (int)$ex["exercise_id"],
                        "name"         => $ex["name"],
                        "muscle_group" => $ex["muscle_group"],
                        "difficulty"    => $ex["difficulty"],
                        "equipment"    => $ex["equipment"] ?: "None",
                        "description"  => $ex["description"],
                        "instructions" => $ex["instructions"],
                        "video"        => $embedUrl,
                        "video_url"    => $ex["video_url"] ?? "",
                    ]), ENT_QUOTES); ?>'
                    role="button" tabindex="0"
                >
                    <div>
                        <div class="section-header section-header-plain mb-075">
                            <span class="role-pill client"><?= htmlspecialchars($ex['muscle_group']); ?></span>
                            <?php
                                $diffClass = [
                                    'Beginner'     => 'diff-beginner',
                                    'Intermediate' => 'diff-intermediate',
                                    'Advanced'     => 'diff-advanced',
                                ][$ex['difficulty']] ?? 'pt';
                            ?>
                            <span class="role-pill <?= $diffClass; ?>"><?= htmlspecialchars($ex['difficulty']); ?></span>
                            <?php if (!empty($ex['featured_week'])): ?>
                                <span class="role-pill client" title="Currently featured on the dashboard">★ EOTW</span>
                            <?php endif; ?>
                        </div>

                        <h3 class="card-title mb-xs fs-125">
                            <?= htmlspecialchars($ex['name']); ?>
                        </h3>

                        <p class="text-muted mb-md fs-09">
                            <?= htmlspecialchars($ex['description']); ?>
                        </p>
                    </div>

                    <?php if ($isAdmin): ?>
                        <!-- ADMIN CONTROLS: EDIT (modal) & DELETE -->
                        <div class="card-footer" data-no-modal>
                            <button type="button" class="btn btn-secondary btn-sm edit-exercise-btn"><img src="assets/images/pen-to-square.svg" alt="edit exercise" width="18" height="18"></button>

                            <!-- Delete Action Form -->
                            <form action="exercises.php" method="POST" onsubmit="return confirm('Are you sure you want to remove this exercise from the active library?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="exercise_id" value="<?= (int)$ex['exercise_id']; ?>">
                                <button type="submit" class="btn btn-secondary btn-sm btn-danger"><img src="assets/images/trash-can-solid.svg" alt="delete exercise" width="18" height="18"></button>
                            </form>

                            <!-- Set as Exercise of the Week -->
                            <?php if (empty($ex['featured_week'])): ?>
                                <form action="exercises.php" method="POST">
                                    <input type="hidden" name="action" value="set_featured">
                                    <input type="hidden" name="exercise_id" value="<?= (int)$ex['exercise_id']; ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm" title="Feature this as the Exercise of the Week on the dashboard">Set as EOTW</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="card text-center p-3-1">
            <p class="text-muted mb-md">No exercises found matching your search and filter criteria.</p>
            <a href="exercises.php?tab=movements" class="btn btn-secondary btn-sm">Reset Filters</a>
        </div>
    <?php endif; ?>
</section>

<!-- EXERCISE DETAIL MODAL -->
<div class="ex-modal" id="exerciseModal" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="ex-modal-backdrop" data-close-modal></div>
    <div class="ex-modal-card card">
        <button type="button" class="ex-modal-close" data-close-modal aria-label="Close">&times;</button>

        <div class="section-header section-header-plain mb-075">
            <span class="role-pill client" id="modalMuscle"></span>
            <span class="role-pill" id="modalDiff"></span>
        </div>

        <h3 class="card-title mb-md fs-15" id="modalTitle"></h3>

        <!-- Video area -->
        <div class="ex-modal-video" id="modalVideoWrap" style="display:none;">
            <iframe id="modalVideo" src="" title="Exercise video" frameborder="0" allowfullscreen allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"></iframe>
        </div>

        <p class="text-muted mb-sm fs-09"><strong>Equipment:</strong> <span id="modalEquipment"></span></p>
        <p class="text-muted mb-md fs-095" id="modalDescription"></p>

        <div class="card-alt card p-085 fs-09" id="modalInstructionsWrap" style="display:none;">
            <strong class="heading-block">Execution Cues:</strong>
            <p class="text-muted m-0" id="modalInstructions"></p>
        </div>
    </div>
</div>

<?php if ($isAdmin): ?>
<!-- EDIT EXERCISE MODAL (ADMIN) -->
<div class="ex-modal" id="editExerciseModal" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="ex-modal-backdrop" data-close-edit></div>
    <div class="ex-modal-card card">
        <button type="button" class="ex-modal-close" data-close-edit aria-label="Close">&times;</button>
        <h3 class="card-title mb-md fs-15">Edit Exercise</h3>

        <form action="exercises.php" method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="exercise_id" id="edit_exercise_id">

            <div class="form-group">
                <label>Name</label>
                <input type="text" name="name" id="edit_name" class="form-control" required>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Muscle Group</label>
                    <input type="text" name="muscle_group" id="edit_muscle_group" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Difficulty</label>
                    <select name="difficulty" id="edit_difficulty" class="form-control" required>
                        <option value="Beginner">Beginner</option>
                        <option value="Intermediate">Intermediate</option>
                        <option value="Advanced">Advanced</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Equipment</label>
                <input type="text" name="equipment" id="edit_equipment" class="form-control">
            </div>
            <div class="form-group">
                <label>Video URL</label>
                <input type="url" name="video_url" id="edit_video_url" class="form-control" placeholder="https://...">
            </div>
            <div class="form-group">
                <label>Description</label>
                <input type="text" name="description" id="edit_description" class="form-control">
            </div>
            <div class="form-group">
                <label>Instructions</label>
                <textarea name="instructions" id="edit_instructions" class="form-control" rows="4"></textarea>
            </div>
            <button type="submit" class="btn btn-primary w-full">Save Changes</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php else: ?>
<!-- ==================================================================== -->
<!-- TAB PANEL: GROUP ROUTINES                                            -->
<!-- ==================================================================== -->
<section class="mb-xl">
    <div class="section-header">
        <h2 class="section-title">Group Routines (<?= count($groups); ?>)</h2>
        <a href="exercise_groups.php" class="btn btn-primary btn-sm">+ Build Routine Group</a>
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
                        <strong class="heading-block-sm fs-085">Included Exercises:</strong>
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
                                <input type="hidden" name="redirect" value="exercises.php?tab=groups">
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
        <div class="card text-center p-3-1">
            <p class="text-muted mb-md">No routine groups available yet. Groups you create, or those shared by your trainer, will appear here.</p>
            <a href="exercise_groups.php" class="btn btn-primary btn-sm">Build Your First Routine Group</a>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php 
require_once 'includes/footer.php'; 
?>