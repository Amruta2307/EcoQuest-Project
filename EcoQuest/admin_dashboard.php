
<?php
session_start();
require_once __DIR__ . "/db.php";

/* =====================================================
   ECOQUEST ADMINISTRATION PORTAL
   PHP + MySQL + Bootstrap 5
   ===================================================== */

// Admin-only access protection
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {
    http_response_code(403);
    exit("Access denied. Please log in with an administrator account.");
}

mysqli_report(MYSQLI_REPORT_OFF);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/* Safe table counter */
function adminCount($conn, $table) {
    $allowed = [
        "users", "courses", "lessons", "missions",
        "quiz_attempts", "eco_impact_logs", "student_missions",
        "learning_progress", "lesson_progress", "badges"
    ];

    if (!in_array($table, $allowed, true)) {
        return 0;
    }

    try {
        $check = $conn->query("SHOW TABLES LIKE '" .
            $conn->real_escape_string($table) . "'");

        if (!$check || $check->num_rows === 0) {
            return 0;
        }

        $result = $conn->query(
            "SELECT COUNT(*) AS total FROM `$table`"
        );

        return $result ? (int)$result->fetch_assoc()["total"] : 0;
    } catch (Throwable $ex) {
        return 0;
    }
}

/* Count users by role */
function adminRoleCount($conn, $role) {
    try {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) FROM users WHERE role = ?"
        );

        if (!$stmt) return 0;

        $stmt->bind_param("s", $role);
        $stmt->execute();
        $stmt->bind_result($total);
        $stmt->fetch();
        $stmt->close();

        return (int)$total;
    } catch (Throwable $ex) {
        return 0;
    }
}

/* Recent registrations */
function adminRecentUsers($conn) {
    $users = [];

    try {
        $result = $conn->query(
            "SELECT full_name, username, email, role
             FROM users
             ORDER BY id DESC
             LIMIT 10"
        );

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $users[] = $row;
            }
        }
    } catch (Throwable $ex) {
        // Keep the rest of the dashboard available.
    }

    return $users;
}

/* Administrator information */
$adminName = $_SESSION["full_name"] ?? "Administrator";
$initial = strtoupper(substr(trim($adminName), 0, 1));

if ($initial === "") {
    $initial = "A";
}

/* Live dashboard statistics */
$totalUsers       = adminCount($conn, "users");
$totalStudents    = adminRoleCount($conn, "student");
$totalTeachers    = adminRoleCount($conn, "teacher");
$totalAdmins      = adminRoleCount($conn, "admin");
$totalCourses     = adminCount($conn, "courses");
$totalLessons     = adminCount($conn, "lessons");
$totalMissions    = adminCount($conn, "missions");
$totalQuizAttempts = adminCount($conn, "quiz_attempts");
$totalImpact      = adminCount($conn, "eco_impact_logs");
$totalBadges      = adminCount($conn, "badges");
$totalLearning    = adminCount($conn, "learning_progress");
$totalStudentMissions = adminCount($conn, "student_missions");

$recentUsers = adminRecentUsers($conn);

/* Total XP, if the expected column exists */
$totalXP = 0;

try {
    $xpResult = $conn->query(
        "SELECT COALESCE(SUM(total_xp), 0) AS total_xp FROM users"
    );

    if ($xpResult) {
        $totalXP = (int)$xpResult->fetch_assoc()["total_xp"];
    }
} catch (Throwable $ex) {
    $totalXP = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>EcoQuest | Admin Control Centre</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<style>
:root {
    --forest: #123e30;
    --forest-2: #1a6045;
    --green: #238454;
    --mint: #e8f5ec;
    --ink: #19352b;
    --muted: #73847a;
    --line: #e3ece5;
    --white: #ffffff;
    --shadow: 0 12px 35px rgba(25, 65, 43, .07);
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
    min-height: 100vh;
    color: var(--ink);
    font-family: "DM Sans", "Segoe UI", sans-serif;

    background:
        linear-gradient(
            125deg,
            rgba(239, 248, 241, .93),
            rgba(230, 242, 232, .88)
        ),
        url("https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=2000&q=85")
        center center / cover fixed;
}

a {
    text-decoration: none;
}

/* Institutional strip */
.gov-strip {
    min-height: 34px;
    padding: 7px 25px;
    background: #10372b;
    color: #e7f6eb;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    font-size: 11px;
    letter-spacing: .35px;
}

.gov-strip i {
    color: #a9e5b9;
}

/* Main header */
.topbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    min-height: 78px;
    padding: 12px 28px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    background: rgba(255,255,255,.96);
    backdrop-filter: blur(18px);
    border-bottom: 1px solid var(--line);
    box-shadow: 0 5px 20px rgba(18,62,48,.035);
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--forest);
    min-width: 0;
}

.brand-symbol {
    height: 47px;
    width: 47px;
    flex: 0 0 47px;
    border-radius: 15px;
    display: grid;
    place-items: center;
    color: white;
    font-size: 24px;
    background: linear-gradient(140deg, #146d44, #4bbd79);
    box-shadow: 0 6px 15px rgba(35,132,84,.22);
}

.brand-name {
    font-family: "Manrope", sans-serif;
    font-size: 22px;
    font-weight: 800;
    line-height: 1.2;
}

.brand-subtitle {
    color: #718478;
    font-size: 10px;
    margin-top: 4px;
    letter-spacing: .65px;
    text-transform: uppercase;
}

.top-actions {
    display: flex;
    align-items: center;
    gap: 13px;
}

.secure-label {
    color: #236a48;
    background: #eaf7ed;
    border: 1px solid #d6eddc;
    border-radius: 50px;
    padding: 9px 13px;
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}

.admin-avatar {
    height: 43px;
    width: 43px;
    flex: 0 0 43px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    color: #fff;
    font-size: 16px;
    font-weight: 800;
    background: linear-gradient(135deg, #28794f, #54ad72);
    border: 3px solid #e7f4e9;
}

.admin-name {
    font-size: 13px;
    font-weight: 800;
    max-width: 170px;
    overflow-wrap: anywhere;
}

.admin-role {
    color: var(--muted);
    font-size: 11px;
    margin-top: 2px;
}

/* Application layout */
.app-layout {
    display: grid;
    grid-template-columns: 252px minmax(0, 1fr);
    min-height: calc(100vh - 112px);
}

.sidebar {
    min-width: 0;
    padding: 24px 15px 17px;
    background: rgba(15, 55, 41, .98);
    color: #edf8ef;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.side-caption {
    padding: 13px 12px 7px;
    color: #9bc5a8;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

.side-link {
    position: relative;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 13px;
    border-radius: 11px;
    color: #d9ebe0;
    font-size: 13px;
    font-weight: 600;
    transition: background .2s, transform .2s;
}

.side-link i {
    width: 21px;
    text-align: center;
    font-size: 18px;
}

.side-link:hover {
    background: rgba(255,255,255,.10);
    color: #fff;
    transform: translateX(2px);
}

.side-link.active {
    color: #fff;
    background: linear-gradient(100deg, #277e50, #286c49);
    box-shadow: inset 3px 0 #9ee5ae;
}

.side-divider {
    height: 1px;
    margin: 14px 8px 5px;
    background: rgba(255,255,255,.12);
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 24px;
}

.sidebar-note {
    padding: 12px;
    color: #a8c8b2;
    font-size: 10px;
    line-height: 1.7;
}

/* Main content */
.main-content {
    min-width: 0;
    padding: 28px;
}

.page-heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 20px;
}

.eyebrow {
    color: var(--green);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.8px;
    text-transform: uppercase;
}

.page-title {
    margin: 5px 0 5px;
    font-family: "Manrope", sans-serif;
    font-size: clamp(23px, 2.3vw, 32px);
    line-height: 1.25;
    font-weight: 800;
    letter-spacing: -.8px;
}

.page-description {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.65;
    margin: 0;
}

.date-chip {
    flex-shrink: 0;
    padding: 10px 13px;
    border-radius: 11px;
    background: rgba(255,255,255,.9);
    border: 1px solid var(--line);
    color: #547061;
    font-size: 11px;
    font-weight: 700;
}

/* Hero banner */
.hero {
    position: relative;
    overflow: hidden;
    min-height: 230px;
    padding: 30px;
    display: flex;
    align-items: center;
    border-radius: 22px;
    color: #fff;

    background:
        linear-gradient(
            90deg,
            rgba(9,49,35,.96) 0%,
            rgba(15,77,49,.89) 49%,
            rgba(14,66,44,.40) 100%
        ),
        url("https://images.unsplash.com/photo-1472396961693-142e6e269027?auto=format&fit=crop&w=1600&q=85")
        center 49% / cover;

    box-shadow: 0 15px 35px rgba(16,70,43,.16);
}

.hero-content {
    position: relative;
    z-index: 2;
    max-width: 640px;
}

.hero-kicker {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    border: 1px solid rgba(255,255,255,.25);
    background: rgba(255,255,255,.10);
    padding: 7px 11px;
    border-radius: 50px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.hero h2 {
    margin: 17px 0 10px;
    font-family: "Manrope", sans-serif;
    font-size: clamp(24px, 3vw, 36px);
    line-height: 1.23;
    font-weight: 800;
    letter-spacing: -.8px;
}

.hero p {
    max-width: 540px;
    margin-bottom: 20px;
    color: #e1f1e5;
    font-size: 13px;
    line-height: 1.8;
}

.btn-hero {
    padding: 11px 16px;
    border-radius: 10px;
    color: #15462f;
    background: #fff;
    font-size: 12px;
    font-weight: 800;
    border: 0;
}

.btn-hero:hover {
    color: #15462f;
    background: #e8f8eb;
}

.hero-decoration {
    position: absolute;
    right: 28px;
    bottom: -28px;
    font-size: 170px;
    color: rgba(255,255,255,.10);
    transform: rotate(-15deg);
}

/* Section headings */
.section-heading {
    margin: 28px 0 15px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.section-heading h3 {
    margin: 0;
    font-family: "Manrope", sans-serif;
    font-size: 17px;
    font-weight: 800;
}

.section-subtitle {
    margin-top: 4px;
    color: var(--muted);
    font-size: 11px;
}

/* Statistics */
.stat-card {
    height: 100%;
    padding: 19px;
    border-radius: 17px;
    background: rgba(255,255,255,.96);
    border: 1px solid #e0ebe2;
    box-shadow: 0 7px 24px rgba(26,70,44,.045);
    transition: transform .2s, box-shadow .2s;
}

.stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 14px 28px rgba(26,70,44,.10);
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.stat-icon {
    width: 45px;
    height: 45px;
    display: grid;
    place-items: center;
    border-radius: 13px;
    font-size: 21px;
}

.stat-caption {
    color: #89978d;
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .7px;
}

.stat-number {
    margin-top: 18px;
    color: var(--ink);
    font-family: "Manrope", sans-serif;
    font-size: clamp(25px, 2.4vw, 31px);
    font-weight: 800;
    line-height: 1.2;
    overflow-wrap: anywhere;
}

.stat-label {
    margin-top: 5px;
    color: var(--muted);
    font-size: 12px;
}

.stat-bottom {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-top: 14px;
    color: #4a8b61;
    font-size: 10px;
    font-weight: 700;
}

/* Action cards */
.action-card {
    height: 100%;
    display: block;
    padding: 19px;
    color: var(--ink);
    background: rgba(255,255,255,.96);
    border: 1px solid #e0ebe2;
    border-radius: 16px;
    box-shadow: 0 7px 24px rgba(26,70,44,.04);
    transition: transform .2s, box-shadow .2s;
}

.action-card:hover {
    color: var(--ink);
    transform: translateY(-4px);
    box-shadow: 0 14px 30px rgba(26,70,44,.10);
}

.action-icon {
    height: 48px;
    width: 48px;
    display: grid;
    place-items: center;
    border-radius: 14px;
    margin-bottom: 15px;
    font-size: 22px;
}

.action-card h4 {
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 7px;
}

.action-card p {
    min-height: 35px;
    margin: 0;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.65;
}

.action-arrow {
    margin-top: 14px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    color: var(--green);
    font-size: 11px;
    font-weight: 800;
}

/* Recent accounts */
.panel {
    overflow: hidden;
    border-radius: 18px;
    background: rgba(255,255,255,.97);
    border: 1px solid #e0ebe2;
    box-shadow: var(--shadow);
}

.panel-header {
    padding: 19px 21px;
    border-bottom: 1px solid #edf2ee;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

.panel-title {
    font-size: 14px;
    font-weight: 800;
}

.panel-description {
    margin-top: 4px;
    color: var(--muted);
    font-size: 11px;
}

.search-box {
    position: relative;
    width: min(100%, 255px);
}

.search-box i {
    position: absolute;
    top: 50%;
    left: 12px;
    transform: translateY(-50%);
    color: #839387;
}

.search-box input {
    width: 100%;
    padding: 10px 12px 10px 35px;
    border: 1px solid #e0e9e1;
    border-radius: 10px;
    outline: none;
    background: #fbfdfb;
    font-size: 11px;
}

.search-box input:focus {
    border-color: #65a980;
    box-shadow: 0 0 0 3px rgba(35,132,84,.09);
}

.table-wrap {
    padding: 4px 20px 14px;
}

.table {
    --bs-table-bg: transparent;
    margin: 0;
}

.table thead th {
    padding: 14px 12px;
    color: #7d8b81;
    border-bottom: 1px solid #e6eee7;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .65px;
    text-transform: uppercase;
    white-space: nowrap;
}

.table tbody td {
    padding: 14px 12px;
    border-bottom: 1px solid #edf2ee;
    vertical-align: middle;
    color: #42584a;
    font-size: 12px;
}

.table tbody tr:last-child td {
    border-bottom: 0;
}

.user-cell {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 150px;
}

.user-mini-avatar {
    width: 35px;
    height: 35px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 11px;
    color: #267349;
    background: #e7f5ea;
    font-size: 13px;
    font-weight: 800;
}

.user-fullname {
    color: #253d30;
    font-size: 12px;
    font-weight: 800;
}

.user-username {
    margin-top: 3px;
    color: #8b978e;
    font-size: 10px;
}

.role-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 9px;
    border-radius: 50px;
    font-size: 10px;
    font-weight: 800;
    text-transform: capitalize;
}

.role-student {
    color: #2b5fa6;
    background: #eaf1ff;
}

.role-teacher {
    color: #1c7745;
    background: #e4f6e9;
}

.role-admin {
    color: #7545a8;
    background: #f1e9ff;
}

.role-other {
    color: #657166;
    background: #edf1ed;
}

.empty-state {
    padding: 35px 15px;
    text-align: center;
    color: var(--muted);
    font-size: 12px;
}

.empty-state i {
    display: block;
    margin-bottom: 10px;
    color: #66a77b;
    font-size: 35px;
}

/* XP / platform note */
.info-panel {
    height: 100%;
    padding: 21px;
    border-radius: 17px;
    border: 1px solid #dcebe0;
    background: linear-gradient(135deg, #fff, #f1faf3);
    box-shadow: var(--shadow);
}

.info-panel h4 {
    font-size: 14px;
    font-weight: 800;
}

.info-panel p {
    margin: 9px 0 0;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}

.xp-value {
    margin-top: 14px;
    font-family: "Manrope", sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #1d7a4a;
}

.mini-metric {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 12px 0;
    border-bottom: 1px solid #e9f0ea;
}

.mini-metric:last-child {
    border-bottom: 0;
}

.mini-metric-icon {
    height: 38px;
    width: 38px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: #e5f5e9;
    color: #238454;
    font-size: 18px;
}

.mini-metric-label {
    color: var(--muted);
    font-size: 10px;
}

.mini-metric-value {
    margin-top: 3px;
    font-size: 15px;
    font-weight: 800;
}

.footer {
    padding: 25px 8px 4px;
    color: #72847a;
    text-align: center;
    font-size: 10px;
    line-height: 1.9;
}

/* Responsive design */
@media (max-width: 1100px) {
    .app-layout {
        grid-template-columns: 215px minmax(0, 1fr);
    }

    .main-content {
        padding: 22px;
    }

    .secure-label {
        display: none;
    }
}

@media (max-width: 850px) {
    .app-layout {
        grid-template-columns: 72px minmax(0, 1fr);
    }

    .sidebar {
        padding: 20px 8px;
    }

    .side-caption,
    .side-link span,
    .sidebar-note {
        display: none;
    }

    .side-link {
        justify-content: center;
        padding: 13px 7px;
    }

    .side-link i {
        width: auto;
        font-size: 20px;
    }

    .side-divider {
        margin: 10px 3px;
    }

    .main-content {
        padding: 20px 16px;
    }

    .hero {
        padding: 25px;
    }
}

@media (max-width: 600px) {
    .gov-strip {
        padding: 7px 12px;
        font-size: 9px;
    }

    .gov-strip .strip-right {
        display: none;
    }

    .topbar {
        min-height: 68px;
        padding: 10px 12px;
    }

    .brand {
        gap: 8px;
    }

    .brand-symbol {
        height: 39px;
        width: 39px;
        flex-basis: 39px;
        border-radius: 12px;
        font-size: 20px;
    }

    .brand-name {
        font-size: 18px;
    }

    .brand-subtitle {
        font-size: 8px;
        letter-spacing: .2px;
    }

    .top-actions {
        gap: 7px;
    }

    .admin-avatar {
        height: 37px;
        width: 37px;
        flex-basis: 37px;
    }

    .admin-name {
        max-width: 85px;
        font-size: 10px;
    }

    .admin-role {
        font-size: 9px;
    }

    .app-layout {
        display: flex;
        flex-direction: column;
    }

    .sidebar {
        position: sticky;
        top: 68px;
        z-index: 900;
        flex-direction: row;
        overflow-x: auto;
        padding: 8px;
        gap: 5px;
        scrollbar-width: thin;
    }

    .side-link {
        min-width: 44px;
        flex-shrink: 0;
        padding: 10px;
    }

    .side-divider,
    .sidebar-bottom {
        display: none;
    }

    .main-content {
        padding: 19px 12px;
    }

    .page-heading {
        align-items: flex-start;
        flex-direction: column;
        gap: 10px;
    }

    .page-title {
        font-size: 24px;
    }

    .hero {
        min-height: 245px;
        padding: 23px 19px;
        background-position: center;
    }

    .hero h2 {
        font-size: 25px;
    }

    .hero p {
        max-width: 100%;
        font-size: 12px;
    }

    .hero-decoration {
        right: 4px;
        font-size: 100px;
    }

    .section-heading {
        margin-top: 24px;
    }

    .stat-card {
        padding: 14px;
        border-radius: 14px;
    }

    .stat-icon {
        height: 39px;
        width: 39px;
        font-size: 18px;
    }

    .stat-caption {
        font-size: 8px;
        letter-spacing: .3px;
    }

    .stat-number {
        margin-top: 14px;
        font-size: 25px;
    }

    .stat-label {
        font-size: 10px;
    }

    .stat-bottom {
        font-size: 9px;
    }

    .panel-header {
        align-items: flex-start;
        flex-direction: column;
        padding: 16px;
    }

    .search-box {
        width: 100%;
    }

    .table-wrap {
        padding: 2px 10px 10px;
    }

    .table thead th,
    .table tbody td {
        padding: 11px 9px;
    }
}

@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        scroll-behavior: auto !important;
        transition: none !important;
    }
}
</style>
</head>

<body>

<!-- Institutional header strip -->
<div class="gov-strip">
    <div>
        <i class="bi bi-globe-asia-australia me-2"></i>
        <strong>EcoQuest</strong> | Environmental Education & Sustainability
    </div>
    <div class="strip-right">
        <i class="bi bi-shield-check me-1"></i>
        Secure Administration Workspace
    </div>
</div>

<!-- Main navigation header -->
<header class="topbar">
    <a class="brand" href="admin_dashboard.php">
        <div class="brand-symbol">
            <i class="bi bi-leaf-fill"></i>
        </div>
        <div>
            <div class="brand-name">EcoQuest<span style="color:#36a66a">.</span></div>
            <div class="brand-subtitle">Environmental Learning Portal</div>
        </div>
    </a>

    <div class="top-actions">
        <div class="secure-label">
            <i class="bi bi-shield-lock-fill me-1"></i>
            ADMIN PORTAL
        </div>

        <div class="admin-avatar"><?= e($initial) ?></div>

        <div>
            <div class="admin-name"><?= e($adminName) ?></div>
            <div class="admin-role">
                <i class="bi bi-person-check-fill me-1"></i>
                Administrator
            </div>
        </div>
    </div>
</header>

<div class="app-layout">

    <!-- Sidebar navigation -->
    <aside class="sidebar">

        <div class="side-caption">MAIN MENU</div>

        <a class="side-link active" href="admin_dashboard.php"
           title="Dashboard">
            <i class="bi bi-grid-1x2-fill"></i>
            <span>Dashboard</span>
        </a>

        <a class="side-link" href="#overview" title="Statistics">
            <i class="bi bi-bar-chart-line-fill"></i>
            <span>Platform Overview</span>
        </a>

        <a class="side-link" href="#accounts" title="Accounts">
            <i class="bi bi-people-fill"></i>
            <span>Registered Accounts</span>
        </a>

        <div class="side-caption">USER MANAGEMENT</div>

        <a class="side-link" href="create_teacher.php"
           title="Create Teacher">
            <i class="bi bi-person-plus-fill"></i>
            <span>Create Teacher</span>
        </a>

        <a class="side-link" href="teacher_dashboard.php"
           title="Teacher Portal">
            <i class="bi bi-mortarboard-fill"></i>
            <span>Teacher Portal</span>
        </a>

        <div class="side-caption">LEARNING & IMPACT</div>

        <a class="side-link" href="quiz.php" title="Quiz Centre">
            <i class="bi bi-patch-question-fill"></i>
            <span>Quiz Centre</span>
        </a>

        <a class="side-link" href="impact.php" title="Eco Impact">
            <i class="bi bi-tree-fill"></i>
            <span>Eco Impact</span>
        </a>

        <a class="side-link" href="#learning" title="Learning Statistics">
            <i class="bi bi-journal-check"></i>
            <span>Learning Statistics</span>
        </a>

        <div class="side-divider"></div>

        <a class="side-link" href="index.php" title="View Website">
            <i class="bi bi-globe2"></i>
            <span>View Website</span>
        </a>

        <div class="sidebar-bottom">
            <a class="side-link" href="logout.php" title="Log Out">
                <i class="bi bi-box-arrow-left"></i>
                <span>Log Out</span>
            </a>

            <div class="sidebar-note">
                <i class="bi bi-shield-check me-1"></i>
                Protecting the platform. Supporting educators. Inspiring a greener future.
            </div>
        </div>

    </aside>

    <!-- Main dashboard content -->
    <main class="main-content">

        <div class="page-heading">
            <div>
                <div class="eyebrow">
                    <i class="bi bi-buildings-fill me-1"></i>
                    Administration & Monitoring
                </div>

                <h1 class="page-title">
                    Welcome back, <?= e($adminName) ?>!
                </h1>

                <p class="page-description">
                    Your central workspace for managing EcoQuest's
                    environmental learning community.
                </p>
            </div>

            <div class="date-chip">
                <i class="bi bi-calendar3 me-2"></i>
                <?= date("d M Y") ?>
            </div>
        </div>

        <!-- Hero banner -->
        <section class="hero">
            <div class="hero-content">

                <div class="hero-kicker">
                    <i class="bi bi-stars"></i>
                    A Greener Tomorrow Starts Today
                </div>

                <h2>Empower Learners.<br>Protect Our Planet.</h2>

                <p>
                    Manage environmental education, support teachers,
                    encourage student participation, and track the
                    collective impact of your EcoQuest community.
                </p>

                <a href="create_teacher.php" class="btn btn-hero">
                    <i class="bi bi-person-plus-fill me-2"></i>
                    Create Teacher Account
                    <i class="bi bi-arrow-right ms-2"></i>
                </a>
            </div>

            <i class="bi bi-globe-americas hero-decoration"></i>
        </section>

        <!-- Main statistics -->
        <section id="overview">

            <div class="section-heading">
                <div>
                    <h3>Platform Overview</h3>
                    <div class="section-subtitle">
                        Current totals from your EcoQuest database
                    </div>
                </div>
                <span class="badge rounded-pill px-3 py-2"
                      style="background:#e6f5e9;color:#26764a">
                    <i class="bi bi-database-check me-1"></i>
                    Database Connected
                </span>
            </div>

            <div class="row g-3">

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#e8efff;color:#3967bd">
                                <i class="bi bi-people-fill"></i>
                            </div>
                            <span class="stat-caption">Community</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalUsers) ?>
                        </div>
                        <div class="stat-label">Total Accounts</div>
                        <div class="stat-bottom">
                            <i class="bi bi-person-check-fill"></i>
                            All registered roles
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#e3f6e9;color:#238454">
                                <i class="bi bi-backpack-fill"></i>
                            </div>
                            <span class="stat-caption">Learners</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalStudents) ?>
                        </div>
                        <div class="stat-label">Student Accounts</div>
                        <div class="stat-bottom">
                            <i class="bi bi-mortarboard-fill"></i>
                            Environmental learners
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#fff1db;color:#b87814">
                                <i class="bi bi-mortarboard-fill"></i>
                            </div>
                            <span class="stat-caption">Educators</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalTeachers) ?>
                        </div>
                        <div class="stat-label">Teacher Accounts</div>
                        <div class="stat-bottom">
                            <i class="bi bi-person-check-fill"></i>
                            Learning facilitators
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#f1e9ff;color:#8050b2">
                                <i class="bi bi-shield-lock-fill"></i>
                            </div>
                            <span class="stat-caption">Security</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalAdmins) ?>
                        </div>
                        <div class="stat-label">Administrator Accounts</div>
                        <div class="stat-bottom">
                            <i class="bi bi-shield-check"></i>
                            Platform administrators
                        </div>
                    </div>
                </div>

            </div>
        </section>

        <!-- Learning and impact statistics -->
        <section id="learning">

            <div class="section-heading">
                <div>
                    <h3>Learning & Environmental Impact</h3>
                    <div class="section-subtitle">
                        A snapshot of the platform's learning resources
                        and recorded activities
                    </div>
                </div>
            </div>

            <div class="row g-3">

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#e3f6e9;color:#238454">
                                <i class="bi bi-journal-bookmark-fill"></i>
                            </div>
                            <span class="stat-caption">Content</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalCourses) ?>
                        </div>
                        <div class="stat-label">Courses</div>
                        <div class="stat-bottom">
                            <i class="bi bi-book-fill"></i>
                            Learning resources
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#fff1db;color:#b87814">
                                <i class="bi bi-play-circle-fill"></i>
                            </div>
                            <span class="stat-caption">Lessons</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalLessons) ?>
                        </div>
                        <div class="stat-label">Lessons</div>
                        <div class="stat-bottom">
                            <i class="bi bi-journal-check"></i>
                            Educational material
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#f1e9ff;color:#8050b2">
                                <i class="bi bi-bullseye"></i>
                            </div>
                            <span class="stat-caption">Activities</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalMissions) ?>
                        </div>
                        <div class="stat-label">Eco Missions</div>
                        <div class="stat-bottom">
                            <i class="bi bi-flag-fill"></i>
                            Environmental challenges
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#e8efff;color:#3967bd">
                                <i class="bi bi-patch-check-fill"></i>
                            </div>
                            <span class="stat-caption">Assessment</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalQuizAttempts) ?>
                        </div>
                        <div class="stat-label">Quiz Attempts</div>
                        <div class="stat-bottom">
                            <i class="bi bi-check2-circle"></i>
                            Recorded attempts
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#e3f6e9;color:#238454">
                                <i class="bi bi-tree-fill"></i>
                            </div>
                            <span class="stat-caption">Environment</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalImpact) ?>
                        </div>
                        <div class="stat-label">Eco Impact Records</div>
                        <div class="stat-bottom">
                            <i class="bi bi-globe-americas"></i>
                            Submitted activity records
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#fff1db;color:#b87814">
                                <i class="bi bi-award-fill"></i>
                            </div>
                            <span class="stat-caption">Rewards</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalBadges) ?>
                        </div>
                        <div class="stat-label">Available Badge Types</div>
                        <div class="stat-bottom">
                            <i class="bi bi-stars"></i>
                            Achievement definitions
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#f1e9ff;color:#8050b2">
                                <i class="bi bi-book-half"></i>
                            </div>
                            <span class="stat-caption">Progress</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalLearning) ?>
                        </div>
                        <div class="stat-label">Learning Progress Records</div>
                        <div class="stat-bottom">
                            <i class="bi bi-graph-up-arrow"></i>
                            Stored progress entries
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="stat-card">
                        <div class="stat-top">
                            <div class="stat-icon"
                                 style="background:#e8efff;color:#3967bd">
                                <i class="bi bi-check-circle-fill"></i>
                            </div>
                            <span class="stat-caption">Missions</span>
                        </div>
                        <div class="stat-number">
                            <?= number_format($totalStudentMissions) ?>
                        </div>
                        <div class="stat-label">Student Mission Records</div>
                        <div class="stat-bottom">
                            <i class="bi bi-people-fill"></i>
                            Student mission entries
                        </div>
                    </div>
                </div>

            </div>
        </section>

        <!-- Management shortcuts -->
        <section>

            <div class="section-heading">
                <div>
                    <h3>Administration Tools</h3>
                    <div class="section-subtitle">
                        Quick access to frequently used platform areas
                    </div>
                </div>
            </div>

            <div class="row g-3">

                <div class="col-6 col-lg-3">
                    <a href="create_teacher.php" class="action-card">
                        <div class="action-icon"
                             style="background:#e3f6e9;color:#238454">
                            <i class="bi bi-person-plus-fill"></i>
                        </div>
                        <h4>Create Teacher</h4>
                        <p>Register an authorized teacher account.</p>
                        <div class="action-arrow">
                            Open tool <i class="bi bi-arrow-up-right"></i>
                        </div>
                    </a>
                </div>

                <div class="col-6 col-lg-3">
                    <a href="#accounts" class="action-card">
                        <div class="action-icon"
                             style="background:#e8efff;color:#3967bd">
                            <i class="bi bi-people-fill"></i>
                        </div>
                        <h4>Account Overview</h4>
                        <p>Search the latest registered users.</p>
                        <div class="action-arrow">
                            View accounts <i class="bi bi-arrow-up-right"></i>
                        </div>
                    </a>
                </div>

                <div class="col-6 col-lg-3">
                    <a href="teacher_dashboard.php" class="action-card">
                        <div class="action-icon"
                             style="background:#fff1db;color:#b87814">
                            <i class="bi bi-mortarboard-fill"></i>
                        </div>
                        <h4>Teacher Portal</h4>
                        <p>Open the educator management workspace.</p>
                        <div class="action-arrow">
                            Open portal <i class="bi bi-arrow-up-right"></i>
                        </div>
                    </a>
                </div>

                <div class="col-6 col-lg-3">
                    <a href="impact.php" class="action-card">
                        <div class="action-icon"
                             style="background:#f1e9ff;color:#8050b2">
                            <i class="bi bi-tree-fill"></i>
                        </div>
                        <h4>Eco Impact</h4>
                        <p>Open the environmental activity area.</p>
                        <div class="action-arrow">
                            Explore impact <i class="bi bi-arrow-up-right"></i>
                        </div>
                    </a>
                </div>

            </div>
        </section>

        <!-- Recent accounts -->
        <section id="accounts">

            <div class="section-heading">
                <div>
                    <h3>Recent Accounts</h3>
                    <div class="section-subtitle">
                        The latest 10 user accounts in your database
                    </div>
                </div>
            </div>

            <div class="panel">

                <div class="panel-header">
                    <div>
                        <div class="panel-title">
                            <i class="bi bi-person-lines-fill me-2"
                               style="color:#238454"></i>
                            Registered Users
                        </div>
                        <div class="panel-description">
                            Use search to filter the displayed accounts.
                        </div>
                    </div>

                    <div class="search-box">
                        <i class="bi bi-search"></i>
                        <input type="search" id="accountSearch"
                               placeholder="Search name, email or role..."
                               aria-label="Search registered accounts">
                    </div>
                </div>

                <?php if (!$recentUsers): ?>

                    <div class="empty-state">
                        <i class="bi bi-people"></i>
                        No registered accounts were found.
                    </div>

                <?php else: ?>

                    <div class="table-responsive table-wrap">
                        <table class="table align-middle" id="accountsTable">

                            <thead>
                                <tr>
                                    <th>Account</th>
                                    <th>Email Address</th>
                                    <th>Role</th>
                                    <th>Account Type</th>
                                </tr>
                            </thead>

                            <tbody>
                            <?php foreach ($recentUsers as $user): ?>

                                <?php
                                $role = strtolower(trim(
                                    $user["role"] ?? "unknown"
                                ));

                                $roleClass = in_array(
                                    $role,
                                    ["student", "teacher", "admin"],
                                    true
                                ) ? "role-" . $role : "role-other";

                                $fullName = $user["full_name"] ?? "Unnamed User";
                                $username = $user["username"] ?? "";
                                $userInitial = strtoupper(
                                    substr(trim($fullName), 0, 1)
                                );

                                if ($userInitial === "") {
                                    $userInitial = "U";
                                }
                                ?>

                                <tr class="account-row">

                                    <td>
                                        <div class="user-cell">
                                            <div class="user-mini-avatar">
                                                <?= e($userInitial) ?>
                                            </div>
                                            <div>
                                                <div class="user-fullname">
                                                    <?= e($fullName) ?>
                                                </div>
                                                <div class="user-username">
                                                    @<?= e($username) ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <td><?= e($user["email"] ?? "") ?></td>

                                    <td>
                                        <span class="role-pill <?= e($roleClass) ?>">
                                            <i class="bi bi-circle-fill"
                                               style="font-size:6px"></i>
                                            <?= e($role) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php if ($role === "student"): ?>
                                            <span>Learning account</span>
                                        <?php elseif ($role === "teacher"): ?>
                                            <span>Educator account</span>
                                        <?php elseif ($role === "admin"): ?>
                                            <span>Administrator account</span>
                                        <?php else: ?>
                                            <span>Other account</span>
                                        <?php endif; ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div id="noSearchResults" class="empty-state d-none">
                            <i class="bi bi-search"></i>
                            No accounts match your search.
                        </div>

                    </div>

                <?php endif; ?>

            </div>
        </section>

        <!-- XP and security panels -->
        <section class="mt-4">
            <div class="row g-3">

                <div class="col-lg-6">
                    <div class="info-panel">
                        <div class="d-flex align-items-center gap-3">
                            <div class="action-icon mb-0"
                                 style="background:#e3f6e9;color:#238454">
                                <i class="bi bi-stars"></i>
                            </div>
                            <div>
                                <h4 class="mb-1">Community Eco XP</h4>
                                <div class="text-secondary"
                                     style="font-size:11px">
                                    Combined XP across user accounts
                                </div>
                            </div>
                        </div>

                        <div class="xp-value">
                            <?= number_format($totalXP) ?>
                            <span style="font-size:13px">XP</span>
                        </div>

                        <p>
                            Eco XP helps recognize student participation
                            and learning achievements. Encourage learners
                            to complete environmental missions and quizzes.
                        </p>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="info-panel">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <div class="action-icon mb-0"
                                 style="background:#e8efff;color:#3967bd">
                                <i class="bi bi-shield-lock-fill"></i>
                            </div>
                            <div>
                                <h4 class="mb-1">Security & Administration</h4>
                                <div class="text-secondary"
                                     style="font-size:11px">
                                    Responsible platform management
                                </div>
                            </div>
                        </div>

                        <div class="mini-metric">
                            <div class="mini-metric-icon">
                                <i class="bi bi-person-check-fill"></i>
                            </div>
                            <div>
                                <div class="mini-metric-label">
                                    Current session
                                </div>
                                <div class="mini-metric-value">
                                    Administrator
                                </div>
                            </div>
                        </div>

                        <div class="mini-metric">
                            <div class="mini-metric-icon">
                                <i class="bi bi-lock-fill"></i>
                            </div>
                            <div>
                                <div class="mini-metric-label">
                                    Access control
                                </div>
                                <div class="mini-metric-value">
                                    Role-protected dashboard
                                </div>
                            </div>
                        </div>

                        <p>
                            Use authorized accounts, keep credentials private,
                            and review teacher and student access regularly.
                        </p>
                    </div>
                </div>

            </div>
        </section>

        <footer class="footer">
            <strong>EcoQuest</strong> — Environmental Education & Sustainability<br>
            Learn sustainably. Act responsibly. Build a greener future.
        </footer>

    </main>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const searchInput = document.getElementById("accountSearch");
    const table = document.getElementById("accountsTable");
    const noResults = document.getElementById("noSearchResults");

    // Live search for the accounts currently displayed in the table.
    if (searchInput && table) {
        const rows = Array.from(
            table.querySelectorAll("tbody .account-row")
        );

        searchInput.addEventListener("input", function () {
            const query = this.value.trim().toLowerCase();
            let visibleCount = 0;

            rows.forEach(function (row) {
                const matches = row.textContent
                    .toLowerCase()
                    .includes(query);

                row.style.display = matches ? "" : "none";

                if (matches) visibleCount++;
            });

            if (noResults) {
                noResults.classList.toggle(
                    "d-none",
                    visibleCount !== 0
                );
            }

            table.classList.toggle(
                "d-none",
                visibleCount === 0
            );
        });
    }

    // Smooth navigation for links to sections on this page.
    document.querySelectorAll('.side-link[href^="#"]').forEach(function (link) {
        link.addEventListener("click", function () {
            const target = document.querySelector(
                this.getAttribute("href")
            );

            if (target) {
                target.scrollIntoView({
                    behavior: "smooth",
                    block: "start"
                });
            }
        });
    });
});
</script>

</body>
</html>
