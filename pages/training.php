<?php
require_once '../includes/bootstrap.php';

$pdo = get_db_connection();

// ── Handle AJAX requests ─────────────────────────────────────
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');

    // Get lesson content
    if ($_GET['ajax'] === 'lesson' && isset($_GET['id'])) {
        $lesson_id = (int)$_GET['id'];
        $stmt = $pdo->prepare("
            SELECT l.*, c.title AS course_title, c.id AS course_id
            FROM training_lessons l
            JOIN training_courses c ON c.id = l.course_id
            WHERE l.id = ? AND l.status = 'published'
        ");
        $stmt->execute([$lesson_id]);
        $lesson = $stmt->fetch();

        if (!$lesson) {
            echo json_encode(['error' => 'Lesson not found']);
            exit;
        }

        // Gallery images
        $images = [];
        if ($lesson['type'] === 'gallery') {
            $img_stmt = $pdo->prepare("
                SELECT * FROM training_lesson_images
                WHERE lesson_id = ? ORDER BY sort_order ASC
            ");
            $img_stmt->execute([$lesson_id]);
            $images = $img_stmt->fetchAll();
        }

        // Mark progress if logged in
        if (is_logged_in()) {
            try {
                $pdo->prepare("
                    INSERT IGNORE INTO training_progress
                    (user_id, lesson_id, course_id)
                    VALUES (?, ?, ?)
                ")->execute([$_SESSION['user_id'], $lesson_id, $lesson['course_id']]);
            } catch (Exception $e) {}
        }

        // Comments
        $comments_stmt = $pdo->prepare("
            SELECT tc.*, u.full_name, u.role, u.profile_photo
            FROM training_comments tc
            JOIN users u ON u.id = tc.user_id
            WHERE tc.lesson_id = ? AND tc.is_visible = 1
            ORDER BY tc.created_at DESC
        ");
        $comments_stmt->execute([$lesson_id]);
        $comments = $comments_stmt->fetchAll();

        // Replies for each comment
        foreach ($comments as &$comment) {
            $r_stmt = $pdo->prepare("
                SELECT r.*, u.full_name, u.role
                FROM training_comment_replies r
                JOIN users u ON u.id = r.user_id
                WHERE r.comment_id = ? AND r.is_visible = 1
                ORDER BY r.created_at ASC
            ");
            $r_stmt->execute([$comment['id']]);
            $comment['replies'] = $r_stmt->fetchAll();
        }
        unset($comment);

        echo json_encode([
            'lesson'   => $lesson,
            'images'   => $images,
            'comments' => $comments,
            'site_url' => SITE_URL,
        ]);
        exit;
    }

    // Get course lessons
    if ($_GET['ajax'] === 'course' && isset($_GET['id'])) {
        $course_id = (int)$_GET['id'];

        // Auto-enroll if logged in
        if (is_logged_in()) {
            try {
                $pdo->prepare("
                    INSERT IGNORE INTO training_enrollments
                    (course_id, user_id) VALUES (?, ?)
                ")->execute([$course_id, $_SESSION['user_id']]);
            } catch (Exception $e) {}
        }

        $stmt = $pdo->prepare("
            SELECT * FROM training_courses
            WHERE id = ? AND status = 'published'
        ");
        $stmt->execute([$course_id]);
        $course = $stmt->fetch();

        if (!$course) {
            echo json_encode(['error' => 'Course not found']);
            exit;
        }

        $lessons_stmt = $pdo->prepare("
            SELECT l.*,
                   COUNT(DISTINCT c.id) AS comment_count
            FROM training_lessons l
            LEFT JOIN training_comments c ON c.lesson_id = l.id
            WHERE l.course_id = ? AND l.status = 'published'
            GROUP BY l.id
            ORDER BY l.sort_order ASC, l.created_at ASC
        ");
        $lessons_stmt->execute([$course_id]);
        $lessons = $lessons_stmt->fetchAll();

        // Progress
        $progress = [];
        if (is_logged_in()) {
            $p_stmt = $pdo->prepare("
                SELECT lesson_id FROM training_progress
                WHERE user_id = ? AND course_id = ?
            ");
            $p_stmt->execute([$_SESSION['user_id'], $course_id]);
            $progress = array_column($p_stmt->fetchAll(), 'lesson_id');
        }

        echo json_encode([
            'course'   => $course,
            'lessons'  => $lessons,
            'progress' => $progress,
            'site_url' => SITE_URL,
        ]);
        exit;
    }

    // Post comment
    if ($_GET['ajax'] === 'comment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_logged_in()) {
            echo json_encode(['error' => 'Login required']);
            exit;
        }
        $lesson_id = (int)($_POST['lesson_id'] ?? 0);
        $comment   = trim($_POST['comment'] ?? '');
        if (!$lesson_id || empty($comment)) {
            echo json_encode(['error' => 'Invalid data']);
            exit;
        }
        $pdo->prepare("
            INSERT INTO training_comments (lesson_id, user_id, comment)
            VALUES (?, ?, ?)
        ")->execute([$lesson_id, $_SESSION['user_id'], $comment]);

        echo json_encode([
            'success'   => true,
            'full_name' => $_SESSION['user_name'],
            'comment'   => htmlspecialchars($comment, ENT_QUOTES, 'UTF-8'),
            'time'      => 'Just now',
        ]);
        exit;
    }

    // Post reply
    if ($_GET['ajax'] === 'reply' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_logged_in()) {
            echo json_encode(['error' => 'Login required']);
            exit;
        }
        $comment_id = (int)($_POST['comment_id'] ?? 0);
        $reply      = trim($_POST['reply'] ?? '');
        if (!$comment_id || empty($reply)) {
            echo json_encode(['error' => 'Invalid data']);
            exit;
        }

        $pdo->prepare("
            INSERT INTO training_comment_replies (comment_id, user_id, reply)
            VALUES (?, ?, ?)
        ")->execute([$comment_id, $_SESSION['user_id'], $reply]);

        // Send email notification to original commenter
        $orig = $pdo->prepare("
            SELECT tc.user_id, tc.comment, u.email, u.full_name,
                   l.title AS lesson_title, c.title AS course_title,
                   tc.lesson_id
            FROM training_comments tc
            JOIN users u ON u.id = tc.user_id
            JOIN training_lessons l ON l.id = tc.lesson_id
            JOIN training_courses c ON c.id = l.course_id
            WHERE tc.id = ?
        ");
        $orig->execute([$comment_id]);
        $orig_data = $orig->fetch();

        if ($orig_data && $orig_data['user_id'] != $_SESSION['user_id']) {
            // Check email preference
            $pref = $pdo->prepare("
                SELECT notify_email FROM user_preferences WHERE user_id = ?
            ");
            $pref->execute([$orig_data['user_id']]);
            $pref_row = $pref->fetch();
            $notify = !$pref_row || $pref_row['notify_email'];

            if ($notify) {
                $subject = $_SESSION['user_name'] . ' replied to your comment on NTIZA';
                $body = "
                    <p>Hi {$orig_data['full_name']},</p>
                    <p><strong>{$_SESSION['user_name']}</strong> replied to your comment
                    on the lesson <strong>\"{$orig_data['lesson_title']}\"</strong>
                    in the course <strong>\"{$orig_data['course_title']}\"</strong>.</p>
                    <p style='background:#f0fdf4;padding:12px;border-radius:8px;
                    border-left:3px solid #16a34a;margin:16px 0;'>
                    <em>\"" . htmlspecialchars($reply, ENT_QUOTES, 'UTF-8') . "\"</em></p>
                    <p>
                    <a href='" . SITE_URL . "/pages/training.php'
                    style='background:#16a34a;color:#fff;padding:10px 20px;
                    border-radius:8px;text-decoration:none;font-weight:600;'>
                    View Discussion</a></p>
                ";
                // Send email using platform mailer
                send_notification_email(
                    $orig_data['email'],
                    $orig_data['full_name'],
                    $subject,
                    $body
                );
            }

            // In-app notification
            $pdo->prepare("
                INSERT INTO notifications (user_id, title, message, type)
                VALUES (?, ?, ?, 'training')
            ")->execute([
                $orig_data['user_id'],
                $_SESSION['user_name'] . ' replied to your comment',
                'On lesson: ' . $orig_data['lesson_title'],
            ]);
        }

        echo json_encode([
            'success'   => true,
            'full_name' => $_SESSION['user_name'],
            'reply'     => htmlspecialchars($reply, ENT_QUOTES, 'UTF-8'),
            'time'      => 'Just now',
        ]);
        exit;
    }

    echo json_encode(['error' => 'Invalid request']);
    exit;
}

// ── Normal page load ──────────────────────────────────────────
$search   = sanitize_input($_GET['search']   ?? '');
$category = sanitize_input($_GET['category'] ?? '');
$level    = sanitize_input($_GET['level']    ?? '');

$where  = ["c.status = 'published'"];
$params = [];

if (!empty($search)) {
    $where[]  = "(c.title LIKE ? OR c.description LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (!empty($category)) {
    $where[]  = "c.category = ?";
    $params[] = $category;
}
if (!empty($level)) {
    $where[]  = "c.level = ?";
    $params[] = $level;
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT c.*,
           COUNT(DISTINCT l.id) AS lesson_count,
           COUNT(DISTINCT e.id) AS enrollment_count
    FROM training_courses c
    LEFT JOIN training_lessons l ON l.course_id = c.id AND l.status = 'published'
    LEFT JOIN training_enrollments e ON e.course_id = c.id
    $where_sql
    GROUP BY c.id
    ORDER BY c.sort_order ASC, c.created_at DESC
");
$stmt->execute($params);
$courses = $stmt->fetchAll();

$enrolled_ids = [];
if (is_logged_in()) {
    $e_stmt = $pdo->prepare("
        SELECT course_id FROM training_enrollments WHERE user_id = ?
    ");
    $e_stmt->execute([$_SESSION['user_id']]);
    $enrolled_ids = array_column($e_stmt->fetchAll(), 'course_id');
}

$cat_counts = [];
$cc = $pdo->query("
    SELECT category, COUNT(*) as cnt FROM training_courses
    WHERE status='published' GROUP BY category
");
foreach ($cc->fetchAll() as $row) {
    $cat_counts[$row['category']] = $row['cnt'];
}

$page_title = 'Training & Education';
include '../includes/header.php';
?>
<?php include '../includes/navbar.php'; ?>

<!-- Page Banner -->
<div class="page-banner">
    <div class="container">
        <h1>Training &amp; Education</h1>
        <p>Enhance your agricultural skills with professional courses, videos, guides and more</p>
    </div>
</div>

<!-- Filter Bar -->
<div style="background:#fff;border-bottom:1px solid #e5e7eb;padding:12px 0;
    position:sticky;top:60px;z-index:50;">
    <div class="container">
        <form method="GET" action="">
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <div style="position:relative;flex:1;min-width:220px;">
                    <i class="fas fa-search" style="position:absolute;left:12px;
                        top:50%;transform:translateY(-50%);color:#9ca3af;font-size:13px;"></i>
                    <input type="text" name="search" class="form-control"
                        style="padding-left:36px;" placeholder="Search courses..."
                        value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <select name="category" class="form-control" style="width:160px;"
                    onchange="this.form.submit()">
                    <option value="">All Categories</option>
                    <?php
                    $categories = [
                        'crops'      => 'Crops',
                        'equipment'  => 'Equipment',
                        'irrigation' => 'Irrigation',
                        'business'   => 'Agribusiness',
                        'livestock'  => 'Livestock',
                        'general'    => 'General',
                    ];
                    foreach ($categories as $val => $lbl):
                    ?>
                        <option value="<?php echo $val; ?>"
                            <?php echo $category === $val ? 'selected' : ''; ?>>
                            <?php echo $lbl; ?>
                            <?php if (isset($cat_counts[$val])): ?>
                                (<?php echo $cat_counts[$val]; ?>)
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="level" class="form-control" style="width:150px;"
                    onchange="this.form.submit()">
                    <option value="">All Levels</option>
                    <option value="beginner"
                        <?php echo $level==='beginner'?'selected':''; ?>>Beginner</option>
                    <option value="intermediate"
                        <?php echo $level==='intermediate'?'selected':''; ?>>Intermediate</option>
                    <option value="advanced"
                        <?php echo $level==='advanced'?'selected':''; ?>>Advanced</option>
                </select>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> Search
                </button>
                <?php if ($search || $category || $level): ?>
                    <a href="<?php echo SITE_URL; ?>/pages/training.php"
                        class="btn btn-outline">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Courses Grid -->
<section class="section bg-gray-section">
    <div class="container">
        <div style="margin-bottom:20px;">
            <p style="font-size:13px;color:#6b7280;">
                Showing <strong><?php echo count($courses); ?></strong> courses
            </p>
        </div>

        <?php if (empty($courses)): ?>
            <div style="text-align:center;padding:80px 20px;">
                <i class="fas fa-book-open"
                    style="font-size:40px;color:#d1d5db;display:block;margin-bottom:16px;"></i>
                <h3 style="font-size:18px;font-weight:600;color:#374151;margin-bottom:8px;">
                    No courses found
                </h3>
                <p style="font-size:14px;color:#6b7280;margin-bottom:20px;">
                    Try adjusting your search or filters
                </p>
                <a href="<?php echo SITE_URL; ?>/pages/training.php"
                    class="btn btn-primary">View All Courses</a>
            </div>
        <?php else: ?>
            <div class="card-grid-3">
                <?php foreach ($courses as $course):
                    $is_enrolled = in_array($course['id'], $enrolled_ids);
                    $level_colors = [
                        'beginner'     => ['#dcfce7','#15803d'],
                        'intermediate' => ['#fef3c7','#d97706'],
                        'advanced'     => ['#fee2e2','#dc2626'],
                    ];
                    $lc = $level_colors[$course['level']] ?? ['#f3f4f6','#374151'];
                    $cat_icons = [
                        'crops'      => 'fa-seedling',
                        'equipment'  => 'fa-tractor',
                        'irrigation' => 'fa-droplet',
                        'business'   => 'fa-chart-line',
                        'livestock'  => 'fa-cow',
                        'general'    => 'fa-book-open',
                    ];
                    $cat_icon = $cat_icons[$course['category']] ?? 'fa-book-open';

                    // Type counts
                    $tc_stmt = $pdo->prepare("
                        SELECT type, COUNT(*) as cnt FROM training_lessons
                        WHERE course_id = ? AND status='published' GROUP BY type
                    ");
                    $tc_stmt->execute([$course['id']]);
                    $type_counts = [];
                    foreach ($tc_stmt->fetchAll() as $t) {
                        $type_counts[$t['type']] = $t['cnt'];
                    }
                ?>
                    <div style="background:#fff;border-radius:12px;
                        box-shadow:0 1px 3px rgba(0,0,0,0.08);overflow:hidden;
                        transition:all 0.2s ease;cursor:pointer;"
                        onclick="openCourse(<?php echo $course['id']; ?>)"
                        onmouseenter="this.style.transform='translateY(-3px)';
                            this.style.boxShadow='0 12px 28px rgba(0,0,0,0.1)'"
                        onmouseleave="this.style.transform='none';
                            this.style.boxShadow='0 1px 3px rgba(0,0,0,0.08)'">

                        <!-- Thumbnail -->
                        <div style="position:relative;aspect-ratio:16/9;
                            overflow:hidden;background:#f3f4f6;">
                            <?php if ($course['thumbnail']): ?>
                                <img src="<?php echo SITE_URL . '/' . htmlspecialchars($course['thumbnail'], ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($course['title'], ENT_QUOTES, 'UTF-8'); ?>"
                                    style="width:100%;height:100%;object-fit:cover;"
                                    loading="lazy">
                            <?php else: ?>
                                <div style="width:100%;height:100%;
                                    background:linear-gradient(135deg,#166534,#16a34a);
                                    display:flex;align-items:center;justify-content:center;">
                                    <i class="fas <?php echo $cat_icon; ?>"
                                        style="font-size:40px;color:rgba(255,255,255,0.4);"></i>
                                </div>
                            <?php endif; ?>
                            <!-- Play overlay -->
                            <div style="position:absolute;inset:0;background:rgba(0,0,0,0.2);
                                display:flex;align-items:center;justify-content:center;
                                opacity:0;transition:opacity 0.2s;"
                                class="play-overlay">
                                <div style="width:52px;height:52px;background:#16a34a;
                                    border-radius:50%;display:flex;align-items:center;
                                    justify-content:center;">
                                    <i class="fas fa-play"
                                        style="color:#fff;font-size:18px;margin-left:3px;"></i>
                                </div>
                            </div>
                            <!-- Level badge -->
                            <div style="position:absolute;top:10px;left:10px;
                                background:<?php echo $lc[0]; ?>;color:<?php echo $lc[1]; ?>;
                                padding:3px 10px;border-radius:999px;
                                font-size:10px;font-weight:700;">
                                <?php echo ucfirst($course['level']); ?>
                            </div>
                            <?php if ($is_enrolled): ?>
                                <div style="position:absolute;top:10px;right:10px;
                                    background:#16a34a;color:#fff;padding:3px 10px;
                                    border-radius:999px;font-size:10px;font-weight:700;">
                                    <i class="fas fa-check" style="margin-right:3px;"></i>
                                    Enrolled
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Body -->
                        <div style="padding:16px;">
                            <div style="display:flex;align-items:center;gap:5px;
                                margin-bottom:8px;">
                                <i class="fas <?php echo $cat_icon; ?>"
                                    style="font-size:11px;color:#16a34a;"></i>
                                <span style="font-size:11px;font-weight:600;color:#16a34a;
                                    text-transform:uppercase;letter-spacing:0.5px;">
                                    <?php echo ucfirst($course['category']); ?>
                                </span>
                            </div>
                            <h3 style="font-size:15px;font-weight:700;color:#111827;
                                margin-bottom:6px;line-height:1.4;">
                                <?php echo htmlspecialchars($course['title'], ENT_QUOTES, 'UTF-8'); ?>
                            </h3>
                            <?php if ($course['description']): ?>
                                <p style="font-size:12px;color:#6b7280;line-height:1.6;
                                    margin-bottom:12px;display:-webkit-box;
                                    -webkit-line-clamp:2;-webkit-box-orient:vertical;
                                    overflow:hidden;">
                                    <?php echo htmlspecialchars($course['description'], ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                            <?php endif; ?>

                            <!-- Type icons -->
                            <div style="display:flex;gap:10px;margin-bottom:12px;
                                flex-wrap:wrap;">
                                <?php if (!empty($type_counts['video'])): ?>
                                    <span style="font-size:11px;color:#2563eb;
                                        display:flex;align-items:center;gap:3px;">
                                        <i class="fas fa-play-circle"></i>
                                        <?php echo $type_counts['video']; ?> video<?php echo $type_counts['video']>1?'s':''; ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($type_counts['document'])): ?>
                                    <span style="font-size:11px;color:#dc2626;
                                        display:flex;align-items:center;gap:3px;">
                                        <i class="fas fa-file-pdf"></i>
                                        <?php echo $type_counts['document']; ?> doc<?php echo $type_counts['document']>1?'s':''; ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($type_counts['article'])): ?>
                                    <span style="font-size:11px;color:#d97706;
                                        display:flex;align-items:center;gap:3px;">
                                        <i class="fas fa-newspaper"></i>
                                        <?php echo $type_counts['article']; ?> article<?php echo $type_counts['article']>1?'s':''; ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($type_counts['gallery'])): ?>
                                    <span style="font-size:11px;color:#7c3aed;
                                        display:flex;align-items:center;gap:3px;">
                                        <i class="fas fa-images"></i>
                                        <?php echo $type_counts['gallery']; ?> gallery
                                    </span>
                                <?php endif; ?>
                                <?php if (empty($type_counts)): ?>
                                    <span style="font-size:11px;color:#9ca3af;">
                                        No lessons yet
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Footer -->
                            <div style="display:flex;align-items:center;
                                justify-content:space-between;
                                padding-top:10px;border-top:1px solid #f3f4f6;">
                                <div style="display:flex;gap:12px;">
                                    <span style="font-size:11px;color:#6b7280;
                                        display:flex;align-items:center;gap:4px;">
                                        <i class="fas fa-film"
                                            style="color:#16a34a;font-size:10px;"></i>
                                        <?php echo $course['lesson_count']; ?> lessons
                                    </span>
                                    <span style="font-size:11px;color:#6b7280;
                                        display:flex;align-items:center;gap:4px;">
                                        <i class="fas fa-users"
                                            style="color:#16a34a;font-size:10px;"></i>
                                        <?php echo $course['enrollment_count']; ?> enrolled
                                    </span>
                                </div>
                                <span style="font-size:11px;font-weight:600;color:#16a34a;">
                                    <?php echo $is_enrolled ? 'Continue' : 'Open'; ?>
                                    <i class="fas fa-chevron-right"
                                        style="font-size:10px;margin-left:2px;"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!is_logged_in()): ?>
                <div style="margin-top:48px;background:#166534;border-radius:12px;
                    padding:32px;text-align:center;color:#fff;">
                    <i class="fas fa-graduation-cap"
                        style="font-size:36px;margin-bottom:12px;
                        opacity:0.8;display:block;"></i>
                    <h3 style="font-size:20px;font-weight:700;margin-bottom:8px;">
                        Create a Free Account to Start Learning
                    </h3>
                    <p style="font-size:14px;color:rgba(255,255,255,0.8);
                        margin-bottom:20px;max-width:480px;
                        margin-left:auto;margin-right:auto;">
                        Register to enroll in courses, track your progress
                        and join the discussion.
                    </p>
                    <div style="display:flex;gap:10px;justify-content:center;
                        flex-wrap:wrap;">
                        <a href="<?php echo SITE_URL; ?>/auth/register.php"
                            class="btn btn-white btn-lg">
                            <i class="fas fa-user-plus"></i> Register Free
                        </a>
                        <a href="<?php echo SITE_URL; ?>/auth/login.php"
                            class="btn btn-outline-white btn-lg">
                            <i class="fas fa-right-to-bracket"></i> Login
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<!-- ═══════════ FULLSCREEN OVERLAY ═══════════ -->
<div id="courseOverlay" style="display:none;position:fixed;inset:0;z-index:9000;
    background:#111827;flex-direction:column;">

    <!-- Overlay Topbar -->
    <div style="height:54px;background:#1f2937;border-bottom:1px solid #374151;
        display:flex;align-items:center;justify-content:space-between;
        padding:0 20px;flex-shrink:0;">
        <div style="display:flex;align-items:center;gap:12px;min-width:0;">
            <div style="width:28px;height:28px;background:#16a34a;border-radius:6px;
                display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <span style="font-weight:700;font-size:12px;color:#fff;">N</span>
            </div>
            <div id="overlayTitle" style="font-size:14px;font-weight:600;color:#fff;
                white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                Loading...
            </div>
        </div>
        <button onclick="closeOverlay()"
            style="background:rgba(255,255,255,0.1);border:none;color:#fff;
            width:34px;height:34px;border-radius:8px;cursor:pointer;
            display:flex;align-items:center;justify-content:center;
            font-size:16px;flex-shrink:0;transition:background 0.15s;">
            <i class="fas fa-times"></i>
        </button>
    </div>

    <!-- Overlay Body -->
    <div style="display:flex;flex:1;overflow:hidden;">

        <!-- Left: Lesson Sidebar -->
        <div id="lessonSidebar" style="width:300px;background:#1f2937;
            border-right:1px solid #374151;display:flex;flex-direction:column;
            flex-shrink:0;overflow-y:auto;">

            <!-- Course info -->
            <div style="padding:16px;border-bottom:1px solid #374151;">
                <div id="sidebarCourseInfo" style="font-size:11px;color:#9ca3af;
                    margin-bottom:8px;"></div>
                <div id="sidebarProgress" style="margin-top:8px;display:none;">
                    <div style="display:flex;justify-content:space-between;
                        font-size:10px;color:#9ca3af;margin-bottom:4px;">
                        <span>Progress</span>
                        <span id="progressText">0%</span>
                    </div>
                    <div style="height:4px;background:#374151;border-radius:2px;">
                        <div id="progressBar" style="height:4px;background:#16a34a;
                            border-radius:2px;width:0%;transition:width 0.3s;"></div>
                    </div>
                </div>
            </div>

            <!-- Lessons list -->
            <div id="lessonsList" style="flex:1;padding:8px;">
                <div style="text-align:center;padding:40px 20px;color:#6b7280;">
                    <i class="fas fa-spinner fa-spin"
                        style="font-size:24px;display:block;margin-bottom:8px;"></i>
                    Loading lessons...
                </div>
            </div>
        </div>

        <!-- Right: Content area -->
        <div style="flex:1;display:flex;flex-direction:column;overflow:hidden;">

            <!-- Content -->
            <div id="lessonContent" style="flex:1;overflow-y:auto;
                background:#111827;">
                <div style="display:flex;align-items:center;justify-content:center;
                    height:100%;color:#6b7280;flex-direction:column;gap:12px;">
                    <i class="fas fa-hand-pointer" style="font-size:36px;"></i>
                    <p style="font-size:14px;">Select a lesson from the left to start</p>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Image Lightbox -->
<div id="lightbox" style="display:none;position:fixed;inset:0;z-index:10000;
    background:rgba(0,0,0,0.95);align-items:center;justify-content:center;">
    <button onclick="closeLightbox()"
        style="position:absolute;top:16px;right:16px;background:rgba(255,255,255,0.1);
        border:none;color:#fff;width:40px;height:40px;border-radius:8px;
        cursor:pointer;font-size:18px;">
        <i class="fas fa-times"></i>
    </button>
    <button onclick="lightboxPrev()"
        style="position:absolute;left:16px;background:rgba(255,255,255,0.1);
        border:none;color:#fff;width:44px;height:44px;border-radius:50%;
        cursor:pointer;font-size:18px;">
        <i class="fas fa-chevron-left"></i>
    </button>
    <img id="lightboxImg" src="" style="max-width:90vw;max-height:85vh;
        object-fit:contain;border-radius:8px;">
    <button onclick="lightboxNext()"
        style="position:absolute;right:16px;background:rgba(255,255,255,0.1);
        border:none;color:#fff;width:44px;height:44px;border-radius:50%;
        cursor:pointer;font-size:18px;">
        <i class="fas fa-chevron-right"></i>
    </button>
    <div id="lightboxCaption" style="position:absolute;bottom:16px;left:0;right:0;
        text-align:center;color:#d1d5db;font-size:13px;"></div>
</div>

<style>
.lesson-item { transition: background 0.15s; }
.lesson-item:hover { background: rgba(255,255,255,0.08) !important; }
.lesson-item.active { background: rgba(22,163,74,0.2) !important;
    border-left-color: #16a34a !important; }
#courseOverlay.open { display: flex !important; }
.play-overlay { pointer-events: none; }
div:hover > .play-overlay { opacity: 1 !important; }

/* ── Mobile overlay ───────────────────────────────────── */
@media (max-width: 768px) {

    /* Overlay topbar */
    #courseOverlay > div:first-child {
        padding: 0 12px;
    }
    #courseOverlay > div:first-child #overlayTitle {
        font-size: 13px;
    }

    /* Body: stack vertically */
    #courseOverlay > div:last-child {
        flex-direction: column !important;
        overflow-y: auto !important;
    }

    /* Sidebar becomes top panel */
    #lessonSidebar {
        width: 100% !important;
        border-right: none !important;
        border-bottom: 1px solid #374151 !important;
        max-height: 220px !important;
        overflow-y: auto !important;
        flex-shrink: 0 !important;
    }

    /* Lesson items more compact on mobile */
    .lesson-item {
        padding: 8px 10px !important;
    }

    /* Content area takes remaining space */
    #lessonContent {
        flex: 1 !important;
        overflow-y: auto !important;
    }

    /* Content padding on mobile */
    #lessonContent > div {
        padding: 16px 14px !important;
    }

    /* Video aspect ratio on mobile */
    #lessonContent iframe,
    #lessonContent video {
        border-radius: 8px !important;
    }

    /* Comment textarea smaller */
    #lessonContent textarea {
        min-height: 60px !important;
        font-size: 13px !important;
    }

    /* Progress bar section */
    #sidebarProgress {
        margin-top: 6px !important;
    }

    /* Overlay close button bigger tap target */
    #courseOverlay button[onclick="closeOverlay()"] {
        width: 40px !important;
        height: 40px !important;
    }
}

@media (max-width: 480px) {
    #lessonSidebar {
        max-height: 180px !important;
    }

    /* Course info compact */
    #sidebarCourseInfo {
        font-size: 10px !important;
    }

    /* Lesson title smaller */
    .lesson-item > div:last-child > div:first-child {
        font-size: 11px !important;
    }
}
</style>

<script>
var SITE_URL   = '<?php echo SITE_URL; ?>';
var IS_LOGGED  = <?php echo is_logged_in() ? 'true' : 'false'; ?>;
var USER_NAME  = '<?php echo is_logged_in() ? htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8') : ''; ?>';
var lightboxImages = [];
var lightboxIndex  = 0;
var currentLesson  = null;
var currentCourse  = null;

// ── Open course overlay ───────────────────────────────────────
function openCourse(courseId) {
    document.getElementById('courseOverlay').classList.add('open');
    document.body.style.overflow = 'hidden';
    document.getElementById('overlayTitle').textContent = 'Loading...';
    document.getElementById('lessonsList').innerHTML =
        '<div style="text-align:center;padding:40px 20px;color:#6b7280;">' +
        '<i class="fas fa-spinner fa-spin" style="font-size:24px;display:block;' +
        'margin-bottom:8px;"></i>Loading...</div>';
    document.getElementById('lessonContent').innerHTML =
        '<div style="display:flex;align-items:center;justify-content:center;' +
        'height:100%;color:#6b7280;flex-direction:column;gap:12px;">' +
        '<i class="fas fa-hand-pointer" style="font-size:36px;"></i>' +
        '<p style="font-size:14px;">Select a lesson from the left to start</p></div>';

    fetch(SITE_URL + '/pages/training.php?ajax=course&id=' + courseId)
        .then(r => r.json())
        .then(data => {
            if (data.error) { alert(data.error); closeOverlay(); return; }
            currentCourse = data;
            renderCourseSidebar(data);
            // Auto-open first lesson
            if (data.lessons && data.lessons.length > 0) {
                openLesson(data.lessons[0].id);
            }
        })
        .catch(() => { alert('Error loading course'); closeOverlay(); });
}

// ── Render sidebar ────────────────────────────────────────────
function renderCourseSidebar(data) {
    var course  = data.course;
    var lessons = data.lessons;
    var progress = data.progress || [];

    document.getElementById('overlayTitle').textContent = course.title;

    // Course info
    var catLabel = course.category.charAt(0).toUpperCase() + course.category.slice(1);
    var lvlLabel = course.level.charAt(0).toUpperCase() + course.level.slice(1);
    document.getElementById('sidebarCourseInfo').innerHTML =
        '<span style="color:#16a34a;font-weight:600;">' + catLabel + '</span>' +
        ' &bull; ' + lvlLabel + ' &bull; ' + lessons.length + ' lessons';

    // Progress bar
    if (IS_LOGGED && lessons.length > 0) {
        var done = lessons.filter(l => progress.includes(parseInt(l.id))).length;
        var pct  = Math.round((done / lessons.length) * 100);
        document.getElementById('sidebarProgress').style.display = 'block';
        document.getElementById('progressText').textContent = pct + '%';
        document.getElementById('progressBar').style.width = pct + '%';
    }

    // Type icons map
    var typeIcons = {
        video:    { icon: 'fa-play-circle',   color: '#60a5fa' },
        document: { icon: 'fa-file-pdf',       color: '#f87171' },
        article:  { icon: 'fa-newspaper',      color: '#fbbf24' },
        gallery:  { icon: 'fa-images',         color: '#a78bfa' },
    };

    // Lessons list
    var html = '';
    if (lessons.length === 0) {
        html = '<div style="text-align:center;padding:40px 16px;color:#6b7280;' +
               'font-size:13px;">No lessons yet.</div>';
    } else {
        lessons.forEach(function(lesson, i) {
            var ti      = typeIcons[lesson.type] || { icon:'fa-file', color:'#9ca3af' };
            var isDone  = progress.includes(parseInt(lesson.id));
            html += '<div class="lesson-item" id="lesson-item-' + lesson.id + '"' +
                ' onclick="openLesson(' + lesson.id + ')"' +
                ' style="display:flex;align-items:flex-start;gap:10px;' +
                'padding:10px 12px;border-radius:8px;cursor:pointer;' +
                'border-left:3px solid transparent;margin-bottom:2px;">' +

                // Number / check
                '<div style="width:22px;height:22px;border-radius:50%;flex-shrink:0;' +
                'display:flex;align-items:center;justify-content:center;' +
                'font-size:10px;font-weight:700;margin-top:1px;' +
                (isDone
                    ? 'background:#16a34a;color:#fff;'
                    : 'background:#374151;color:#9ca3af;') + '">' +
                (isDone ? '<i class="fas fa-check"></i>' : (i + 1)) +
                '</div>' +

                '<div style="flex:1;min-width:0;">' +
                '<div style="font-size:12px;font-weight:500;color:#e5e7eb;' +
                'line-height:1.4;white-space:nowrap;overflow:hidden;' +
                'text-overflow:ellipsis;">' +
                escHtml(lesson.title) + '</div>' +
                '<div style="display:flex;align-items:center;gap:6px;margin-top:3px;">' +
                '<i class="fas ' + ti.icon + '" style="font-size:10px;color:' + ti.color + ';"></i>' +
                '<span style="font-size:10px;color:#6b7280;">' +
                (lesson.duration || lesson.type.charAt(0).toUpperCase() + lesson.type.slice(1)) +
                '</span>' +
                (lesson.comment_count > 0
                    ? '<span style="font-size:10px;color:#6b7280;">' +
                      '<i class="fas fa-comment" style="margin-right:2px;"></i>' +
                      lesson.comment_count + '</span>'
                    : '') +
                '</div></div></div>';
        });
    }
    document.getElementById('lessonsList').innerHTML = html;
}

// ── Open a lesson ─────────────────────────────────────────────
function openLesson(lessonId) {
    currentLesson = lessonId;

    // Highlight active
    document.querySelectorAll('.lesson-item').forEach(function(el) {
        el.classList.remove('active');
    });
    var activeItem = document.getElementById('lesson-item-' + lessonId);
    if (activeItem) activeItem.classList.add('active');

    // Loading state
    document.getElementById('lessonContent').innerHTML =
        '<div style="display:flex;align-items:center;justify-content:center;' +
        'height:300px;color:#6b7280;flex-direction:column;gap:12px;">' +
        '<i class="fas fa-spinner fa-spin" style="font-size:28px;color:#16a34a;"></i>' +
        '<p style="font-size:13px;">Loading lesson...</p></div>';

    fetch(SITE_URL + '/pages/training.php?ajax=lesson&id=' + lessonId)
        .then(r => r.json())
        .then(data => {
            if (data.error) { showLessonError(data.error); return; }
            renderLesson(data);
        })
        .catch(() => showLessonError('Failed to load lesson'));
}

// ── Render lesson content ─────────────────────────────────────
function renderLesson(data) {
    var lesson   = data.lesson;
    var images   = data.images  || [];
    var comments = data.comments || [];
    var siteUrl  = data.site_url;

    var html = '<div style="max-width:900px;margin:0 auto;padding:24px 20px;">';

    // Lesson header
    html += '<div style="margin-bottom:20px;">' +
        '<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">';

    var typeColors = {
        video:    ['#dbeafe','#2563eb','fa-play-circle'],
        document: ['#fee2e2','#dc2626','fa-file-pdf'],
        article:  ['#fef3c7','#d97706','fa-newspaper'],
        gallery:  ['#ede9fe','#7c3aed','fa-images'],
    };
    var tc = typeColors[lesson.type] || ['#f3f4f6','#374151','fa-file'];
    html += '<span style="background:' + tc[0] + ';color:' + tc[1] + ';' +
        'padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;' +
        'display:inline-flex;align-items:center;gap:4px;">' +
        '<i class="fas ' + tc[2] + '"></i>' +
        lesson.type.charAt(0).toUpperCase() + lesson.type.slice(1) + '</span>';

    if (lesson.duration) {
        html += '<span style="font-size:12px;color:#9ca3af;">' +
            '<i class="fas fa-clock" style="margin-right:3px;"></i>' +
            escHtml(lesson.duration) + '</span>';
    }
    html += '</div>';
    html += '<h2 style="font-size:20px;font-weight:700;color:#f9fafb;' +
        'margin-bottom:6px;line-height:1.3;">' + escHtml(lesson.title) + '</h2>';
    html += '</div>';

    // ── VIDEO ─────────────────────────────────────────────────
    if (lesson.type === 'video') {
        var videoUrl = lesson.content || '';
        var ytId     = getYouTubeId(videoUrl);

        if (ytId) {
            html += '<div style="aspect-ratio:16/9;background:#000;' +
                'border-radius:12px;overflow:hidden;margin-bottom:20px;">' +
                '<iframe src="https://www.youtube.com/embed/' + ytId +
                '?autoplay=1&rel=0" style="width:100%;height:100%;border:none;"' +
                ' allow="autoplay;encrypted-media" allowfullscreen></iframe></div>';
        } else if (lesson.file_path) {
            html += '<div style="aspect-ratio:16/9;background:#000;' +
                'border-radius:12px;overflow:hidden;margin-bottom:20px;">' +
                '<video controls autoplay style="width:100%;height:100%;">' +
                '<source src="' + siteUrl + '/' + lesson.file_path + '">' +
                'Your browser does not support video.</video></div>';
        } else {
            html += '<div style="background:#1f2937;border-radius:12px;padding:40px;' +
                'text-align:center;color:#6b7280;margin-bottom:20px;">' +
                '<i class="fas fa-video-slash" style="font-size:36px;' +
                'display:block;margin-bottom:12px;"></i>' +
                '<p>No video source available yet.</p></div>';
        }
    }

    // ── DOCUMENT ──────────────────────────────────────────────
    else if (lesson.type === 'document') {
        if (lesson.file_path) {
            var pdfUrl = siteUrl + '/' + lesson.file_path;
            html += '<div style="background:#1f2937;border-radius:12px;' +
                'padding:16px;margin-bottom:20px;">' +

                // PDF viewer
                '<div style="aspect-ratio:4/3;border-radius:8px;overflow:hidden;' +
                'margin-bottom:12px;">' +
                '<iframe src="' + pdfUrl + '" style="width:100%;height:100%;' +
                'border:none;background:#fff;"></iframe></div>' +

                // Download button
                '<a href="' + pdfUrl + '" download target="_blank"' +
                ' style="display:inline-flex;align-items:center;gap:8px;' +
                'background:#16a34a;color:#fff;padding:10px 20px;' +
                'border-radius:8px;text-decoration:none;font-size:13px;' +
                'font-weight:600;">' +
                '<i class="fas fa-download"></i> Download PDF</a></div>';
        } else {
            html += '<div style="background:#1f2937;border-radius:12px;padding:40px;' +
                'text-align:center;color:#6b7280;margin-bottom:20px;">' +
                '<i class="fas fa-file-pdf" style="font-size:36px;' +
                'display:block;margin-bottom:12px;color:#dc2626;"></i>' +
                '<p>Document not available yet.</p></div>';
        }
        if (lesson.content) {
            html += '<div style="background:#1f2937;border-radius:10px;padding:16px;' +
                'color:#d1d5db;font-size:13px;line-height:1.7;margin-bottom:20px;">' +
                escHtml(lesson.content) + '</div>';
        }
    }

    // ── ARTICLE ───────────────────────────────────────────────
    else if (lesson.type === 'article') {
        html += '<div style="background:#1f2937;border-radius:12px;padding:24px;' +
            'color:#d1d5db;font-size:14px;line-height:1.8;margin-bottom:20px;">' +
            (lesson.content || '<p style="color:#6b7280;">No content yet.</p>') +
            '</div>';
    }

    // ── GALLERY ───────────────────────────────────────────────
    else if (lesson.type === 'gallery') {
        lightboxImages = images;
        if (images.length > 0) {
            html += '<div style="margin-bottom:20px;">';
            html += '<p style="font-size:12px;color:#9ca3af;margin-bottom:12px;">' +
                images.length + ' images — click any to view fullscreen</p>';
            html += '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));' +
                'gap:8px;">';
            images.forEach(function(img, idx) {
                html += '<div onclick="openLightbox(' + idx + ')"' +
                    ' style="aspect-ratio:1;border-radius:8px;overflow:hidden;' +
                    'cursor:pointer;background:#374151;transition:transform 0.15s;"' +
                    ' onmouseenter="this.style.transform=\'scale(1.03)\'"' +
                    ' onmouseleave="this.style.transform=\'none\'">' +
                    '<img src="' + siteUrl + '/' + img.image_path + '"' +
                    ' style="width:100%;height:100%;object-fit:cover;" loading="lazy">' +
                    '</div>';
            });
            html += '</div>';
            if (lesson.content) {
                html += '<p style="font-size:13px;color:#9ca3af;margin-top:12px;">' +
                    escHtml(lesson.content) + '</p>';
            }
            html += '</div>';
        } else {
            html += '<div style="background:#1f2937;border-radius:12px;padding:40px;' +
                'text-align:center;color:#6b7280;margin-bottom:20px;">' +
                '<i class="fas fa-images" style="font-size:36px;' +
                'display:block;margin-bottom:12px;color:#7c3aed;"></i>' +
                '<p>No images in this gallery yet.</p></div>';
        }
    }

    // ── COMMENTS SECTION ──────────────────────────────────────
    html += '<div style="margin-top:32px;padding-top:24px;' +
        'border-top:1px solid #374151;">';
    html += '<h3 style="font-size:15px;font-weight:600;color:#f9fafb;' +
        'margin-bottom:16px;display:flex;align-items:center;gap:8px;">' +
        '<i class="fas fa-comments" style="color:#16a34a;"></i>' +
        'Discussion <span style="font-size:13px;font-weight:400;color:#6b7280;">(' +
        comments.length + ')</span></h3>';

    // Comment form
    if (IS_LOGGED) {
        html += '<div style="display:flex;gap:10px;margin-bottom:24px;">' +
            '<div style="width:32px;height:32px;background:#16a34a;border-radius:50%;' +
            'display:flex;align-items:center;justify-content:center;' +
            'font-size:12px;font-weight:700;color:#fff;flex-shrink:0;">' +
            USER_NAME.charAt(0).toUpperCase() + '</div>' +
            '<div style="flex:1;">' +
            '<textarea id="commentInput" placeholder="Share your thoughts or ask a question..."' +
            ' style="width:100%;padding:10px 14px;background:#1f2937;border:1px solid #374151;' +
            'border-radius:8px;color:#e5e7eb;font-size:13px;resize:vertical;min-height:80px;' +
            'font-family:Inter,sans-serif;outline:none;" ' +
            'onfocus="this.style.borderColor=\'#16a34a\'" ' +
            'onblur="this.style.borderColor=\'#374151\'"></textarea>' +
            '<button onclick="postComment(' + lesson.id + ')"' +
            ' style="margin-top:8px;background:#16a34a;color:#fff;border:none;' +
            'padding:8px 18px;border-radius:7px;font-size:13px;font-weight:600;' +
            'cursor:pointer;display:inline-flex;align-items:center;gap:6px;">' +
            '<i class="fas fa-paper-plane"></i> Post Comment</button>' +
            '</div></div>';
    } else {
        html += '<div style="background:#1f2937;border-radius:10px;padding:16px;' +
            'text-align:center;margin-bottom:20px;">' +
            '<p style="font-size:13px;color:#9ca3af;margin-bottom:10px;">' +
            'Login to join the discussion</p>' +
            '<a href="' + SITE_URL + '/auth/login.php"' +
            ' style="background:#16a34a;color:#fff;padding:8px 18px;' +
            'border-radius:7px;text-decoration:none;font-size:13px;' +
            'font-weight:600;display:inline-flex;align-items:center;gap:6px;">' +
            '<i class="fas fa-right-to-bracket"></i> Login</a></div>';
    }

    // Comments list
    html += '<div id="commentsList">';
    if (comments.length === 0) {
        html += '<div style="text-align:center;padding:32px;color:#6b7280;' +
            'font-size:13px;">No comments yet. Be the first to start the discussion!</div>';
    } else {
        comments.forEach(function(c) {
            html += renderComment(c, lesson.id);
        });
    }
    html += '</div>';
    html += '</div>';
    html += '</div>';

    document.getElementById('lessonContent').innerHTML = html;

    // Update progress in sidebar
    if (currentCourse) {
        var item = document.getElementById('lesson-item-' + lesson.id);
        if (item) {
            var numEl = item.querySelector('div:first-child');
            if (numEl && IS_LOGGED) {
                numEl.style.background = '#16a34a';
                numEl.style.color      = '#fff';
                numEl.innerHTML        = '<i class="fas fa-check"></i>';
            }
        }
    }
}

// ── Render a single comment ───────────────────────────────────
function renderComment(c, lessonId) {
    var initials = c.full_name ? c.full_name.charAt(0).toUpperCase() : '?';
    var html = '<div style="display:flex;gap:10px;margin-bottom:16px;">' +
        '<div style="width:32px;height:32px;background:#374151;border-radius:50%;' +
        'display:flex;align-items:center;justify-content:center;' +
        'font-size:12px;font-weight:700;color:#e5e7eb;flex-shrink:0;">' +
        initials + '</div>' +
        '<div style="flex:1;">' +
        '<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">' +
        '<span style="font-size:13px;font-weight:600;color:#f9fafb;">' +
        escHtml(c.full_name) + '</span>' +
        '<span style="font-size:11px;color:#6b7280;">' + escHtml(c.role) + '</span>' +
        '<span style="font-size:11px;color:#4b5563;">' +
        (c.created_at ? c.created_at.substring(0, 10) : 'Just now') + '</span>' +
        '</div>' +
        '<p style="font-size:13px;color:#d1d5db;line-height:1.6;margin-bottom:8px;">' +
        escHtml(c.comment) + '</p>';

    // Replies
    if (c.replies && c.replies.length > 0) {
        html += '<div style="margin-left:4px;padding-left:12px;' +
            'border-left:2px solid #374151;margin-bottom:8px;">';
        c.replies.forEach(function(r) {
            var rInit = r.full_name ? r.full_name.charAt(0).toUpperCase() : '?';
            html += '<div style="display:flex;gap:8px;margin-bottom:10px;">' +
                '<div style="width:26px;height:26px;background:#16a34a;' +
                'border-radius:50%;display:flex;align-items:center;' +
                'justify-content:center;font-size:11px;font-weight:700;' +
                'color:#fff;flex-shrink:0;">' + rInit + '</div>' +
                '<div>' +
                '<div style="display:flex;align-items:center;gap:6px;' +
                'margin-bottom:2px;">' +
                '<span style="font-size:12px;font-weight:600;color:#f9fafb;">' +
                escHtml(r.full_name) + '</span>' +
                '<span style="font-size:11px;color:#4b5563;">' +
                (r.created_at ? r.created_at.substring(0,10) : 'Just now') +
                '</span></div>' +
                '<p style="font-size:12px;color:#d1d5db;line-height:1.6;">' +
                escHtml(r.reply) + '</p>' +
                '</div></div>';
        });
        html += '</div>';
    }

    // Reply button + form
    if (IS_LOGGED) {
        html += '<button onclick="toggleReplyForm(' + c.id + ')"' +
            ' style="font-size:11px;color:#16a34a;background:none;border:none;' +
            'cursor:pointer;display:inline-flex;align-items:center;gap:4px;' +
            'font-weight:600;">' +
            '<i class="fas fa-reply"></i> Reply</button>' +

            '<div id="replyForm-' + c.id + '"' +
            ' style="display:none;margin-top:8px;display:none;">' +
            '<div style="display:flex;gap:8px;">' +
            '<textarea id="replyInput-' + c.id + '"' +
            ' placeholder="Write a reply..."' +
            ' style="flex:1;padding:8px 12px;background:#1f2937;' +
            'border:1px solid #374151;border-radius:7px;color:#e5e7eb;' +
            'font-size:12px;resize:none;height:60px;font-family:Inter,sans-serif;' +
            'outline:none;" ' +
            'onfocus="this.style.borderColor=\'#16a34a\'" ' +
            'onblur="this.style.borderColor=\'#374151\'"></textarea>' +
            '<button onclick="postReply(' + c.id + ', ' + lessonId + ')"' +
            ' style="background:#16a34a;color:#fff;border:none;padding:8px 14px;' +
            'border-radius:7px;font-size:12px;font-weight:600;cursor:pointer;' +
            'align-self:flex-end;">' +
            '<i class="fas fa-paper-plane"></i></button>' +
            '</div></div>';
    }

    html += '</div></div>';
    return html;
}

// ── Post comment ──────────────────────────────────────────────
function postComment(lessonId) {
    var input   = document.getElementById('commentInput');
    var comment = input ? input.value.trim() : '';
    if (!comment) return;

    var fd = new FormData();
    fd.append('lesson_id', lessonId);
    fd.append('comment',   comment);

    fetch(SITE_URL + '/pages/training.php?ajax=comment', {
        method: 'POST', body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            input.value = '';
            var list = document.getElementById('commentsList');
            var newComment = {
                id: Date.now(), // temp id
                full_name:  data.full_name,
                role:       'user',
                comment:    data.comment,
                created_at: new Date().toISOString().substring(0,10),
                replies:    []
            };
            // Remove "no comments" message if present
            if (list.innerHTML.includes('No comments yet')) list.innerHTML = '';
            list.insertAdjacentHTML('afterbegin', renderComment(newComment, lessonId));
        }
    });
}

// ── Toggle reply form ─────────────────────────────────────────
function toggleReplyForm(commentId) {
    var form = document.getElementById('replyForm-' + commentId);
    if (form) {
        form.style.display = form.style.display === 'none' ? 'block' : 'none';
        if (form.style.display === 'block') {
            var input = document.getElementById('replyInput-' + commentId);
            if (input) input.focus();
        }
    }
}

// ── Post reply ────────────────────────────────────────────────
function postReply(commentId, lessonId) {
    var input = document.getElementById('replyInput-' + commentId);
    var reply = input ? input.value.trim() : '';
    if (!reply) return;

    var fd = new FormData();
    fd.append('comment_id', commentId);
    fd.append('reply',      reply);

    fetch(SITE_URL + '/pages/training.php?ajax=reply', {
        method: 'POST', body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            input.value = '';
            toggleReplyForm(commentId);
            // Re-open lesson to refresh comments
            openLesson(currentLesson);
        }
    });
}

// ── Lightbox ──────────────────────────────────────────────────
function openLightbox(index) {
    lightboxIndex = index;
    var img = lightboxImages[index];
    document.getElementById('lightboxImg').src =
        SITE_URL + '/' + img.image_path;
    document.getElementById('lightboxCaption').textContent =
        img.caption || (index + 1) + ' / ' + lightboxImages.length;
    document.getElementById('lightbox').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeLightbox() {
    document.getElementById('lightbox').style.display = 'none';
}

function lightboxPrev() {
    lightboxIndex = (lightboxIndex - 1 + lightboxImages.length) % lightboxImages.length;
    openLightbox(lightboxIndex);
}

function lightboxNext() {
    lightboxIndex = (lightboxIndex + 1) % lightboxImages.length;
    openLightbox(lightboxIndex);
}

// ── Close overlay ─────────────────────────────────────────────
function closeOverlay() {
    document.getElementById('courseOverlay').classList.remove('open');
    document.body.style.overflow = '';
    currentLesson = null;
    currentCourse = null;
}

// ── Helper: get YouTube ID ────────────────────────────────────
function getYouTubeId(url) {
    if (!url) return null;
    var match = url.match(
        /(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/
    );
    return match ? match[1] : null;
}

// ── Helper: escape HTML ───────────────────────────────────────
function escHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g,'&amp;')
        .replace(/</g,'&lt;')
        .replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;');
}

// ── Helper: error state ───────────────────────────────────────
function showLessonError(msg) {
    document.getElementById('lessonContent').innerHTML =
        '<div style="display:flex;align-items:center;justify-content:center;' +
        'height:300px;color:#ef4444;flex-direction:column;gap:12px;">' +
        '<i class="fas fa-circle-exclamation" style="font-size:32px;"></i>' +
        '<p style="font-size:14px;">' + escHtml(msg) + '</p></div>';
}

// ── Keyboard: Escape closes overlay ──────────────────────────
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        if (document.getElementById('lightbox').style.display === 'flex') {
            closeLightbox();
        } else {
            closeOverlay();
        }
    }
});
</script>

<?php include '../includes/public_footer.php'; ?>
<?php include '../includes/footer.php'; ?>