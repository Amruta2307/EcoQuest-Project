
<?php
session_start();
require_once __DIR__ . "/db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];
$studentName = $_SESSION['full_name'] ?? 'Eco Explorer';
$flash = $_SESSION['eq_flash'] ?? '';
$flashType = $_SESSION['eq_flash_type'] ?? 'success';
unset($_SESSION['eq_flash'], $_SESSION['eq_flash_type']);

function eq_escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function eq_redirect($url) {
    header("Location: " . $url);
    exit;
}

function eq_flash($message, $type = 'success') {
    $_SESSION['eq_flash'] = $message;
    $_SESSION['eq_flash_type'] = $type;
}

// Start a course or submit a lesson quiz.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'start_course') {
        $courseId = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);

        if (!$courseId || $courseId < 1) {
            eq_flash('Please select a valid course.', 'danger');
            eq_redirect('learning.php');
        }

        $stmt = $conn->prepare(
            "SELECT id FROM courses WHERE id = ? AND is_active = 1"
        );
        $stmt->bind_param("i", $courseId);
        $stmt->execute();
        $courseExists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$courseExists) {
            eq_flash('This course is not available.', 'danger');
            eq_redirect('learning.php');
        }

        $stmt = $conn->prepare(
            "INSERT INTO learning_progress
                (user_id, course_id, progress_percent, completed)
             VALUES (?, ?, 0, 0)
             ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->bind_param("ii", $userId, $courseId);
        $stmt->execute();
        $stmt->close();

        eq_redirect("learning.php?course=" . $courseId);
    }

    if ($action === 'submit_quiz') {
        $lessonId = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
        $answer = strtoupper(trim($_POST['answer'] ?? ''));

        if (!$lessonId || !in_array($answer, ['A', 'B', 'C', 'D'], true)) {
            eq_flash('Choose an answer before submitting.', 'warning');
            eq_redirect('learning.php');
        }

        // The lesson must belong to an enrolled course.
        $stmt = $conn->prepare(
            "SELECT l.id, l.course_id, l.title, l.correct_option,
                    l.xp_reward, c.xp_reward AS course_xp
             FROM lessons l
             JOIN courses c ON c.id = l.course_id
             JOIN learning_progress lp
                ON lp.course_id = c.id AND lp.user_id = ?
             WHERE l.id = ? AND c.is_active = 1"
        );
        $stmt->bind_param("ii", $userId, $lessonId);
        $stmt->execute();
        $lesson = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$lesson) {
            eq_flash('Start the course before completing its lessons.', 'warning');
            eq_redirect('learning.php');
        }

        $courseId = (int)$lesson['course_id'];
        $lessonTitle = $lesson['title'];

        if ($answer !== $lesson['correct_option']) {
            eq_flash(
                'Not quite! Review the lesson and try the knowledge check again.',
                'warning'
            );
            eq_redirect("learning.php?course=$courseId&lesson=$lessonId");
        }

        // Award XP only once per completed lesson.
        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare(
                "INSERT IGNORE INTO lesson_progress (user_id, lesson_id)
                 VALUES (?, ?)"
            );
            $stmt->bind_param("ii", $userId, $lessonId);
            $stmt->execute();
            $newlyCompleted = ($stmt->affected_rows === 1);
            $stmt->close();

            if ($newlyCompleted) {
                $lessonXP = (int)$lesson['xp_reward'];

                $stmt = $conn->prepare(
                    "UPDATE users SET total_xp = total_xp + ? WHERE id = ?"
                );
                $stmt->bind_param("ii", $lessonXP, $userId);
                $stmt->execute();
                $stmt->close();
            }

            $stmt = $conn->prepare(
                "SELECT
                    (SELECT COUNT(*) FROM lessons WHERE course_id = ?) AS total_lessons,
                    (SELECT COUNT(*)
                     FROM lessons l
                     JOIN lesson_progress p ON p.lesson_id = l.id
                     WHERE l.course_id = ? AND p.user_id = ?) AS done_lessons"
            );
            $stmt->bind_param("iii", $courseId, $courseId, $userId);
            $stmt->execute();
            $counts = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $totalLessons = (int)$counts['total_lessons'];
            $doneLessons = (int)$counts['done_lessons'];
            $percent = $totalLessons > 0
                ? (int)floor(($doneLessons / $totalLessons) * 100)
                : 0;

            $stmt = $conn->prepare(
                "SELECT completed FROM learning_progress
                 WHERE user_id = ? AND course_id = ? FOR UPDATE"
            );
            $stmt->bind_param("ii", $userId, $courseId);
            $stmt->execute();
            $existing = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $wasCompleted = $existing && (int)$existing['completed'] === 1;
            $isCompleted = $totalLessons > 0 && $doneLessons >= $totalLessons;

            $stmt = $conn->prepare(
                "UPDATE learning_progress
                 SET progress_percent = ?, completed = ?, updated_at = NOW()
                 WHERE user_id = ? AND course_id = ?"
            );
            $completedFlag = $isCompleted ? 1 : 0;
            $stmt->bind_param(
                "iiii", $percent, $completedFlag, $userId, $courseId
            );
            $stmt->execute();
            $stmt->close();

            // Course bonus is awarded only on the first course completion.
            if ($isCompleted && !$wasCompleted) {
                $bonusXP = (int)$lesson['course_xp'];

                $stmt = $conn->prepare(
                    "UPDATE users SET total_xp = total_xp + ? WHERE id = ?"
                );
                $stmt->bind_param("ii", $bonusXP, $userId);
                $stmt->execute();
                $stmt->close();
            }

            $conn->commit();

            if ($isCompleted && !$wasCompleted) {
                eq_flash(
                    "Congratulations! You completed the course and earned its bonus XP!",
                    'success'
                );
            } elseif ($newlyCompleted) {
                eq_flash(
                    "Correct answer! Lesson completed. You earned "
                    . (int)$lesson['xp_reward'] . " XP.",
                    'success'
                );
            } else {
                eq_flash('You already completed this lesson. Your XP is safe!', 'info');
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            eq_flash('Something went wrong saving your progress. Please try again.', 'danger');
        }

        eq_redirect("learning.php?course=$courseId");
    }
}

// Load active courses and progress.
$stmt = $conn->prepare(
    "SELECT c.*,
        COALESCE(lp.progress_percent, 0) AS progress_percent,
        COALESCE(lp.completed, 0) AS completed,
        lp.id AS enrollment_id
     FROM courses c
     LEFT JOIN learning_progress lp
       ON lp.course_id = c.id AND lp.user_id = ?
     WHERE c.is_active = 1
     ORDER BY c.id"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$courses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$selectedCourseId = filter_input(INPUT_GET, 'course', FILTER_VALIDATE_INT);
$selectedCourse = null;
$lessons = [];
$currentLesson = null;
$completedLessonIds = [];
$courseCompleted = false;
$totalLessons = 0;
$doneLessons = 0;
$userXP = 0;

$stmt = $conn->prepare("SELECT total_xp FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$userXP = (int)($stmt->get_result()->fetch_assoc()['total_xp'] ?? 0);
$stmt->close();

if ($selectedCourseId) {
    foreach ($courses as $course) {
        if ((int)$course['id'] === (int)$selectedCourseId) {
            $selectedCourse = $course;
            break;
        }
    }

    if (!$selectedCourse || $selectedCourse['enrollment_id'] === null) {
        eq_flash('Start this course to access its learning dashboard.', 'warning');
        eq_redirect('learning.php');
    }

    $stmt = $conn->prepare(
        "SELECT l.*,
                CASE WHEN p.id IS NULL THEN 0 ELSE 1 END AS is_done
         FROM lessons l
         LEFT JOIN lesson_progress p
           ON p.lesson_id = l.id AND p.user_id = ?
         WHERE l.course_id = ?
         ORDER BY l.lesson_order, l.id"
    );
    $stmt->bind_param("ii", $userId, $selectedCourseId);
    $stmt->execute();
    $lessons = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($lessons as $lesson) {
        if ((int)$lesson['is_done'] === 1) {
            $completedLessonIds[] = (int)$lesson['id'];
        }
    }

    $totalLessons = count($lessons);
    $doneLessons = count($completedLessonIds);
    $courseCompleted = $totalLessons > 0 && $doneLessons === $totalLessons;

    // Open requested lesson if it belongs to this course.
    $requestedLesson = filter_input(INPUT_GET, 'lesson', FILTER_VALIDATE_INT);

    if ($requestedLesson) {
        foreach ($lessons as $lesson) {
            if ((int)$lesson['id'] === (int)$requestedLesson) {
                $currentLesson = $lesson;
                break;
            }
        }
    }

    // Otherwise select the first incomplete lesson, or the last lesson.
    if (!$currentLesson) {
        foreach ($lessons as $lesson) {
            if ((int)$lesson['is_done'] === 0) {
                $currentLesson = $lesson;
                break;
            }
        }

        if (!$currentLesson && $totalLessons > 0) {
            $currentLesson = $lessons[$totalLessons - 1];
        }
    }
}

$courseCount = count($courses);
$enrolledCount = 0;
$completedCount = 0;

foreach ($courses as $c) {
    if ($c['enrollment_id'] !== null) $enrolledCount++;
    if ((int)$c['completed'] === 1) $completedCount++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>EcoQuest | Learning Center</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --green:#187747; --dark:#123c2b; --lime:#c9f27a;
    --bg:#f4f8f4; --muted:#718078; --line:#e5ede6;
}
* { box-sizing:border-box; }
body { margin:0; background:var(--bg); color:#1e3026; font-family:Inter,sans-serif; }
a { text-decoration:none; }
.topbar { background:#fff; border-bottom:1px solid var(--line); }
.navbar { padding:15px 0; }
.brand { color:var(--dark); font-size:23px; font-weight:800; }
.brand i { color:#25945a; }
.nav-link { font-size:13px; color:#52665a; font-weight:700; }
.nav-link:hover,.nav-link.active { color:var(--green); }
.page { max-width:1300px; margin:auto; padding:28px 22px 60px; }
.crumb { font-size:13px; color:var(--muted); margin-bottom:18px; }
.crumb a { color:var(--green); font-weight:700; }
.hero {
    color:white; border-radius:24px; padding:38px;
    background:linear-gradient(100deg,rgba(8,45,29,.96),rgba(15,79,49,.83),rgba(15,79,49,.30)),
    url('https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=1800&q=85') center/cover;
    box-shadow:0 15px 40px #163e2914;
}
.hero h1 { font-weight:800; letter-spacing:-1.3px; font-size:clamp(30px,4vw,46px); }
.hero p { color:#e1eee4; max-width:690px; line-height:1.8; }
.pill { display:inline-flex; align-items:center; gap:7px; background:#ffffff21; border:1px solid #ffffff35; border-radius:30px; padding:7px 12px; font-size:11px; font-weight:800; letter-spacing:.6px; }
.btn-lime { background:var(--lime); color:#193d27; border:0; border-radius:11px; padding:12px 18px; font-weight:800; }
.btn-lime:hover { background:#b9e967; color:#193d27; }
.panel { background:#fff; border:1px solid var(--line); border-radius:18px; }
.stat { padding:19px; height:100%; }
.stat-icon { width:43px;height:43px;display:grid;place-items:center;border-radius:13px;font-size:20px;margin-bottom:13px; }
.stat-number { font-size:25px;font-weight:800; }
.muted { color:var(--muted); }
.section-title { font-weight:800; letter-spacing:-.5px; }
.search { border:1px solid var(--line); background:white; border-radius:11px; padding:11px 14px; min-width:240px; display:flex; gap:9px; }
.search input { border:0;outline:0;width:100%; }
.filter { background:white;border:1px solid var(--line);border-radius:9px;padding:9px 14px;font-size:12px;font-weight:800;color:#596c60; }
.filter.active,.filter:hover { background:var(--green);color:white;border-color:var(--green); }
.course-card { background:white;border:1px solid var(--line);border-radius:18px;overflow:hidden;height:100%;transition:.25s; }
.course-card:hover { transform:translateY(-5px);box-shadow:0 16px 35px #183d2810; }
.cover { height:135px;padding:19px;display:flex;justify-content:space-between;align-items:flex-start;background:linear-gradient(135deg,#e1f6e6,#b8e9c8); }
.cover.c2 { background:linear-gradient(135deg,#e9e5ff,#cec7ff); }
.cover.c3 { background:linear-gradient(135deg,#fff0d4,#ffdda0); }
.cover.c4 { background:linear-gradient(135deg,#d9f3f3,#a8e2df); }
.cover-icon { width:59px;height:59px;display:grid;place-items:center;background:#ffffffcf;border-radius:17px;font-size:28px;color:var(--green); }
.xp { background:#ffffffeb;color:#206b40;border-radius:20px;padding:7px 10px;font-size:11px;font-weight:800; }
.course-body { padding:20px; }
.category { text-transform:uppercase;letter-spacing:.6px;font-size:10px;color:var(--green);font-weight:800; }
.course-title { font-size:17px;font-weight:800;margin:8px 0;line-height:1.45; }
.description { font-size:12px;color:var(--muted);line-height:1.7;min-height:42px; }
.meta { display:inline-block;padding:6px 9px;background:#f1f5f1;color:#637368;border-radius:7px;font-size:10px;font-weight:800;margin:3px 3px 3px 0; }
.btn-start { width:100%;background:var(--green);color:white;border:1px solid var(--green);border-radius:10px;padding:11px;font-size:12px;font-weight:800; }
.btn-start:hover { background:#105c35;color:white; }
.progress { height:7px;background:#e7eee8;border-radius:30px; }
.progress-bar { background:#28a45c; }
.lesson-layout { display:grid;grid-template-columns:290px minmax(0,1fr);gap:22px;align-items:start; }
.lesson-sidebar { padding:20px;position:sticky;top:90px; }
.lesson-row { display:flex;gap:11px;padding:12px;border-radius:11px;color:#43574a;margin-top:5px;font-size:12px; }
.lesson-row:hover { background:#f2f7f2;color:var(--green); }
.lesson-row.current { background:#e9f6ed;color:#176e3e;font-weight:800; }
.lesson-row.done .lesson-number { background:#21864c;color:white; }
.lesson-number { flex-shrink:0;width:29px;height:29px;border-radius:9px;background:#eef3ee;display:grid;place-items:center;font-weight:800; }
.lesson-main { padding:clamp(20px,4vw,38px); }
.lesson-label { font-size:11px;color:var(--green);font-weight:800;text-transform:uppercase;letter-spacing:1px; }
.lesson-heading { font-size:clamp(25px,3vw,35px);font-weight:800;letter-spacing:-.8px;line-height:1.25; }
.lesson-content { font-size:15px;line-height:1.95;color:#506056;white-space:normal; }
.lesson-content p { margin-bottom:18px; }
.lesson-content strong { color:#263e2e; }
.quiz-box { background:#f6faf6;border:1px solid #e2eee3;border-radius:15px;padding:22px; }
.answer-option { display:flex;gap:12px;align-items:center;border:1px solid #e0e9e1;background:#fff;padding:13px 14px;border-radius:11px;cursor:pointer;margin-top:10px;transition:.15s; }
.answer-option:has(input:checked) { border-color:#21834b;background:#edf8ef; }
.answer-option input { accent-color:#187747; }
.btn-green { background:var(--green);color:white;border:0;border-radius:10px;padding:12px 18px;font-weight:800; }
.btn-green:hover { background:#105b34;color:white; }
.empty { padding:55px 20px;text-align:center;background:#fff;border:1px dashed #cddccf;border-radius:18px; }
.completion { background:linear-gradient(135deg,#e5f8e9,#f7fff4);border:1px solid #d1ebd6;border-radius:17px;padding:25px; }
@media(max-width:900px){.lesson-layout{grid-template-columns:1fr}.lesson-sidebar{position:static}.lesson-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4px}}
@media(max-width:600px){.page{padding:20px 13px 40px}.hero{padding:25px 21px}.lesson-list{grid-template-columns:1fr}.search{min-width:100%}}
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg topbar sticky-top">
    <div class="container">
        <a class="brand" href="dashboard.php"><i class="bi bi-leaf-fill"></i> EcoQuest</a>
        <button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#nav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <div class="navbar-nav ms-auto align-items-lg-center gap-lg-3">
                <a class="nav-link" href="dashboard.php">Dashboard</a>
                <a class="nav-link active" href="learning.php">Learning Center</a>
                <a class="nav-link" href="missions.php">Missions</a>
                <a class="nav-link" href="quiz.php">Quizzes</a>
                <span class="nav-link"><i class="bi bi-person-circle me-1"></i><?= eq_escape($studentName) ?></span>
            </div>
        </div>
    </div>
</nav>

<main class="page">
<?php if ($flash): ?>
    <div class="alert alert-<?= eq_escape($flashType) ?> alert-dismissible fade show">
        <?= eq_escape($flash) ?>
        <button class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if (!$selectedCourse): ?>

    <section class="hero mb-4">
        <div class="pill mb-3"><i class="bi bi-stars"></i> ECOQUEST LEARNING ACADEMY</div>
        <h1>Learn about Earth.<br>Become its protector.</h1>
        <p>Explore interactive environmental lessons, test your knowledge, earn XP and build habits that make a difference.</p>
        <a href="#catalog" class="btn btn-lime">Explore learning paths <i class="bi bi-arrow-down-right ms-2"></i></a>
    </section>

    <div class="row g-3 mb-5">
        <div class="col-6 col-lg-3"><div class="panel stat">
            <div class="stat-icon" style="background:#e3f5e7;color:#187747"><i class="bi bi-journal-bookmark-fill"></i></div>
            <div class="stat-number"><?= $courseCount ?></div><div class="muted small">Available courses</div>
        </div></div>
        <div class="col-6 col-lg-3"><div class="panel stat">
            <div class="stat-icon" style="background:#eae7ff;color:#6758c9"><i class="bi bi-book-half"></i></div>
            <div class="stat-number"><?= $enrolledCount ?></div><div class="muted small">Courses started</div>
        </div></div>
        <div class="col-6 col-lg-3"><div class="panel stat">
            <div class="stat-icon" style="background:#fff0d9;color:#b97818"><i class="bi bi-trophy-fill"></i></div>
            <div class="stat-number"><?= $completedCount ?></div><div class="muted small">Courses completed</div>
        </div></div>
        <div class="col-6 col-lg-3"><div class="panel stat">
            <div class="stat-icon" style="background:#ddf5f4;color:#188785"><i class="bi bi-lightning-charge-fill"></i></div>
            <div class="stat-number"><?= $userXP ?></div><div class="muted small">Total Eco XP</div>
        </div></div>
    </div>

    <section id="catalog">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-3 mb-4">
            <div><h2 class="section-title mb-2">Choose your learning path</h2>
                <p class="muted small mb-0">Start a course and continue from where you left off.</p></div>
            <div class="search"><i class="bi bi-search text-success"></i><input id="search" placeholder="Search courses or categories..." aria-label="Search courses"></div>
        </div>
        <div class="d-flex flex-wrap gap-2 mb-4" id="filters">
            <button class="filter active" data-filter="all">All courses</button>
            <button class="filter" data-filter="beginner">Beginner</button>
            <button class="filter" data-filter="intermediate">Intermediate</button>
            <button class="filter" data-filter="advanced">Advanced</button>
        </div>

        <?php if (!$courses): ?>
            <div class="empty"><i class="bi bi-journal-x display-3 text-success"></i><h4 class="fw-bold mt-3">Your learning library is growing</h4><p class="muted">Ask your teacher or administrator to publish a course.</p></div>
        <?php else: ?>
            <div class="row g-4" id="courseGrid">
            <?php foreach ($courses as $i => $c):
                $enrolled = $c['enrollment_id'] !== null;
                $pct = max(0,min(100,(int)$c['progress_percent']));
                $cover = ['','c2','c3','c4'][$i % 4];
                $icon = $c['icon'] ?: 'bi-book';
            ?>
                <div class="col-md-6 col-xl-4 course-item"
                     data-title="<?= eq_escape(strtolower($c['title'])) ?>"
                     data-category="<?= eq_escape(strtolower($c['category'])) ?>"
                     data-difficulty="<?= eq_escape(strtolower($c['difficulty'])) ?>">
                    <article class="course-card">
                        <div class="cover <?= $cover ?>">
                            <div class="cover-icon"><i class="bi <?= eq_escape($icon) ?>"></i></div>
                            <span class="xp"><i class="bi bi-lightning-charge-fill"></i> <?= (int)$c['xp_reward'] ?> bonus XP</span>
                        </div>
                        <div class="course-body">
                            <div class="category"><?= eq_escape($c['category']) ?></div>
                            <h3 class="course-title"><?= eq_escape($c['title']) ?></h3>
                            <p class="description"><?= eq_escape($c['description'] ?: 'Explore practical knowledge and discover how to protect our planet.') ?></p>
                            <div class="mb-3">
                                <span class="meta"><i class="bi bi-bar-chart me-1"></i><?= eq_escape($c['difficulty']) ?></span>
                                <span class="meta"><i class="bi bi-book me-1"></i>Interactive lessons</span>
                            </div>
                            <?php if ($enrolled): ?>
                                <div class="d-flex justify-content-between small fw-bold mb-2"><span class="muted">Your progress</span><span><?= $pct ?>%</span></div>
                                <div class="progress mb-3"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                            <?php endif; ?>
                            <form method="post">
                                <input type="hidden" name="action" value="start_course">
                                <input type="hidden" name="course_id" value="<?= (int)$c['id'] ?>">
                                <button class="btn btn-start" type="submit">
                                    <?= (int)$c['completed'] === 1 ? 'Review course' : ($enrolled ? 'Continue learning' : 'Start learning') ?>
                                    <i class="bi bi-arrow-right ms-2"></i>
                                </button>
                            </form>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
            </div>
            <div id="noResults" class="empty mt-4 d-none"><i class="bi bi-search display-4 text-success"></i><h5 class="fw-bold mt-3">No courses found</h5><p class="muted mb-0">Try another search or filter.</p></div>
        <?php endif; ?>
    </section>

<?php else: ?>

    <div class="crumb"><a href="learning.php"><i class="bi bi-arrow-left me-1"></i> Learning Center</a> / <?= eq_escape($selectedCourse['title']) ?></div>

    <section class="hero mb-4">
        <div class="pill mb-3"><i class="bi bi-mortarboard-fill"></i> YOUR LEARNING SPACE</div>
        <h1><?= eq_escape($selectedCourse['title']) ?></h1>
        <p><?= eq_escape($selectedCourse['description'] ?: 'Learn at your own pace, complete knowledge checks and earn Eco XP.') ?></p>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <span class="pill"><i class="bi bi-book-half"></i> <?= $doneLessons ?>/<?= $totalLessons ?> lessons completed</span>
            <span class="pill"><i class="bi bi-lightning-charge-fill"></i> <?= (int)$selectedCourse['xp_reward'] ?> bonus XP on completion</span>
        </div>
    </section>

    <div class="panel p-3 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="small fw-bold">Your course progress</span>
            <span class="small fw-bold text-success"><?= $totalLessons ? (int)floor($doneLessons/$totalLessons*100) : 0 ?>%</span>
        </div>
        <div class="progress" style="height:10px"><div class="progress-bar" style="width:<?= $totalLessons ? floor($doneLessons/$totalLessons*100) : 0 ?>%"></div></div>
    </div>

    <?php if ($totalLessons === 0): ?>
        <div class="empty"><i class="bi bi-journal-text display-3 text-success"></i><h4 class="fw-bold mt-3">Lessons are being prepared</h4><p class="muted">There are no lessons linked to this course yet. Run the lesson seed SQL above and confirm the course title matches.</p><a class="btn btn-green" href="learning.php">Back to courses</a></div>
    <?php else: ?>

    <div class="lesson-layout">
        <aside class="panel lesson-sidebar">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0">Course content</h6>
                <span class="meta"><?= $doneLessons ?>/<?= $totalLessons ?></span>
            </div>
            <div class="muted" style="font-size:11px">Complete each lesson's knowledge check to earn XP.</div>
            <div class="lesson-list mt-3">
            <?php foreach ($lessons as $i => $l):
                $isCurrent = (int)$l['id'] === (int)$currentLesson['id'];
                $isDone = (int)$l['is_done'] === 1;
            ?>
                <a class="lesson-row <?= $isCurrent ? 'current' : '' ?> <?= $isDone ? 'done' : '' ?>"
                   href="learning.php?course=<?= (int)$selectedCourseId ?>&lesson=<?= (int)$l['id'] ?>">
                    <span class="lesson-number"><?= $isDone ? '<i class="bi bi-check-lg"></i>' : $i+1 ?></span>
                    <span><strong class="d-block"><?= eq_escape($l['title']) ?></strong>
                    <small class="muted"><?= (int)$l['xp_reward'] ?> XP · <?= $isDone ? 'Completed' : 'Lesson' ?></small></span>
                </a>
            <?php endforeach; ?>
            </div>
            <hr>
            <a href="learning.php" class="btn btn-outline-success w-100 btn-sm fw-bold"><i class="bi bi-grid me-1"></i> All courses</a>
        </aside>

        <section class="panel lesson-main">
            <?php if ($courseCompleted): ?>
                <div class="completion text-center">
                    <div style="font-size:58px;color:#22854a"><i class="bi bi-trophy-fill"></i></div>
                    <div class="lesson-label mt-2">MISSION ACCOMPLISHED</div>
                    <h2 class="lesson-heading mt-2">You're a Planet Protector!</h2>
                    <p class="muted mt-3">You've completed every lesson in <strong><?= eq_escape($selectedCourse['title']) ?></strong>. Keep learning and turn your knowledge into action.</p>
                    <div class="row g-3 my-4">
                        <div class="col-6"><div class="panel p-3"><div class="h3 fw-bold text-success mb-1"><?= $doneLessons ?></div><small class="muted">Lessons completed</small></div></div>
                        <div class="col-6"><div class="panel p-3"><div class="h3 fw-bold text-success mb-1"><?= (int)$selectedCourse['xp_reward'] ?></div><small class="muted">Course bonus XP</small></div></div>
                    </div>
                    <a href="learning.php" class="btn btn-green">Explore another course <i class="bi bi-arrow-right ms-2"></i></a>
                </div>
            <?php else: ?>
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-4">
                    <span class="lesson-label">LESSON <?= (int)$currentLesson['lesson_order'] ?> · ENVIRONMENTAL EDUCATION</span>
                    <span class="meta"><i class="bi bi-lightning-charge-fill text-warning"></i> <?= (int)$currentLesson['xp_reward'] ?> XP available</span>
                </div>
                <h2 class="lesson-heading mb-4"><?= eq_escape($currentLesson['title']) ?></h2>

                <div class="lesson-content mb-4">
                    <?php
                    // Display each paragraph as safe HTML text.
                    $paragraphs = preg_split('/\R+/', (string)$currentLesson['content']);
                    foreach ($paragraphs as $paragraph) {
                        if (trim($paragraph) !== '') {
                            echo '<p>' . nl2br(eq_escape(trim($paragraph))) . '</p>';
                        }
                    }
                    ?>
                </div>

                <?php if ((int)$currentLesson['is_done'] === 1): ?>
                    <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i>You have completed this lesson. Your XP has already been recorded.</div>
                <?php else: ?>
                    <div class="quiz-box">
                        <div class="lesson-label mb-2"><i class="bi bi-patch-question me-1"></i> KNOWLEDGE CHECK</div>
                        <h5 class="fw-bold mb-3"><?= eq_escape($currentLesson['quiz_question']) ?></h5>
                        <form method="post" id="lessonQuiz">
                            <input type="hidden" name="action" value="submit_quiz">
                            <input type="hidden" name="lesson_id" value="<?= (int)$currentLesson['id'] ?>">

                            <?php foreach (['A'=>'option_a','B'=>'option_b','C'=>'option_c','D'=>'option_d'] as $letter => $field): ?>
                                <label class="answer-option">
                                    <input type="radio" name="answer" value="<?= $letter ?>" required>
                                    <span class="fw-bold text-success"><?= $letter ?>.</span>
                                    <span><?= eq_escape($currentLesson[$field]) ?></span>
                                </label>
                            <?php endforeach; ?>

                            <button type="submit" class="btn btn-green mt-4 w-100">
                                Check answer & complete lesson <i class="bi bi-arrow-right ms-2"></i>
                            </button>
                            <div class="muted text-center mt-3" style="font-size:11px"><i class="bi bi-shield-check me-1"></i>XP is awarded only once for each completed lesson.</div>
                        </form>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap justify-content-between gap-2 mt-4">
                    <?php
                    $currentIndex = 0;
                    foreach ($lessons as $idx => $l) {
                        if ((int)$l['id'] === (int)$currentLesson['id']) $currentIndex = $idx;
                    }
                    $prevLesson = $currentIndex > 0 ? $lessons[$currentIndex - 1] : null;
                    $nextLesson = $currentIndex < count($lessons)-1 ? $lessons[$currentIndex + 1] : null;
                    ?>
                    <?php if ($prevLesson): ?>
                        <a class="btn btn-outline-secondary fw-bold" href="learning.php?course=<?= (int)$selectedCourseId ?>&lesson=<?= (int)$prevLesson['id'] ?>"><i class="bi bi-arrow-left me-2"></i>Previous lesson</a>
                    <?php else: ?>
                        <span></span>
                    <?php endif; ?>

                    <?php if ($nextLesson): ?>
                        <a class="btn btn-outline-success fw-bold" href="learning.php?course=<?= (int)$selectedCourseId ?>&lesson=<?= (int)$nextLesson['id'] ?>">Next lesson <i class="bi bi-arrow-right ms-2"></i></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <?php endif; ?>

<?php endif; ?>
</main>

<footer class="text-center py-4 muted small">
    <i class="bi bi-leaf-fill text-success me-1"></i> EcoQuest · Learn Today. Protect Tomorrow.
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const search = document.getElementById('search');
const items = document.querySelectorAll('.course-item');
const noResults = document.getElementById('noResults');
const filterButtons = document.querySelectorAll('.filter');
let activeFilter = 'all';

function applyFilters() {
    if (!search) return;
    const keyword = search.value.trim().toLowerCase();
    let count = 0;

    items.forEach(item => {
        const text = (item.dataset.title + ' ' + item.dataset.category);
        const difficulty = item.dataset.difficulty;
        const matchesText = text.includes(keyword);
        const matchesDifficulty = activeFilter === 'all' || difficulty === activeFilter;
        const show = matchesText && matchesDifficulty;

        item.classList.toggle('d-none', !show);
        if (show) count++;
    });

    if (noResults) noResults.classList.toggle('d-none', count !== 0);
}

if (search) search.addEventListener('input', applyFilters);

filterButtons.forEach(button => {
    button.addEventListener('click', () => {
        filterButtons.forEach(b => b.classList.remove('active'));
        button.classList.add('active');
        activeFilter = button.dataset.filter;
        applyFilters();
    });
});

const quizForm = document.getElementById('lessonQuiz');
if (quizForm) {
    quizForm.addEventListener('submit', event => {
        if (!quizForm.querySelector('input[name="answer"]:checked')) {
            event.preventDefault();
            alert('Please choose an answer first.');
        }
    });
}
</script>
</body>
</html>
