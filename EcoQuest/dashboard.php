<?php
session_start();
require_once __DIR__ . "/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function getCount($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) return 0;
    $row = $result->fetch_row();
    return (int)($row[0] ?? 0);
}

function getRows($conn, $sql) {
    $result = $conn->query($sql);
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

$userResult = $conn->query(
    "SELECT id, full_name, username, email, role, total_xp, level
     FROM users WHERE id = $userId LIMIT 1"
);

$user = $userResult ? $userResult->fetch_assoc() : null;

if (!$user) {
    session_destroy();
    header("Location: index.php");
    exit;
}

$name = $user["full_name"];
$firstName = explode(" ", trim($name))[0];
$xp = (int)$user["total_xp"];
$level = max(1, (int)$user["level"]);
$role = $user["role"];

$completedMissions = getCount($conn,
    "SELECT COUNT(*) FROM student_missions
     WHERE user_id = $userId AND status = 'completed'"
);

$completedCourses = getCount($conn,
    "SELECT COUNT(*) FROM learning_progress
     WHERE user_id = $userId AND completed = 1"
);


/* ==========================================
   ECOQUEST AUTOMATIC BADGE SYSTEM
========================================== */

$badgeRules = [
    1 => 0,    // Eco Beginner
    2 => 100,  // Green Explorer
    3 => 500   // Planet Protector
];

foreach ($badgeRules as $badgeId => $requiredXP) {

    if ($xp < $requiredXP) {
        continue;
    }

    // Check if this badge has already been awarded.
    $stmt = $conn->prepare(
        "SELECT id
         FROM student_badges
         WHERE user_id = ? AND badge_id = ?
         LIMIT 1"
    );

    if (!$stmt) {
        die("Badge lookup failed: " . $conn->error);
    }

    $stmt->bind_param("ii", $userId, $badgeId);
    $stmt->execute();
    $stmt->store_result();

    $alreadyEarned = ($stmt->num_rows > 0);
    $stmt->close();

    // Award the badge only once.
    if (!$alreadyEarned) {
        $stmt = $conn->prepare(
            "INSERT INTO student_badges
                (user_id, badge_id, earned_at)
             VALUES (?, ?, NOW())"
        );

        if (!$stmt) {
            die("Badge insert failed: " . $conn->error);
        }

        $stmt->bind_param("ii", $userId, $badgeId);

        if (!$stmt->execute()) {
            die("Badge award failed: " . $stmt->error);
        }

        $stmt->close();
    }
}

// Count awarded badges after checking eligibility.
$earnedBadges = getCount(
    $conn,
    "SELECT COUNT(*)
     FROM student_badges
     WHERE user_id = $userId"
);



$quizCount = getCount($conn,
    "SELECT COUNT(*) FROM quiz_attempts WHERE user_id = $userId"
);

$unreadNotifications = getCount($conn,
    "SELECT COUNT(*) FROM notifications
     WHERE user_id = $userId AND is_read = 0"
);

$verifiedImpact = getCount($conn,
    "SELECT COUNT(*) FROM eco_impact_logs
     WHERE user_id = $userId AND verified = 1"
);

$courses = getRows($conn,
    "SELECT c.id, c.title, c.category, c.description, c.icon,
            c.difficulty, c.xp_reward,
            COALESCE(lp.progress_percent, 0) AS progress_percent,
            COALESCE(lp.completed, 0) AS completed
     FROM courses c
     LEFT JOIN learning_progress lp
       ON lp.course_id = c.id AND lp.user_id = $userId
     WHERE c.is_active = 1
     ORDER BY lp.updated_at DESC, c.id DESC
     LIMIT 6"
);

$missions = getRows($conn,
    "SELECT m.id, m.title, m.description, m.category,
            m.icon, m.xp_reward, m.difficulty,
            sm.status AS student_status
     FROM missions m
     LEFT JOIN student_missions sm
       ON sm.mission_id = m.id AND sm.user_id = $userId
     WHERE m.is_active = 1
       AND (sm.status IS NULL OR sm.status != 'completed')
     ORDER BY m.id DESC
     LIMIT 3"
);

$badges = getRows($conn,
    "SELECT b.name, b.description, b.icon, sb.earned_at
     FROM student_badges sb
     JOIN badges b ON b.id = sb.badge_id
     WHERE sb.user_id = $userId
     ORDER BY sb.earned_at DESC
     LIMIT 6"
);

$recentQuizzes = getRows($conn,
    "SELECT quiz_title, score, total_questions, xp_earned, attempted_at
     FROM quiz_attempts
     WHERE user_id = $userId
     ORDER BY attempted_at DESC
     LIMIT 4"
);

$notifications = getRows($conn,
    "SELECT title, message, is_read, created_at
     FROM notifications
     WHERE user_id = $userId
     ORDER BY created_at DESC
     LIMIT 5"
);

$leaderboard = getRows($conn,
    "SELECT username, total_xp, level
     FROM users
     WHERE role = 'student'
     ORDER BY total_xp DESC, id ASC
     LIMIT 5"
);

$impactRows = getRows($conn,
    "SELECT action_type, SUM(quantity) AS total
     FROM eco_impact_logs
     WHERE user_id = $userId AND verified = 1
     GROUP BY action_type"
);

$impact = [
    "tree_planted" => 0,
    "waste_recycled" => 0,
    "water_saved" => 0,
    "energy_saved" => 0,
    "cleanup" => 0
];

foreach ($impactRows as $item) {
    if (isset($impact[$item["action_type"]])) {
        $impact[$item["action_type"]] = (float)$item["total"];
    }
}

$xpWithinLevel = $xp % 100;
$nextLevelXP = 100 - $xpWithinLevel;

$levelProgress = $xpWithinLevel;
$avatarLetter = strtoupper(substr($firstName, 0, 1));

$rankResult = $conn->query(
    "SELECT COUNT(*) + 1 AS student_rank
     FROM users
     WHERE role = 'student'
       AND total_xp > " . $xp
);

$rankRow = $rankResult ? $rankResult->fetch_assoc() : null;
$studentRank = (int)($rankRow["student_rank"] ?? 1);



/* Fetch announcements posted by teachers */
$studentAnnouncements = [];

$sql = "SELECT
            a.id,
            a.title,
            a.message,
            a.created_at,
            u.full_name AS teacher_name
        FROM eco_teacher_announcements a
        LEFT JOIN users u ON u.id = a.teacher_id
        ORDER BY a.created_at DESC
        LIMIT 10";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $studentAnnouncements[] = $row;
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>EcoQuest | Student Command Center</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
      rel="stylesheet">

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
      rel="stylesheet">

<style>
:root {
    --forest: #103c2c;
    --forest-dark: #09271d;
    --forest-light: #1d6946;
    --green: #288653;
    --lime: #d8f68a;
    --mint: #eaf7ed;
    --page: #f3f7f2;
    --ink: #20392c;
    --muted: #7b8b80;
    --border: #e5eee6;
    --sidebar-width: 260px;
}

* {
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
    scroll-padding-top: 100px;
}

body {
    margin: 0;
    background: var(--page);
    color: var(--ink);
    font-family: "DM Sans", sans-serif;
    font-size: 14px;
    overflow-x: hidden;
}

a {
    text-decoration: none;
}

button, input {
    font-family: inherit;
}

.sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    width: var(--sidebar-width);
    background:
        radial-gradient(ellipse at 0% 5%, #2a7550 0, transparent 35%),
        linear-gradient(165deg, #123f2d, #09281d 75%);
    color: #fff;
    padding: 22px 16px;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
    z-index: 1050;
    transition: transform .3s ease;
}

.sidebar::-webkit-scrollbar {
    width: 4px;
}

.sidebar::-webkit-scrollbar-thumb {
    background: #ffffff25;
    border-radius: 10px;
}

.brand {
    display: flex;
    align-items: center;
    gap: 11px;
    color: white;
    padding: 4px 9px 25px;
    font: 800 23px "Manrope", sans-serif;
}

.brand:hover {
    color: white;
}

.brand-icon {
    width: 45px;
    height: 45px;
    display: grid;
    place-items: center;
    background: var(--lime);
    color: var(--forest);
    border-radius: 15px;
    font-size: 25px;
    box-shadow: 0 5px 20px #00000020;
}

.brand small {
    display: block;
    margin-top: 3px;
    color: #a9cdb6;
    font: 700 9px "DM Sans", sans-serif;
    letter-spacing: 1.7px;
}

.nav-label {
    padding: 15px 12px 8px;
    color: #91b3a0;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 1.5px;
    font-weight: 800;
}

.side-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 13px;
    margin: 2px 0;
    color: #d0e2d6;
    border-radius: 12px;
    font-weight: 600;
    transition: background .2s, color .2s, transform .2s;
}

.side-link i {
    width: 21px;
    font-size: 18px;
    text-align: center;
}

.side-link:hover {
    background: #ffffff12;
    color: white;
    transform: translateX(3px);
}

.side-link.active {
    color: var(--forest-dark);
    background: linear-gradient(100deg, var(--lime), #c4e975);
    box-shadow: 0 7px 20px #00000012;
}

.side-link .count {
    margin-left: auto;
    background: var(--lime);
    color: var(--forest);
    border-radius: 20px;
    padding: 3px 7px;
    font-size: 10px;
    font-weight: 800;
}

.side-link.active .count {
    background: var(--forest);
    color: white;
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 22px;
}

.side-tip {
    padding: 16px;
    background: #ffffff0d;
    border: 1px solid #ffffff19;
    border-radius: 17px;
}

.side-tip > i {
    color: var(--lime);
    font-size: 24px;
}

.side-tip p {
    margin: 7px 0 0;
    color: #b8d1c1;
    font-size: 11px;
    line-height: 1.8;
}

.main {
    margin-left: var(--sidebar-width);
    min-height: 100vh;
}

.topbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    height: 78px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 0 32px;
    background: #ffffffed;
    border-bottom: 1px solid var(--border);
    backdrop-filter: blur(16px);
}

.searchbox {
    position: relative;
    width: min(360px, 100%);
}

.searchbox i {
    position: absolute;
    left: 14px;
    top: 12px;
    color: #829488;
}

.searchbox input {
    width: 100%;
    padding: 11px 14px 11px 40px;
    border: 1px solid #e8eee8;
    border-radius: 12px;
    background: #f7f9f6;
    font-size: 12px;
    outline: none;
    transition: .2s;
}

.searchbox input:focus {
    border-color: #8ec7a0;
    box-shadow: 0 0 0 4px #27865312;
    background: white;
}

.top-icon {
    width: 41px;
    height: 41px;
    display: grid;
    place-items: center;
    position: relative;
    color: var(--ink);
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    font-size: 18px;
    transition: .2s;
}

.top-icon:hover {
    background: var(--mint);
    color: var(--green);
}

.notification-dot {
    position: absolute;
    right: 8px;
    top: 7px;
    width: 8px;
    height: 8px;
    background: #f16c54;
    border: 1px solid white;
    border-radius: 50%;
}

.avatar {
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    color: white;
    font: 800 17px "Manrope", sans-serif;
    background: linear-gradient(140deg, #4baf70, #15442e);
    border: 3px solid #e5f3e8;
    border-radius: 15px;
}

.profile-name {
    min-width: 0;
}

.profile-name .user-name {
    max-width: 180px;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    font-size: 12px;
}

.mobile-menu {
    display: none;
}

.content {
    width: 100%;
    max-width: 1750px;
    margin: auto;
    padding: 30px 32px 40px;
}

.page-heading {
    margin-bottom: 22px;
}

.eyebrow {
    color: var(--green);
    text-transform: uppercase;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
}

.page-title {
    margin: 6px 0 5px;
    font: 800 clamp(25px, 3vw, 33px) "Manrope", sans-serif;
    letter-spacing: -1.2px;
}

.muted {
    color: var(--muted);
}

.hero {
    min-height: 295px;
    padding: 35px;
    position: relative;
    overflow: hidden;
    isolation: isolate;
    color: white;
    border-radius: 25px;
    background:
        linear-gradient(90deg,
            rgba(7, 39, 26, .97) 0%,
            rgba(11, 62, 38, .90) 44%,
            rgba(11, 62, 38, .28) 100%),
        url("https://images.unsplash.com/photo-1448375240586-882707db888b?auto=format&fit=crop&w=1800&q=85")
        center 48% / cover;
    box-shadow: 0 18px 45px #143c271b;
}

.hero::before {
    content: "";
    position: absolute;
    z-index: -1;
    width: 360px;
    height: 360px;
    right: 4%;
    top: -115px;
    border: 1px solid #ffffff30;
    border-radius: 50%;
    box-shadow: 0 0 0 28px #ffffff0c, 0 0 0 58px #ffffff09;
    animation: orbit 16s linear infinite;
}

.hero::after {
    content: "🌿";
    position: absolute;
    right: 11%;
    bottom: 5px;
    font-size: clamp(90px, 13vw, 180px);
    opacity: .24;
    filter: saturate(.7);
    animation: floatLeaf 5s ease-in-out infinite;
    pointer-events: none;
}

.hero-content {
    max-width: 650px;
    position: relative;
    z-index: 2;
}

.hero-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 12px;
    color: #e6f6d0;
    background: #ffffff15;
    border: 1px solid #ffffff30;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1px;
}

.hero-pill i {
    color: var(--lime);
}

.hero h1 {
    margin: 16px 0 12px;
    font: 800 clamp(28px, 3.4vw, 41px) "Manrope", sans-serif;
    letter-spacing: -1.3px;
    line-height: 1.2;
}

.hero h1 span {
    color: var(--lime);
}

.hero p {
    max-width: 520px;
    color: #d8e9dc;
    font-size: 13px;
    line-height: 1.9;
}

.btn-lime {
    padding: 11px 17px;
    color: var(--forest-dark);
    background: var(--lime);
    border: 0;
    border-radius: 11px;
    font-size: 12px;
    font-weight: 800;
    transition: .2s;
}

.btn-lime:hover {
    background: #c5e975;
    color: var(--forest-dark);
    transform: translateY(-2px);
}

.btn-glass {
    padding: 10px 15px;
    color: white;
    background: #ffffff12;
    border: 1px solid #ffffff70;
    border-radius: 11px;
    font-size: 12px;
    font-weight: 700;
}

.btn-glass:hover {
    color: white;
    background: #ffffff22;
}

.gov-strip {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 16px 0 25px;
    padding: 13px 17px;
    background: white;
    border: 1px solid var(--border);
    border-left: 4px solid var(--green);
    border-radius: 12px;
}

.gov-strip-icon {
    width: 35px;
    height: 35px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    color: var(--green);
    background: #eaf6e9;
    border-radius: 10px;
    font-size: 18px;
}

.gov-strip strong {
    font-size: 12px;
}

.gov-strip p {
    margin: 3px 0 0;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.6;
}

.section-heading {
    font: 800 18px "Manrope", sans-serif;
    letter-spacing: -.5px;
}

.section-subtitle {
    margin-top: 4px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.7;
}

.section-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 12px;
    margin-bottom: 16px;
}

.text-link {
    color: var(--green);
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}

.text-link:hover {
    color: var(--forest);
}

.stat-card {
    height: 100%;
    padding: 20px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 18px;
    transition: transform .25s, box-shadow .25s;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 13px 30px #123d2710;
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-bottom: 17px;
}

.stat-icon {
    width: 44px;
    height: 44px;
    display: grid;
    place-items: center;
    border-radius: 14px;
    font-size: 20px;
}

.ic-green { background: #e6f6eb; color: #23814b; }
.ic-yellow { background: #fff3d5; color: #bd8619; }
.ic-blue { background: #e8f1ff; color: #3c77c8; }
.ic-purple { background: #f0eaff; color: #805dc5; }

.stat-chip {
    color: #438154;
    background: #eef8ed;
    border-radius: 7px;
    padding: 5px 7px;
    font-size: 9px;
    font-weight: 800;
}

.stat-value {
    font: 800 28px "Manrope", sans-serif;
    letter-spacing: -1px;
}

.stat-label {
    margin-top: 3px;
    color: var(--muted);
    font-size: 11px;
}

.panel {
    height: 100%;
    padding: 23px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 19px;
    box-shadow: 0 5px 22px #173d2705;
}

.level-card {
    position: relative;
    overflow: hidden;
    height: 100%;
    padding: 25px;
    border: 1px solid #dfedda;
    border-radius: 19px;
    background:
        radial-gradient(circle at 100% 0%, #d4ebc5 0, transparent 38%),
        linear-gradient(130deg, #f2f9ec, #eaf5e7);
}

.level-medal {
    width: 64px;
    height: 64px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    color: #a87816;
    background: #fff1c7;
    border: 5px solid #fff8e5;
    border-radius: 50%;
    font-size: 27px;
    box-shadow: 0 5px 16px #a8781615;
}

.level-number {
    font: 800 30px "Manrope", sans-serif;
}

.small-label {
    color: var(--muted);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.3px;
    text-transform: uppercase;
}

.progress {
    height: 8px;
    overflow: hidden;
    background: #e9f0e8;
    border-radius: 20px;
}

.progress-bar {
    background: linear-gradient(90deg, #278653, #86c956);
    border-radius: 20px;
    transition: width .8s ease;
}

.level-card .progress {
    background: #dce9d9;
}

.level-caption {
    font-size: 10px;
    color: #617866;
}

.course-card, .mission-card {
    height: 100%;
    padding: 19px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 17px;
    transition: transform .22s, box-shadow .22s;
}

.course-card:hover, .mission-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 14px 28px #123d2710;
}

.course-icon, .mission-symbol {
    width: 46px;
    height: 46px;
    display: grid;
    place-items: center;
    color: var(--green);
    background: var(--mint);
    border-radius: 14px;
    font-size: 21px;
}

.tag {
    display: inline-block;
    padding: 5px 8px;
    color: #647668;
    background: #f0f5f0;
    border-radius: 7px;
    font-size: 9px;
    font-weight: 800;
}

.xp-tag {
    color: #a87913;
    background: #fff4d8;
}

.card-description {
    min-height: 40px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}

.impact-card {
    padding: 18px;
    background: #f8faf7;
    border: 1px solid #edf1eb;
    border-radius: 15px;
    transition: .2s;
}

.impact-card:hover {
    background: #eff8ec;
    transform: translateY(-3px);
}

.impact-icon {
    font-size: 22px;
    color: var(--green);
}

.impact-value {
    margin-top: 8px;
    font: 800 23px "Manrope", sans-serif;
}

.impact-label {
    margin-top: 3px;
    color: var(--muted);
    font-size: 10px;
}

.badges-panel {
    position: relative;
    overflow: hidden;
    background:
        radial-gradient(circle at 100% 0%, #e6f3d9 0, transparent 30%),
        #fff;
}

.badge-card {
    position: relative;
    height: 100%;
    padding: 17px 10px;
    text-align: center;
    background: linear-gradient(180deg, #fffdf5, #fff);
    border: 1px solid #f0e8d2;
    border-radius: 15px;
    transition: transform .2s, box-shadow .2s;
}

.badge-card:hover {
    transform: translateY(-5px) rotate(-1deg);
    box-shadow: 0 12px 24px #a8791312;
}

.badge-medallion {
    width: 59px;
    height: 59px;
    display: grid;
    place-items: center;
    margin: 0 auto 11px;
    border: 5px solid #fff7df;
    border-radius: 50%;
    background: linear-gradient(145deg, #ffe9a4, #f5c74f);
    color: #8c6410;
    box-shadow: 0 4px 13px #b98a2522;
    font-size: 25px;
}

.badge-card:nth-child(2n) .badge-medallion {
    background: linear-gradient(145deg, #ccefd3, #65bd7c);
    color: #185a34;
    border-color: #eff9ed;
}

.badge-name {
    font-size: 11px;
    font-weight: 800;
}

.badge-description {
    margin-top: 5px;
    color: var(--muted);
    font-size: 9px;
    line-height: 1.6;
}

.badge-date {
    margin-top: 9px;
    color: #6e8d70;
    font-size: 9px;
}

.badge-empty {
    padding: 26px 15px;
    text-align: center;
    border: 1px dashed #dce9d9;
    border-radius: 14px;
    background: #f9fcf7;
}

.badge-empty i {
    font-size: 32px;
    color: #7eb487;
}

.leaderboard-panel {
    position: relative;
    overflow: hidden;
    color: white;
    background:
        radial-gradient(circle at 100% 0%, #2d7953 0, transparent 35%),
        linear-gradient(145deg, #113d2b, #09281d);
    border: 0;
}

.leaderboard-panel .section-heading {
    color: white;
}

.leaderboard-panel .section-subtitle {
    color: #b9d3c1;
}

.leaderboard-panel .text-link {
    color: var(--lime);
}

.leader-top-three {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 9px;
    align-items: end;
    margin: 24px 0 23px;
}

.podium {
    min-width: 0;
    padding: 15px 5px 12px;
    text-align: center;
    background: #ffffff0d;
    border: 1px solid #ffffff16;
    border-radius: 14px;
}

.podium.first {
    padding-top: 21px;
    background: #d8f68a14;
    border-color: #d8f68a55;
}

.podium-avatar {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    margin: 0 auto 8px;
    color: var(--forest);
    background: #d8f68a;
    border-radius: 14px;
    font: 800 17px "Manrope", sans-serif;
}

.podium:nth-child(2) .podium-avatar {
    background: #d7e7eb;
}

.podium:nth-child(3) .podium-avatar {
    background: #f0c59d;
}

.podium-medal {
    color: #f9d66d;
    font-size: 18px;
}

.podium-name {
    margin: 6px 0;
    color: #f4faf5;
    font-size: 10px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.podium-xp {
    color: var(--lime);
    font-size: 10px;
    font-weight: 800;
}

.leader-row {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 12px 10px;
    border-bottom: 1px solid #ffffff13;
    border-radius: 10px;
}

.leader-row:last-child {
    border-bottom: 0;
}

.leader-row.current-user {
    background: #d8f68a13;
    outline: 1px solid #d8f68a45;
}

.rank-number {
    width: 24px;
    color: #c4d8c9;
    font-size: 12px;
    font-weight: 800;
}

.leader-avatar {
    width: 35px;
    height: 35px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    color: var(--forest);
    background: #d7edcf;
    border-radius: 11px;
    font-weight: 800;
}

.leader-name {
    color: white;
    font-size: 11px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.leader-level {
    margin-top: 3px;
    color: #b7cfbe;
    font-size: 10px;
}

.leader-xp {
    margin-left: auto;
    color: var(--lime);
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}

.leader-note {
    margin-top: 15px;
    padding: 11px 12px;
    color: #dcebdc;
    background: #ffffff0c;
    border-radius: 11px;
    font-size: 10px;
    line-height: 1.7;
}

.activity-item {
    display: flex;
    gap: 11px;
    padding: 13px 0;
    border-bottom: 1px solid #edf2ed;
}

.activity-item:last-child {
    border-bottom: 0;
}

.activity-icon {
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    color: var(--green);
    background: #eaf6ec;
    border-radius: 12px;
    font-size: 17px;
}

.activity-title {
    font-size: 11px;
    font-weight: 800;
    line-height: 1.6;
}

.activity-description {
    margin-top: 3px;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.7;
}

.notification-unread {
    width: 7px;
    height: 7px;
    flex-shrink: 0;
    margin-top: 5px;
    background: var(--green);
    border-radius: 50%;
}

.empty-state {
    padding: 25px 15px;
    text-align: center;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}

.empty-state i {
    display: block;
    margin-bottom: 9px;
    color: #80b38b;
    font-size: 28px;
}

footer {
    padding-top: 24px;
    text-align: center;
    color: #839287;
    font-size: 10px;
    line-height: 1.8;
}

.footer-leaf {
    display: inline-block;
    animation: floatLeaf 3s ease-in-out infinite;
}

.floating-leaf {
    position: fixed;
    z-index: -1;
    pointer-events: none;
    color: #37824e;
    opacity: .07;
    animation: drift 18s linear infinite;
}

.leaf-one {
    top: 20%;
    right: 2%;
    font-size: 60px;
}

.leaf-two {
    bottom: 9%;
    left: 28%;
    font-size: 42px;
    animation-delay: -7s;
}

.no-results {
    display: none;
    padding: 20px;
    color: var(--muted);
    text-align: center;
    background: white;
    border: 1px dashed var(--border);
    border-radius: 12px;
    font-size: 12px;
}

@keyframes orbit {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

@keyframes floatLeaf {
    0%, 100% { transform: translateY(0) rotate(-3deg); }
    50% { transform: translateY(-12px) rotate(5deg); }
}

@keyframes drift {
    0% { transform: translateY(20px) rotate(0deg); }
    50% { transform: translateY(-25px) rotate(30deg); }
    100% { transform: translateY(20px) rotate(0deg); }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
    }
}

@media (max-width: 1200px) {
    :root { --sidebar-width: 235px; }
    .content { padding: 25px 23px 35px; }
    .topbar { padding: 0 23px; }
    .hero { padding: 29px; }
}

@media (max-width: 767px) {
    .sidebar {
        width: 270px;
        transform: translateX(-105%);
        box-shadow: 12px 0 40px #00000020;
    }

    .sidebar.show {
        transform: translateX(0);
    }

    .sidebar-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1040;
        display: none;
        background: #061d13a6;
        backdrop-filter: blur(2px);
    }

    .sidebar-backdrop.show {
        display: block;
    }

    .main {
        margin-left: 0;
    }

    .topbar {
        height: 68px;
        padding: 0 14px;
        gap: 9px;
    }

    .mobile-menu {
        display: grid;
    }

    .content {
        padding: 22px 14px 28px;
    }

    .hero {
        min-height: 280px;
        padding: 25px 20px;
        border-radius: 20px;
    }

    .hero h1 {
        font-size: 29px;
    }

    .hero::after {
        right: -45px;
        bottom: -20px;
        font-size: 110px;
    }

    .searchbox {
        width: min(250px, 100%);
    }

    .profile-name {
        display: none;
    }

    .panel {
        padding: 18px;
    }

    .level-card {
        padding: 20px;
    }

    .gov-strip {
        align-items: flex-start;
    }
}

@media (max-width: 430px) {
    .searchbox input {
        font-size: 11px;
    }

    .searchbox {
        width: 155px;
    }

    .hero h1 {
        font-size: 25px;
    }

    .hero p {
        font-size: 12px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-value {
        font-size: 24px;
    }

    .leader-top-three {
        gap: 5px;
    }

    .podium-name {
        font-size: 9px;
    }

    .section-heading {
        font-size: 16px;
    }
}
</style>
</head>

<body>

<div class="floating-leaf leaf-one"><i class="bi bi-leaf-fill"></i></div>
<div class="floating-leaf leaf-two"><i class="bi bi-flower1"></i></div>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<!-- ================= SIDEBAR ================= -->
<aside class="sidebar" id="sidebar">

    <a class="brand" href="dashboard.php">
        <span class="brand-icon"><i class="bi bi-leaf-fill"></i></span>
        <span>
            EcoQuest
            <small>LEARN • PLAY • PROTECT</small>
        </span>
    </a>

    <div class="nav-label">Student workspace</div>

    <a href="dashboard.php" class="side-link active">
        <i class="bi bi-grid-1x2-fill"></i> Dashboard
    </a>

    <a href="learning.php" class="side-link">
        <i class="bi bi-journal-bookmark-fill"></i> Learning Hub
    </a>

    <a href="missions.php" class="side-link">
        <i class="bi bi-bullseye"></i> Eco Missions
    </a>

    <a href="quiz.php" class="side-link">
        <i class="bi bi-patch-question-fill"></i> Quizzes
    </a>

    <a href="games.php" class="side-link">
        <i class="bi bi-controller"></i> Green Games
    </a>

    <div class="nav-label">Achievements & impact</div>

    <a href="#achievements" class="side-link">
        <i class="bi bi-award-fill"></i> My Badges
        <span class="count"><?= $earnedBadges ?></span>
    </a>

    <a href="#leaderboard" class="side-link">
        <i class="bi bi-trophy-fill"></i> Leaderboard
    </a>

    <a href="impact.php" class="side-link">
        <i class="bi bi-globe-asia-australia"></i> My Eco Impact
    </a>

    <div class="nav-label">Account & support</div>

    <a href="#profile" class="side-link">
        <i class="bi bi-person-circle"></i> My Profile
    </a>

    <a href="#notifications" class="side-link">
        <i class="bi bi-bell-fill"></i> Notifications
        <?php if ($unreadNotifications > 0): ?>
            <span class="count"><?= $unreadNotifications ?></span>
        <?php endif; ?>
    </a>

    <?php if (in_array($role, ["teacher", "admin"], true)): ?>
        <a href="admin_dashboard.php" class="side-link">
            <i class="bi bi-speedometer2"></i>
            <?= $role === "admin" ? "Admin Panel" : "Teacher Panel" ?>
        </a>
    <?php endif; ?>

    <div class="sidebar-bottom">
        <div class="side-tip">
            <i class="bi bi-lightbulb-fill"></i>
            <div class="fw-bold mt-2">Your green reminder</div>
            <p>
                Small actions create big change. Learn, take action,
                and inspire your campus to protect our planet.
            </p>
        </div>

        <a href="logout.php" class="side-link mt-3">
            <i class="bi bi-box-arrow-left"></i> Sign Out
        </a>
    </div>

</aside>

<!-- ================= MAIN ================= -->
<div class="main">

    <!-- TOP NAVIGATION -->
    <header class="topbar">

        <div class="d-flex align-items-center gap-3 flex-grow-1">
            <button class="top-icon mobile-menu"
                    id="menuToggle"
                    type="button"
                    aria-label="Open navigation menu">
                <i class="bi bi-list"></i>
            </button>

            <div class="searchbox">
                <i class="bi bi-search"></i>
                <input type="search"
                       id="dashboardSearch"
                       placeholder="Search courses, missions, badges..."
                       aria-label="Search dashboard">
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">

            <a href="#notifications"
               class="top-icon"
               aria-label="View notifications">
                <i class="bi bi-bell"></i>

                <?php if ($unreadNotifications > 0): ?>
                    <span class="notification-dot"></span>
                <?php endif; ?>
            </a>

            <div class="avatar"><?= e($avatarLetter) ?></div>

            <div class="profile-name" id="profile">
                <div class="user-name fw-bold"><?= e($name) ?></div>
                <div class="muted" style="font-size:10px">
                    <?= e(ucfirst($role)) ?> · Level <?= $level ?>
                </div>
            </div>

        </div>
    </header>

    <main class="content">

        <!-- PAGE TITLE -->
        <div class="page-heading">
            <div class="eyebrow">
                <i class="bi bi-shield-check me-1"></i>
                Environmental Education Portal
            </div>

            <h1 class="page-title">Student Command Center</h1>

            <p class="muted mb-0">
                Your learning journey, achievements, and environmental impact — all in one place.
            </p>
        </div>

        <!-- HERO BANNER -->
        <section class="hero mb-4">
            <div class="hero-content">

                <span class="hero-pill">
                    <i class="bi bi-stars"></i>
                    YOUR PLANET. YOUR MISSION.
                </span>

                <h1>
                    Welcome back, <?= e($firstName) ?>!<br>
                    Let's make the planet <span>greener.</span>
                </h1>

                <p>
                    Discover environmental science, complete exciting eco-missions,
                    earn XP, unlock achievements, and become a champion for a
                    sustainable future.
                </p>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a href="learning.php" class="btn btn-lime">
                        <i class="bi bi-play-circle-fill me-1"></i>
                        Continue Learning
                    </a>

                    <a href="missions.php" class="btn btn-glass">
                        <i class="bi bi-bullseye me-1"></i>
                        Explore Missions
                    </a>
                </div>

            </div>
        </section>

        <!-- INSTITUTIONAL-STYLE NOTICE -->
        <div class="gov-strip">
            <div class="gov-strip-icon">
                <i class="bi bi-globe-asia-australia"></i>
            </div>
            <div>
                <strong>Learn for a sustainable tomorrow</strong>
                <p>
                    An interactive environmental learning space for school and college students.
                    Earn recognition through learning and meaningful eco-actions.
                </p>
            </div>
        </div>

        <!-- STUDENT STATISTICS -->
        <section class="row g-3 mb-4">

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon ic-green">
                            <i class="bi bi-lightning-charge-fill"></i>
                        </div>
                        <span class="stat-chip">ECO XP</span>
                    </div>
                    <div class="stat-value"><?= number_format($xp) ?></div>
                    <div class="stat-label">Total experience points</div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon ic-yellow">
                            <i class="bi bi-trophy-fill"></i>
                        </div>
                        <span class="stat-chip">LEVEL <?= $level ?></span>
                    </div>
                    <div class="stat-value"><?= $level ?></div>
                    <div class="stat-label">Your current level</div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon ic-blue">
                            <i class="bi bi-check2-circle"></i>
                        </div>
                        <span class="stat-chip">MISSIONS</span>
                    </div>
                    <div class="stat-value"><?= $completedMissions ?></div>
                    <div class="stat-label">Missions completed</div>
                </div>
            </div>

            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon ic-purple">
                            <i class="bi bi-mortarboard-fill"></i>
                        </div>
                        <span class="stat-chip">LEARNING</span>
                    </div>
                    <div class="stat-value"><?= $completedCourses ?></div>
                    <div class="stat-label">Courses completed</div>
                </div>
            </div>

        </section>

        <!-- LEVEL PROGRESS AND DAILY FOCUS -->
        <section class="row g-4 mb-5">

            <div class="col-lg-7">
                <div class="level-card">

                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="small-label">Your growth journey</div>
                            <h2 class="section-heading mt-2 mb-2">
                                Level <?= $level ?> · Eco Explorer
                            </h2>
                            <p class="muted mb-3" style="font-size:11px;line-height:1.8">
                                Keep learning and taking eco-actions to unlock your next level.
                            </p>
                        </div>

                        <div class="level-medal">
                            <i class="bi bi-award-fill"></i>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold" style="font-size:11px">
                            <?= number_format($xp) ?> total XP
                        </span>
                        <span class="level-caption">
                            <?= $nextLevelXP ?> XP to next level
                        </span>
                    </div>

                    <div class="progress">
                        <div class="progress-bar"
                             role="progressbar"
                             aria-valuenow="<?= $levelProgress ?>"
                             aria-valuemin="0"
                             aria-valuemax="100"
                             style="width:<?= $levelProgress ?>%">
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
                        <span class="level-caption">
                            <i class="bi bi-patch-check-fill me-1"></i>
                            <?= $earnedBadges ?> badges earned
                        </span>
                        <span class="level-caption">
                            <i class="bi bi-controller me-1"></i>
                            <?= $quizCount ?> quiz attempts
                        </span>
                    </div>

                </div>
            </div>

            <div class="col-lg-5">
                <div class="panel">

                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <h2 class="section-heading mb-0">Your Daily Focus</h2>
                            <div class="section-subtitle">Make one small change today.</div>
                        </div>
                        <div class="stat-icon ic-yellow">
                            <i class="bi bi-sun-fill"></i>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-3">
                        <div class="mission-symbol">
                            <i class="bi bi-droplet-half"></i>
                        </div>

                        <div class="flex-grow-1">
                            <div class="fw-bold">Save water today</div>
                            <div class="muted mt-1" style="font-size:10px;line-height:1.7">
                                Practice a water-saving habit at home or on campus.
                            </div>
                        </div>

                        <span class="tag xp-tag">+25 XP*</span>
                    </div>

                    <a href="missions.php" class="text-link d-inline-block mt-4">
                        Discover available missions
                        <i class="bi bi-arrow-right ms-1"></i>
                    </a>

                    <div class="mt-3 pt-3 border-top d-flex justify-content-between align-items-center">
                        <span class="muted" style="font-size:10px">Verified impact records</span>
                        <span class="fw-bold">
                            <i class="bi bi-patch-check-fill text-success me-1"></i>
                            <?= $verifiedImpact ?>
                        </span>
                    </div>

                    <div class="muted mt-2" style="font-size:9px">
                        *Illustrative reward. Actual XP depends on your mission rules.
                    </div>

                </div>
            </div>

        </section>

        <!-- LEARNING HUB -->
        <section class="mb-5" id="learning">
            <div class="section-head">
                <div>
                    <div class="eyebrow">Knowledge for a better planet</div>
                    <h2 class="section-heading mt-1 mb-0">Explore the Learning Hub</h2>
                    <div class="section-subtitle">
                        Learn about biodiversity, climate change, water, energy, and sustainability.
                    </div>
                </div>

                <a href="learning.php" class="text-link">
                    View all <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <div class="row g-3 dashboard-searchable">
                <?php if (count($courses) > 0): ?>

                    <?php foreach ($courses as $course): ?>
                        <?php
                        $progress = max(0, min(100, (int)$course["progress_percent"]));
                        $courseIcon = trim((string)$course["icon"]);
                        if ($courseIcon === "") $courseIcon = "bi-book-half";
                        ?>

                        <div class="col-md-6 col-xl-4 searchable-card"
                             data-search="<?= e($course["title"] . " " . $course["category"] . " " . $course["description"]) ?>">

                            <article class="course-card">

                                <div class="d-flex justify-content-between align-items-start mb-3">
                                    <div class="course-icon">
                                        <i class="bi <?= e($courseIcon) ?>"></i>
                                    </div>
                                    <span class="tag"><?= e($course["difficulty"]) ?></span>
                                </div>

                                <div class="small-label"><?= e($course["category"]) ?></div>

                                <h3 class="fw-bold mt-2 mb-2" style="font-size:15px">
                                    <?= e($course["title"]) ?>
                                </h3>

                                <p class="card-description">
                                    <?= e($course["description"]) ?>
                                </p>

                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="muted" style="font-size:10px">
                                        <?= (int)$course["completed"] ? "Course completed" : "Learning progress" ?>
                                    </span>
                                    <strong style="font-size:10px"><?= $progress ?>%</strong>
                                </div>

                                <div class="progress mb-3">
                                    <div class="progress-bar" style="width:<?= $progress ?>%"></div>
                                </div>

                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <span class="tag xp-tag">
                                        <i class="bi bi-lightning-fill"></i>
                                        <?= (int)$course["xp_reward"] ?> XP
                                    </span>

                                    <a href="learning.php?course=<?= (int)$course["id"] ?>"
                                       class="text-link">
                                        <?= (int)$course["completed"] ? "Review course" : "Start learning" ?>
                                        <i class="bi bi-arrow-up-right"></i>
                                    </a>
                                </div>

                            </article>
                        </div>

                    <?php endforeach; ?>

                <?php else: ?>
                    <div class="col-12">
                        <div class="panel empty-state">
                            <i class="bi bi-journal-bookmark"></i>
                            No courses are available yet. Add active courses to your database to display them here.
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="no-results mt-3">No matching courses or missions found.</div>
        </section>

        <!-- ECO MISSIONS -->
        <section class="mb-5" id="missions">
            <div class="section-head">
                <div>
                    <div class="eyebrow">From learning to action</div>
                    <h2 class="section-heading mt-1 mb-0">Eco Missions</h2>
                    <div class="section-subtitle">
                        Complete challenges and make sustainable choices in everyday life.
                    </div>
                </div>

                <a href="missions.php" class="text-link">
                    All missions <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <div class="row g-3 dashboard-searchable">

                <?php if (count($missions) > 0): ?>

                    <?php foreach ($missions as $mission): ?>
                        <?php
                        $missionIcon = trim((string)$mission["icon"]);
                        if ($missionIcon === "") $missionIcon = "bi-tree-fill";
                        ?>

                        <div class="col-md-6 col-xl-4 searchable-card"
                             data-search="<?= e($mission["title"] . " " . $mission["category"] . " " . $mission["description"]) ?>">

                            <article class="mission-card">

                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div class="mission-symbol">
                                        <i class="bi <?= e($missionIcon) ?>"></i>
                                    </div>

                                    <span class="tag xp-tag">
                                        +<?= (int)$mission["xp_reward"] ?> XP
                                    </span>
                                </div>

                                <div class="small-label"><?= e($mission["category"]) ?></div>

                                <h3 class="fw-bold mt-2 mb-2" style="font-size:15px">
                                    <?= e($mission["title"]) ?>
                                </h3>

                                <p class="card-description">
                                    <?= e($mission["description"]) ?>
                                </p>

                                <div class="d-flex justify-content-between align-items-center gap-2 mt-3">
                                    <span class="tag"><?= e($mission["difficulty"]) ?></span>

                                    <a href="missions.php?mission=<?= (int)$mission["id"] ?>"
                                       class="text-link">
                                        Take mission <i class="bi bi-arrow-right"></i>
                                    </a>
                                </div>

                            </article>
                        </div>

                    <?php endforeach; ?>

                <?php else: ?>
                    <div class="col-12">
                        <div class="panel empty-state">
                            <i class="bi bi-check-circle"></i>
                            No new missions are available at the moment. Check back soon!
                        </div>
                    </div>
                <?php endif; ?>

            </div>
        </section>

        <!-- BADGES + LEADERBOARD -->
        <section class="row g-4 mb-5">

            <!-- BADGES -->
            <div class="col-xl-5" id="achievements">
                <div class="panel badges-panel">

                    <div class="section-head">
                        <div>
                            <div class="eyebrow">Celebrate your progress</div>
                            <h2 class="section-heading mt-1 mb-0">My Achievements</h2>
                            <div class="section-subtitle">
                                Every badge tells a story about your green journey.
                            </div>
                        </div>

                        <div class="stat-icon ic-yellow">
                            <i class="bi bi-award-fill"></i>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between mb-3 p-3"
                         style="background:#f7faef;border:1px solid #e8f0dc;border-radius:13px">
                        <div>
                            <div class="small-label">Your collection</div>
                            <div class="fw-bold mt-1" style="font-size:13px">
                                <?= $earnedBadges ?> badges unlocked
                            </div>
                        </div>

                        <div class="level-medal" style="width:48px;height:48px;font-size:20px">
                            <i class="bi bi-stars"></i>
                        </div>
                    </div>

                    <?php if (count($badges) > 0): ?>

                        <div class="row g-2">

                            <?php foreach ($badges as $badge): ?>
                                <?php
                                $badgeIcon = trim((string)$badge["icon"]);
                                if ($badgeIcon === "") $badgeIcon = "bi-award-fill";
                                ?>

                                <div class="col-6 col-md-4 col-xl-6">
                                    <article class="badge-card">

                                        <div class="badge-medallion">
                                            <i class="bi <?= e($badgeIcon) ?>"></i>
                                        </div>

                                        <div class="badge-name">
                                            <?= e($badge["name"]) ?>
                                        </div>

                                        <div class="badge-description">
                                            <?= e($badge["description"]) ?>
                                        </div>

                                        <div class="badge-date">
                                            <i class="bi bi-patch-check-fill me-1"></i>
                                            Earned
                                            <?php if (!empty($badge["earned_at"])): ?>
                                                <?= e(date("d M Y", strtotime($badge["earned_at"]))) ?>
                                            <?php endif; ?>
                                        </div>

                                    </article>
                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <div class="badge-empty">
                            <i class="bi bi-award"></i>
                            <h3 class="fw-bold mt-2" style="font-size:14px">
                                Your first badge awaits!
                            </h3>
                            <p class="muted mb-3" style="font-size:11px;line-height:1.8">
                                Complete lessons, quizzes, games, and missions to begin
                                building your achievement collection.
                            </p>
                            <a href="missions.php" class="btn btn-success btn-sm">
                                Explore missions
                            </a>
                        </div>

                    <?php endif; ?>

                </div>
            </div>

            <!-- LEADERBOARD -->
            <div class="col-xl-7" id="leaderboard">
                <div class="panel leaderboard-panel">

                    <div class="section-head">
                        <div>
                            <div class="eyebrow" style="color:#d8f68a">
                                Campus eco champions
                            </div>
                            <h2 class="section-heading mt-1 mb-0">
                                EcoQuest Leaderboard
                            </h2>
                            <div class="section-subtitle">
                                Celebrating students who are progressing through EcoQuest.
                            </div>
                        </div>

                        <i class="bi bi-trophy-fill"
                           style="font-size:28px;color:#f5d36c"></i>
                    </div>

                    <?php if (count($leaderboard) > 0): ?>

                        <!-- TOP THREE PODIUM -->
                        <div class="leader-top-three">

                            <?php
                            // Reorder the top three visually: second, first, third.
                            $podiumOrder = [];

                            if (isset($leaderboard[1])) {
                                $podiumOrder[] = [
                                    "user" => $leaderboard[1],
                                    "rank" => 2
                                ];
                            }

                            if (isset($leaderboard[0])) {
                                $podiumOrder[] = [
                                    "user" => $leaderboard[0],
                                    "rank" => 1
                                ];
                            }

                            if (isset($leaderboard[2])) {
                                $podiumOrder[] = [
                                    "user" => $leaderboard[2],
                                    "rank" => 3
                                ];
                            }

                            foreach ($podiumOrder as $podiumItem):
                                $podiumUser = $podiumItem["user"];
                                $podiumRank = $podiumItem["rank"];

                                $podiumClass = $podiumRank === 1 ? "first" : "";
                                $podiumMedal = $podiumRank === 1
                                    ? "bi-trophy-fill"
                                    : ($podiumRank === 2 ? "bi-award-fill" : "bi-star-fill");
                            ?>

                                <div class="podium <?= $podiumClass ?>">

                                    <div class="podium-medal">
                                        <i class="bi <?= $podiumMedal ?>"></i>
                                    </div>

                                    <div class="podium-avatar">
                                        <?= e(strtoupper(substr($podiumUser["username"], 0, 1))) ?>
                                    </div>

                                    <div class="podium-name">
                                        <?= e($podiumUser["username"]) ?>
                                    </div>

                                    <div class="podium-xp">
                                        <?= number_format((int)$podiumUser["total_xp"]) ?> XP
                                    </div>

                                    <div style="color:#bad0bf;font-size:9px;margin-top:5px">
                                        Rank #<?= $podiumRank ?>
                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                        <!-- FULL LEADERBOARD LIST -->
                        <div class="small-label mb-2" style="color:#b7d0bf">
                            STUDENT RANKINGS
                        </div>

                        <?php $rank = 0; ?>

                        <?php foreach ($leaderboard as $leader): ?>
                            <?php
                            $rank++;
                            $isCurrentUser = (int)$user["id"] ===
                                (int)($conn->real_escape_string((string)$userId));
                            $isCurrentUser = $leader["username"] === $user["username"];
                            ?>

                            <div class="leader-row <?= $isCurrentUser ? "current-user" : "" ?>">

                                <div class="rank-number">
                                    <?= $rank === 1 ? "★" : "#" . $rank ?>
                                </div>

                                <div class="leader-avatar">
                                    <?= e(strtoupper(substr($leader["username"], 0, 1))) ?>
                                </div>

                                <div>
                                    <div class="leader-name">
                                        <?= e($leader["username"]) ?>

                                        <?php if ($isCurrentUser): ?>
                                            <span style="color:#d8f68a;font-size:9px">
                                                · YOU
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="leader-level">
                                        Level <?= (int)$leader["level"] ?>
                                    </div>
                                </div>

                                <div class="leader-xp">
                                    <i class="bi bi-lightning-charge-fill me-1"></i>
                                    <?= number_format((int)$leader["total_xp"]) ?> XP
                                </div>

                            </div>

                        <?php endforeach; ?>

                        <div class="leader-note">
                            <i class="bi bi-info-circle me-1"></i>
                            Your current rank:
                            <strong>#<?= $studentRank ?></strong>
                            among students. Keep learning and earning XP to improve your position!
                        </div>

                    <?php else: ?>

                        <div class="empty-state" style="color:#c5d9cb">
                            <i class="bi bi-trophy" style="color:#d8f68a"></i>
                            The leaderboard will appear when students begin earning XP.
                        </div>

                    <?php endif; ?>

                </div>
            </div>

        </section>

        <!-- ENVIRONMENTAL IMPACT -->
        <section class="panel mb-5" id="impact">

            <div class="section-head">
                <div>
                    <div class="eyebrow">Your actions matter</div>
                    <h2 class="section-heading mt-1 mb-0">My Eco Impact</h2>
                    <div class="section-subtitle">
                        Your contribution to a greener environment, based on verified records.
                    </div>
                </div>

                <a href="impact.php" class="text-link">
                    View impact <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <div class="row g-3">

                <div class="col-6 col-lg">
                    <div class="impact-card">
                        <i class="bi bi-tree-fill impact-icon"></i>
                        <div class="impact-value">
                            <?= number_format($impact["tree_planted"], 0) ?>
                        </div>
                        <div class="impact-label">Trees planted</div>
                    </div>
                </div>

                <div class="col-6 col-lg">
                    <div class="impact-card">
                        <i class="bi bi-recycle impact-icon"></i>
                        <div class="impact-value">
                            <?= number_format($impact["waste_recycled"], 1) ?>
                        </div>
                        <div class="impact-label">Recycling units</div>
                    </div>
                </div>

                <div class="col-6 col-lg">
                    <div class="impact-card">
                        <i class="bi bi-droplet-fill impact-icon"></i>
                        <div class="impact-value">
                            <?= number_format($impact["water_saved"], 1) ?>
                        </div>
                        <div class="impact-label">Water saved units</div>
                    </div>
                </div>

                <div class="col-6 col-lg">
                    <div class="impact-card">
                        <i class="bi bi-lightning-fill impact-icon"></i>
                        <div class="impact-value">
                            <?= number_format($impact["energy_saved"], 1) ?>
                        </div>
                        <div class="impact-label">Energy saved units</div>
                    </div>
                </div>

                <div class="col-6 col-lg">
                    <div class="impact-card">
                        <i class="bi bi-people-fill impact-icon"></i>
                        <div class="impact-value">
                            <?= number_format($impact["cleanup"], 0) ?>
                        </div>
                        <div class="impact-label">Cleanup actions</div>
                    </div>
                </div>

            </div>
        </section>

        <!-- RECENT ACTIVITIES AND NOTIFICATIONS -->
        <section class="row g-4">

            <!-- RECENT QUIZZES -->
            <div class="col-lg-6">
                <div class="panel">

                    <div class="section-head">
                        <div>
                            <h2 class="section-heading mb-0">Recent Quiz Activity</h2>
                            <div class="section-subtitle">
                                Track your latest quiz results and rewards.
                            </div>
                        </div>

                        <div class="stat-icon ic-green">
                            <i class="bi bi-clipboard2-check"></i>
                        </div>
                    </div>

                    <?php if (count($recentQuizzes) > 0): ?>

                        <?php foreach ($recentQuizzes as $quiz): ?>

                            <div class="activity-item">

                                <div class="activity-icon">
                                    <i class="bi bi-patch-question-fill"></i>
                                </div>

                                <div class="flex-grow-1">

                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div class="activity-title">
                                            <?= e($quiz["quiz_title"]) ?>
                                        </div>

                                        <span class="tag">
                                            <?= (int)$quiz["score"] ?>/<?= (int)$quiz["total_questions"] ?>
                                        </span>
                                    </div>

                                    <div class="activity-description">
                                        <?= e(date("d M Y", strtotime($quiz["attempted_at"]))) ?>
                                    </div>

                                    <div class="mt-2">
                                        <span class="tag xp-tag">
                                            <i class="bi bi-lightning-fill"></i>
                                            +<?= (int)$quiz["xp_earned"] ?> XP
                                        </span>
                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty-state">
                            <i class="bi bi-clipboard-data"></i>
                            No quiz attempts yet. Test your environmental knowledge!
                            <div class="mt-3">
                                <a href="quiz.php" class="btn btn-success btn-sm">
                                    Start a quiz
                                </a>
                            </div>
                        </div>

                    <?php endif; ?>

                </div>
            </div>

            <!-- NOTIFICATIONS -->
            <div class="col-lg-6" id="notifications">
                <div class="panel">

                    <div class="section-head">
                        <div>
                            <h2 class="section-heading mb-0">Notifications</h2>
                            <div class="section-subtitle">
                                Important updates and announcements for you.
                            </div>
                        </div>

                        <div class="stat-icon ic-blue">
                            <i class="bi bi-bell-fill"></i>
                        </div>
                    </div>

                    <?php if (count($notifications) > 0): ?>

                        <?php foreach ($notifications as $notification): ?>

                            <div class="activity-item">

                                <?php if (!(int)$notification["is_read"]): ?>
                                    <span class="notification-unread"></span>
                                <?php else: ?>
                                    <span style="width:7px;flex-shrink:0"></span>
                                <?php endif; ?>

                                <div class="flex-grow-1">

                                    <div class="activity-title">
                                        <?= e($notification["title"]) ?>
                                    </div>

                                    <div class="activity-description">
                                        <?= e($notification["message"]) ?>
                                    </div>

                                    <div class="activity-description mt-1">
                                        <i class="bi bi-clock me-1"></i>
                                        <?= e(date("d M Y, h:i A", strtotime($notification["created_at"]))) ?>
                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty-state">
                            <i class="bi bi-envelope-check"></i>
                            You're all caught up! New updates will appear here.
                        </div>

                    <?php endif; ?>

                </div>
            </div>

    </section>

    
<!-- TEACHER ANNOUNCEMENTS -->
<section id="teacher-announcements" class="container my-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="fa-solid fa-bullhorn text-success me-2"></i>
                Teacher Announcements
            </h3>
            <p class="text-secondary mb-0">
                Stay updated with the latest EcoQuest classroom notices.
            </p>
        </div>
        <span class="badge rounded-pill text-bg-success">
            <?= count($studentAnnouncements) ?> Updates
        </span>
    </div>

    <?php if (empty($studentAnnouncements)): ?>
        <div class="card border-0 shadow-sm rounded-4 p-4 text-center">
            <i class="fa-regular fa-bell-slash fs-1 text-success mb-3"></i>
            <h5 class="fw-bold">No announcements yet</h5>
            <p class="text-secondary mb-0">
                New announcements from your teachers will appear here.
            </p>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($studentAnnouncements as $announcement): ?>
                <div class="col-12">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <div class="card-body p-4">
                            <div class="d-flex gap-3 align-items-start">
                                <div class="rounded-3 bg-success-subtle text-success
                                            d-flex align-items-center justify-content-center
                                            flex-shrink-0"
                                     style="width:48px;height:48px;">
                                    <i class="fa-solid fa-bullhorn fs-5"></i>
                                </div>

                                <div class="flex-grow-1">
                                    <h5 class="fw-bold mb-2">
                                        <?= htmlspecialchars(
                                            $announcement['title'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </h5>

                                    <p class="text-secondary mb-3"
                                       style="white-space:pre-line;overflow-wrap:anywhere;">
                                        <?= htmlspecialchars(
                                            $announcement['message'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </p>

                                    <div class="d-flex flex-wrap gap-3 text-secondary small">
                                        <span>
                                            <i class="fa-solid fa-user-tie me-1 text-success"></i>
                                            <?= htmlspecialchars(
                                                $announcement['teacher_name'] ?? 'Teacher',
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </span>

                                        <span>
                                            <i class="fa-regular fa-clock me-1 text-success"></i>
                                            <?= date(
                                                'd M Y, h:i A',
                                                strtotime($announcement['created_at'])
                                            ) ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>


        <!-- FOOTER -->
        <footer>
            <div class="mb-1">
                <span class="footer-leaf">
                    <i class="bi bi-leaf-fill text-success"></i>
                </span>
                <strong>EcoQuest</strong> · Learn Today, Protect Tomorrow.
            </div>
            An environmental education and gamified learning platform for a sustainable future.
        </footer>

    </main>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(function () {

    const $sidebar = $("#sidebar");
    const $backdrop = $("#sidebarBackdrop");

    // Mobile navigation
    function closeSidebar() {
        $sidebar.removeClass("show");
        $backdrop.removeClass("show");
    }

    $("#menuToggle").on("click", function () {
        $sidebar.toggleClass("show");
        $backdrop.toggleClass("show");
    });

    $backdrop.on("click", closeSidebar);

    $(".side-link").on("click", function () {
        if (window.innerWidth < 768) {
            closeSidebar();
        }
    });

    $(window).on("resize", function () {
        if (window.innerWidth >= 768) {
            closeSidebar();
        }
    });

    // Search course and mission cards
    $("#dashboardSearch").on("input", function () {
        const term = String($(this).val() || "").toLowerCase().trim();
        let visibleCards = 0;

        $(".searchable-card").each(function () {
            const searchText = (
                $(this).attr("data-search") || $(this).text()
            ).toLowerCase();

            const matches = searchText.includes(term);

            $(this).toggle(matches);

            if (matches) {
                visibleCards++;
            }
        });

        $(".no-results").toggle(term.length > 0 && visibleCards === 0);
    });

    // Smooth scrolling for section links
    $('a[href^="#"]').on("click", function (event) {
        const href = $(this).attr("href");

        if (!href || href === "#") return;

        const $target = $(href);

        if ($target.length) {
            event.preventDefault();

            $("html, body").animate({
                scrollTop: $target.offset().top - 92
            }, 450);
        }
    });

    // Subtle entrance animation for dashboard cards
    if ("IntersectionObserver" in window) {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add("visible");
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.08 });

        document.querySelectorAll(
            ".stat-card, .course-card, .mission-card, .impact-card, .badge-card"
        ).forEach(function (element) {
            observer.observe(element);
        });
    }

});
</script>

</body>
</html>