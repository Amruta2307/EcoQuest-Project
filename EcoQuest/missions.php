
<?php
session_start();
require_once __DIR__ . "/db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];


/*
 * Separate progress storage for teacher-created missions.
 * This prevents ID conflicts with the existing missions table.
 */
$conn->query("
    CREATE TABLE IF NOT EXISTS eco_teacher_mission_progress (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        mission_id INT NOT NULL,
        status ENUM('started','completed') NOT NULL DEFAULT 'started',
        points_awarded INT NOT NULL DEFAULT 0,
        submission_note TEXT NULL,
        started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        completed_at DATETIME NULL,
        UNIQUE KEY unique_student_teacher_mission (student_id, mission_id),
        INDEX idx_teacher_mission (mission_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$studentName = $_SESSION['full_name'] ?? 'Eco Explorer';

if (empty($_SESSION['ecoquest_csrf'])) {
    $_SESSION['ecoquest_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['ecoquest_csrf'];

function me($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectMission() {
    header("Location: missions.php");
    exit;
}

function missionMessage($message, $type = 'success') {
    $_SESSION['mission_flash'] = $message;
    $_SESSION['mission_flash_type'] = $type;
}

/* Process mission actions */

/* Process mission actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($csrf, (string)$_POST['csrf_token'])
    ) {
        missionMessage('Session expired. Please try again.', 'danger');
        redirectMission();
    }

    $action = $_POST['action'] ?? '';
    $source = $_POST['mission_source'] ?? 'existing';
    $missionId = filter_input(INPUT_POST, 'mission_id', FILTER_VALIDATE_INT);

    if (!$missionId || $missionId < 1) {
        missionMessage('Invalid mission selected.', 'danger');
        redirectMission();
    }

    if (!in_array($source, ['existing', 'teacher'], true)) {
        missionMessage('Invalid mission source.', 'danger');
        redirectMission();
    }

    /* START MISSION */
    if ($action === 'start') {
        if ($source === 'teacher') {
            $stmt = $conn->prepare("
                SELECT id
                FROM eco_teacher_missions
                WHERE id = ? AND status = 'active'
                  AND (due_date IS NULL OR due_date >= CURDATE())
            ");
            $stmt->bind_param("i", $missionId);
            $stmt->execute();
            $mission = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$mission) {
                missionMessage('This teacher mission is no longer available.', 'warning');
                redirectMission();
            }

            $stmt = $conn->prepare("
                INSERT IGNORE INTO eco_teacher_mission_progress
                    (student_id, mission_id)
                VALUES (?, ?)
            ");
            $stmt->bind_param("ii", $userId, $missionId);
            $stmt->execute();
            $stmt->close();

        } else {
            $stmt = $conn->prepare("
                SELECT id FROM missions
                WHERE id = ? AND is_active = 1
            ");
            $stmt->bind_param("i", $missionId);
            $stmt->execute();
            $mission = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$mission) {
                missionMessage('This mission is unavailable.', 'warning');
                redirectMission();
            }

            $stmt = $conn->prepare("
                INSERT IGNORE INTO student_missions (user_id, mission_id)
                VALUES (?, ?)
            ");
            $stmt->bind_param("ii", $userId, $missionId);
            $stmt->execute();
            $stmt->close();
        }

        missionMessage('Your mission has started! Complete the activity and submit your reflection.');
        redirectMission();
    }

    /* COMPLETE MISSION */
    if ($action === 'complete') {
        $note = trim((string)($_POST['submission_note'] ?? ''));

        if (mb_strlen($note) < 15 || mb_strlen($note) > 3000) {
            missionMessage('Your reflection must contain 15 to 3000 characters.', 'warning');
            redirectMission();
        }

        $conn->begin_transaction();

        try {
            if ($source === 'teacher') {
                $stmt = $conn->prepare("
                    SELECT m.id, m.title, m.xp_reward, p.status
                    FROM eco_teacher_missions m
                    INNER JOIN eco_teacher_mission_progress p
                        ON p.mission_id = m.id
                    WHERE m.id = ?
                      AND p.student_id = ?
                      AND m.status = 'active'
                      AND (m.due_date IS NULL OR m.due_date >= CURDATE())
                    FOR UPDATE
                ");
                $stmt->bind_param("ii", $missionId, $userId);
                $stmt->execute();
                $mission = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$mission) {
                    throw new RuntimeException(
                        'Start this available teacher mission before submitting it.'
                    );
                }

                if ($mission['status'] === 'completed') {
                    $conn->commit();
                    missionMessage('You have already completed this mission. No duplicate XP was added.', 'info');
                    redirectMission();
                }

                $xp = (int)$mission['xp_reward'];

                $stmt = $conn->prepare("
                    UPDATE eco_teacher_mission_progress
                    SET status = 'completed',
                        points_awarded = ?,
                        submission_note = ?,
                        completed_at = NOW()
                    WHERE student_id = ?
                      AND mission_id = ?
                      AND status = 'started'
                ");
                $stmt->bind_param("isii", $xp, $note, $userId, $missionId);
                $stmt->execute();
                $updated = $stmt->affected_rows;
                $stmt->close();

            } else {
                $stmt = $conn->prepare("
                    SELECT m.id, m.title, m.xp_reward, sm.status
                    FROM missions m
                    INNER JOIN student_missions sm
                        ON sm.mission_id = m.id
                    WHERE m.id = ?
                      AND sm.user_id = ?
                      AND m.is_active = 1
                    FOR UPDATE
                ");
                $stmt->bind_param("ii", $missionId, $userId);
                $stmt->execute();
                $mission = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$mission) {
                    throw new RuntimeException('Start this mission before submitting it.');
                }

                if ($mission['status'] === 'completed') {
                    $conn->commit();
                    missionMessage('You have already completed this mission. No duplicate XP was added.', 'info');
                    redirectMission();
                }

                if ($mission['status'] !== 'started') {
                    throw new RuntimeException('This mission is not ready for submission.');
                }

                $xp = (int)$mission['xp_reward'];

                $stmt = $conn->prepare("
                    UPDATE student_missions
                    SET status = 'completed',
                        points_awarded = ?,
                        submission_note = ?,
                        completed_at = NOW()
                    WHERE user_id = ?
                      AND mission_id = ?
                      AND status = 'started'
                ");
                $stmt->bind_param("isii", $xp, $note, $userId, $missionId);
                $stmt->execute();
                $updated = $stmt->affected_rows;
                $stmt->close();
            }

            if ($updated !== 1) {
                throw new RuntimeException(
                    'This mission could not be updated. Please refresh and try again.'
                );
            }

            /* Award XP only once, after a successful status update. */
            $stmt = $conn->prepare("
                UPDATE users
                SET total_xp = total_xp + ?,
                    level = FLOOR((total_xp + ?) / 100) + 1
                WHERE id = ?
            ");
            $stmt->bind_param("iii", $xp, $xp, $userId);
            $stmt->execute();
            $stmt->close();

            $title = 'Mission completed!';
            $message = $mission['title'] . ' completed. You earned ' . $xp . ' XP.';

            $stmt = $conn->prepare("
                INSERT INTO notifications (user_id, title, message)
                VALUES (?, ?, ?)
            ");
            $stmt->bind_param("iss", $userId, $title, $message);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            missionMessage('Amazing work! You earned ' . $xp . ' Eco XP!');

        } catch (Throwable $e) {
            $conn->rollback();

            missionMessage(
                $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Could not save your mission. Check your database setup.',
                'danger'
            );
        }

        redirectMission();
    }

    missionMessage('Unknown action.', 'danger');
    redirectMission();
}


/* Read mission catalog */

/* Read existing missions */
$stmt = $conn->prepare("
    SELECT m.*,
           sm.status AS student_status,
           sm.points_awarded,
           sm.submission_note,
           'existing' AS mission_source
    FROM missions m
    LEFT JOIN student_missions sm
        ON sm.mission_id = m.id AND sm.user_id = ?
    WHERE m.is_active = 1
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$existingMissions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Read active missions created by teachers */
$stmt = $conn->prepare("
    SELECT m.id, m.title, m.description, m.category,
           m.xp_reward, m.due_date,
           'Easy' AS difficulty,
           p.status AS student_status,
           p.points_awarded,
           p.submission_note,
           'teacher' AS mission_source
    FROM eco_teacher_missions m
    LEFT JOIN eco_teacher_mission_progress p
        ON p.mission_id = m.id AND p.student_id = ?
    WHERE m.status = 'active'
      AND (m.due_date IS NULL OR m.due_date >= CURDATE())
    ORDER BY m.created_at DESC
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$teacherMissions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Combine both catalogs without changing the existing page layout. */
$missions = array_merge($existingMissions, $teacherMissions);

$stmt = $conn->prepare("SELECT total_xp, level FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc() ?: [
    'total_xp' => 0,
    'level' => 1
];
$stmt->close();


$totalXP = (int)$stats['total_xp'];
$level = max(1, (int)$stats['level']);
$xpIntoLevel = $totalXP % 100;
$progressPercent = $xpIntoLevel;

$total = count($missions);
$started = 0;
$completed = 0;
$easyCount = 0;
$mediumCount = 0;
$hardCount = 0;

foreach ($missions as $m) {
    $status = $m['student_status'] ?? 'not_started';

    if ($status === 'started' || $status === 'completed') {
        $started++;
    }
    if ($status === 'completed') {
        $completed++;
    }

    if ($m['difficulty'] === 'Easy') $easyCount++;
    if ($m['difficulty'] === 'Medium') $mediumCount++;
    if ($m['difficulty'] === 'Hard') $hardCount++;
}

$flash = $_SESSION['mission_flash'] ?? '';
$flashType = $_SESSION['mission_flash_type'] ?? 'success';
unset($_SESSION['mission_flash'], $_SESSION['mission_flash_type']);

/* Images are selected by category; no database image column is needed. */
$images = [
    'Waste Management' =>
        'https://images.unsplash.com/photo-1532996122724-e3c354a0b15b?auto=format&fit=crop&w=900&q=85',
    'Water Conservation' =>
        'https://images.unsplash.com/photo-1437482078695-73f5ca6c96e2?auto=format&fit=crop&w=900&q=85',
    'Campus Sustainability' =>
        'https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=900&q=85',
    'Biodiversity' =>
        'https://images.unsplash.com/photo-1416879595882-3373a0480b5b?auto=format&fit=crop&w=900&q=85',
    'Energy Conservation' =>
        'https://images.unsplash.com/photo-1473341304170-971dccb5ac1e?auto=format&fit=crop&w=900&q=85',
    'Community Action' =>
        'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?auto=format&fit=crop&w=900&q=85',
    'Food Sustainability' =>
        'https://images.unsplash.com/photo-1540420773420-3366772f4999?auto=format&fit=crop&w=900&q=85',
    'Transport' =>
        'https://images.unsplash.com/photo-1507035895480-2b3156c31fc8?auto=format&fit=crop&w=900&q=85',
    'Environmental Awareness' =>
        'https://images.unsplash.com/photo-1470071459604-3b5ec3a7fe05?auto=format&fit=crop&w=900&q=85',
];

$coverColors = [
    'Waste Management' => 'green',
    'Water Conservation' => 'blue',
    'Campus Sustainability' => 'green',
    'Biodiversity' => 'purple',
    'Energy Conservation' => 'orange',
    'Community Action' => 'purple',
    'Food Sustainability' => 'orange',
    'Transport' => 'blue',
    'Environmental Awareness' => 'green'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Eco Missions | EcoQuest</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
:root {
    --green:#087443;
    --deep:#073e2d;
    --lime:#d6fa8b;
    --bg:#f1f8f3;
    --text:#18382a;
    --muted:#718579;
    --border:#dfebe2;
}
* { box-sizing:border-box; }
body {
    margin:0;
    color:var(--text);
    background:
      radial-gradient(circle at 5% 20%,#e0f5e6 0,transparent 24%),
      radial-gradient(circle at 95% 55%,#e0f1dc 0,transparent 22%),
      var(--bg);
    font-family:Inter,Arial,sans-serif;
}
a { text-decoration:none; }
.navbar {
    background:rgba(255,255,255,.96);
    border-bottom:1px solid var(--border);
    padding:13px 0;
}
.brand {
    font-size:24px;
    font-weight:900;
    letter-spacing:-1px;
    color:var(--deep);
}
.brand i { color:#22a05c; }
.nav-link {
    font-size:12px;
    font-weight:800;
    color:#52675a;
    padding:10px 13px!important;
    border-radius:10px;
}
.nav-link:hover,.nav-link.active {
    color:var(--green);
    background:#e9f6ec;
}
.page { max-width:1450px; margin:auto; padding:25px 22px 55px; }

/* Hero */
.hero {
    min-height:300px;
    position:relative;
    isolation:isolate;
    overflow:hidden;
    border-radius:27px;
    padding:35px;
    color:white;
    background:
      linear-gradient(90deg,rgba(3,45,29,.96) 0%,rgba(5,65,40,.82) 48%,rgba(6,58,36,.25) 100%),
      url('https://images.unsplash.com/photo-1470071459604-3b5ec3a7fe05?auto=format&fit=crop&w=1900&q=90') center 48%/cover;
    box-shadow:0 18px 45px #16452a1a;
}
.hero-content { max-width:650px; position:relative; z-index:1; }
.eyebrow {
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:8px 12px;
    background:#ffffff20;
    border:1px solid #ffffff45;
    border-radius:30px;
    font-size:10px;
    font-weight:900;
    letter-spacing:1px;
}
.hero h1 {
    font-size:clamp(34px,4vw,54px);
    font-weight:900;
    line-height:1.08;
    letter-spacing:-2px;
    margin:17px 0 13px;
}
.hero p { color:#e2f0e6; line-height:1.8; font-size:14px; }
.btn-lime {
    background:var(--lime);
    color:#153b27;
    border:0;
    border-radius:11px;
    padding:12px 18px;
    font-weight:900;
}
.btn-lime:hover { background:#c4f56c; color:#153b27; }
.level-card {
    margin-top:22px;
    max-width:380px;
    padding:16px;
    border:1px solid #ffffff4a;
    background:#ffffff18;
    border-radius:17px;
    backdrop-filter:blur(8px);
}
.level-track { height:8px; background:#ffffff44; border-radius:20px; overflow:hidden; }
.level-track span {
    display:block;
    height:100%;
    border-radius:20px;
    background:var(--lime);
    transition:width .4s;
}

/* Stats */
.stats-grid { margin-top:19px; }
.stat-card {
    background:#fff;
    height:100%;
    border:1px solid var(--border);
    border-radius:17px;
    padding:18px;
    box-shadow:0 5px 17px #20442d08;
    transition:transform .2s;
}
.stat-card:hover { transform:translateY(-3px); }
.stat-icon {
    display:grid;
    place-items:center;
    width:43px;
    height:43px;
    border-radius:14px;
    font-size:20px;
    margin-bottom:13px;
}
.stat-number { font-size:28px; font-weight:900; letter-spacing:-1px; }
.muted { color:var(--muted); }
.small-label { font-size:11px; font-weight:600; color:var(--muted); }

/* Catalog */
.section-title { font-weight:900; letter-spacing:-.7px; }
.searchbox {
    display:flex;
    align-items:center;
    gap:10px;
    min-width:240px;
    background:#fff;
    border:1px solid var(--border);
    border-radius:12px;
    padding:12px 14px;
}
.searchbox input { border:0; outline:0; width:100%; font-size:12px; }
.filter-btn {
    border:1px solid var(--border);
    background:#fff;
    color:#607468;
    border-radius:10px;
    padding:10px 14px;
    font-size:11px;
    font-weight:800;
    transition:.2s;
}
.filter-btn:hover,.filter-btn.active {
    background:var(--green);
    border-color:var(--green);
    color:white;
}
.catalog-layout {
    display:grid;
    grid-template-columns:minmax(0,1fr) 270px;
    gap:22px;
    align-items:start;
}
.mission-grid {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:18px;
}
.mission-card {
    min-width:0;
    background:white;
    border:1px solid var(--border);
    border-radius:18px;
    overflow:hidden;
    box-shadow:0 7px 20px #193c2608;
    transition:transform .25s,box-shadow .25s;
}
.mission-card:hover {
    transform:translateY(-5px);
    box-shadow:0 16px 32px #193c2615;
}
.mission-image {
    height:145px;
    position:relative;
    background:#dff1e4;
    overflow:hidden;
}
.mission-image img {
    width:100%;
    height:100%;
    object-fit:cover;
    transition:transform .45s;
}
.mission-card:hover .mission-image img { transform:scale(1.06); }
.image-overlay {
    position:absolute;
    inset:0;
    background:linear-gradient(0deg,#062e1d77,transparent 75%);
}
.difficulty-pill,.xp-pill {
    position:absolute;
    top:12px;
    border-radius:30px;
    padding:7px 10px;
    font-size:9px;
    font-weight:900;
}
.difficulty-pill { left:12px; color:white; }
.difficulty-easy { background:#138449; }
.difficulty-medium { background:#c77b0b; }
.difficulty-hard { background:#d94848; }
.xp-pill { right:12px; background:#fff;color:#1d7042; }
.mission-image-bottom {
    position:absolute;
    bottom:12px;
    left:14px;
    color:white;
    font-size:11px;
    font-weight:800;
    text-shadow:0 1px 4px #0008;
}
.mission-body { padding:17px; }
.category {
    color:var(--green);
    font-size:9px;
    font-weight:900;
    letter-spacing:.8px;
    text-transform:uppercase;
}
.mission-title {
    font-size:16px;
    font-weight:900;
    line-height:1.4;
    margin:8px 0;
}
.description {
    color:var(--muted);
    font-size:11px;
    line-height:1.8;
    min-height:60px;
}
.meta {
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:6px 8px;
    margin:2px 3px 2px 0;
    border-radius:7px;
    background:#f0f6f1;
    color:#607367;
    font-size:9px;
    font-weight:800;
}
.btn-start,.btn-done {
    width:100%;
    border-radius:10px;
    padding:11px;
    font-size:11px;
    font-weight:900;
}
.btn-start { background:var(--green); border:1px solid var(--green); color:#fff; }
.btn-start:hover { background:#075b34; color:#fff; }
.btn-done { background:#e5f6e9; border:1px solid #e5f6e9; color:var(--green); }
.status {
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:5px 8px;
    border-radius:20px;
    font-size:9px;
    font-weight:900;
}
.status-started { background:#fff1d6;color:#95600d; }
.status-completed { background:#e1f5e7;color:#167342; }

/* Sidebar */
.side-card {
    background:white;
    border:1px solid var(--border);
    border-radius:17px;
    padding:18px;
    margin-bottom:16px;
    box-shadow:0 7px 22px #193c2608;
}
.side-heading { font-size:13px; font-weight:900; margin-bottom:17px; }
.progress-ring {
    width:100px;
    height:100px;
    border-radius:50%;
    display:grid;
    place-items:center;
    position:relative;
    background:conic-gradient(#1b9a58 var(--progress),#e6f0e7 0);
}
.progress-ring:before {
    content:"";
    position:absolute;
    inset:10px;
    border-radius:50%;
    background:#fff;
}
.progress-ring span { position:relative; font-size:19px; font-weight:900; }
.side-quote {
    background:linear-gradient(135deg,#e3f7e7,#c4e9d0);
    border-radius:14px;
    padding:14px;
    color:#145e38;
}
.filter-list { display:grid; gap:7px; }
.filter-row {
    width:100%;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    background:transparent;
    border:1px solid transparent;
    border-radius:10px;
    padding:10px;
    color:#4b6454;
    font-size:11px;
    font-weight:800;
    text-align:left;
}
.filter-row:hover,.filter-row.active { background:#e8f6eb;border-color:#d5ecd9;color:#126d3c; }
.count-bubble {
    display:grid;
    place-items:center;
    min-width:24px;
    height:24px;
    border-radius:20px;
    background:white;
    box-shadow:0 2px 6px #163f2510;
    font-size:10px;
}
.tip-card {
    color:white;
    background:linear-gradient(145deg,#0c6740,#073b2a);
    border-radius:17px;
    padding:20px;
    overflow:hidden;
    position:relative;
}
.tip-card:after {
    content:"🌱";
    position:absolute;
    right:7px;
    bottom:-14px;
    font-size:68px;
    opacity:.16;
}
.tip-card p { color:#d4ebdc; font-size:11px; line-height:1.8; }
.modal-content { border:0; border-radius:19px; overflow:hidden; }
.modal-header { background:#eaf7ed; border-bottom:1px solid var(--border); }
.modal-body { padding:23px; }
.form-control { border-radius:10px; padding:12px; }
.btn-submit { background:var(--green); color:white; border:0; border-radius:10px; padding:12px; font-weight:900; }
.btn-submit:hover { background:#075b34; color:white; }
.empty-state {
    grid-column:1/-1;
    padding:45px 20px;
    background:white;
    border:1px dashed #bfd6c5;
    border-radius:17px;
    text-align:center;
}
footer { color:var(--muted); font-size:11px; }

@media(max-width:1100px) {
    .catalog-layout { grid-template-columns:1fr; }
    .sidebar { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
    .side-card { margin-bottom:0; }
    .mission-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media(max-width:650px) {
    .page { padding:17px 12px 35px; }
    .hero { padding:25px 20px; min-height:0; }
    .hero h1 { letter-spacing:-1px; }
    .searchbox { min-width:100%; }
    .mission-grid,.sidebar { grid-template-columns:1fr; }
    .mission-image { height:175px; }
    .description { min-height:0; }
}
</style>
</head>

<body>
<nav class="navbar navbar-expand-lg sticky-top">
    <div class="container-fluid px-lg-4">
        <a class="brand" href="dashboard.php">
            <i class="bi bi-leaf-fill"></i> EcoQuest
        </a>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <div class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                <a class="nav-link" href="dashboard.php"><i class="bi bi-house-door me-1"></i> Dashboard</a>
                <a class="nav-link" href="learning.php"><i class="bi bi-book me-1"></i> Learning Center</a>
                <a class="nav-link active" href="missions.php"><i class="bi bi-leaf me-1"></i> Eco Missions</a>
                <a class="nav-link" href="quiz.php"><i class="bi bi-trophy me-1"></i> Quizzes</a>
                <a class="nav-link" href="impact.php"><i class="bi bi-bar-chart me-1"></i> My Impact</a>
                <span class="nav-link"><i class="bi bi-person-circle me-1"></i><?= me($studentName) ?></span>
            </div>
        </div>
    </div>
</nav>

<main class="page">

<?php if ($flash !== ''): ?>
<div class="alert alert-<?= me($flashType) ?> alert-dismissible fade show">
    <i class="bi bi-info-circle-fill me-2"></i><?= me($flash) ?>
    <button class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<section class="hero">
    <div class="hero-content">
        <div class="eyebrow">
            <i class="bi bi-globe-asia-australia"></i>
            LEARN • ACT • PROTECT OUR PLANET
        </div>

        <h1>Small actions.<br>Big impact!</h1>

        <p>
            Hello, <?= me($studentName) ?>! Take on exciting eco challenges,
            unlock rewards, and turn sustainable choices into everyday habits.
            Your next adventure starts here.
        </p>

        <a href="#missionCatalog" class="btn btn-lime">
            Explore missions <i class="bi bi-arrow-right ms-2"></i>
        </a>

        <div class="level-card">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    <div class="fw-bold"><i class="bi bi-stars me-2"></i>Level <?= $level ?> Eco Explorer</div>
                    <div class="small mt-1" style="color:#d9eee0">
                        <?= $xpIntoLevel ?> / 100 XP to next level
                    </div>
                </div>
                <i class="bi bi-award fs-2" style="color:#d6fa8b"></i>
            </div>
            <div class="level-track">
                <span style="width:<?= $progressPercent ?>%"></span>
            </div>
        </div>
    </div>
</section>

<div class="row g-3 stats-grid mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon" style="background:#e2f6e7;color:#168149"><i class="bi bi-bullseye"></i></div>
            <div class="stat-number"><?= $total ?></div>
            <div class="small-label">Available missions</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon" style="background:#fff1d9;color:#b77a12"><i class="bi bi-hourglass-split"></i></div>
            <div class="stat-number"><?= max(0, $started - $completed) ?></div>
            <div class="small-label">In progress</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon" style="background:#ece8ff;color:#7355c9"><i class="bi bi-trophy-fill"></i></div>
            <div class="stat-number"><?= $completed ?></div>
            <div class="small-label">Missions completed</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon" style="background:#e1f4fb;color:#0879aa"><i class="bi bi-lightning-charge-fill"></i></div>
            <div class="stat-number"><?= $totalXP ?></div>
            <div class="small-label">Total Eco XP</div>
        </div>
    </div>
</div>

<section id="missionCatalog">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-3 mb-4">
        <div>
            <div class="category mb-2">YOUR PLANET. YOUR MISSION.</div>
            <h2 class="section-title mb-2">Choose your next eco adventure</h2>
            <p class="muted small mb-0">Complete real-world activities, share your reflection and earn Eco XP.</p>
        </div>

        <div class="searchbox">
            <i class="bi bi-search text-success"></i>
            <input id="missionSearch" type="search" placeholder="Search missions..." aria-label="Search missions">
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-4" id="filters">
        <button class="filter-btn active" data-filter="all">All missions</button>
        <button class="filter-btn" data-filter="easy">🌱 Easy</button>
        <button class="filter-btn" data-filter="medium">⚡ Medium</button>
        <button class="filter-btn" data-filter="hard">🔥 Hard</button>
        <button class="filter-btn" data-filter="started">In progress</button>
        <button class="filter-btn" data-filter="completed">Completed</button>
    </div>

    <div class="catalog-layout">
        <div>
            <div class="mission-grid" id="missionGrid">

            <?php if (!$missions): ?>
                <div class="empty-state">
                    <i class="bi bi-tree display-3 text-success"></i>
                    <h4 class="fw-bold mt-3">Your next mission is coming soon</h4>
                    <p class="muted">Ask your teacher or administrator to add eco challenges.</p>
                </div>
            <?php endif; ?>

            <?php foreach ($missions as $m):
                $status = $m['student_status'] ?? 'not_started';
                $difficulty = strtolower($m['difficulty'] ?? 'easy');
                $category = $m['category'] ?? 'Environmental Awareness';
                $image = $images[$category] ?? $images['Environmental Awareness'];
                $color = $coverColors[$category] ?? 'green';
                $statusLabel = $status === 'completed'
                    ? 'Completed'
                    : ($status === 'started' ? 'In progress' : 'Not started');
                $searchText = strtolower(
                    $m['title'] . ' ' . $category . ' ' . $m['description']
                );
            ?>

            <article class="mission-card mission-item"
                data-search="<?= me($searchText) ?>"
                data-difficulty="<?= me($difficulty) ?>"
                data-status="<?= me($status) ?>">

                <div class="mission-image">
                    <img src="<?= me($image) ?>"
                         alt="<?= me($m['title']) ?>"
                         loading="lazy"
                         onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=900&q=80';">
                    <div class="image-overlay"></div>

                    <span class="difficulty-pill difficulty-<?= me($difficulty) ?>">
                        <?= me($m['difficulty']) ?>
                    </span>

                    <span class="xp-pill">
                        <i class="bi bi-lightning-charge-fill"></i>
                        <?= (int)$m['xp_reward'] ?> XP
                    </span>

                    <span class="mission-image-bottom">
                        <i class="bi bi-leaf-fill me-1"></i>
                        <?= me($category) ?>
                    </span>
                </div>

                <div class="mission-body">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <span class="category"><?= me($category) ?></span>
                        <?php if ($status === 'completed'): ?>
                            <span class="status status-completed"><i class="bi bi-check-circle-fill"></i> Done</span>
                        <?php elseif ($status === 'started'): ?>
                            <span class="status status-started"><i class="bi bi-hourglass-split"></i> In progress</span>
                        <?php endif; ?>
                    </div>

                    <h3 class="mission-title"><?= me($m['title']) ?></h3>
                    <p class="description"><?= me($m['description'] ?: 'Take one practical step towards a greener planet.') ?></p>

                    <div class="mb-3">
                        <span class="meta"><i class="bi bi-bar-chart"></i><?= me($m['difficulty']) ?></span>
                        <span class="meta"><i class="bi bi-award"></i><?= (int)$m['xp_reward'] ?> reward XP</span>
                    </div>

                    <?php if ($status === 'completed'): ?>
                        <button class="btn-done" type="button" disabled>
                            <i class="bi bi-check-circle-fill me-1"></i>
                            Completed · <?= (int)$m['points_awarded'] ?> XP earned
                        </button>

                        <?php if (!empty($m['submission_note'])): ?>
                            <button class="btn btn-link btn-sm text-success p-0 mt-2"
                                data-bs-toggle="collapse"
                                data-bs-target="#reflection<?= (int)$m['id'] ?>"
                                type="button">
                                <i class="bi bi-journal-text me-1"></i> View reflection
                            </button>
                            <div class="collapse mt-2" id="reflection<?= (int)$m['id'] ?>">
                                <div class="p-3 rounded-3 small"
                                    style="background:#f1f8f3;white-space:pre-wrap"><?= me($m['submission_note']) ?></div>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($status === 'started'): ?>
                        <button class="btn btn-start"
                            type="button"
                            data-bs-toggle="modal"
                            data-bs-target="#submit<?= (int)$m['id'] ?>">
                            Submit completed activity <i class="bi bi-arrow-right ms-1"></i>
                        </button>

                    
<?php else: ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= me($csrf) ?>">
        <input type="hidden" name="action" value="start">
        <input type="hidden" name="mission_id" value="<?= (int)$m['id'] ?>">

        <!-- Identifies whether this is an existing or teacher-created mission -->
        <input type="hidden" name="mission_source" value="<?= me($m['mission_source'] ?? 'existing') ?>">

        <button class="btn btn-start" type="submit">
            Start mission <i class="bi bi-arrow-right ms-1"></i>
        </button>
    </form>
<?php endif; ?>

                </div>
            </article>

            <?php if ($status !== 'completed'): ?>
            <div class="modal fade" id="submit<?= (int)$m['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header p-4">
                            <div>
                                <div class="category mb-2">MISSION SUBMISSION</div>
                                <h5 class="modal-title fw-bold"><?= me($m['title']) ?></h5>
                                <div class="small-label mt-1">Reward: <?= (int)$m['xp_reward'] ?> Eco XP</div>
                            </div>
                            <button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body">
                            <p class="muted small">
                                Tell us what you did, what you learned and how your activity
                                helped the environment. Submit an honest reflection.
                            </p>

                           
<form method="post">
    <input type="hidden" name="csrf_token" value="<?= me($csrf) ?>">
    <input type="hidden" name="action" value="complete">
    <input type="hidden" name="mission_id" value="<?= (int)$m['id'] ?>">

    <!-- Identifies existing or teacher-created missions -->
    <input type="hidden" name="mission_source"
           value="<?= me($m['mission_source'] ?? 'existing') ?>">

    <label class="form-label fw-bold small"
        for="note<?= (int)$m['id'] ?>">Your reflection</label>

    <textarea class="form-control"
        id="note<?= (int)$m['id'] ?>"
        name="submission_note"
        rows="5"
        minlength="15"
        maxlength="3000"
        required
        placeholder="Describe the activity you completed..."></textarea>

    <div class="d-flex justify-content-between mt-2 small-label">
        <span>15–3000 characters</span>
        <span>Earn <?= (int)$m['xp_reward'] ?> XP</span>
    </div>

    <button class="btn btn-submit w-100 mt-4" type="submit">
        Complete mission <i class="bi bi-stars ms-1"></i>
    </button>
</form>

                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php endforeach; ?>
            </div>

            <div class="empty-state mt-4 d-none" id="noResults">
                <i class="bi bi-search display-4 text-success"></i>
                <h5 class="fw-bold mt-3">No missions found</h5>
                <p class="muted mb-0">Try another keyword or select a different filter.</p>
            </div>
        </div>

        <aside class="sidebar">
            <div class="side-card">
                <h3 class="side-heading"><i class="bi bi-graph-up-arrow text-success me-2"></i>Your progress</h3>

                <div class="d-flex align-items-center gap-3">
                    <div class="progress-ring"
                         style="--progress:<?= $total ? round(($completed / $total) * 100) : 0 ?>%">
                        <span><?= $total ? round(($completed / $total) * 100) : 0 ?>%</span>
                    </div>
                    <div>
                        <div class="fw-bold small">Missions completed</div>
                        <div class="muted small mt-1"><?= $completed ?> of <?= $total ?> missions</div>
                    </div>
                </div>

                <div class="side-quote mt-3">
                    <div class="fw-bold small"><i class="bi bi-stars me-1"></i>Keep growing!</div>
                    <div class="small mt-1">Every sustainable choice is a step towards a healthier planet.</div>
                </div>
            </div>

            <div class="side-card">
                <h3 class="side-heading"><i class="bi bi-funnel-fill text-success me-2"></i>Explore by difficulty</h3>
                <div class="filter-list">
                    <button class="filter-row active" data-filter="all">
                        <span><i class="bi bi-grid-fill me-2"></i>All missions</span>
                        <span class="count-bubble"><?= $total ?></span>
                    </button>
                    <button class="filter-row" data-filter="easy">
                        <span><i class="bi bi-seedling me-2"></i>Easy</span>
                        <span class="count-bubble"><?= $easyCount ?></span>
                    </button>
                    <button class="filter-row" data-filter="medium">
                        <span><i class="bi bi-lightning me-2"></i>Medium</span>
                        <span class="count-bubble"><?= $mediumCount ?></span>
                    </button>
                    <button class="filter-row" data-filter="hard">
                        <span><i class="bi bi-fire me-2"></i>Hard</span>
                        <span class="count-bubble"><?= $hardCount ?></span>
                    </button>
                    <button class="filter-row" data-filter="started">
                        <span><i class="bi bi-hourglass-split me-2"></i>In progress</span>
                        <span class="count-bubble"><?= max(0, $started - $completed) ?></span>
                    </button>
                    <button class="filter-row" data-filter="completed">
                        <span><i class="bi bi-check-circle me-2"></i>Completed</span>
                        <span class="count-bubble"><?= $completed ?></span>
                    </button>
                </div>
            </div>

            <div class="tip-card">
                <div class="fw-bold"><i class="bi bi-lightbulb-fill me-2"></i>Eco tip of the day</div>
                <p class="mt-3 mb-0">
                    Carry a reusable water bottle, avoid unnecessary packaging,
                    and switch off lights when leaving a room. Small habits add up!
                </p>
            </div>
        </aside>
    </div>
</section>

</main>

<footer class="text-center py-4">
    <i class="bi bi-leaf-fill text-success me-1"></i>
    EcoQuest · Learn green. Live green. Make an impact.
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const searchInput = document.getElementById('missionSearch');
const items = [...document.querySelectorAll('.mission-item')];
const noResults = document.getElementById('noResults');
const filterButtons = document.querySelectorAll('[data-filter]');
let activeFilter = 'all';

function filterMissions() {
    const keyword = (searchInput?.value || '').trim().toLowerCase();
    let visibleCount = 0;

    items.forEach(item => {
        const searchMatch = item.dataset.search.includes(keyword);

        let filterMatch = true;
        if (['easy', 'medium', 'hard'].includes(activeFilter)) {
            filterMatch = item.dataset.difficulty === activeFilter;
        } else if (activeFilter === 'started') {
            filterMatch = item.dataset.status === 'started';
        } else if (activeFilter === 'completed') {
            filterMatch = item.dataset.status === 'completed';
        }

        const visible = searchMatch && filterMatch;
        item.classList.toggle('d-none', !visible);

        if (visible) visibleCount++;
    });

    if (noResults) {
        noResults.classList.toggle('d-none', visibleCount > 0);
    }
}

filterButtons.forEach(button => {
    button.addEventListener('click', () => {
        activeFilter = button.dataset.filter;

        filterButtons.forEach(btn => {
            btn.classList.toggle(
                'active',
                btn.dataset.filter === activeFilter
            );
        });

        filterMissions();
    });
});

if (searchInput) {
    searchInput.addEventListener('input', filterMissions);
}
</script>
</body>
</html>
