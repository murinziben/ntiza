<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_ADMIN);

$pdo   = get_db_connection();
$admin = get_logged_in_user();

// ── Handle POST actions ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/admin/training.php');
    }

    $action = sanitize_input($_POST['action'] ?? '');

    // ── ADD COURSE ───────────────────────────────────────────
    if ($action === 'add_course') {
        $title       = sanitize_input($_POST['title'] ?? '');
        $description = sanitize_input($_POST['description'] ?? '');
        $category    = sanitize_input($_POST['category'] ?? 'general');
        $level       = sanitize_input($_POST['level'] ?? 'beginner');
        $status      = sanitize_input($_POST['status'] ?? 'draft');
        $sort_order  = (int)($_POST['sort_order'] ?? 0);

        if (empty($title)) {
            set_flash_message('error', 'Course title is required.');
            redirect(SITE_URL . '/admin/training.php');
        }

        // Generate slug
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
        $slug = trim($slug, '-');
        // Make unique
        $check = $pdo->prepare("SELECT COUNT(*) FROM training_courses WHERE slug = ?");
        $check->execute([$slug]);
        if ($check->fetchColumn() > 0) {
            $slug .= '-' . time();
        }

        // Thumbnail upload
        $thumbnail = null;
        if (!empty($_FILES['thumbnail']['name'])) {
            $upload_dir = '../uploads/training/thumbnails/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['thumbnail']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp'];
            if (in_array($ext, $allowed) && $_FILES['thumbnail']['size'] < 5242880) {
                $filename = 'course_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['thumbnail']['tmp_name'], $upload_dir . $filename)) {
                    $thumbnail = 'uploads/training/thumbnails/' . $filename;
                }
            }
        }

        $pdo->prepare("INSERT INTO training_courses
            (title, slug, description, category, level, thumbnail, status, sort_order, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$title, $slug, $description, $category, $level,
                       $thumbnail, $status, $sort_order, $admin['id']]);

        log_admin_action($admin['id'], 'Added training course', 'course', null, $title);
        set_flash_message('success', 'Course "' . $title . '" created successfully.');
        redirect(SITE_URL . '/admin/training.php');
    }

    // ── EDIT COURSE ──────────────────────────────────────────
    if ($action === 'edit_course') {
        $id          = (int)($_POST['course_id'] ?? 0);
        $title       = sanitize_input($_POST['title'] ?? '');
        $description = sanitize_input($_POST['description'] ?? '');
        $category    = sanitize_input($_POST['category'] ?? 'general');
        $level       = sanitize_input($_POST['level'] ?? 'beginner');
        $status      = sanitize_input($_POST['status'] ?? 'draft');
        $sort_order  = (int)($_POST['sort_order'] ?? 0);

        $thumb_sql    = '';
        $thumb_params = [];
        if (!empty($_FILES['thumbnail']['name'])) {
            $upload_dir = '../uploads/training/thumbnails/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['thumbnail']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp'];
            if (in_array($ext, $allowed) && $_FILES['thumbnail']['size'] < 5242880) {
                $filename = 'course_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['thumbnail']['tmp_name'], $upload_dir . $filename)) {
                    $thumb_sql    = ', thumbnail = ?';
                    $thumb_params = ['uploads/training/thumbnails/' . $filename];
                }
            }
        }

        $params = array_merge(
            [$title, $description, $category, $level, $status, $sort_order],
            $thumb_params,
            [$id]
        );
        $pdo->prepare("UPDATE training_courses SET
            title=?, description=?, category=?, level=?, status=?, sort_order=?
            $thumb_sql WHERE id=?")
            ->execute($params);

        log_admin_action($admin['id'], 'Updated training course', 'course', $id, $title);
        set_flash_message('success', 'Course updated successfully.');
        redirect(SITE_URL . '/admin/training.php?course_id=' . $id);
    }

    // ── DELETE COURSE ────────────────────────────────────────
    if ($action === 'delete_course') {
        $id = (int)($_POST['course_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT title FROM training_courses WHERE id = ?");
        $stmt->execute([$id]);
        $course = $stmt->fetch();
        if ($course) {
            $pdo->prepare("DELETE FROM training_courses WHERE id = ?")->execute([$id]);
            log_admin_action($admin['id'], 'Deleted training course', 'course', $id, $course['title']);
            set_flash_message('success', 'Course deleted.');
        }
        redirect(SITE_URL . '/admin/training.php');
    }

    // ── ADD LESSON ───────────────────────────────────────────
    if ($action === 'add_lesson') {
        $course_id  = (int)($_POST['course_id'] ?? 0);
        $title      = sanitize_input($_POST['title'] ?? '');
        $type       = sanitize_input($_POST['type'] ?? 'video');
        $content    = $_POST['content'] ?? '';
        $duration   = sanitize_input($_POST['duration'] ?? '');
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $is_free    = isset($_POST['is_free']) ? 1 : 0;
        $status     = sanitize_input($_POST['lesson_status'] ?? 'published');

        if (empty($title) || !$course_id) {
            set_flash_message('error', 'Lesson title and course are required.');
            redirect(SITE_URL . '/admin/training.php?course_id=' . $course_id);
        }

        // File upload for document or video
        $file_path = null;
        if (!empty($_FILES['lesson_file']['name'])) {
            $upload_dir = '../uploads/training/lessons/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['lesson_file']['name'], PATHINFO_EXTENSION));
            $allowed = ['pdf','mp4','mov','avi','webm'];
            if (in_array($ext, $allowed) && $_FILES['lesson_file']['size'] < 524288000) {
                $filename = 'lesson_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['lesson_file']['tmp_name'], $upload_dir . $filename)) {
                    $file_path = 'uploads/training/lessons/' . $filename;
                }
            }
        }

        // Thumbnail upload
        $thumbnail = null;
        if (!empty($_FILES['lesson_thumb']['name'])) {
            $upload_dir = '../uploads/training/thumbnails/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['lesson_thumb']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp'];
            if (in_array($ext, $allowed) && $_FILES['lesson_thumb']['size'] < 5242880) {
                $filename = 'lesson_thumb_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['lesson_thumb']['tmp_name'], $upload_dir . $filename)) {
                    $thumbnail = 'uploads/training/thumbnails/' . $filename;
                }
            }
        }

        $pdo->prepare("INSERT INTO training_lessons
            (course_id, title, type, content, file_path, thumbnail,
             duration, sort_order, is_free, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$course_id, $title, $type, $content, $file_path,
                       $thumbnail, $duration, $sort_order, $is_free, $status]);

        $lesson_id = $pdo->lastInsertId();

        // Handle gallery images
        if ($type === 'gallery' && !empty($_FILES['gallery_images']['name'][0])) {
            $upload_dir = '../uploads/training/gallery/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $captions = $_POST['captions'] ?? [];
            foreach ($_FILES['gallery_images']['tmp_name'] as $i => $tmp) {
                if (!$_FILES['gallery_images']['error'][$i]) {
                    $ext  = strtolower(pathinfo($_FILES['gallery_images']['name'][$i], PATHINFO_EXTENSION));
                    $allowed = ['jpg','jpeg','png','webp'];
                    if (in_array($ext, $allowed)) {
                        $fname = 'gallery_' . time() . '_' . $i . '.' . $ext;
                        if (move_uploaded_file($tmp, $upload_dir . $fname)) {
                            $pdo->prepare("INSERT INTO training_lesson_images
                                (lesson_id, image_path, caption, sort_order) VALUES (?,?,?,?)")
                                ->execute([$lesson_id,
                                    'uploads/training/gallery/' . $fname,
                                    $captions[$i] ?? '', $i]);
                        }
                    }
                }
            }
        }

        log_admin_action($admin['id'], 'Added lesson', 'lesson', $lesson_id, $title);
        set_flash_message('success', 'Lesson "' . $title . '" added.');
        redirect(SITE_URL . '/admin/training.php?course_id=' . $course_id);
    }

    // ── EDIT LESSON ──────────────────────────────────────────
    if ($action === 'edit_lesson') {
        $lesson_id  = (int)($_POST['lesson_id']  ?? 0);
        $course_id  = (int)($_POST['course_id']  ?? 0);
        $title      = sanitize_input($_POST['title']       ?? '');
        $content    = $_POST['content'] ?? '';
        $duration   = sanitize_input($_POST['duration']    ?? '');
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $is_free    = isset($_POST['is_free']) ? 1 : 0;
        $status     = sanitize_input($_POST['lesson_status'] ?? 'published');

        if (empty($title) || !$lesson_id) {
            set_flash_message('error', 'Lesson title is required.');
            redirect(SITE_URL . '/admin/training.php?course_id=' . $course_id . '&tab=lessons');
        }

        // Handle new file upload
        $file_sql    = '';
        $file_params = [];
        if (!empty($_FILES['lesson_file']['name'])) {
            $upload_dir = '../uploads/training/lessons/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['lesson_file']['name'], PATHINFO_EXTENSION));
            $allowed = ['pdf','mp4','mov','avi','webm'];
            if (in_array($ext, $allowed) && $_FILES['lesson_file']['size'] < 524288000) {
                $filename = 'lesson_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['lesson_file']['tmp_name'], $upload_dir . $filename)) {
                    $file_sql    = ', file_path = ?';
                    $file_params = ['uploads/training/lessons/' . $filename];
                }
            }
        }

        // Handle new thumbnail
        $thumb_sql    = '';
        $thumb_params = [];
        if (!empty($_FILES['lesson_thumb']['name'])) {
            $upload_dir = '../uploads/training/thumbnails/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $ext     = strtolower(pathinfo($_FILES['lesson_thumb']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp'];
            if (in_array($ext, $allowed) && $_FILES['lesson_thumb']['size'] < 5242880) {
                $filename = 'lesson_thumb_' . time() . '_' . rand(100,999) . '.' . $ext;
                if (move_uploaded_file($_FILES['lesson_thumb']['tmp_name'], $upload_dir . $filename)) {
                    $thumb_sql    = ', thumbnail = ?';
                    $thumb_params = ['uploads/training/thumbnails/' . $filename];
                }
            }
        }

        $params = array_merge(
            [$title, $content, $duration, $sort_order, $is_free, $status],
            $file_params,
            $thumb_params,
            [$lesson_id]
        );

        $pdo->prepare("UPDATE training_lessons SET
            title=?, content=?, duration=?, sort_order=?,
            is_free=?, status=?
            $file_sql $thumb_sql
            WHERE id=?")
            ->execute($params);

        log_admin_action($admin['id'], 'Updated lesson', 'lesson', $lesson_id, $title);
        set_flash_message('success', 'Lesson updated successfully.');
        redirect(SITE_URL . '/admin/training.php?course_id=' . $course_id . '&tab=lessons');
    }

    // ── DELETE LESSON ────────────────────────────────────────
    if ($action === 'delete_lesson') {
        $lesson_id = (int)($_POST['lesson_id'] ?? 0);
        $course_id = (int)($_POST['course_id'] ?? 0);
        $pdo->prepare("DELETE FROM training_lessons WHERE id = ?")->execute([$lesson_id]);
        set_flash_message('success', 'Lesson deleted.');
        redirect(SITE_URL . '/admin/training.php?course_id=' . $course_id);
    }

    // ── TOGGLE LESSON STATUS ─────────────────────────────────
    if ($action === 'toggle_lesson') {
        $lesson_id = (int)($_POST['lesson_id'] ?? 0);
        $course_id = (int)($_POST['course_id'] ?? 0);
        $pdo->prepare("UPDATE training_lessons SET
            status = IF(status='published','draft','published') WHERE id=?")
            ->execute([$lesson_id]);
        redirect(SITE_URL . '/admin/training.php?course_id=' . $course_id);
    }

    // ── DELETE COMMENT ───────────────────────────────────────
    if ($action === 'delete_comment') {
        $comment_id = (int)($_POST['comment_id'] ?? 0);
        $course_id  = (int)($_POST['course_id'] ?? 0);
        $pdo->prepare("DELETE FROM training_comments WHERE id = ?")->execute([$comment_id]);
        set_flash_message('success', 'Comment deleted.');
        redirect(SITE_URL . '/admin/training.php?course_id=' . $course_id . '&tab=comments');
    }
}

// ── Page state ───────────────────────────────────────────────
$selected_course_id = (int)($_GET['course_id'] ?? 0);
$active_tab         = sanitize_input($_GET['tab'] ?? 'lessons');

// ── Fetch all courses ────────────────────────────────────────
$courses = $pdo->query("
    SELECT c.*,
           COUNT(DISTINCT l.id) AS lesson_count,
           COUNT(DISTINCT e.id) AS enrollment_count
    FROM training_courses c
    LEFT JOIN training_lessons l ON l.course_id = c.id
    LEFT JOIN training_enrollments e ON e.course_id = c.id
    GROUP BY c.id
    ORDER BY c.sort_order ASC, c.created_at DESC
")->fetchAll();

// ── Fetch selected course details ────────────────────────────
$selected_course = null;
$lessons         = [];
$comments        = [];

if ($selected_course_id) {
    $stmt = $pdo->prepare("SELECT * FROM training_courses WHERE id = ?");
    $stmt->execute([$selected_course_id]);
    $selected_course = $stmt->fetch();

    if ($selected_course) {
        $lessons = $pdo->prepare("
            SELECT l.*,
                   COUNT(DISTINCT c.id) AS comment_count,
                   COUNT(DISTINCT p.id) AS completion_count
            FROM training_lessons l
            LEFT JOIN training_comments c ON c.lesson_id = l.id
            LEFT JOIN training_progress p ON p.lesson_id = l.id
            GROUP BY l.id
            ORDER BY l.sort_order ASC, l.created_at ASC
        ");
        $lessons->execute();
        $lessons = $pdo->prepare("
            SELECT l.*,
                   COUNT(DISTINCT c.id) AS comment_count,
                   COUNT(DISTINCT p.id) AS completion_count
            FROM training_lessons l
            LEFT JOIN training_comments c ON c.lesson_id = l.id
            LEFT JOIN training_progress p ON p.lesson_id = l.id
            WHERE l.course_id = ?
            GROUP BY l.id
            ORDER BY l.sort_order ASC, l.created_at ASC
        ");
        $lessons->execute([$selected_course_id]);
        $lessons = $lessons->fetchAll();

        $comments_stmt = $pdo->prepare("
            SELECT tc.*, u.full_name, u.role,
                   COUNT(r.id) AS reply_count
            FROM training_comments tc
            JOIN users u ON u.id = tc.user_id
            JOIN training_lessons l ON l.id = tc.lesson_id
            LEFT JOIN training_comment_replies r ON r.comment_id = tc.id
            WHERE l.course_id = ?
            GROUP BY tc.id
            ORDER BY tc.created_at DESC
            LIMIT 50
        ");
        $comments_stmt->execute([$selected_course_id]);
        $comments = $comments_stmt->fetchAll();
    }
}

// ── Summary stats ─────────────────────────────────────────────
$total_courses     = count($courses);
$published_courses = count(array_filter($courses, fn($c) => $c['status'] === 'published'));
$total_lessons     = (int)$pdo->query("SELECT COUNT(*) FROM training_lessons")->fetchColumn();
$total_enrollments = (int)$pdo->query("SELECT COUNT(*) FROM training_enrollments")->fetchColumn();

$page_title = 'Training';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Training | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
</head>
<body>

<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php include 'includes/topbar.php'; ?>
        <div class="dashboard-content">

            <?php echo display_flash_message(); ?>

            <!-- Page Header -->
            <div class="page-header">
                <div style="display:flex;align-items:center;
                    justify-content:space-between;flex-wrap:wrap;gap:12px;">
                    <div>
                        <h1>Training Management</h1>
                        <p>Create and manage courses, lessons, and monitor learner activity</p>
                    </div>
                    <button class="btn btn-primary" onclick="togglePanel('addCoursePanel')">
                        <i class="fas fa-plus"></i> New Course
                    </button>
                </div>
            </div>

            <!-- Stats -->
            <div class="stats-grid" style="grid-template-columns:repeat(4,1fr);
                margin-bottom:16px;">
                <div class="stat-card kpi-card green">
                    <div class="stat-card-icon stat-icon-green">
                        <i class="fas fa-book-open"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_courses; ?></div>
                        <div class="stat-card-label">Total Courses</div>
                    </div>
                </div>
                <div class="stat-card kpi-card blue">
                    <div class="stat-card-icon stat-icon-blue">
                        <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $published_courses; ?></div>
                        <div class="stat-card-label">Published</div>
                    </div>
                </div>
                <div class="stat-card kpi-card orange">
                    <div class="stat-card-icon stat-icon-orange">
                        <i class="fas fa-film"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_lessons; ?></div>
                        <div class="stat-card-label">Total Lessons</div>
                    </div>
                </div>
                <div class="stat-card kpi-card purple">
                    <div class="stat-card-icon stat-icon-purple">
                        <i class="fas fa-user-graduate"></i>
                    </div>
                    <div class="stat-card-body">
                        <div class="stat-card-value"><?php echo $total_enrollments; ?></div>
                        <div class="stat-card-label">Enrollments</div>
                    </div>
                </div>
            </div>

            <!-- Add Course Panel -->
            <div class="form-panel" id="addCoursePanel">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-plus"
                            style="color:#16a34a;margin-right:6px;"></i>
                        New Course
                    </h3>
                    <button class="btn btn-sm btn-outline"
                        onclick="togglePanel('addCoursePanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="add_course">
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">Course Title <span>*</span></label>
                                <input type="text" name="title" class="form-control"
                                    placeholder="e.g. Maize Production Mastery" required>
                            </div>
                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control"
                                    rows="3"
                                    placeholder="What will learners gain from this course?"></textarea>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Category</label>
                                <select name="category" class="form-control">
                                    <option value="general">General</option>
                                    <option value="crops">Crops</option>
                                    <option value="equipment">Equipment</option>
                                    <option value="irrigation">Irrigation</option>
                                    <option value="business">Agribusiness</option>
                                    <option value="livestock">Livestock</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Level</label>
                                <select name="level" class="form-control">
                                    <option value="beginner">Beginner</option>
                                    <option value="intermediate">Intermediate</option>
                                    <option value="advanced">Advanced</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Thumbnail Image</label>
                                <input type="file" name="thumbnail" class="form-control"
                                    accept=".jpg,.jpeg,.png,.webp">
                                <div class="form-hint">JPG or PNG, max 5MB</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Sort Order</label>
                                <input type="number" name="sort_order"
                                    class="form-control" value="0" min="0">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-control">
                                    <option value="draft">Draft — not visible to public</option>
                                    <option value="published">Published — visible to public</option>
                                </select>
                            </div>
                        </div>
                        <div style="display:flex;gap:10px;margin-top:4px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Create Course
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('addCoursePanel')">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:280px 1fr;gap:16px;">

                <!-- Left: Course List -->
                <div>
                    <div class="dash-card">
                        <div class="dash-card-header">
                            <h3>
                                <i class="fas fa-book-open"
                                    style="color:#16a34a;margin-right:6px;"></i>
                                Courses
                                <span style="font-size:11px;font-weight:400;
                                    color:#6b7280;margin-left:4px;">
                                    (<?php echo $total_courses; ?>)
                                </span>
                            </h3>
                        </div>
                        <?php if (empty($courses)): ?>
                            <div class="dash-empty" style="padding:24px;">
                                <i class="fas fa-book-open"></i>
                                <p>No courses yet.</p>
                            </div>
                        <?php else: ?>
                            <div style="display:flex;flex-direction:column;">
                                <?php foreach ($courses as $course): ?>
                                    <a href="?course_id=<?php echo $course['id']; ?>"
                                        style="display:block;padding:10px 14px;
                                        border-bottom:1px solid #f3f4f6;
                                        text-decoration:none;
                                        background:<?php echo $selected_course_id == $course['id'] ? '#f0fdf4' : '#fff'; ?>;
                                        border-left:3px solid <?php echo $selected_course_id == $course['id'] ? '#16a34a' : 'transparent'; ?>;">
                                        <div style="display:flex;align-items:center;
                                            gap:8px;margin-bottom:4px;">
                                            <?php if ($course['thumbnail']): ?>
                                                <img src="<?php echo SITE_URL . '/' . htmlspecialchars($course['thumbnail'], ENT_QUOTES, 'UTF-8'); ?>"
                                                    style="width:36px;height:36px;
                                                    object-fit:cover;border-radius:6px;
                                                    flex-shrink:0;">
                                            <?php else: ?>
                                                <div style="width:36px;height:36px;
                                                    background:#dcfce7;border-radius:6px;
                                                    display:flex;align-items:center;
                                                    justify-content:center;flex-shrink:0;">
                                                    <i class="fas fa-book-open"
                                                        style="color:#16a34a;font-size:14px;"></i>
                                                </div>
                                            <?php endif; ?>
                                            <div style="min-width:0;">
                                                <div style="font-size:12px;font-weight:600;
                                                    color:#111827;white-space:nowrap;
                                                    overflow:hidden;text-overflow:ellipsis;">
                                                    <?php echo htmlspecialchars($course['title'], ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                                <div style="font-size:10px;color:#6b7280;
                                                    display:flex;gap:6px;margin-top:2px;">
                                                    <span>
                                                        <i class="fas fa-film"
                                                            style="font-size:9px;"></i>
                                                        <?php echo $course['lesson_count']; ?> lessons
                                                    </span>
                                                    <span>
                                                        <i class="fas fa-users"
                                                            style="font-size:9px;"></i>
                                                        <?php echo $course['enrollment_count']; ?>
                                                    </span>
                                                    <span class="status-badge
                                                        <?php echo $course['status'] === 'published' ? 'status-completed' : 'status-pending'; ?>"
                                                        style="font-size:9px;padding:1px 5px;">
                                                        <?php echo ucfirst($course['status']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right: Course Detail -->
                <div>
                    <?php if (!$selected_course): ?>
                        <div class="dash-card">
                            <div class="dash-empty" style="padding:60px 20px;">
                                <i class="fas fa-hand-pointer"></i>
                                <p>Select a course from the left to manage its lessons</p>
                            </div>
                        </div>
                    <?php else: ?>

                        <!-- Course Header -->
                        <div class="dash-card" style="margin-bottom:14px;">
                            <div class="dash-card-header">
                                <div style="display:flex;align-items:center;
                                    gap:10px;min-width:0;">
                                    <?php if ($selected_course['thumbnail']): ?>
                                        <img src="<?php echo SITE_URL . '/' . htmlspecialchars($selected_course['thumbnail'], ENT_QUOTES, 'UTF-8'); ?>"
                                            style="width:42px;height:42px;
                                            object-fit:cover;border-radius:7px;
                                            flex-shrink:0;">
                                    <?php endif; ?>
                                    <div style="min-width:0;">
                                        <h3 style="font-size:14px;">
                                            <?php echo htmlspecialchars($selected_course['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h3>
                                        <div style="display:flex;gap:6px;
                                            flex-wrap:wrap;margin-top:3px;">
                                            <span class="status-badge
                                                <?php echo $selected_course['status'] === 'published' ? 'status-completed' : 'status-pending'; ?>">
                                                <?php echo ucfirst($selected_course['status']); ?>
                                            </span>
                                            <span style="font-size:10px;color:#6b7280;">
                                                <?php echo ucfirst($selected_course['category']); ?>
                                            </span>
                                            <span style="font-size:10px;color:#6b7280;">
                                                <?php echo ucfirst($selected_course['level']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div style="display:flex;gap:6px;flex-shrink:0;">
                                    <button class="btn btn-sm btn-outline"
                                        onclick="openEditCourse(<?php echo htmlspecialchars(json_encode($selected_course), ENT_QUOTES, 'UTF-8'); ?>)">
                                        <i class="fas fa-pen-to-square"></i> Edit
                                    </button>
                                    <form method="POST" style="display:inline;"
                                        onsubmit="return confirm('Delete this course and all its lessons?')">
                                        <?php echo csrf_input_field(); ?>
                                        <input type="hidden" name="action" value="delete_course">
                                        <input type="hidden" name="course_id"
                                            value="<?php echo $selected_course['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Tabs -->
                        <div style="display:flex;gap:4px;margin-bottom:14px;
                            border-bottom:1px solid #e5e7eb;padding-bottom:0;">
                            <?php
                            $tabs = [
                                'lessons'  => ['icon' => 'fa-film',    'label' => 'Lessons (' . count($lessons) . ')'],
                                'add'      => ['icon' => 'fa-plus',    'label' => 'Add Lesson'],
                                'comments' => ['icon' => 'fa-comments','label' => 'Comments (' . count($comments) . ')'],
                            ];
                            foreach ($tabs as $tab_key => $tab):
                                $is_active = $active_tab === $tab_key;
                            ?>
                                <a href="?course_id=<?php echo $selected_course_id; ?>&tab=<?php echo $tab_key; ?>"
                                    style="display:inline-flex;align-items:center;gap:6px;
                                    padding:8px 14px;font-size:12px;font-weight:500;
                                    text-decoration:none;border-bottom:2px solid
                                    <?php echo $is_active ? '#16a34a' : 'transparent'; ?>;
                                    color:<?php echo $is_active ? '#16a34a' : '#6b7280'; ?>;
                                    margin-bottom:-1px;">
                                    <i class="fas <?php echo $tab['icon']; ?>"
                                        style="font-size:11px;"></i>
                                    <?php echo $tab['label']; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <!-- TAB: Lessons -->
                        <?php if ($active_tab === 'lessons'): ?>
                            <?php if (empty($lessons)): ?>
                                <div class="dash-card">
                                    <div class="dash-empty">
                                        <i class="fas fa-film"></i>
                                        <p>No lessons yet. Click "Add Lesson" to start.</p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="dash-card">
                                    <div class="table-responsive">
                                        <table class="dash-table">
                                            <thead>
                                                <tr>
                                                    <th>#</th>
                                                    <th>Lesson</th>
                                                    <th>Type</th>
                                                    <th style="text-align:center;">Comments</th>
                                                    <th style="text-align:center;">Completions</th>
                                                    <th style="text-align:center;">Access</th>
                                                    <th style="text-align:center;">Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($lessons as $i => $lesson): ?>
                                                    <tr>
                                                        <td style="color:#9ca3af;font-size:11px;">
                                                            <?php echo $lesson['sort_order'] ?: $i + 1; ?>
                                                        </td>
                                                        <td>
                                                            <div style="font-weight:600;
                                                                font-size:12px;color:#111827;">
                                                                <?php echo htmlspecialchars($lesson['title'], ENT_QUOTES, 'UTF-8'); ?>
                                                            </div>
                                                            <?php if ($lesson['duration']): ?>
                                                                <div style="font-size:10px;
                                                                    color:#9ca3af;margin-top:2px;">
                                                                    <i class="fas fa-clock"
                                                                        style="font-size:9px;"></i>
                                                                    <?php echo htmlspecialchars($lesson['duration'], ENT_QUOTES, 'UTF-8'); ?>
                                                                </div>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <?php
                                                            $type_icons = [
                                                                'video'    => ['fa-play-circle',   '#2563eb', 'Video'],
                                                                'document' => ['fa-file-pdf',       '#dc2626', 'Document'],
                                                                'article'  => ['fa-newspaper',      '#d97706', 'Article'],
                                                                'gallery'  => ['fa-images',         '#7c3aed', 'Gallery'],
                                                            ];
                                                            $ti = $type_icons[$lesson['type']] ?? ['fa-file', '#6b7280', 'Other'];
                                                            ?>
                                                            <span style="display:inline-flex;
                                                                align-items:center;gap:4px;
                                                                font-size:11px;font-weight:600;
                                                                color:<?php echo $ti[1]; ?>;">
                                                                <i class="fas <?php echo $ti[0]; ?>"></i>
                                                                <?php echo $ti[2]; ?>
                                                            </span>
                                                        </td>
                                                        <td style="text-align:center;
                                                            font-size:12px;">
                                                            <?php echo $lesson['comment_count']; ?>
                                                        </td>
                                                        <td style="text-align:center;
                                                            font-size:12px;">
                                                            <?php echo $lesson['completion_count']; ?>
                                                        </td>
                                                        <td style="text-align:center;">
                                                            <span style="font-size:10px;
                                                                font-weight:600;
                                                                color:<?php echo $lesson['is_free'] ? '#16a34a' : '#d97706'; ?>;">
                                                                <i class="fas <?php echo $lesson['is_free'] ? 'fa-lock-open' : 'fa-lock'; ?>"
                                                                    style="font-size:9px;"></i>
                                                                <?php echo $lesson['is_free'] ? 'Free' : 'Enrolled'; ?>
                                                            </span>
                                                        </td>
                                                        <td style="text-align:center;">
                                                            <form method="POST" style="display:inline;">
                                                                <?php echo csrf_input_field(); ?>
                                                                <input type="hidden" name="action" value="toggle_lesson">
                                                                <input type="hidden" name="lesson_id" value="<?php echo $lesson['id']; ?>">
                                                                <input type="hidden" name="course_id" value="<?php echo $selected_course_id; ?>">
                                                                <button type="submit"
                                                                    class="status-badge <?php echo $lesson['status'] === 'published' ? 'status-completed' : 'status-pending'; ?>"
                                                                    style="border:none;cursor:pointer;
                                                                    background:none;padding:2px 8px;">
                                                                    <?php echo ucfirst($lesson['status']); ?>
                                                                </button>
                                                            </form>
                                                        </td>
                                                        <td>
                                                            <div style="display:flex;gap:5px;">
                                                                <a href="<?php echo SITE_URL; ?>/pages/training.php"
                                                                    target="_blank"
                                                                    class="btn btn-sm btn-outline"
                                                                    title="Preview on site">
                                                                    <i class="fas fa-eye"></i>
                                                                </a>
                                                                <button class="btn btn-sm btn-outline"
                                                                    onclick="openEditLesson(<?php echo htmlspecialchars(json_encode([
                                                                        'id'         => $lesson['id'],
                                                                        'title'      => $lesson['title'],
                                                                        'type'       => $lesson['type'],
                                                                        'content'    => $lesson['content'],
                                                                        'duration'   => $lesson['duration'],
                                                                        'sort_order' => $lesson['sort_order'],
                                                                        'is_free'    => $lesson['is_free'],
                                                                        'status'     => $lesson['status'],
                                                                        'file_path'  => $lesson['file_path'],
                                                                    ]), ENT_QUOTES, 'UTF-8'); ?>)">
                                                                    <i class="fas fa-pen-to-square"></i>
                                                                </button>
                                                                <form method="POST" style="display:inline;"
                                                                    onsubmit="return confirm('Delete this lesson?')">
                                                                    <?php echo csrf_input_field(); ?>
                                                                    <input type="hidden" name="action" value="delete_lesson">
                                                                    <input type="hidden" name="lesson_id" value="<?php echo $lesson['id']; ?>">
                                                                    <input type="hidden" name="course_id" value="<?php echo $selected_course_id; ?>">
                                                                    <button type="submit" class="btn btn-sm btn-danger">
                                                                        <i class="fas fa-trash"></i>
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>

                        <!-- TAB: Add Lesson -->
                        <?php elseif ($active_tab === 'add'): ?>
                            <div class="dash-card">
                                <div class="dash-card-header">
                                    <h3>
                                        <i class="fas fa-plus"
                                            style="color:#16a34a;margin-right:6px;"></i>
                                        Add Lesson to "<?php echo htmlspecialchars($selected_course['title'], ENT_QUOTES, 'UTF-8'); ?>"
                                    </h3>
                                </div>
                                <div class="dash-card-body">
                                    <form method="POST" enctype="multipart/form-data"
                                        id="lessonForm">
                                        <?php echo csrf_input_field(); ?>
                                        <input type="hidden" name="action" value="add_lesson">
                                        <input type="hidden" name="course_id"
                                            value="<?php echo $selected_course_id; ?>">

                                        <div style="display:grid;
                                            grid-template-columns:1fr 1fr;gap:16px;">

                                            <div class="form-group" style="grid-column:span 2;">
                                                <label class="form-label">Lesson Title <span>*</span></label>
                                                <input type="text" name="title"
                                                    class="form-control"
                                                    placeholder="e.g. Introduction to Soil Preparation"
                                                    required>
                                            </div>

                                            <div class="form-group">
                                                <label class="form-label">Content Type <span>*</span></label>
                                                <select name="type" class="form-control"
                                                    id="lessonType"
                                                    onchange="switchLessonType(this.value)">
                                                    <option value="video">
                                                        Video — YouTube or uploaded file
                                                    </option>
                                                    <option value="document">
                                                        Document — PDF guide or manual
                                                    </option>
                                                    <option value="article">
                                                        Article — Written lesson
                                                    </option>
                                                    <option value="gallery">
                                                        Gallery — Image collection
                                                    </option>
                                                </select>
                                            </div>

                                            <div class="form-group">
                                                <label class="form-label">Duration</label>
                                                <input type="text" name="duration"
                                                    class="form-control"
                                                    placeholder="e.g. 12:30 or 5 min read">
                                            </div>

                                            <!-- VIDEO fields -->
                                            <div id="videoFields"
                                                style="grid-column:span 2;">
                                                <div class="form-group">
                                                    <label class="form-label">
                                                        YouTube URL or Video Link
                                                    </label>
                                                    <input type="url" name="content"
                                                        id="videoContent"
                                                        class="form-control"
                                                        placeholder="https://www.youtube.com/watch?v=...">
                                                    <div class="form-hint">
                                                        Paste a YouTube link. Or upload a video file below.
                                                    </div>
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">
                                                        Or Upload Video File
                                                    </label>
                                                    <input type="file" name="lesson_file"
                                                        class="form-control"
                                                        accept=".mp4,.mov,.avi,.webm">
                                                    <div class="form-hint">MP4, MOV or WebM. Max 500MB.</div>
                                                </div>
                                            </div>

                                            <!-- DOCUMENT fields -->
                                            <div id="documentFields"
                                                style="grid-column:span 2;display:none;">
                                                <div class="form-group">
                                                    <label class="form-label">
                                                        Upload PDF Document <span>*</span>
                                                    </label>
                                                    <input type="file"
                                                        name="lesson_file"
                                                        class="form-control"
                                                        accept=".pdf">
                                                    <div class="form-hint">PDF only. Max 500MB.</div>
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Description</label>
                                                    <textarea name="content"
                                                        class="form-control" rows="3"
                                                        placeholder="Brief description of this document..."></textarea>
                                                </div>
                                            </div>

                                            <!-- ARTICLE fields -->
                                            <div id="articleFields"
                                                style="grid-column:span 2;display:none;">
                                                <div class="form-group">
                                                    <label class="form-label">
                                                        Article Content <span>*</span>
                                                    </label>
                                                    <textarea name="content"
                                                        id="articleContent"
                                                        class="form-control"
                                                        rows="12"
                                                        placeholder="Write the full lesson article here. You can use basic HTML for formatting."></textarea>
                                                    <div class="form-hint">
                                                        You can use basic HTML:
                                                        &lt;h3&gt;, &lt;p&gt;, &lt;ul&gt;, &lt;strong&gt;, &lt;em&gt;
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- GALLERY fields -->
                                            <div id="galleryFields"
                                                style="grid-column:span 2;display:none;">
                                                <div class="form-group">
                                                    <label class="form-label">
                                                        Upload Images <span>*</span>
                                                    </label>
                                                    <input type="file"
                                                        name="gallery_images[]"
                                                        class="form-control"
                                                        accept=".jpg,.jpeg,.png,.webp"
                                                        multiple
                                                        id="galleryInput"
                                                        onchange="previewGallery(this)">
                                                    <div class="form-hint">
                                                        Select multiple images. JPG or PNG. Max 5MB each.
                                                    </div>
                                                </div>
                                                <div id="galleryPreview"
                                                    style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Gallery Description</label>
                                                    <textarea name="content"
                                                        class="form-control" rows="2"
                                                        placeholder="Describe this image gallery..."></textarea>
                                                </div>
                                            </div>

                                            <!-- Shared fields -->
                                            <div class="form-group">
                                                <label class="form-label">
                                                    Thumbnail Image
                                                </label>
                                                <input type="file" name="lesson_thumb"
                                                    class="form-control"
                                                    accept=".jpg,.jpeg,.png,.webp">
                                                <div class="form-hint">
                                                    Optional. Auto-generated for YouTube videos.
                                                </div>
                                            </div>

                                            <div class="form-group">
                                                <label class="form-label">Sort Order</label>
                                                <input type="number" name="sort_order"
                                                    class="form-control"
                                                    value="<?php echo count($lessons) + 1; ?>"
                                                    min="0">
                                            </div>

                                            <div class="form-group">
                                                <label class="form-label">Status</label>
                                                <select name="lesson_status"
                                                    class="form-control">
                                                    <option value="published">Published</option>
                                                    <option value="draft">Draft</option>
                                                </select>
                                            </div>

                                            <div class="form-group">
                                                <label style="display:flex;
                                                    align-items:center;gap:8px;cursor:pointer;">
                                                    <input type="checkbox" name="is_free"
                                                        value="1" checked
                                                        style="width:15px;height:15px;
                                                        accent-color:#16a34a;">
                                                    <span class="form-label" style="margin:0;">
                                                        Free preview
                                                        (visible without enrollment)
                                                    </span>
                                                </label>
                                            </div>

                                        </div>

                                        <div style="display:flex;gap:10px;margin-top:8px;">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-plus"></i> Add Lesson
                                            </button>
                                            <a href="?course_id=<?php echo $selected_course_id; ?>"
                                                class="btn btn-outline">Cancel</a>
                                        </div>
                                    </form>
                                </div>
                            </div>

                        <!-- TAB: Comments -->
                        <?php elseif ($active_tab === 'comments'): ?>
                            <?php if (empty($comments)): ?>
                                <div class="dash-card">
                                    <div class="dash-empty">
                                        <i class="fas fa-comments"></i>
                                        <p>No comments on this course yet.</p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="dash-card">
                                    <div class="dash-card-header">
                                        <h3>
                                            <i class="fas fa-comments"
                                                style="color:#16a34a;margin-right:6px;"></i>
                                            Comments
                                            <span style="font-size:11px;font-weight:400;
                                                color:#6b7280;margin-left:4px;">
                                                (<?php echo count($comments); ?>)
                                            </span>
                                        </h3>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="dash-table">
                                            <thead>
                                                <tr>
                                                    <th>User</th>
                                                    <th>Comment</th>
                                                    <th style="text-align:center;">Replies</th>
                                                    <th>Date</th>
                                                    <th>Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($comments as $c): ?>
                                                    <tr>
                                                        <td>
                                                            <div style="font-size:12px;
                                                                font-weight:600;color:#111827;">
                                                                <?php echo htmlspecialchars($c['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                            </div>
                                                            <div style="font-size:10px;
                                                                color:#9ca3af;">
                                                                <?php echo ucfirst($c['role']); ?>
                                                            </div>
                                                        </td>
                                                        <td style="max-width:280px;">
                                                            <div style="font-size:12px;
                                                                color:#374151;
                                                                white-space:nowrap;
                                                                overflow:hidden;
                                                                text-overflow:ellipsis;">
                                                                <?php echo htmlspecialchars($c['comment'], ENT_QUOTES, 'UTF-8'); ?>
                                                            </div>
                                                        </td>
                                                        <td style="text-align:center;
                                                            font-size:12px;">
                                                            <?php echo $c['reply_count']; ?>
                                                        </td>
                                                        <td style="font-size:11px;
                                                            color:#9ca3af;white-space:nowrap;">
                                                            <?php echo format_date($c['created_at']); ?>
                                                        </td>
                                                        <td>
                                                            <form method="POST"
                                                                style="display:inline;"
                                                                onsubmit="return confirm('Delete this comment?')">
                                                                <?php echo csrf_input_field(); ?>
                                                                <input type="hidden"
                                                                    name="action"
                                                                    value="delete_comment">
                                                                <input type="hidden"
                                                                    name="comment_id"
                                                                    value="<?php echo $c['id']; ?>">
                                                                <input type="hidden"
                                                                    name="course_id"
                                                                    value="<?php echo $selected_course_id; ?>">
                                                                <button type="submit"
                                                                    class="btn btn-sm btn-danger">
                                                                    <i class="fas fa-trash"></i>
                                                                </button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                    <?php endif; ?>
                </div>
            </div>

            <!-- Edit Lesson Panel -->
            <div class="form-panel" id="editLessonPanel">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-pen-to-square"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Edit Lesson
                    </h3>
                    <button class="btn btn-sm btn-outline"
                        onclick="togglePanel('editLessonPanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <form method="POST" enctype="multipart/form-data" id="editLessonForm">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="edit_lesson">
                        <input type="hidden" name="lesson_id" id="el_id">
                        <input type="hidden" name="course_id"
                            value="<?php echo $selected_course_id; ?>">

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">Lesson Title <span>*</span></label>
                                <input type="text" name="title" id="el_title"
                                    class="form-control" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Type</label>
                                <input type="text" id="el_type_display"
                                    class="form-control" readonly
                                    style="background:#f9fafb;color:#6b7280;">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Duration</label>
                                <input type="text" name="duration" id="el_duration"
                                    class="form-control"
                                    placeholder="e.g. 12:30 or 5 min read">
                            </div>

                            <!-- Content field -->
                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label" id="el_content_label">
                                    YouTube URL / Content
                                </label>
                                <textarea name="content" id="el_content"
                                    class="form-control" rows="4"
                                    placeholder="YouTube URL for video, or article text..."></textarea>
                            </div>

                            <!-- Current file -->
                            <div class="form-group" id="el_current_file_wrap"
                                style="grid-column:span 2;display:none;">
                                <label class="form-label">Current File</label>
                                <div id="el_current_file"
                                    style="font-size:12px;color:#6b7280;background:#f9fafb;
                                    padding:8px 12px;border-radius:6px;border:1px solid #e5e7eb;">
                                </div>
                            </div>

                            <!-- Replace file -->
                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">Replace File</label>
                                <input type="file" name="lesson_file"
                                    class="form-control"
                                    accept=".pdf,.mp4,.mov,.avi,.webm">
                                <div class="form-hint">
                                    Leave empty to keep current file.
                                    PDF for documents, MP4/MOV for videos.
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Sort Order</label>
                                <input type="number" name="sort_order" id="el_sort"
                                    class="form-control" min="0">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Status</label>
                                <select name="lesson_status" id="el_status"
                                    class="form-control">
                                    <option value="published">Published</option>
                                    <option value="draft">Draft</option>
                                </select>
                            </div>

                            <div class="form-group" style="grid-column:span 2;">
                                <label style="display:flex;align-items:center;
                                    gap:8px;cursor:pointer;">
                                    <input type="checkbox" name="is_free" id="el_is_free"
                                        value="1"
                                        style="width:15px;height:15px;accent-color:#16a34a;">
                                    <span class="form-label" style="margin:0;">
                                        Free preview (visible without enrollment)
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div style="display:flex;gap:10px;margin-top:4px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-floppy-disk"></i> Save Changes
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('editLessonPanel')">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Edit Course Panel -->
            <div class="form-panel" id="editCoursePanel">
                <div class="dash-card-header">
                    <h3>
                        <i class="fas fa-pen-to-square"
                            style="color:#16a34a;margin-right:6px;"></i>
                        Edit Course
                    </h3>
                    <button class="btn btn-sm btn-outline"
                        onclick="togglePanel('editCoursePanel')">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div class="dash-card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="action" value="edit_course">
                        <input type="hidden" name="course_id" id="edit_course_id">
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">Course Title <span>*</span></label>
                                <input type="text" name="title" id="edit_course_title"
                                    class="form-control" required>
                            </div>
                            <div class="form-group" style="grid-column:span 2;">
                                <label class="form-label">Description</label>
                                <textarea name="description" id="edit_course_desc"
                                    class="form-control" rows="3"></textarea>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Category</label>
                                <select name="category" id="edit_course_cat"
                                    class="form-control">
                                    <option value="general">General</option>
                                    <option value="crops">Crops</option>
                                    <option value="equipment">Equipment</option>
                                    <option value="irrigation">Irrigation</option>
                                    <option value="business">Agribusiness</option>
                                    <option value="livestock">Livestock</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Level</label>
                                <select name="level" id="edit_course_level"
                                    class="form-control">
                                    <option value="beginner">Beginner</option>
                                    <option value="intermediate">Intermediate</option>
                                    <option value="advanced">Advanced</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Replace Thumbnail</label>
                                <input type="file" name="thumbnail" class="form-control"
                                    accept=".jpg,.jpeg,.png,.webp">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Status</label>
                                <select name="status" id="edit_course_status"
                                    class="form-control">
                                    <option value="draft">Draft</option>
                                    <option value="published">Published</option>
                                </select>
                            </div>
                        </div>
                        <div style="display:flex;gap:10px;margin-top:4px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-floppy-disk"></i> Save Changes
                            </button>
                            <button type="button" class="btn btn-outline"
                                onclick="togglePanel('editCoursePanel')">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
function openEditLesson(lesson) {
    document.getElementById('el_id').value       = lesson.id;
    document.getElementById('el_title').value    = lesson.title;
    document.getElementById('el_duration').value = lesson.duration || '';
    document.getElementById('el_content').value  = lesson.content  || '';
    document.getElementById('el_sort').value     = lesson.sort_order || 0;
    document.getElementById('el_status').value   = lesson.status;
    document.getElementById('el_is_free').checked = lesson.is_free == 1;
    document.getElementById('el_type_display').value =
        lesson.type.charAt(0).toUpperCase() + lesson.type.slice(1);

    // Content label based on type
    var labels = {
        video:    'YouTube URL (or leave empty if using uploaded file)',
        document: 'Description',
        article:  'Article Content (HTML allowed)',
        gallery:  'Gallery Description',
    };
    document.getElementById('el_content_label').textContent =
        labels[lesson.type] || 'Content';

    // Show current file if exists
    var fileWrap = document.getElementById('el_current_file_wrap');
    var fileDiv  = document.getElementById('el_current_file');
    if (lesson.file_path) {
        fileDiv.innerHTML =
            '<i class="fas fa-file" style="margin-right:6px;color:#16a34a;"></i>' +
            lesson.file_path +
            ' <a href="<?php echo SITE_URL; ?>/' + lesson.file_path +
            '" target="_blank" style="color:#2563eb;margin-left:8px;font-size:11px;">' +
            '<i class="fas fa-external-link-alt"></i> View</a>';
        fileWrap.style.display = 'block';
    } else {
        fileWrap.style.display = 'none';
    }

    // Close other panels
    document.getElementById('addCoursePanel').classList.remove('open');
    document.getElementById('editCoursePanel').classList.remove('open');

    var panel = document.getElementById('editLessonPanel');
    panel.classList.add('open');
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function togglePanel(id) {
    var panel = document.getElementById(id);
    panel.classList.toggle('open');
    if (panel.classList.contains('open')) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function openEditCourse(course) {
    document.getElementById('edit_course_id').value    = course.id;
    document.getElementById('edit_course_title').value = course.title;
    document.getElementById('edit_course_desc').value  = course.description || '';
    document.getElementById('edit_course_cat').value   = course.category;
    document.getElementById('edit_course_level').value = course.level;
    document.getElementById('edit_course_status').value = course.status;
    document.getElementById('addCoursePanel').classList.remove('open');
    var panel = document.getElementById('editCoursePanel');
    panel.classList.add('open');
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function switchLessonType(type) {
    var sections = ['videoFields','documentFields','articleFields','galleryFields'];
    sections.forEach(function(id) {
        document.getElementById(id).style.display = 'none';
    });
    document.getElementById(type + 'Fields').style.display = 'block';

    // Fix name attribute on content fields to avoid conflicts
    var videoContent = document.getElementById('videoContent');
    if (videoContent) {
        videoContent.name = type === 'video' ? 'content' : 'video_url_unused';
    }
}

function previewGallery(input) {
    var preview = document.getElementById('galleryPreview');
    preview.innerHTML = '';
    if (input.files) {
        Array.from(input.files).forEach(function(file) {
            var reader = new FileReader();
            reader.onload = function(e) {
                var div = document.createElement('div');
                div.style.cssText = 'position:relative;width:80px;height:80px;';
                var img = document.createElement('img');
                img.src = e.target.result;
                img.style.cssText = 'width:80px;height:80px;object-fit:cover;' +
                    'border-radius:6px;border:1px solid #e5e7eb;';
                div.appendChild(img);
                preview.appendChild(div);
            };
            reader.readAsDataURL(file);
        });
    }
}
</script>

<?php include 'includes/dashboard_footer.php'; ?>