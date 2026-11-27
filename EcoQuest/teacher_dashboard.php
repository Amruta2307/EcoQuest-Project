
<?php
session_start();
require_once __DIR__ . "/db.php";

/* =========================================================
   ECOQUEST TEACHER DASHBOARD
   PHP + MySQL + Bootstrap
   ========================================================= */

if (!isset($_SESSION["user_id"]) || !isset($_SESSION["role"])) {
    header("Location: index.php");
    exit;
}

if ($_SESSION["role"] === "admin") {
    header("Location: admin_dashboard.php");
    exit;
}

if ($_SESSION["role"] !== "teacher") {
    header("Location: dashboard.php");
    exit;
}

$teacherId = (int) $_SESSION["user_id"];
$teacherName = $_SESSION["full_name"] ?? "Teacher";
$teacherEmail = $_SESSION["email"] ?? "";

/* Create a CSRF token for form protection */
if (empty($_SESSION["ecoquest_csrf"])) {
    $_SESSION["ecoquest_csrf"] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION["ecoquest_csrf"];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/* Create teacher-specific tables automatically */
$tables = [];

$tables[] = "CREATE TABLE IF NOT EXISTS eco_teacher_quizzes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT,
    topic VARCHAR(100) NOT NULL,
    status ENUM('draft','published') NOT NULL DEFAULT 'draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (teacher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

$tables[] = "CREATE TABLE IF NOT EXISTS eco_teacher_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id INT NOT NULL,
    question_text TEXT NOT NULL,
    option_a VARCHAR(500) NOT NULL,
    option_b VARCHAR(500) NOT NULL,
    option_c VARCHAR(500) NOT NULL,
    option_d VARCHAR(500) NOT NULL,
    correct_option ENUM('A','B','C','D') NOT NULL,
    points INT NOT NULL DEFAULT 10,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (quiz_id),
    CONSTRAINT fk_eco_teacher_question_quiz
        FOREIGN KEY (quiz_id) REFERENCES eco_teacher_quizzes(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

$tables[] = "CREATE TABLE IF NOT EXISTS eco_teacher_missions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    category VARCHAR(80) NOT NULL,
    xp_reward INT NOT NULL DEFAULT 20,
    due_date DATE NULL,
    status ENUM('active','closed') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (teacher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

$tables[] = "CREATE TABLE IF NOT EXISTS eco_teacher_announcements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    title VARCHAR(180) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (teacher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

$tables[] = "CREATE TABLE IF NOT EXISTS eco_teacher_quiz_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id INT NOT NULL,
    student_id INT NOT NULL,
    score INT NOT NULL DEFAULT 0,
    total_questions INT NOT NULL DEFAULT 0,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (quiz_id),
    INDEX (student_id),
    CONSTRAINT fk_eco_teacher_attempt_quiz
        FOREIGN KEY (quiz_id) REFERENCES eco_teacher_quizzes(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

foreach ($tables as $sql) {
    if (!$conn->query($sql)) {
        error_log("EcoQuest table setup error: " . $conn->error);
    }
}

$flash = "";
$flashType = "success";

/* Handle all dashboard actions */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrf, $postedToken)) {
        $flash = "Your session token expired. Refresh the page and try again.";
        $flashType = "danger";
    } else {
        $action = $_POST["action"] ?? "";

        try {
            if ($action === "create_quiz") {
                $title = trim($_POST["title"] ?? "");
                $description = trim($_POST["description"] ?? "");
                $topic = trim($_POST["topic"] ?? "");

                if ($title === "" || $topic === "") {
                    throw new Exception("Quiz title and topic are required.");
                }

                $stmt = $conn->prepare(
                    "INSERT INTO eco_teacher_quizzes
                    (teacher_id, title, description, topic)
                    VALUES (?, ?, ?, ?)"
                );
                $stmt->bind_param(
                    "isss",
                    $teacherId,
                    $title,
                    $description,
                    $topic
                );
                $stmt->execute();
                $stmt->close();

                $flash = "Quiz created as a draft. Add questions before publishing.";
            }

            elseif ($action === "add_question") {
                $quizId = (int)($_POST["quiz_id"] ?? 0);
                $question = trim($_POST["question_text"] ?? "");
                $a = trim($_POST["option_a"] ?? "");
                $b = trim($_POST["option_b"] ?? "");
                $c = trim($_POST["option_c"] ?? "");
                $d = trim($_POST["option_d"] ?? "");
                $correct = strtoupper(trim($_POST["correct_option"] ?? ""));
                $points = max(1, min(100, (int)($_POST["points"] ?? 10)));

                if (
                    $quizId < 1 || $question === "" ||
                    $a === "" || $b === "" || $c === "" || $d === "" ||
                    !in_array($correct, ["A", "B", "C", "D"], true)
                ) {
                    throw new Exception("Complete the question and all four options.");
                }

                $check = $conn->prepare(
                    "SELECT id FROM eco_teacher_quizzes
                     WHERE id = ? AND teacher_id = ? AND status = 'draft'"
                );
                $check->bind_param("ii", $quizId, $teacherId);
                $check->execute();
                $check->store_result();

                if ($check->num_rows !== 1) {
                    $check->close();
                    throw new Exception("Quiz not found or already published.");
                }
                $check->close();

                $stmt = $conn->prepare(
                    "INSERT INTO eco_teacher_questions
                    (quiz_id, question_text, option_a, option_b,
                     option_c, option_d, correct_option, points)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->bind_param(
                    "issssssi",
                    $quizId, $question, $a, $b, $c, $d, $correct, $points
                );
                $stmt->execute();
                $stmt->close();

                $flash = "Question added successfully.";
            }

            elseif ($action === "publish_quiz") {
                $quizId = (int)($_POST["quiz_id"] ?? 0);

                $check = $conn->prepare(
                    "SELECT q.id,
                     (SELECT COUNT(*) FROM eco_teacher_questions x
                      WHERE x.quiz_id = q.id) AS question_count
                     FROM eco_teacher_quizzes q
                     WHERE q.id = ? AND q.teacher_id = ? AND q.status = 'draft'"
                );
                $check->bind_param("ii", $quizId, $teacherId);
                $check->execute();
                $check->bind_result($foundId, $questionCount);
                $found = $check->fetch();
                $check->close();

                if (!$found) {
                    throw new Exception("Draft quiz not found.");
                }
                if ((int)$questionCount < 1) {
                    throw new Exception("Add at least one question before publishing.");
                }

                $stmt = $conn->prepare(
                    "UPDATE eco_teacher_quizzes
                     SET status = 'published'
                     WHERE id = ? AND teacher_id = ?"
                );
                $stmt->bind_param("ii", $quizId, $teacherId);
                $stmt->execute();
                $stmt->close();

                $flash = "Quiz published successfully.";
            }

            elseif ($action === "delete_quiz") {
                $quizId = (int)($_POST["quiz_id"] ?? 0);

                $stmt = $conn->prepare(
                    "DELETE FROM eco_teacher_quizzes
                     WHERE id = ? AND teacher_id = ?"
                );
                $stmt->bind_param("ii", $quizId, $teacherId);
                $stmt->execute();
                $stmt->close();

                $flash = "Quiz deleted.";
            }

            elseif ($action === "create_mission") {
                $title = trim($_POST["mission_title"] ?? "");
                $description = trim($_POST["mission_description"] ?? "");
                $category = trim($_POST["category"] ?? "Environment");
                $xp = max(5, min(500, (int)($_POST["xp_reward"] ?? 20)));
                $dueDate = trim($_POST["due_date"] ?? "");

                if ($title === "" || $description === "") {
                    throw new Exception("Mission title and description are required.");
                }

                if ($dueDate !== "") {
                    $date = DateTime::createFromFormat("Y-m-d", $dueDate);
                    if (!$date || $date->format("Y-m-d") !== $dueDate) {
                        throw new Exception("Enter a valid due date.");
                    }
                } else {
                    $dueDate = null;
                }

                $stmt = $conn->prepare(
                    "INSERT INTO eco_teacher_missions
                    (teacher_id, title, description, category, xp_reward, due_date)
                    VALUES (?, ?, ?, ?, ?, ?)"
                );
                $stmt->bind_param(
                    "isssis",
                    $teacherId, $title, $description, $category, $xp, $dueDate
                );
                $stmt->execute();
                $stmt->close();

                $flash = "Environmental mission created successfully.";
            }

            elseif ($action === "close_mission" || $action === "delete_mission") {
                $missionId = (int)($_POST["mission_id"] ?? 0);

                if ($action === "close_mission") {
                    $stmt = $conn->prepare(
                        "UPDATE eco_teacher_missions SET status = 'closed'
                         WHERE id = ? AND teacher_id = ?"
                    );
                    $stmt->bind_param("ii", $missionId, $teacherId);
                    $stmt->execute();
                    $stmt->close();
                    $flash = "Mission marked as closed.";
                } else {
                    $stmt = $conn->prepare(
                        "DELETE FROM eco_teacher_missions
                         WHERE id = ? AND teacher_id = ?"
                    );
                    $stmt->bind_param("ii", $missionId, $teacherId);
                    $stmt->execute();
                    $stmt->close();
                    $flash = "Mission deleted.";
                }
            }

            elseif ($action === "create_announcement") {
                $title = trim($_POST["announcement_title"] ?? "");
                $message = trim($_POST["announcement_message"] ?? "");

                if ($title === "" || $message === "") {
                    throw new Exception("Announcement title and message are required.");
                }

                $stmt = $conn->prepare(
                    "INSERT INTO eco_teacher_announcements
                    (teacher_id, title, message)
                    VALUES (?, ?, ?)"
                );
                $stmt->bind_param("iss", $teacherId, $title, $message);
                $stmt->execute();
                $stmt->close();

                $flash = "Announcement saved successfully.";
            }

            else {
                throw new Exception("Unknown dashboard action.");
            }
        } catch (Throwable $ex) {
            $flash = $ex instanceof Exception
                ? $ex->getMessage()
                : "Something went wrong. Check your PHP error log.";
            $flashType = "danger";
            error_log("EcoQuest teacher dashboard: " . $ex->getMessage());
        }
    }
}

/* Dashboard statistics */
function getCount($conn, $sql, $teacherId = null) {
    if ($teacherId === null) {
        $result = $conn->query($sql);
        if (!$result) return 0;
        $row = $result->fetch_row();
        return (int)($row[0] ?? 0);
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $teacherId);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return (int)$count;
}

$studentCount = getCount(
    $conn,
    "SELECT COUNT(*) FROM users WHERE role = 'student'"
);

$quizCount = getCount(
    $conn,
    "SELECT COUNT(*) FROM eco_teacher_quizzes WHERE teacher_id = ?",
    $teacherId
);

$publishedCount = getCount(
    $conn,
    "SELECT COUNT(*) FROM eco_teacher_quizzes
     WHERE teacher_id = ? AND status = 'published'",
    $teacherId
);

$missionCount = getCount(
    $conn,
    "SELECT COUNT(*) FROM eco_teacher_missions
     WHERE teacher_id = ? AND status = 'active'",
    $teacherId
);

$attemptCount = getCount(
    $conn,
    "SELECT COUNT(*) FROM eco_teacher_quiz_attempts a
     INNER JOIN eco_teacher_quizzes q ON q.id = a.quiz_id
     WHERE q.teacher_id = ?",
    $teacherId
);

/* Fetch teacher's quizzes */
$quizzes = [];
$stmt = $conn->prepare(
    "SELECT q.id, q.title, q.topic, q.description, q.status, q.created_at,
     (SELECT COUNT(*) FROM eco_teacher_questions x WHERE x.quiz_id = q.id) AS question_count
     FROM eco_teacher_quizzes q
     WHERE q.teacher_id = ?
     ORDER BY q.created_at DESC"
);
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$stmt->bind_result(
    $qid, $qtitle, $qtopic, $qdescription, $qstatus, $qcreated, $qquestions
);
while ($stmt->fetch()) {
    $quizzes[] = [
        "id" => $qid,
        "title" => $qtitle,
        "topic" => $qtopic,
        "description" => $qdescription,
        "status" => $qstatus,
        "created_at" => $qcreated,
        "question_count" => $qquestions
    ];
}
$stmt->close();

/* Fetch teacher's missions */
$missions = [];
$stmt = $conn->prepare(
    "SELECT id, title, description, category, xp_reward, due_date, status, created_at
     FROM eco_teacher_missions
     WHERE teacher_id = ?
     ORDER BY created_at DESC"
);
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$stmt->bind_result(
    $mid, $mtitle, $mdescription, $mcategory, $mxp, $mdue, $mstatus, $mcreated
);
while ($stmt->fetch()) {
    $missions[] = [
        "id" => $mid,
        "title" => $mtitle,
        "description" => $mdescription,
        "category" => $mcategory,
        "xp_reward" => $mxp,
        "due_date" => $mdue,
        "status" => $mstatus,
        "created_at" => $mcreated
    ];
}
$stmt->close();

/* Fetch students */
$students = [];
$result = $conn->query(
    "SELECT id, full_name, username, email, total_xp, level
     FROM users WHERE role = 'student'
     ORDER BY total_xp DESC, full_name ASC LIMIT 100"
);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }
}

/* Fetch latest quiz attempts for this teacher's quizzes */
$attempts = [];
$stmt = $conn->prepare(
    "SELECT u.full_name, q.title, a.score, a.total_questions, a.submitted_at
     FROM eco_teacher_quiz_attempts a
     INNER JOIN eco_teacher_quizzes q ON q.id = a.quiz_id
     INNER JOIN users u ON u.id = a.student_id
     WHERE q.teacher_id = ?
     ORDER BY a.submitted_at DESC LIMIT 10"
);
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$stmt->bind_result($aname, $atitle, $ascore, $atotal, $adate);
while ($stmt->fetch()) {
    $attempts[] = [
        "student" => $aname,
        "quiz" => $atitle,
        "score" => $ascore,
        "total" => $atotal,
        "date" => $adate
    ];
}
$stmt->close();

/* Fetch announcements */
$announcements = [];
$stmt = $conn->prepare(
    "SELECT id, title, message, created_at
     FROM eco_teacher_announcements
     WHERE teacher_id = ?
     ORDER BY created_at DESC LIMIT 5"
);
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$stmt->bind_result($nid, $ntitle, $nmessage, $ndate);
while ($stmt->fetch()) {
    $announcements[] = [
        "id" => $nid,
        "title" => $ntitle,
        "message" => $nmessage,
        "date" => $ndate
    ];
}
$stmt->close();


/* ==========================================
   VERIFY OR REJECT ECO IMPACT SUBMISSIONS
   Add near the top of teacher_dashboard.php
========================================== */

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

$teacherId = (int) $_SESSION["user_id"];

/* Confirm the current user is a teacher or admin */
$roleStmt = $conn->prepare(
    "SELECT role FROM users WHERE id = ? LIMIT 1"
);
$roleStmt->bind_param("i", $teacherId);
$roleStmt->execute();
$roleRow = $roleStmt->get_result()->fetch_assoc();
$roleStmt->close();

if (
    !$roleRow ||
    !in_array($roleRow["role"], ["teacher", "admin"], true)
) {
    http_response_code(403);
    exit("Access denied.");
}

/* Handle the Verify and Reject buttons */
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["impact_id"], $_POST["impact_decision"])
) {
    $impactId = filter_var(
        $_POST["impact_id"],
        FILTER_VALIDATE_INT
    );

    $decision = $_POST["impact_decision"];

    if (!$impactId || !in_array(
        $decision,
        ["verify", "reject"],
        true
    )) {
        header("Location: teacher_dashboard.php?error=invalid");
        exit;
    }

    $verified = ($decision === "verify") ? 1 : 0;
    $status = ($decision === "verify") ? "verified" : "rejected";

    $stmt = $conn->prepare(
        "UPDATE eco_impact_logs
         SET verified = ?, verification_status = ?
         WHERE id = ? AND verification_status = 'pending'"
    );

    $stmt->bind_param("isi", $verified, $status, $impactId);
    $stmt->execute();
    $updated = $stmt->affected_rows;
    $stmt->close();

    if ($updated === 1) {
        header("Location: teacher_dashboard.php?impact_updated=1");
    } else {
        header("Location: teacher_dashboard.php?impact_updated=0");
    }
    exit;
}

/* Fetch pending environmental impact submissions */
$pendingImpacts = [];

$sql = "SELECT
            e.id,
            e.user_id,
            e.action_type,
            e.quantity,
            e.description,
            e.activity_date,
            e.proof_image,
            e.created_at,
            e.verification_status,
            u.full_name,
            u.username
        FROM eco_impact_logs e
        JOIN users u ON u.id = e.user_id
        WHERE e.verification_status = 'pending'
        ORDER BY e.created_at DESC";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $pendingImpacts[] = $row;
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Teacher Dashboard | EcoQuest</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --forest: #124734;
    --green: #18845b;
    --lime: #d9f99d;
    --ink: #18342a;
    --muted: #718178;
    --paper: #f4f8f3;
    --border: #e3ece3;
}
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: Inter, "Segoe UI", sans-serif;
    background: var(--paper);
    color: var(--ink);
}
a { text-decoration: none; }
.topbar {
    height: 37px;
    padding: 0 25px;
    background: #0c3326;
    color: #e5f7e9;
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 11px;
    letter-spacing: .5px;
}
.navbar-main {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: rgba(255,255,255,.96);
    backdrop-filter: blur(14px);
    border-bottom: 1px solid #e7eee8;
    padding: 13px 24px;
}
.brand-mark {
    width: 43px;
    height: 43px;
    border-radius: 14px;
    background: linear-gradient(145deg,#1c9a67,#0b513a);
    color: white;
    display: grid;
    place-items: center;
    font-size: 21px;
    box-shadow: 0 6px 16px #167b4a30;
}
.brand-title { font-weight: 800; letter-spacing: -.7px; color: var(--forest); }
.brand-sub { font-size: 10px; color: #7b8b81; letter-spacing: 1.2px; }
.nav-link-main {
    font-size: 13px;
    color: #53665b;
    font-weight: 600;
    padding: 10px 12px;
    border-radius: 10px;
}
.nav-link-main:hover { color: var(--green); background: #edf7ef; }
.profile-chip {
    display: flex;
    gap: 10px;
    align-items: center;
    border: 1px solid var(--border);
    background: #fff;
    padding: 6px 12px 6px 7px;
    border-radius: 40px;
}
.avatar {
    width: 36px; height: 36px; border-radius: 50%;
    background: linear-gradient(145deg,#c7f5d2,#6ec79a);
    color: #124734; display: grid; place-items: center;
    font-weight: 800;
}
.hero {
    min-height: 265px;
    padding: 36px;
    border-radius: 26px;
    color: white;
    position: relative;
    overflow: hidden;
    background:
      linear-gradient(100deg,rgba(5,43,30,.95) 0%,rgba(8,73,48,.82) 53%,rgba(11,63,42,.35) 100%),
      url('https://images.unsplash.com/photo-1448375240586-882707db888b?auto=format&fit=crop&w=1800&q=85')
      center 45%/cover;
    box-shadow: 0 18px 45px #174c3220;
}
.hero:after {
    content:"";
    position:absolute; right:-45px; bottom:-110px;
    width:340px; height:340px;
    border:1px solid #ffffff40; border-radius:50%;
    box-shadow: 0 0 0 35px #ffffff0c, 0 0 0 75px #ffffff0a;
}
.hero-content { position:relative; z-index:1; max-width:740px; }
.eyebrow {
    display:inline-flex; align-items:center; gap:8px;
    background:#ffffff1c; border:1px solid #ffffff35;
    border-radius:30px; padding:7px 12px;
    font-size:11px; letter-spacing:1px; font-weight:700;
}
.hero h1 { font-size:clamp(27px,3vw,42px); font-weight:800; letter-spacing:-1.5px; margin:18px 0 10px; }
.hero p { color:#e0f4e7; max-width:620px; line-height:1.8; font-size:14px; }
.btn-lime {
    background:var(--lime); color:#193d2a; border:0;
    border-radius:12px; font-size:13px; font-weight:800;
    padding:12px 17px;
}
.btn-lime:hover { background:#c6f37e; color:#193d2a; transform:translateY(-1px); }
.btn-glass {
    background:#ffffff17; color:white; border:1px solid #ffffff5b;
    border-radius:12px; font-size:13px; font-weight:700; padding:12px 17px;
}
.btn-glass:hover { background:#ffffff28; color:white; }
.layout { display:grid; grid-template-columns:235px minmax(0,1fr); gap:24px; }
.sidebar {
    background:white; border:1px solid var(--border); border-radius:20px;
    padding:19px 13px; height:fit-content; position:sticky; top:100px;
}
.side-label {
    font-size:10px; letter-spacing:1.4px; color:#98a69c;
    font-weight:800; padding:13px 12px 8px;
}
.side-link {
    display:flex; align-items:center; gap:12px;
    padding:12px; border-radius:11px; color:#64746a;
    font-size:12px; font-weight:650; margin-bottom:3px;
    transition:.2s;
}
.side-link i { width:17px; font-size:14px; text-align:center; }
.side-link:hover, .side-link.active {
    color:#13754d; background:#eaf7ed;
}
.side-link.active { box-shadow:inset 3px 0 #239b65; }
.side-note {
    background:linear-gradient(145deg,#e9f8e9,#f5fbec);
    border:1px solid #dcefdc; border-radius:15px;
    padding:15px; margin:22px 4px 3px;
}
.section-title { font-weight:800; letter-spacing:-.6px; font-size:20px; }
.section-sub { color:var(--muted); font-size:12px; margin-top:4px; }
.stat-card {
    background:white; border:1px solid var(--border); border-radius:18px;
    padding:20px; height:100%; transition:transform .2s,box-shadow .2s;
}
.stat-card:hover { transform:translateY(-3px); box-shadow:0 12px 28px #123c2010; }
.stat-icon {
    width:43px; height:43px; display:grid; place-items:center;
    border-radius:13px; font-size:18px; margin-bottom:16px;
}
.stat-num { font-size:29px; font-weight:800; letter-spacing:-1px; }
.stat-label { font-size:12px; color:var(--muted); font-weight:600; }
.stat-foot { font-size:10px; color:#849187; margin-top:9px; }
.panel {
    background:white; border:1px solid var(--border); border-radius:18px;
    padding:22px; height:100%;
}
.panel-head { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:18px; }
.panel-title { font-weight:800; font-size:15px; }
.panel-sub { color:var(--muted); font-size:11px; margin-top:4px; }
.form-label { font-size:12px; font-weight:700; color:#40584a; }
.form-control,.form-select {
    font-size:13px; border:1px solid #dce7de; border-radius:10px;
    padding:11px 12px;
}
.form-control:focus,.form-select:focus {
    border-color:#62b58b; box-shadow:0 0 0 .2rem #18845b17;
}
.btn-eco {
    background:#16774e; border:0; color:white; font-size:12px;
    font-weight:700; padding:11px 15px; border-radius:10px;
}
.btn-eco:hover { background:#0d5e3b; color:white; }
.btn-outline-eco {
    border:1px solid #bdddc7; color:#146d48; background:#f6fbf6;
    font-size:11px; font-weight:700; border-radius:9px; padding:8px 11px;
}
.btn-outline-eco:hover { background:#e7f6e9; color:#0b5b39; }
.table { --bs-table-bg: transparent; margin-bottom:0; }
.table th {
    color:#839187; text-transform:uppercase; font-size:10px;
    letter-spacing:.7px; font-weight:800; border-bottom-color:#e7eee8;
    white-space:nowrap;
}
.table td { font-size:12px; color:#43564a; vertical-align:middle; border-bottom-color:#edf2ed; }
.badge-soft { display:inline-block; padding:6px 9px; border-radius:30px; font-size:10px; font-weight:800; }
.badge-draft { color:#95631b; background:#fff3d9; }
.badge-published { color:#18764d; background:#e1f6e8; }
.badge-closed { color:#6d7770; background:#edf0ed; }
.content-section { scroll-margin-top:95px; margin-bottom:27px; }
.action-tile {
    display:flex; align-items:center; gap:13px; border:1px solid var(--border);
    border-radius:14px; padding:14px; color:var(--ink); background:#fff;
    cursor:pointer; width:100%; text-align:left; transition:.2s;
}
.action-tile:hover { border-color:#b9ddc4; background:#f6fbf6; transform:translateY(-2px); }
.action-icon { width:40px;height:40px;border-radius:12px;display:grid;place-items:center;font-size:17px;flex-shrink:0; }
.action-title { font-size:12px;font-weight:800; }
.action-desc { font-size:10px;color:var(--muted);margin-top:4px; }
.announcement {
    border-left:3px solid #46a879; background:#f7fbf7;
    border-radius:0 11px 11px 0; padding:13px 14px; margin-bottom:10px;
}
.announcement h6 { font-size:12px; font-weight:800; }
.announcement p { font-size:11px; color:#66766b; margin:5px 0; white-space:pre-line; }
.footer { color:#829087; font-size:11px; padding:18px 0 8px; text-align:center; }
.mobile-menu { display:none; }
@media(max-width:991px) {
    .layout { grid-template-columns:1fr; }
    .sidebar { position:static; display:none; }
    .sidebar.show { display:block; }
    .mobile-menu { display:inline-flex; }
    .hero { padding:25px; }
    .topbar { padding:0 13px; }
}
@media(max-width:575px) {
    .navbar-main { padding:11px 13px; }
    .hero { border-radius:18px; }
    .hero h1 { letter-spacing:-.7px; }
    .panel { padding:16px; }
    .profile-details { display:none; }
}
</style>
</head>
<body>

<div class="topbar">
    <span><i class="fa-solid fa-leaf me-2"></i> ECOQUEST · ENVIRONMENTAL LEARNING PORTAL</span>
    <span><i class="fa-solid fa-shield-halved me-1"></i> EDUCATOR WORKSPACE</span>
</div>

<nav class="navbar-main">
    <div class="d-flex align-items-center justify-content-between gap-3">
        <a href="teacher_dashboard.php" class="d-flex align-items-center gap-3">
            <div class="brand-mark"><i class="fa-solid fa-leaf"></i></div>
            <div>
                <div class="brand-title fs-5">EcoQuest</div>
                <div class="brand-sub">LEARN · ACT · SUSTAIN</div>
            </div>
        </a>

        <div class="d-none d-lg-flex align-items-center gap-1">
            <a class="nav-link-main" href="#overview">Overview</a>
            <a class="nav-link-main" href="#quizzes">Assessments</a>
            <a class="nav-link-main" href="#missions">Eco Missions</a>
            <a class="nav-link-main" href="#students">Students</a>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-light border mobile-menu" type="button"
                    onclick="document.getElementById('sidebar').classList.toggle('show')"
                    aria-label="Toggle navigation">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="profile-chip">
                <div class="avatar">
                    <?= e(strtoupper(substr($teacherName, 0, 1))) ?>
                </div>
                <div class="profile-details">
                    <div class="fw-bold" style="font-size:12px"><?= e($teacherName) ?></div>
                    <div style="font-size:10px;color:#7e8d82">Verified teacher account</div>
                </div>
                <i class="fa-solid fa-chevron-down ms-1 text-secondary" style="font-size:10px"></i>
            </div>
            <a href="logout.php" class="btn btn-outline-danger btn-sm rounded-3"
               onclick="return confirm('Are you sure you want to log out?')"
               title="Logout">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span class="d-none d-md-inline ms-1">Logout</span>
            </a>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 px-lg-4 py-4">
    <div class="hero mb-4">
        <div class="hero-content">
            <div class="eyebrow">
                <i class="fa-solid fa-seedling"></i> TEACHER & LEARNING MANAGEMENT
            </div>
            <h1>Empower learners.<br>Grow a greener future.</h1>
            <p>
                Welcome back, <?= e($teacherName) ?>! Create environmental
                assessments, launch sustainability missions, and monitor your
                students' learning journey from one workspace.
            </p>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="#quizzes" class="btn btn-lime">
                    <i class="fa-solid fa-circle-plus me-2"></i>Create an assessment
                </a>
                <a href="#missions" class="btn btn-glass">
                    <i class="fa-solid fa-earth-asia me-2"></i>Launch an eco mission
                </a>
            </div>
        </div>
    </div>

    <?php if ($flash !== ""): ?>
        <div class="alert alert-<?= e($flashType) ?> alert-dismissible fade show rounded-4" role="alert">
            <i class="fa-solid <?= $flashType === "success" ? "fa-circle-check" : "fa-triangle-exclamation" ?> me-2"></i>
            <?= e($flash) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="layout">
        <aside class="sidebar" id="sidebar">
            <div class="side-label">WORKSPACE</div>
            <a href="#overview" class="side-link active"><i class="fa-solid fa-chart-pie"></i> Overview</a>
            <a href="#quizzes" class="side-link"><i class="fa-solid fa-clipboard-check"></i> Quizzes & Assessments</a>
            <a href="#missions" class="side-link"><i class="fa-solid fa-earth-asia"></i> Eco Missions</a>
            <a href="#students" class="side-link"><i class="fa-solid fa-user-graduate"></i> Student Directory</a>
            <a href="#results" class="side-link"><i class="fa-solid fa-chart-line"></i> Quiz Results</a>

            <div class="side-label mt-2">COMMUNICATION</div>
            <a href="#announcements" class="side-link"><i class="fa-solid fa-bullhorn"></i> Announcements</a>

            <div class="side-note">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="fa-solid fa-seedling text-success"></i>
                    <strong style="font-size:12px">Teaching for impact</strong>
                </div>
                <div style="font-size:11px;line-height:1.7;color:#607565">
                    Small learning activities can inspire lifelong sustainable habits.
                </div>
                <div class="mt-3 d-flex justify-content-between align-items-center">
                    <span style="font-size:10px;color:#67806d">Your eco classroom</span>
                    <i class="fa-solid fa-arrow-right text-success"></i>
                </div>
            </div>
        </aside>

        <main class="min-w-0">
            <section id="overview" class="content-section">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
                    <div>
                        <div class="section-title">Your teaching overview</div>
                        <div class="section-sub">A snapshot of your EcoQuest classroom.</div>
                    </div>
                    <div class="small text-secondary">
                        <i class="fa-regular fa-calendar me-1"></i>
                        <?= e(date("d M Y")) ?>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon" style="background:#e0f5e7;color:#198653">
                                <i class="fa-solid fa-user-graduate"></i>
                            </div>
                            <div class="stat-num"><?= number_format($studentCount) ?></div>
                            <div class="stat-label">Registered students</div>
                            <div class="stat-foot">Across the EcoQuest platform</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon" style="background:#e5edff;color:#4268cb">
                                <i class="fa-solid fa-file-circle-check"></i>
                            </div>
                            <div class="stat-num"><?= number_format($quizCount) ?></div>
                            <div class="stat-label">Your assessments</div>
                            <div class="stat-foot"><?= $publishedCount ?> published</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon" style="background:#fff0d9;color:#c17b18">
                                <i class="fa-solid fa-earth-asia"></i>
                            </div>
                            <div class="stat-num"><?= number_format($missionCount) ?></div>
                            <div class="stat-label">Active eco missions</div>
                            <div class="stat-foot">Environmental learning activities</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon" style="background:#f1e5ff;color:#8650c4">
                                <i class="fa-solid fa-trophy"></i>
                            </div>
                            <div class="stat-num"><?= number_format($attemptCount) ?></div>
                            <div class="stat-label">Quiz attempts recorded</div>
                            <div class="stat-foot">From the teacher quiz system</div>
                        </div>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <div>
                            <div class="panel-title">Quick actions</div>
                            <div class="panel-sub">Choose what you want to work on today.</div>
                        </div>
                        <i class="fa-solid fa-bolt text-warning fs-5"></i>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6 col-xl-3">
                            <button class="action-tile" onclick="goToSection('quizzes')">
                                <span class="action-icon" style="background:#e2f5e7;color:#188653">
                                    <i class="fa-solid fa-circle-plus"></i>
                                </span>
                                <span><div class="action-title">Create a quiz</div><div class="action-desc">Build an assessment</div></span>
                            </button>
                        </div>
                        <div class="col-md-6 col-xl-3">
                            <button class="action-tile" onclick="goToSection('missions')">
                                <span class="action-icon" style="background:#e3edff;color:#4268cb">
                                    <i class="fa-solid fa-seedling"></i>
                                </span>
                                <span><div class="action-title">Launch a mission</div><div class="action-desc">Promote eco action</div></span>
                            </button>
                        </div>
                        <div class="col-md-6 col-xl-3">
                            <button class="action-tile" onclick="goToSection('students')">
                                <span class="action-icon" style="background:#fff0db;color:#b97819">
                                    <i class="fa-solid fa-people-group"></i>
                                </span>
                                <span><div class="action-title">View students</div><div class="action-desc">Review XP and levels</div></span>
                            </button>
                        </div>
                        <div class="col-md-6 col-xl-3">
                            <button class="action-tile" onclick="goToSection('announcements')">
                                <span class="action-icon" style="background:#f1e5ff;color:#8952c6">
                                    <i class="fa-solid fa-bullhorn"></i>
                                </span>
                                <span><div class="action-title">Post an update</div><div class="action-desc">Prepare a class notice</div></span>
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <section id="quizzes" class="content-section">
                <div class="d-flex justify-content-between align-items-end gap-2 mb-3">
                    <div>
                        <div class="section-title">Quizzes & assessments</div>
                        <div class="section-sub">Create a quiz, add questions, and publish it when ready.</div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-xl-5">
                        <div class="panel">
                            <div class="panel-head">
                                <div>
                                    <div class="panel-title"><i class="fa-solid fa-file-circle-plus text-success me-2"></i>Create a quiz</div>
                                    <div class="panel-sub">Start with a title and topic.</div>
                                </div>
                            </div>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                <input type="hidden" name="action" value="create_quiz">

                                <div class="mb-3">
                                    <label class="form-label">Quiz title *</label>
                                    <input class="form-control" name="title" maxlength="180" required
                                           placeholder="e.g. Biodiversity & Ecosystems">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Topic *</label>
                                    <select class="form-select" name="topic" required>
                                        <option value="">Choose topic</option>
                                        <option>Climate Change</option>
                                        <option>Biodiversity</option>
                                        <option>Water Conservation</option>
                                        <option>Waste Management</option>
                                        <option>Renewable Energy</option>
                                        <option>Pollution</option>
                                        <option>Sustainable Development</option>
                                        <option>General Environment</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea class="form-control" name="description" rows="3"
                                              placeholder="What will students learn?"></textarea>
                                </div>
                                <button class="btn btn-eco w-100">
                                    <i class="fa-solid fa-plus me-2"></i>Create draft quiz
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="col-xl-7">
                        <div class="panel">
                            <div class="panel-head">
                                <div>
                                    <div class="panel-title"><i class="fa-solid fa-list-check text-primary me-2"></i>Your quizzes</div>
                                    <div class="panel-sub">Manage your draft and published assessments.</div>
                                </div>
                            </div>

                            <?php if (!$quizzes): ?>
                                <div class="text-center py-5">
                                    <i class="fa-solid fa-clipboard-list fs-1 text-success opacity-50"></i>
                                    <div class="fw-bold mt-3">No quizzes created yet</div>
                                    <div class="section-sub">Create your first quiz using the form.</div>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table align-middle">
                                        <thead>
                                        <tr><th>Quiz</th><th>Questions</th><th>Status</th><th>Actions</th></tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($quizzes as $quiz): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-bold"><?= e($quiz["title"]) ?></div>
                                                    <div class="text-secondary small"><?= e($quiz["topic"]) ?></div>
                                                </td>
                                                <td><?= (int)$quiz["question_count"] ?></td>
                                                <td>
                                                    <span class="badge-soft <?= $quiz["status"] === "published" ? "badge-published" : "badge-draft" ?>">
                                                        <?= e(ucfirst($quiz["status"])) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="d-flex flex-wrap gap-1">
                                                        <?php if ($quiz["status"] === "draft"): ?>
                                                            <button
    type="button"
    class="btn btn-outline-eco"
    onclick='openQuestionForm(
        <?= (int)$quiz["id"] ?>,
        <?= json_encode($quiz["title"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>
    )'>
    <i class="fa-solid fa-plus"></i> Question
</button>
                                                            <?php if ((int)$quiz["question_count"] > 0): ?>
                                                                <form method="POST" onsubmit="return confirm('Publish this quiz?')">
                                                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                                    <input type="hidden" name="action" value="publish_quiz">
                                                                    <input type="hidden" name="quiz_id" value="<?= (int)$quiz["id"] ?>">
                                                                    <button class="btn btn-outline-eco"><i class="fa-solid fa-paper-plane"></i> Publish</button>
                                                                </form>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                        <form method="POST" onsubmit="return confirm('Permanently delete this quiz and its questions?')">
                                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                            <input type="hidden" name="action" value="delete_quiz">
                                                            <input type="hidden" name="quiz_id" value="<?= (int)$quiz["id"] ?>">
                                                            <button class="btn btn-outline-danger btn-sm rounded-3" title="Delete quiz">
                                                                <i class="fa-solid fa-trash"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="panel" id="questionBuilder" style="display:none">
                    <div class="panel-head">
                        <div>
                            <div class="panel-title">Add a multiple-choice question</div>
                            <div class="panel-sub" id="questionQuizTitle">Question builder</div>
                        </div>
                        <button type="button" class="btn-close" onclick="closeQuestionForm()" aria-label="Close"></button>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="add_question">
                        <input type="hidden" name="quiz_id" id="questionQuizId" value="">

                        <div class="mb-3">
                            <label class="form-label">Question *</label>
                            <textarea class="form-control" name="question_text" rows="2" required
                                      placeholder="Enter your environmental question"></textarea>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Option A *</label>
                                <input class="form-control" name="option_a" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Option B *</label>
                                <input class="form-control" name="option_b" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Option C *</label>
                                <input class="form-control" name="option_c" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Option D *</label>
                                <input class="form-control" name="option_d" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Correct answer *</label>
                                <select class="form-select" name="correct_option" required>
                                    <option value="">Select correct option</option>
                                    <option value="A">Option A</option>
                                    <option value="B">Option B</option>
                                    <option value="C">Option C</option>
                                    <option value="D">Option D</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Points</label>
                                <input type="number" class="form-control" name="points"
                                       value="10" min="1" max="100" required>
                            </div>
                        </div>
                        <button class="btn btn-eco mt-3">
                            <i class="fa-solid fa-floppy-disk me-2"></i>Save question
                        </button>
                    </form>
                </div>
            </section>

            <section id="missions" class="content-section">
                <div class="section-title mb-1">Environmental missions</div>
                <div class="section-sub mb-3">Set practical challenges that encourage students to take environmental action.</div>

                <div class="row g-3">
                    <div class="col-xl-5">
                        <div class="panel">
                            <div class="panel-head">
                                <div class="panel-title"><i class="fa-solid fa-earth-asia text-success me-2"></i>Create an eco mission</div>
                            </div>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                <input type="hidden" name="action" value="create_mission">

                                <div class="mb-3">
                                    <label class="form-label">Mission title *</label>
                                    <input class="form-control" name="mission_title" maxlength="180" required
                                           placeholder="e.g. Plastic-Free Campus Day">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Instructions *</label>
                                    <textarea class="form-control" name="mission_description" rows="4" required
                                              placeholder="Explain what students should do and how they can report their activity."></textarea>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Category</label>
                                        <select class="form-select" name="category">
                                            <option>Waste Management</option>
                                            <option>Water Conservation</option>
                                            <option>Tree Plantation</option>
                                            <option>Energy Saving</option>
                                            <option>Biodiversity</option>
                                            <option>Climate Action</option>
                                            <option>Environment</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">XP reward</label>
                                        <input type="number" class="form-control" name="xp_reward"
                                               value="20" min="5" max="500">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Due date (optional)</label>
                                        <input type="date" class="form-control" name="due_date"
                                               min="<?= e(date("Y-m-d")) ?>">
                                    </div>
                                </div>
                                <button class="btn btn-eco w-100 mt-3">
                                    <i class="fa-solid fa-seedling me-2"></i>Create mission
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="col-xl-7">
                        <div class="panel">
                            <div class="panel-head">
                                <div>
                                    <div class="panel-title">Mission library</div>
                                    <div class="panel-sub">Your environmental activities.</div>
                                </div>
                                <span class="badge-soft badge-published"><?= count($missions) ?> total</span>
                            </div>

                            <?php if (!$missions): ?>
                                <div class="text-center py-5">
                                    <i class="fa-solid fa-tree fs-1 text-success opacity-50"></i>
                                    <div class="fw-bold mt-3">No missions yet</div>
                                    <div class="section-sub">Create a challenge to get your students involved.</div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($missions as $mission): ?>
                                    <div class="border rounded-4 p-3 mb-3">
                                        <div class="d-flex justify-content-between gap-2">
                                            <div>
                                                <span class="badge-soft" style="background:#e7f4e8;color:#28754c">
                                                    <?= e($mission["category"]) ?>
                                                </span>
                                                <h6 class="fw-bold mt-2 mb-1"><?= e($mission["title"]) ?></h6>
                                            </div>
                                            <div class="text-end">
                                                <div class="fw-bold text-success">
                                                    <i class="fa-solid fa-star me-1"></i><?= (int)$mission["xp_reward"] ?> XP
                                                </div>
                                                <span class="badge-soft <?= $mission["status"] === "active" ? "badge-published" : "badge-closed" ?>">
                                                    <?= e(ucfirst($mission["status"])) ?>
                                                </span>
                                            </div>
                                        </div>
                                        <p class="text-secondary small mt-2 mb-2"><?= nl2br(e($mission["description"])) ?></p>
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                            <small class="text-secondary">
                                                <i class="fa-regular fa-calendar me-1"></i>
                                                Due: <?= $mission["due_date"] ? e(date("d M Y", strtotime($mission["due_date"]))) : "No due date" ?>
                                            </small>
                                            <div class="d-flex gap-2">
                                                <?php if ($mission["status"] === "active"): ?>
                                                    <form method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                        <input type="hidden" name="action" value="close_mission">
                                                        <input type="hidden" name="mission_id" value="<?= (int)$mission["id"] ?>">
                                                        <button class="btn btn-outline-eco">Close mission</button>
                                                    </form>
                                                <?php endif; ?>
                                                <form method="POST" onsubmit="return confirm('Delete this mission?')">
                                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                                    <input type="hidden" name="action" value="delete_mission">
                                                    <input type="hidden" name="mission_id" value="<?= (int)$mission["id"] ?>">
                                                    <button class="btn btn-outline-danger btn-sm rounded-3" title="Delete mission">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <section id="students" class="content-section">
                <div class="section-title mb-1">Student directory</div>
                <div class="section-sub mb-3">View registered student accounts and their current gamification progress.</div>
                <div class="panel">
                    <div class="panel-head">
                        <div>
                            <div class="panel-title"><i class="fa-solid fa-users text-success me-2"></i>Student progress</div>
                            <div class="panel-sub">Showing up to 100 students, ordered by XP.</div>
                        </div>
                        <span class="badge-soft badge-published"><?= count($students) ?> shown</span>
                    </div>
                    <?php if (!$students): ?>
                        <div class="text-center py-5">
                            <i class="fa-solid fa-user-graduate fs-1 text-success opacity-50"></i>
                            <div class="fw-bold mt-3">No student accounts found</div>
                            <div class="section-sub">Students will appear after registering on EcoQuest.</div>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                <tr><th>Student</th><th>Username</th><th>Email</th><th>Level</th><th>Total XP</th></tr>
                                </thead>
                                <tbody>
                                <?php foreach ($students as $student): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="avatar" style="width:32px;height:32px;font-size:12px">
                                                    <?= e(strtoupper(substr($student["full_name"] ?? "S", 0, 1))) ?>
                                                </div>
                                                <span class="fw-bold"><?= e($student["full_name"] ?? "Student") ?></span>
                                            </div>
                                        </td>
                                        <td><?= e($student["username"] ?? "—") ?></td>
                                        <td><?= e($student["email"] ?? "—") ?></td>
                                        <td><span class="badge-soft badge-published">Level <?= (int)($student["level"] ?? 1) ?></span></td>
                                        <td><strong><?= number_format((int)($student["total_xp"] ?? 0)) ?> XP</strong></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section id="results" class="content-section">
                <div class="section-title mb-1">Assessment results</div>
                <div class="section-sub mb-3">Review quiz attempts submitted through the EcoQuest teacher quiz system.</div>
                <div class="panel">
                    <div class="panel-head">
                        <div class="panel-title"><i class="fa-solid fa-chart-column text-primary me-2"></i>Latest attempts</div>
                        <span class="badge-soft badge-published"><?= count($attempts) ?> recent</span>
                    </div>
                    <?php if (!$attempts): ?>
                        <div class="text-center py-5">
                            <i class="fa-solid fa-chart-line fs-1 text-primary opacity-50"></i>
                            <div class="fw-bold mt-3">No quiz attempts recorded yet</div>
                            <div class="section-sub">
                                Attempts appear here after your student quiz page saves results to
                                <code>eco_teacher_quiz_attempts</code>.
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead><tr><th>Student</th><th>Assessment</th><th>Score</th><th>Submitted</th></tr></thead>
                                <tbody>
                                <?php foreach ($attempts as $attempt): ?>
                                    <tr>
                                        <td class="fw-bold"><?= e($attempt["student"]) ?></td>
                                        <td><?= e($attempt["quiz"]) ?></td>
                                        <td>
                                            <?php
                                            $percent = (int)$attempt["total"] > 0
                                                ? round(((int)$attempt["score"] / (int)$attempt["total"]) * 100)
                                                : 0;
                                            ?>
                                            <strong><?= (int)$attempt["score"] ?>/<?= (int)$attempt["total"] ?></strong>
                                            <span class="text-secondary">(<?= $percent ?>%)</span>
                                        </td>
                                        <td><?= e(date("d M Y, h:i A", strtotime($attempt["date"]))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
<div class="card shadow-sm border-0 rounded-4 mb-4">
    <div class="card-body p-4">
        <h4 class="fw-bold mb-3">
            <i class="fa-solid fa-leaf text-success me-2"></i>
            Pending Eco Impact Submissions
        </h4>

        <?php if (isset($_GET["impact_updated"])): ?>
            <div class="alert alert-info">
                <?php if ($_GET["impact_updated"] === "1"): ?>
                    Submission updated successfully.
                <?php else: ?>
                    This submission was already reviewed or could not be found.
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($pendingImpacts)): ?>
            <div class="alert alert-light border mb-0">
                No pending environmental activities to review.
            </div>
        <?php else: ?>
            <?php foreach ($pendingImpacts as $item): ?>
                <div class="border rounded-3 p-3 mb-3">
                    <div class="d-flex justify-content-between flex-wrap gap-2">
                        <div>
                            <h5 class="fw-bold mb-1">
                                <?= htmlspecialchars($item["action_type"]) ?>
                            </h5>
                            <p class="text-muted mb-1">
                                Student:
                                <?= htmlspecialchars($item["full_name"] ?? $item["username"] ?? "Student") ?>
                            </p>
                            <p class="mb-1">
                                <strong>Quantity:</strong>
                                <?= htmlspecialchars((string)$item["quantity"]) ?>
                            </p>
                            <p class="mb-1">
                                <strong>Date:</strong>
                                <?= htmlspecialchars($item["activity_date"] ?? "") ?>
                            </p>
                            <p class="mb-2">
                                <?= htmlspecialchars($item["description"] ?? "") ?>
                            </p>
                        </div>
                    </div>

                    <?php if (!empty($item["proof_image"])): ?>
                        <p class="mb-2">
                            <a href="<?= htmlspecialchars($item["proof_image"]) ?>"
                               target="_blank" rel="noopener noreferrer">
                                View uploaded proof
                            </a>
                        </p>
                    <?php endif; ?>

                    <form method="POST" class="d-flex gap-2 flex-wrap">
                        <input type="hidden" name="impact_id"
                               value="<?= (int)$item["id"] ?>">

                        <button type="submit"
                                name="impact_decision"
                                value="verify"
                                class="btn btn-success">
                            <i class="fa-solid fa-check me-1"></i>
                            Verify
                        </button>

                        <button type="submit"
                                name="impact_decision"
                                value="reject"
                                class="btn btn-danger">
                            <i class="fa-solid fa-xmark me-1"></i>
                            Reject
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
            <section id="announcements" class="content-section">
                <div class="section-title mb-1">Class announcements</div>
                <div class="section-sub mb-3">Prepare notices, instructions, and reminders for your EcoQuest classroom.</div>

                <div class="row g-3">
                    <div class="col-lg-5">
                        <div class="panel">
                            <div class="panel-title mb-3"><i class="fa-solid fa-bullhorn text-warning me-2"></i>Create announcement</div>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                <input type="hidden" name="action" value="create_announcement">

                                <div class="mb-3">
                                    <label class="form-label">Announcement title *</label>
                                    <input class="form-control" name="announcement_title" maxlength="180"
                                           required placeholder="e.g. World Environment Day activity">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Message *</label>
                                    <textarea class="form-control" name="announcement_message" rows="5"
                                              required placeholder="Write the announcement or instructions..."></textarea>
                                </div>
                                <button class="btn btn-eco w-100">
                                    <i class="fa-solid fa-paper-plane me-2"></i>Save announcement
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="col-lg-7">
                        <div class="panel">
                            <div class="panel-title mb-3">Your recent announcements</div>
                            <?php if (!$announcements): ?>
                                <div class="text-center py-4">
                                    <i class="fa-regular fa-bell fs-1 text-warning opacity-50"></i>
                                    <div class="fw-bold mt-3">No announcements yet</div>
                                    <div class="section-sub">Your saved notices will appear here.</div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($announcements as $announcement): ?>
                                    <div class="announcement">
                                        <h6 class="mb-1"><?= e($announcement["title"]) ?></h6>
                                        <p><?= e($announcement["message"]) ?></p>
                                        <small class="text-secondary">
                                            <i class="fa-regular fa-clock me-1"></i>
                                            <?= e(date("d M Y, h:i A", strtotime($announcement["date"]))) ?>
                                        </small>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <div class="footer">
                <i class="fa-solid fa-leaf text-success me-1"></i>
                EcoQuest Environmental Learning Portal · Teacher Workspace
                <div class="mt-1">Learn responsibly. Act locally. Build a sustainable future.</div>
            </div>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function goToSection(id) {
    const section = document.getElementById(id);
    if (section) section.scrollIntoView({ behavior: "smooth", block: "start" });
}

function openQuestionForm(quizId, quizTitle) {
    const form = document.getElementById("questionBuilder");
    const quizIdInput = document.getElementById("questionQuizId");
    const titleElement = document.getElementById("questionQuizTitle");

    if (!form || !quizIdInput || !titleElement) {
        alert("Question form not found. Please check the questionBuilder HTML section.");
        return;
    }

    quizIdInput.value = quizId;
    titleElement.textContent = "Adding a question to: " + quizTitle;

    form.style.display = "block";
    form.scrollIntoView({
        behavior: "smooth",
        block: "start"
    });
}

function closeQuestionForm() {
    const form = document.getElementById("questionBuilder");

    if (form) {
        form.style.display = "none";
    }
}

/* Highlight the active sidebar link when navigating */
document.querySelectorAll(".side-link").forEach(link => {
    link.addEventListener("click", function() {
        document.querySelectorAll(".side-link").forEach(item =>
            item.classList.remove("active")
        );
        this.classList.add("active");

        if (window.innerWidth < 992) {
            document.getElementById("sidebar").classList.remove("show");
        }
    });
});

/* Automatically set the minimum date on mission forms */
const dueDate = document.querySelector('input[name="due_date"]');
if (dueDate && !dueDate.value) {
    dueDate.min = new Date().toISOString().slice(0, 10);
}
</script>
</body>
</html>
