<?php
/**
 * blog.php
 * Physical Wellbeing Blog & Educational Articles
 * Forma Wellbeing - COM6011 Web Application Development
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/db.php';

// Check if active user has Administrative (PT) privileges
$isAdmin = isset($_SESSION['role']) && $_SESSION['role'] === 'PT';
$userId  = $_SESSION['user_id'] ?? null;

$successMsg = '';
$errorMsg   = '';

// ============================================================================
// 1. HANDLE ADMIN CRUD POST ACTIONS (INSERT, UPDATE, DELETE)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
    $action = $_POST['action'] ?? '';

    // A. INSERT NEW BLOG POST
    if ($action === 'add_post') {
        $title    = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? 'Physical Wellbeing');
        $content  = trim($_POST['content'] ?? '');
        $status   = trim($_POST['status'] ?? 'Published');

        if (!empty($title) && !empty($content)) {
            try {
                $stmtAdd = $pdo->prepare("
                    INSERT INTO Blog_Post (title, content, user_id, category, date_published, date_updated, status)
                    VALUES (:title, :content, :user_id, :category, CURDATE(), CURDATE(), :status)
                ");
                $stmtAdd->execute([
                    'title'    => $title,
                    'content'  => $content,
                    'user_id'  => $userId,
                    'category' => $category,
                    'status'   => $status
                ]);
                $successMsg = "Article '" . htmlspecialchars($title) . "' published successfully!";
            } catch (PDOException $e) {
                error_log("Add Blog Error: " . $e->getMessage());
                $errorMsg = "Failed to publish new blog post.";
            }
        } else {
            $errorMsg = "Please provide both a title and content for the article.";
        }
    }

    // B. UPDATE EXISTING BLOG POST
    if ($action === 'edit_post') {
        $postId   = (int)($_POST['post_id'] ?? 0);
        $title    = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? 'Physical Wellbeing');
        $content  = trim($_POST['content'] ?? '');
        $status   = trim($_POST['status'] ?? 'Published');

        if ($postId > 0 && !empty($title) && !empty($content)) {
            try {
                $stmtEdit = $pdo->prepare("
                    UPDATE Blog_Post
                    SET title = :title, content = :content, category = :category, status = :status, date_updated = CURDATE()
                    WHERE post_id = :post_id
                ");
                $stmtEdit->execute([
                    'title'   => $title,
                    'content' => $content,
                    'category'=> $category,
                    'status'  => $status,
                    'post_id' => $postId
                ]);
                $successMsg = "Article updated successfully!";
            } catch (PDOException $e) {
                error_log("Edit Blog Error: " . $e->getMessage());
                $errorMsg = "Failed to update blog post.";
            }
        } else {
            $errorMsg = "Invalid article update parameters.";
        }
    }

    // C. DELETE BLOG POST
    if ($action === 'delete_post') {
        $postId = (int)($_POST['post_id'] ?? 0);

        if ($postId > 0) {
            try {
                $stmtDelete = $pdo->prepare("DELETE FROM Blog_Post WHERE post_id = :post_id");
                $stmtDelete->execute(['post_id' => $postId]);
                $successMsg = "Article removed from blog.";
            } catch (PDOException $e) {
                error_log("Delete Blog Error: " . $e->getMessage());
                $errorMsg = "Failed to delete article.";
            }
        }
    }
}

// ============================================================================
// 2. FETCH BLOG POSTS (MAIN FEATURED + SIDEBAR LIST)
// ============================================================================
$filterCat = trim($_GET['category'] ?? '');
$mainId    = (int)($_GET['id'] ?? 0);

$posts      = [];
$categories = [];

try {
    $sql = "
        SELECT bp.*, u.first_name, u.last_name 
        FROM Blog_Post bp
        JOIN User u ON bp.user_id = u.user_id
        WHERE " . ($isAdmin ? "1=1" : "bp.status = 'Published'");

    $params = [];
    if (!empty($filterCat)) {
        $sql .= " AND bp.category = :category";
        $params['category'] = $filterCat;
    }
    $sql .= " ORDER BY `bp`.`date_published` DESC";

    $stmtPosts = $pdo->prepare($sql);
    $stmtPosts->execute($params);
    $posts = $stmtPosts->fetchAll();

    $stmtCats = $pdo->query("SELECT DISTINCT category FROM Blog_Post WHERE category IS NOT NULL AND category != ''");
    $categories = $stmtCats->fetchAll(PDO::FETCH_COLUMN);

} catch (PDOException $e) {
    error_log("Blog List Fetch Error: " . $e->getMessage());
    $errorMsg = "Unable to load blog articles.";
}

// Pick the main featured post: the one matching ?id=, else the most recent
$mainPost    = null;
$sidebarPosts = [];
if (!empty($posts)) {
    if ($mainId > 0) {
        foreach ($posts as $p) {
            if ((int)$p['post_id'] === $mainId) { $mainPost = $p; break; }
        }
    }
    if (!$mainPost) {
        $mainPost = $posts[0]; // most recent
    }
    foreach ($posts as $p) {
        if ((int)$p['post_id'] !== (int)$mainPost['post_id']) {
            $sidebarPosts[] = $p;
        }
    }
}

$pageTitle = $mainPost ? $mainPost['title'] : "Wellbeing Blog";
require_once 'includes/header.php';
?>

<div class="page-intro">
    <h1>The Forma Approach</h1>
    <p>Train with intent. Recover with purpose. Repeat.</p>
</div>

<?php if (!empty($successMsg)): ?>
    <div class="card mb-lg alert-success">
        <?= htmlspecialchars($successMsg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($errorMsg)): ?>
    <div class="error-message"><?= htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>

<!-- Category Filter Bar -->
<section class="card mb-xl">
    <form method="GET" action="blog.php" class="filter-bar">
        <div class="filter-field">
            <label for="category" class="form-group mb-025">Filter by Category</label>
            <select name="category" id="category" class="form-control">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= htmlspecialchars($cat); ?>" <?= $filterCat === $cat ? 'selected' : ''; ?>>
                        <?= htmlspecialchars($cat); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary btn-fixed-height">Filter</button>
        <a href="blog.php" class="btn btn-secondary btn-fixed-height">Reset</a>
    </form>
</section>

<!-- ADMIN ONLY: CREATE NEW ARTICLE FORM (INSERT) -->
<?php if ($isAdmin): ?>
    <section class="card mb-xl card-accent">
        <div class="card-header">
            <h2 class="card-title">+ Publish New Wellbeing Article</h2>
            <span class="role-pill pt">PT Control</span>
        </div>

        <form action="blog.php" method="POST">
            <input type="hidden" name="action" value="add_post">

            <div class="grid-3 mb-md">
                <div class="form-group mb-0">
                    <label for="title">Article Title *</label>
                    <input type="text" id="title" name="title" class="form-control" placeholder="e.g. Fueling Your Recovery" required>
                </div>

                <div class="form-group mb-0">
                    <label for="category_input">Category *</label>
                    <input type="text" id="category_input" name="category" class="form-control" value="Physical Wellbeing" required>
                </div>

                <div class="form-group mb-0">
                    <label for="status">Publication Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="Published">Published</option>
                        <option value="Draft">Draft</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="content">Article Body Content *</label>
                <textarea id="content" name="content" class="form-control" rows="6" placeholder="Write educational advice, technique breakdowns, or recovery guidelines..." required></textarea>
            </div>

            <button type="submit" class="btn btn-primary">+ Publish Article</button>
        </form>
    </section>
<?php endif; ?>

<?php if ($mainPost): ?>
<!-- ==================================================================== -->
<!-- 3fr (FEATURED ARTICLE) | 1fr (PAST ARTICLES SIDEBAR)                 -->
<!-- ==================================================================== -->
<div class="blog-layout mb-xl">

    <!-- FEATURED / MAIN ARTICLE (3fr) -->
    <article class="card blog-feature">
        <div class="section-header section-header-plain mb-md">
            <span class="role-pill client"><?= htmlspecialchars($mainPost['category'] ?? 'Physical Wellbeing'); ?></span>
            <small class="text-muted">
                Published: <?= htmlspecialchars(date('M j, Y', strtotime($mainPost['date_published']))); ?> |
                By <?= htmlspecialchars($mainPost['first_name'] . ' ' . $mainPost['last_name']); ?>
            </small>
        </div>

        <h1 class="hero-title fs-22 text-brand mb-md">
            <?= htmlspecialchars($mainPost['title']); ?>
        </h1>

        <div class="article-body mb-xl">
            <?= nl2br(htmlspecialchars($mainPost['content'])); ?>
        </div>

        <?php if ($isAdmin): ?>
            <div class="card-footer" style="gap: 1rem;">
                <details>
                    <summary class="btn btn-secondary btn-sm summary-btn">Edit Article</summary>
                    <form action="blog.php?id=<?= (int)$mainPost['post_id']; ?>" method="POST" class="inline-panel mt-1">
                        <input type="hidden" name="action" value="edit_post">
                        <input type="hidden" name="post_id" value="<?= (int)$mainPost['post_id']; ?>">

                        <div class="form-group">
                            <label>Title</label>
                            <input type="text" name="title" class="form-control" value="<?= htmlspecialchars($mainPost['title']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Category</label>
                            <input type="text" name="category" class="form-control" value="<?= htmlspecialchars($mainPost['category']); ?>">
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status" class="form-control">
                                <option value="Published" <?= $mainPost['status'] === 'Published' ? 'selected' : ''; ?>>Published</option>
                                <option value="Draft" <?= $mainPost['status'] === 'Draft' ? 'selected' : ''; ?>>Draft</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Content</label>
                            <textarea name="content" class="form-control" rows="8" required><?= htmlspecialchars($mainPost['content']); ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-full">Save Changes</button>
                    </form>
                </details>

                <form action="blog.php" method="POST" onsubmit="return confirm('Permanently delete this article?');">
                    <input type="hidden" name="action" value="delete_post">
                    <input type="hidden" name="post_id" value="<?= (int)$mainPost['post_id']; ?>">
                    <button type="submit" class="btn btn-secondary btn-sm btn-danger">Delete Article</button>
                </form>
            </div>
        <?php endif; ?>
    </article>

    <!-- PAST ARTICLES SIDEBAR (1fr) -->
    <aside class="blog-sidebar">
        <h2 class="section-title mb-md">Past Articles</h2>

        <?php if (!empty($sidebarPosts)): ?>
            <div class="blog-sidebar-list">
                <?php foreach ($sidebarPosts as $post): ?>
                    <a href="blog.php?id=<?= (int)$post['post_id']; ?><?= $filterCat ? '&category=' . urlencode($filterCat) : ''; ?>" class="card blog-side-card">
                        <span class="role-pill client mb-xs"><?= htmlspecialchars($post['category'] ?? 'Wellbeing'); ?></span>
                        <h3 class="card-title fs-1 mb-xs"><?= htmlspecialchars($post['title']); ?></h3>
                        <small class="text-muted">
                            <?= htmlspecialchars(date('M j, Y', strtotime($post['date_published']))); ?>
                        </small>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted">No other articles yet.</p>
        <?php endif; ?>
    </aside>

</div>

<?php else: ?>
    <div class="card text-center p-3-1">
        <p class="text-muted mb-md">No articles found<?= $filterCat ? ' in this category' : ''; ?>.</p>
        <?php if ($filterCat): ?>
            <a href="blog.php" class="btn btn-secondary btn-sm">Reset Filter</a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php 
require_once 'includes/footer.php'; 
?>