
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

$activities = [
    "tree_planted"  => ["Trees Planted", "🌳", "Trees", "#16864a"],
    "waste_recycled"=> ["Waste Recycled", "♻️", "kg", "#2386c8"],
    "water_saved"   => ["Water Saved", "💧", "Litres", "#3976ed"],
    "energy_saved"  => ["Energy Saved", "⚡", "kWh", "#e4a51c"],
    "cleanup"       => ["Clean-up Activities", "🧹", "Activities", "#8b5bd5"]
];

$notice = "";
$noticeType = "success";

/* -------------------------------------------------
   Submit an environmental activity
------------------------------------------------- */
if ($_SERVER["REQUEST_METHOD"] === "POST"
    && ($_POST["form_action"] ?? "") === "submit_activity") {

    $actionType = $_POST["action_type"] ?? "";
    $quantity = filter_var($_POST["quantity"] ?? "", FILTER_VALIDATE_FLOAT);
    $description = trim($_POST["description"] ?? "");
    $activityDate = $_POST["activity_date"] ?? date("Y-m-d");

    $dateObject = DateTime::createFromFormat("!Y-m-d", $activityDate);
    $validDate = $dateObject && $dateObject->format("Y-m-d") === $activityDate;

    if (!isset($activities[$actionType])) {
        $notice = "Please select a valid activity.";
        $noticeType = "danger";
    } elseif ($quantity === false || $quantity <= 0 || $quantity > 1000000) {
        $notice = "Enter a quantity greater than zero.";
        $noticeType = "danger";
    } elseif (!$validDate || $activityDate > date("Y-m-d")) {
        $notice = "Please select a valid activity date.";
        $noticeType = "danger";
    } elseif (strlen($description) > 2000) {
        $notice = "Description must be within 2,000 characters.";
        $noticeType = "danger";
    } else {
        $proofPath = null;
        $uploadError = false;

        /* Optional evidence image */
        if (isset($_FILES["proof_image"])
            && $_FILES["proof_image"]["error"] !== UPLOAD_ERR_NO_FILE) {

            $file = $_FILES["proof_image"];

            if ($file["error"] !== UPLOAD_ERR_OK) {
                $uploadError = true;
            } elseif ($file["size"] > 3 * 1024 * 1024) {
                $uploadError = true;
                $notice = "Evidence image must be smaller than 3 MB.";
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file["tmp_name"]);

                $allowed = [
                    "image/jpeg" => "jpg",
                    "image/png"  => "png",
                    "image/webp" => "webp"
                ];

                if (!isset($allowed[$mime]) || getimagesize($file["tmp_name"]) === false) {
                    $uploadError = true;
                    $notice = "Upload a valid JPG, PNG, or WebP image.";
                } else {
                    $uploadDir = __DIR__ . "/uploads/eco_impact";

                    if (!is_dir($uploadDir)
                        && !mkdir($uploadDir, 0755, true)) {
                        $uploadError = true;
                        $notice = "Could not create the evidence folder.";
                    } else {
                        $fileName = bin2hex(random_bytes(16))
                                  . "." . $allowed[$mime];

                        if (!move_uploaded_file(
                            $file["tmp_name"],
                            $uploadDir . "/" . $fileName
                        )) {
                            $uploadError = true;
                            $notice = "Could not save the evidence image.";
                        } else {
                            $proofPath = "uploads/eco_impact/" . $fileName;
                        }
                    }
                }
            }
        }

        if (!$uploadError) {
            $description = $description !== "" ? $description : null;

            /*
             * New activities are pending.
             * verified remains 0 until a teacher/admin verifies them.
             */
            $stmt = $conn->prepare(
                "INSERT INTO eco_impact_logs
                (user_id, action_type, quantity, verified,
                 description, activity_date, verification_status, proof_image)
                VALUES (?, ?, ?, 0, ?, ?, 'pending', ?)"
            );

            if ($stmt) {
                $stmt->bind_param(
                    "isdsss",
                    $userId,
                    $actionType,
                    $quantity,
                    $description,
                    $activityDate,
                    $proofPath
                );

                if ($stmt->execute()) {
                    header("Location: impact.php?submitted=1");
                    exit;
                } else {
                    $notice = "Could not save your activity. Please check the database columns.";
                    $noticeType = "danger";

                    if ($proofPath && is_file(__DIR__ . "/" . $proofPath)) {
                        unlink(__DIR__ . "/" . $proofPath);
                    }
                }

                $stmt->close();
            } else {
                $notice = "Could not prepare the activity submission.";
                $noticeType = "danger";
            }
        } elseif ($notice === "") {
            $notice = "Evidence upload failed. Please try again.";
            $noticeType = "danger";
        }
    }
}

if (isset($_GET["submitted"])) {
    $notice = "Activity submitted successfully! It is waiting for verification.";
    $noticeType = "success";
}

/* -------------------------------------------------
   Load student
------------------------------------------------- */
$stmt = $conn->prepare(
    "SELECT full_name, username, total_xp, level
     FROM users WHERE id = ? LIMIT 1"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    session_destroy();
    header("Location: index.php");
    exit;
}

$firstName = explode(" ", trim($user["full_name"]))[0];

/* -------------------------------------------------
   Impact totals: verified activities only
------------------------------------------------- */
$totals = array_fill_keys(array_keys($activities), 0.0);

$stmt = $conn->prepare(
    "SELECT action_type, SUM(quantity) AS total
     FROM eco_impact_logs
     WHERE user_id = ? AND verified = 1
     GROUP BY action_type"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    if (isset($totals[$row["action_type"]])) {
        $totals[$row["action_type"]] = (float)$row["total"];
    }
}
$stmt->close();

/* Status totals */
$statusCounts = ["pending" => 0, "verified" => 0, "rejected" => 0];

$stmt = $conn->prepare(
    "SELECT verification_status, COUNT(*) AS total
     FROM eco_impact_logs
     WHERE user_id = ?
     GROUP BY verification_status"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    if (isset($statusCounts[$row["verification_status"]])) {
        $statusCounts[$row["verification_status"]] = (int)$row["total"];
    }
}
$stmt->close();

/* -------------------------------------------------
   Filters and pagination
------------------------------------------------- */
$filterType = $_GET["type"] ?? "all";
$filterStatus = $_GET["status"] ?? "all";
$page = max(1, (int)($_GET["page"] ?? 1));
$perPage = 8;

if ($filterType !== "all" && !isset($activities[$filterType])) {
    $filterType = "all";
}

if (!in_array($filterStatus, ["all", "pending", "verified", "rejected"], true)) {
    $filterStatus = "all";
}

$where = "user_id = ?";
$types = "i";
$params = [$userId];

if ($filterType !== "all") {
    $where .= " AND action_type = ?";
    $types .= "s";
    $params[] = $filterType;
}

if ($filterStatus !== "all") {
    $where .= " AND verification_status = ?";
    $types .= "s";
    $params[] = $filterStatus;
}

$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total FROM eco_impact_logs WHERE $where"
);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$totalRecords = (int)$stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

$totalPages = max(1, (int)ceil($totalRecords / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $conn->prepare(
    
"SELECT id, action_type, quantity, description, activity_date,
        verified, verification_status, proof_image, created_at
 FROM eco_impact_logs
 WHERE $where
 ORDER BY created_at DESC, id DESC
 LIMIT ? OFFSET ?"

);

$historyTypes = $types . "ii";
$historyParams = array_merge($params, [$perPage, $offset]);
$stmt->bind_param($historyTypes, ...$historyParams);
$stmt->execute();
$history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Monthly verified activity chart */
$chartLabels = [];
$chartValues = [];

$stmt = $conn->prepare(
    "SELECT DATE_FORMAT(activity_date, '%Y-%m') AS month_key,
            COUNT(*) AS total
     FROM eco_impact_logs
     WHERE user_id = ? AND verified = 1
       AND activity_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
     GROUP BY month_key
     ORDER BY month_key"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

$monthlyData = [];
while ($row = $result->fetch_assoc()) {
    $monthlyData[$row["month_key"]] = (int)$row["total"];
}
$stmt->close();

for ($i = 5; $i >= 0; $i--) {
    $month = date("Y-m", strtotime("-$i months"));
    $chartLabels[] = date("M Y", strtotime($month . "-01"));
    $chartValues[] = $monthlyData[$month] ?? 0;
}

/* A simple goal: five verified actions this month */
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM eco_impact_logs
     WHERE user_id = ? AND verified = 1
       AND activity_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
       AND activity_date <= CURDATE()"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$monthlyVerified = (int)$stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

$goal = 5;
$goalPercent = min(100, (int)round($monthlyVerified / $goal * 100));

/* Total is a motivational score, not a scientific carbon calculation */
$impactScore = (int)(
    $totals["tree_planted"] * 10 +
    $totals["waste_recycled"] * 2 +
    $totals["water_saved"] / 100 +
    $totals["energy_saved"] * 2 +
    $totals["cleanup"] * 5
);
$impactScore = max(0, $impactScore);

$formatNumber = function ($n) {
    return number_format((float)$n, 1);
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Eco Impact | EcoQuest</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --forest:#124c36;
    --green:#218653;
    --mint:#e6f7eb;
    --ink:#19352a;
    --muted:#748579;
    --paper:#f4f8f5;
}
* { box-sizing:border-box; }
body {
    margin:0;
    background:var(--paper);
    color:var(--ink);
    font-family:'DM Sans',sans-serif;
}
h1,h2,h3,h4,h5,.brand { font-family:'Manrope',sans-serif; }
a { text-decoration:none; }
.sidebar {
    position:fixed;
    inset:0 auto 0 0;
    width:255px;
    background:linear-gradient(175deg,#103e2c,#15563a 65%,#1a7047);
    color:#fff;
    padding:24px 16px;
    z-index:1050;
    overflow-y:auto;
    transition:transform .3s ease;
}
.brand {
    display:flex;
    align-items:center;
    gap:12px;
    color:#fff;
    font-size:22px;
    font-weight:800;
    padding:0 10px 26px;
}
.brand-icon {
    width:44px;height:44px;
    display:grid;place-items:center;
    border-radius:15px;
    background:#ffffff20;
    border:1px solid #ffffff2b;
    font-size:25px;
}
.nav-label {
    color:#b5d7c1;
    font-size:10px;
    font-weight:800;
    letter-spacing:1.8px;
    padding:13px 12px 8px;
}
.side-link {
    display:flex;align-items:center;gap:12px;
    color:#e0eee5;
    border-radius:12px;
    padding:12px 13px;
    margin:3px 0;
    font-weight:600;
    font-size:13px;
    transition:.2s;
}
.side-link i { font-size:17px;width:22px;text-align:center; }
.side-link:hover,.side-link.active {
    color:#fff;
    background:#ffffff1b;
    transform:translateX(3px);
}
.side-link.active { box-shadow:inset 3px 0 #a9f2b6; }
.sidebar-bottom {
    margin-top:30px;padding:16px;
    border:1px solid #ffffff26;
    background:#ffffff0c;
    border-radius:16px;
    font-size:12px;
}
.main { margin-left:255px;min-height:100vh; }
.topbar {
    height:75px;
    background:#ffffffed;
    border-bottom:1px solid #e7eee8;
    display:flex;align-items:center;justify-content:space-between;
    padding:0 34px;
    position:sticky;top:0;z-index:100;
    backdrop-filter:blur(12px);
}
.content { max-width:1500px;margin:auto;padding:28px 34px 48px; }
.eyebrow {
    font-size:11px;text-transform:uppercase;letter-spacing:1.7px;
    font-weight:800;color:#b8e6c4;
}
.hero {
    position:relative;
    overflow:hidden;
    border-radius:25px;
    padding:42px;
    color:white;
    background:
        linear-gradient(90deg,rgba(8,45,29,.93),rgba(10,65,39,.76),rgba(13,67,42,.24)),
        url('https://images.unsplash.com/photo-1448375240586-882707db888b?auto=format&fit=crop&w=1800&q=85') center/cover;
    box-shadow:0 18px 50px #174e3021;
    animation:rise .7s ease both;
}
.hero:after {
    content:"";position:absolute;
    width:250px;height:250px;border:1px solid #ffffff25;
    border-radius:50%;right:4%;top:-90px;
    box-shadow:0 0 0 30px #ffffff08,0 0 0 60px #ffffff06;
    pointer-events:none;
}
.hero-content { position:relative;z-index:1;max-width:700px; }
.hero h1 { font-size:clamp(29px,3.2vw,45px);font-weight:800;line-height:1.18;margin:12px 0; }
.hero p { color:#e1f1e6;max-width:580px;line-height:1.8; }
.pill {
    display:inline-flex;align-items:center;gap:7px;
    border:1px solid #ffffff46;background:#ffffff16;
    border-radius:30px;padding:8px 13px;font-size:11px;font-weight:700;
}
.btn-eco {
    background:#b9f3c7;color:#154b30;border:0;
    border-radius:12px;padding:12px 18px;font-weight:800;
    transition:.25s;
}
.btn-eco:hover { background:white;color:#154b30;transform:translateY(-2px); }
.btn-outline-eco {
    color:white;border:1px solid #ffffff65;border-radius:12px;
    padding:11px 17px;font-weight:700;
}
.btn-outline-eco:hover { background:#ffffff20;color:white; }
.section-heading {
    display:flex;align-items:end;justify-content:space-between;
    gap:12px;margin:32px 0 16px;
}
.section-heading h2 { font-size:20px;font-weight:800;margin:0; }
.section-heading p { margin:5px 0 0;color:var(--muted);font-size:12px; }
.impact-card {
    border:1px solid #e9f0ea;background:#fff;border-radius:20px;
    padding:21px;position:relative;overflow:hidden;
    height:100%;transition:transform .25s,box-shadow .25s;
    animation:rise .6s ease both;
}
.impact-card:hover {
    transform:translateY(-6px);
    box-shadow:0 18px 38px #183f2812;
}
.impact-card:after {
    content:"";position:absolute;right:-28px;top:-32px;
    width:100px;height:100px;border-radius:50%;
    background:var(--tint);opacity:.7;
}
.impact-icon {
    width:50px;height:50px;border-radius:16px;
    display:grid;place-items:center;
    background:var(--tint);color:var(--accent);font-size:23px;
    position:relative;z-index:1;
}
.impact-label { font-size:12px;font-weight:700;color:#6c7e72;margin-top:17px; }
.impact-number { font-size:29px;font-weight:800;letter-spacing:-1px;margin-top:5px; }
.impact-unit { color:#8b9b90;font-size:11px;font-weight:600; }
.score-card {
    border-radius:22px;padding:25px;
    background:linear-gradient(140deg,#174e35,#267d4c);
    color:white;height:100%;position:relative;overflow:hidden;
}
.score-card:after {
    content:"🌿";position:absolute;right:5px;bottom:-35px;
    font-size:115px;opacity:.11;transform:rotate(-20deg);
}
.score-number { font-size:48px;font-weight:800;line-height:1.2; }
.soft-card {
    border:1px solid #e8efe9;background:white;border-radius:20px;
    padding:24px;height:100%;box-shadow:0 4px 18px #173e2805;
}
.progress { height:9px;background:#e9f0ea;border-radius:20px; }
.progress-bar { border-radius:20px;transition:width 1s ease; }
.chart-wrap { height:260px;position:relative; }
.form-control,.form-select {
    border:1px solid #dfe9e1;border-radius:11px;padding:11px 12px;
    font-size:13px;
}
.form-control:focus,.form-select:focus {
    border-color:#52ad72;box-shadow:0 0 0 .2rem #21865318;
}
.btn-primary-eco {
    background:#1c7746;color:white;border:0;border-radius:11px;
    padding:12px 17px;font-weight:700;
}
.btn-primary-eco:hover { background:#135b35;color:white; }
.activity-row {
    display:flex;gap:13px;align-items:flex-start;
    padding:17px 0;border-bottom:1px solid #edf1ed;
}
.activity-row:last-child { border-bottom:0; }
.activity-symbol {
    flex:0 0 43px;width:43px;height:43px;border-radius:14px;
    display:grid;place-items:center;background:#edf8ef;font-size:20px;
}
.status {
    display:inline-flex;padding:5px 9px;border-radius:30px;
    font-size:10px;font-weight:800;text-transform:capitalize;
}
.status-verified { background:#e2f7e9;color:#1c7944; }
.status-pending { background:#fff4d8;color:#96680d; }
.status-rejected { background:#fde8e8;color:#b33b3b; }
.empty {
    padding:28px;text-align:center;border:1px dashed #dbe8de;
    border-radius:15px;color:#829286;font-size:13px;
}
.empty i { display:block;font-size:28px;color:#76b788;margin-bottom:8px; }
.table { --bs-table-bg:transparent; }
.table th {
    color:#839187;font-size:10px;letter-spacing:.7px;
    text-transform:uppercase;font-weight:800;border-bottom-color:#edf1ed;
    padding:13px 10px;
}
.table td { font-size:12px;padding:14px 10px;border-bottom-color:#edf1ed;vertical-align:middle; }
.badge-soft { background:#e8f7eb;color:#26784a; }
.footer { text-align:center;color:#8b9b90;font-size:11px;padding:30px 0 5px; }
.mobile-menu { display:none; }
@keyframes rise {
    from { opacity:0;transform:translateY(15px); }
    to { opacity:1;transform:translateY(0); }
}
@keyframes float {
    0%,100% { transform:translateY(0); }
    50% { transform:translateY(-5px); }
}
.floating { animation:float 4s ease-in-out infinite; }
@media(max-width:1100px) {
    .sidebar { transform:translateX(-100%); }
    .sidebar.open { transform:translateX(0); }
    .main { margin-left:0; }
    .mobile-menu { display:inline-flex; }
    .topbar { padding:0 20px; }
    .content { padding:22px 20px 35px; }
}
@media(max-width:576px) {
    .hero { padding:27px 22px;border-radius:20px; }
    .hero h1 { font-size:29px; }
    .content { padding:18px 14px 30px; }
    .topbar { padding:0 14px;height:65px; }
    .impact-card { padding:17px; }
    .impact-number { font-size:25px; }
}
@media(prefers-reduced-motion:reduce) {
    *,*::before,*::after { animation:none!important;transition:none!important;scroll-behavior:auto!important; }
}
</style>
</head>

<body>

<aside class="sidebar" id="sidebar">
    <a href="dashboard.php" class="brand">
        <span class="brand-icon">🌿</span>
        <span>EcoQuest<small style="display:block;font-size:9px;letter-spacing:1.8px;color:#b8ddc3;font-weight:600">LEARN • ACT • GROW</small></span>
    </a>

    <div class="nav-label">STUDENT WORKSPACE</div>
    <a class="side-link" href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
    <a class="side-link" href="learning.php"><i class="bi bi-book-half"></i> Learning Hub</a>
    <a class="side-link" href="missions.php"><i class="bi bi-bullseye"></i> Eco Missions</a>
    <a class="side-link" href="quiz.php"><i class="bi bi-patch-question-fill"></i> Quizzes</a>
    <a class="side-link" href="games.php"><i class="bi bi-controller"></i> Green Games</a>

    <div class="nav-label mt-3">MY PROGRESS</div>
    <a class="side-link" href="dashboard.php#badges"><i class="bi bi-award-fill"></i> My Badges</a>
    <a class="side-link active" href="impact.php"><i class="bi bi-globe-asia-australia"></i> My Eco Impact</a>
    <a class="side-link" href="dashboard.php#leaderboard"><i class="bi bi-trophy-fill"></i> Leaderboard</a>
    <a class="side-link" href="dashboard.php#notifications"><i class="bi bi-bell-fill"></i> Notifications</a>

    <?php if (in_array($user["role"] ?? "", ["admin", "teacher"], true)): ?>
        <div class="nav-label mt-3">MANAGEMENT</div>
        <a class="side-link" href="admin_dashboard.php"><i class="bi bi-shield-check"></i> Admin / Teacher Panel</a>
    <?php endif; ?>

    <div class="sidebar-bottom">
        <div class="d-flex align-items-center gap-2 mb-2">
            <i class="bi bi-patch-check-fill text-success fs-5"></i>
            <strong>Every action counts</strong>
        </div>
        <div style="color:#c3dfcb;line-height:1.7">Record your green actions and build a more sustainable future.</div>
    </div>

    <a class="side-link mt-3" href="logout.php"><i class="bi bi-box-arrow-left"></i> Sign Out</a>
</aside>

<div class="main">
    <header class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-light border mobile-menu" id="menuToggle" aria-label="Open menu">
                <i class="bi bi-list fs-5"></i>
            </button>
            <div>
                <div class="fw-bold" style="font-size:14px">My Eco Impact</div>
                <div class="text-secondary" style="font-size:11px">Environmental progress & action tracker</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="d-none d-sm-inline text-secondary" style="font-size:12px">
                <i class="bi bi-calendar3 me-1"></i><?= e(date("d M Y")) ?>
            </span>
            <div class="rounded-circle d-grid place-items-center text-white fw-bold"
                 style="width:40px;height:40px;background:linear-gradient(135deg,#218653,#82c99a)">
                <?= e(strtoupper(substr($firstName, 0, 1))) ?>
            </div>
        </div>
    </header>

    <main class="content">

        <?php if ($notice !== ""): ?>
            <div class="alert alert-<?= e($noticeType) ?> alert-dismissible fade show rounded-4" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?= e($notice) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- HERO -->
        <section class="hero">
            <div class="hero-content">
                <div class="pill"><i class="bi bi-globe-asia-australia"></i> YOUR PERSONAL PLANET REPORT</div>
                <h1>Small actions.<br>A <span style="color:#b9f3c7">greener tomorrow.</span></h1>
                <p>
                    Hello, <?= e($firstName) ?>! Explore your environmental journey,
                    record your green activities, and see the difference your actions make.
                </p>
                <div class="d-flex flex-wrap gap-2 mt-4">
                    <a href="#recordActivity" class="btn btn-eco">
                        <i class="bi bi-plus-circle me-2"></i>Record Eco Activity
                    </a>
                    <a href="#impactHistory" class="btn btn-outline-eco">
                        <i class="bi bi-clock-history me-2"></i>View My History
                    </a>
                </div>
            </div>
        </section>

        <!-- OVERVIEW -->
        <div class="section-heading">
            <div>
                <h2>Your verified impact</h2>
                <p>Only activities verified by your institution count toward these totals.</p>
            </div>
            <span class="badge rounded-pill badge-soft px-3 py-2">
                <i class="bi bi-patch-check-fill me-1"></i>Verified records
            </span>
        </div>

        <div class="row g-3">
            <?php
            $cards = [
                ["tree_planted", "bi-tree-fill", "Trees Planted", "Trees", "#16864a", "#e4f6e9"],
                ["waste_recycled", "bi-recycle", "Waste Recycled", "kg", "#2386c8", "#e5f3ff"],
                ["water_saved", "bi-droplet-fill", "Water Saved", "Litres", "#3976ed", "#e9efff"],
                ["energy_saved", "bi-lightning-charge-fill", "Energy Saved", "kWh", "#d49a14", "#fff5d9"],
                ["cleanup", "bi-stars", "Clean-up Activities", "Activities", "#8b5bd5", "#f1eaff"]
            ];
            foreach ($cards as $i => $card):
            ?>
                <div class="col-6 col-lg">
                    <div class="impact-card" style="--accent:<?= e($card[4]) ?>;--tint:<?= e($card[5]) ?>;animation-delay:<?= $i * 70 ?>ms">
                        <div class="impact-icon"><i class="bi <?= e($card[1]) ?>"></i></div>
                        <div class="impact-label"><?= e($card[2]) ?></div>
                        <div class="impact-number count-up" data-value="<?= e($formatNumber($totals[$card[0]])) ?>">0</div>
                        <div class="impact-unit"><?= e($card[3]) ?> verified</div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- SCORE + MONTHLY GOAL -->
        <div class="section-heading">
            <div>
                <h2>Your progress at a glance</h2>
                <p>Keep taking meaningful steps for the environment.</p>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-5">
                <div class="score-card">
                    <div class="eyebrow">ECO IMPACT SCORE</div>
                    <div class="score-number mt-2">
                        <span class="count-up" data-value="<?= $impactScore ?>">0</span>
                        <span style="font-size:15px;color:#c7e8d1">points</span>
                    </div>
                    <p class="mb-4 mt-2" style="color:#d6e9dc;font-size:12px;line-height:1.8;max-width:360px">
                        A motivational score based on your verified activities. It is not a measurement of carbon emissions avoided.
                    </p>
                    <div class="d-flex align-items-center justify-content-between mb-2" style="font-size:12px">
                        <span><i class="bi bi-lightning-charge-fill me-1"></i>Monthly activity goal</span>
                        <strong><?= $monthlyVerified ?>/<?= $goal ?></strong>
                    </div>
                    <div class="progress" style="background:#ffffff30">
                        <div class="progress-bar" role="progressbar" style="width:<?= $goalPercent ?>%;background:#b9f3c7"
                             aria-valuenow="<?= $goalPercent ?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <div class="mt-2" style="font-size:11px;color:#c7e8d1">
                        <?= $goalPercent >= 100 ? "Monthly goal achieved! Keep growing 🌱" : ($goal - $monthlyVerified) . " more verified activities to reach your goal." ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="soft-card">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h5 class="fw-bold mb-1" style="font-size:16px">Your activity trend</h5>
                            <p class="text-secondary mb-0" style="font-size:12px">Verified activities over the last six months</p>
                        </div>
                        <span class="badge rounded-pill badge-soft">6 months</span>
                    </div>
                    <div class="chart-wrap">
                        <canvas id="impactChart" aria-label="Verified activities by month" role="img"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- ACTIVITY FORM -->
        <div class="section-heading" id="recordActivity">
            <div>
                <h2>Record a green action</h2>
                <p>Tell us what you did. Your activity will be reviewed before it counts as verified impact.</p>
            </div>
        </div>

        <div class="soft-card">
            <div class="row g-4 align-items-start">
                <div class="col-lg-4">
                    <div class="rounded-4 p-4 h-100" style="background:linear-gradient(145deg,#e8f7ec,#f6fbf6)">
                        <div class="floating" style="font-size:46px">🌎</div>
                        <h4 class="fw-bold mt-3" style="font-size:19px">Your actions matter</h4>
                        <p class="text-secondary mb-0" style="font-size:13px;line-height:1.8">
                            Record real activities accurately. Your teacher or administrator can review your submission and verify it.
                        </p>
                        <div class="mt-4 d-flex flex-column gap-2" style="font-size:12px">
                            <div><i class="bi bi-check-circle-fill text-success me-2"></i>Choose your activity type</div>
                            <div><i class="bi bi-check-circle-fill text-success me-2"></i>Enter a quantity and date</div>
                            <div><i class="bi bi-check-circle-fill text-success me-2"></i>Optionally attach evidence</div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <form method="POST" enctype="multipart/form-data" id="impactForm">
                        <input type="hidden" name="form_action" value="submit_activity">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold" style="font-size:12px">Activity category *</label>
                                <select name="action_type" id="actionType" class="form-select" required>
                                    <option value="">Select activity</option>
                                    <?php foreach ($activities as $key => $item): ?>
                                        <option value="<?= e($key) ?>"><?= e($item[1] . " " . $item[0]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold" style="font-size:12px">Quantity *</label>
                                <div class="input-group">
                                    <input type="number" class="form-control" name="quantity"
                                           min="0.1" max="1000000" step="0.1" placeholder="Enter quantity" required>
                                    <span class="input-group-text" id="unitLabel" style="font-size:12px">Units</span>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold" style="font-size:12px">Activity date *</label>
                                <input type="date" class="form-control" name="activity_date"
                                       max="<?= e(date("Y-m-d")) ?>" value="<?= e(date("Y-m-d")) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold" style="font-size:12px">Evidence image (optional)</label>
                                <input type="file" class="form-control" name="proof_image"
                                       id="proofImage" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                                <div class="form-text">JPG, PNG, or WebP · Max 3 MB</div>
                            </div>

                            <div class="col-12" id="imagePreviewWrap" style="display:none">
                                <img id="imagePreview" src="" alt="Evidence preview"
                                     style="max-height:180px;max-width:100%;border-radius:12px;border:1px solid #e2eae3">
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold" style="font-size:12px">Description</label>
                                <textarea class="form-control" name="description" rows="3" maxlength="2000"
                                          placeholder="Describe what you did, where it happened, or what you learned..."></textarea>
                            </div>

                            <div class="col-12">
                                <div class="alert mb-0 rounded-3" style="background:#fff7df;color:#80611a;border:1px solid #f6e7b9;font-size:12px">
                                    <i class="bi bi-info-circle-fill me-2"></i>
                                    Submit only genuine activities. Your entry remains pending until it is reviewed.
                                </div>
                            </div>

                            <div class="col-12 d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <span class="text-secondary" style="font-size:11px">
                                    <i class="bi bi-shield-lock me-1"></i>Linked to your student account
                                </span>
                                <button type="submit" class="btn-primary-eco" id="submitBtn">
                                    <i class="bi bi-send-fill me-2"></i>Submit for Verification
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- STATUS SUMMARY -->
        <div class="section-heading">
            <div>
                <h2>Submission status</h2>
                <p>Track the review status of your activity records.</p>
            </div>
        </div>

        <div class="row g-3">
            <?php
            $statusCards = [
                ["pending", "bi-hourglass-split", "Awaiting Review", "#a97713", "#fff5db"],
                ["verified", "bi-patch-check-fill", "Verified Activities", "#218653", "#e4f6e9"],
                ["rejected", "bi-exclamation-circle-fill", "Needs Attention", "#bd4c4c", "#fdeaea"]
            ];
            foreach ($statusCards as $sc):
            ?>
                <div class="col-md-4">
                    <a href="impact.php?status=<?= e($sc[0]) ?>#impactHistory" class="text-reset">
                        <div class="impact-card" style="--accent:<?= e($sc[3]) ?>;--tint:<?= e($sc[4]) ?>">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="impact-label mt-0"><?= e($sc[2]) ?></div>
                                    <div class="impact-number"><?= (int)$statusCounts[$sc[0]] ?></div>
                                </div>
                                <div class="impact-icon"><i class="bi <?= e($sc[1]) ?>"></i></div>
                            </div>
                            <div class="mt-3 text-secondary" style="font-size:11px">View matching submissions <i class="bi bi-arrow-right ms-1"></i></div>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- HISTORY -->
        <div class="section-heading" id="impactHistory">
            <div>
                <h2>My activity history</h2>
                <p>Your recent environmental contributions and their verification status.</p>
            </div>
        </div>

        <div class="soft-card">
            <form method="GET" action="impact.php" class="row g-2 align-items-end mb-4">
                <div class="col-md-5">
                    <label class="form-label fw-bold" style="font-size:11px">Activity type</label>
                    <select name="type" class="form-select">
                        <option value="all">All activities</option>
                        <?php foreach ($activities as $key => $item): ?>
                            <option value="<?= e($key) ?>" <?= $filterType === $key ? "selected" : "" ?>>
                                <?= e($item[0]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold" style="font-size:11px">Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (["all"=>"All statuses","pending"=>"Pending","verified"=>"Verified","rejected"=>"Rejected"] as $key=>$label): ?>
                            <option value="<?= e($key) ?>" <?= $filterStatus === $key ? "selected" : "" ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn-primary-eco flex-grow-1" type="submit">
                        <i class="bi bi-funnel me-1"></i>Filter
                    </button>
                    <a href="impact.php#impactHistory" class="btn btn-light border" title="Clear filters">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>
            </form>

            <?php if (!$history): ?>
                <div class="empty">
                    <i class="bi bi-clipboard2-heart"></i>
                    <strong class="d-block text-dark mb-1">Your journey starts here!</strong>
                    No activities match these filters. Record your first eco action above.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Activity</th>
                                <th>Date</th>
                                <th>Quantity</th>
                                <th>Status</th>
                                <th>Evidence</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($history as $item):
                            $key = $item["action_type"];
                            $meta = $activities[$key] ?? ["Unknown activity", "🌱", "Units", "#777"];
                            $status = $item["verification_status"] ?? ((int)$item["verified"] === 1 ? "verified" : "pending");
                        ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="activity-symbol"><?= e($meta[1]) ?></div>
                                        <div>
                                            <div class="fw-bold" style="font-size:12px"><?= e($meta[0]) ?></div>
                                            <?php if (!empty($item["description"])): ?>
                                                <div class="text-secondary mt-1" style="font-size:10px;max-width:260px">
                                                    <?= e($item["description"]) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><?= e($item["activity_date"] ?: date("Y-m-d", strtotime($item["created_at"]))) ?></td>
                                <td class="fw-bold"><?= e($formatNumber($item["quantity"])) ?> <span class="text-secondary fw-normal"><?= e($meta[2]) ?></span></td>
                                <td><span class="status status-<?= e($status) ?>"><?= e($status) ?></span></td>
                                <td>
                                    <?php if (!empty($item["proof_image"])): ?>
                                        <a href="<?= e($item["proof_image"]) ?>" target="_blank" rel="noopener noreferrer"
                                           class="btn btn-sm btn-light border" aria-label="Open evidence image">
                                            <i class="bi bi-image"></i> View
                                        </a>
                                    <?php else: ?>
                                        <span class="text-secondary">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                    <span class="text-secondary" style="font-size:11px">
                        Showing <?= count($history) ?> of <?= $totalRecords ?> record(s)
                    </span>
                    <nav aria-label="Activity history pages">
                        <ul class="pagination pagination-sm mb-0">
                            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                <li class="page-item <?= $p === $page ? "active" : "" ?>">
                                    <a class="page-link"
                                       href="?type=<?= urlencode($filterType) ?>&status=<?= urlencode($filterStatus) ?>&page=<?= $p ?>#impactHistory">
                                        <?= $p ?>
                                    </a>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>

        <div class="footer">
            <div class="fs-5 mb-2">🌱</div>
            <strong>EcoQuest</strong> · Environmental Education & Action Portal
            <div class="mt-1">Learn responsibly. Act locally. Grow sustainably.</div>
        </div>

    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
/* Mobile sidebar */
const sidebar = document.getElementById('sidebar');
document.getElementById('menuToggle')?.addEventListener('click', () => {
    sidebar.classList.toggle('open');
});
document.addEventListener('click', event => {
    if (window.innerWidth <= 1100 &&
        sidebar.classList.contains('open') &&
        !sidebar.contains(event.target) &&
        !event.target.closest('#menuToggle')) {
        sidebar.classList.remove('open');
    }
});

/* Animated statistic count-up */
const counters = document.querySelectorAll('.count-up');
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

counters.forEach(el => {
    const target = Number(el.dataset.value || 0);
    if (reducedMotion) {
        el.textContent = target.toLocaleString('en-IN', {maximumFractionDigits: 1});
        return;
    }

    const duration = 1000;
    const start = performance.now();

    function animate(now) {
        const progress = Math.min((now - start) / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        const value = target * eased;

        el.textContent = value.toLocaleString('en-IN', {
            maximumFractionDigits: 1
        });

        if (progress < 1) requestAnimationFrame(animate);
    }

    requestAnimationFrame(animate);
});

/* Update quantity units based on activity type */
const activityType = document.getElementById('actionType');
const unitLabel = document.getElementById('unitLabel');
const unitMap = {
    tree_planted: 'Trees',
    waste_recycled: 'kg',
    water_saved: 'Litres',
    energy_saved: 'kWh',
    cleanup: 'Activities'
};

activityType?.addEventListener('change', () => {
    unitLabel.textContent = unitMap[activityType.value] || 'Units';
});

/* Evidence preview and client-side size check */
const proofInput = document.getElementById('proofImage');
proofInput?.addEventListener('change', () => {
    const file = proofInput.files[0];
    const previewWrap = document.getElementById('imagePreviewWrap');
    const preview = document.getElementById('imagePreview');

    if (!file) {
        previewWrap.style.display = 'none';
        preview.removeAttribute('src');
        return;
    }

    const validTypes = ['image/jpeg', 'image/png', 'image/webp'];

    if (!validTypes.includes(file.type) || file.size > 3 * 1024 * 1024) {
        alert('Choose a JPG, PNG, or WebP image smaller than 3 MB.');
        proofInput.value = '';
        previewWrap.style.display = 'none';
        preview.removeAttribute('src');
        return;
    }

    preview.src = URL.createObjectURL(file);
    previewWrap.style.display = 'block';
});

/* Prevent accidental double submissions */
document.getElementById('impactForm')?.addEventListener('submit', () => {
    const button = document.getElementById('submitBtn');
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Submitting...';
});

/* Monthly activity chart */
const chartCanvas = document.getElementById('impactChart');

if (chartCanvas && typeof Chart !== 'undefined') {
    const labels = <?= json_encode($chartLabels) ?>;
    const values = <?= json_encode($chartValues) ?>;

    const context = chartCanvas.getContext('2d');
    const gradient = context.createLinearGradient(0, 0, 0, 260);
    gradient.addColorStop(0, 'rgba(33,134,83,0.28)');
    gradient.addColorStop(1, 'rgba(33,134,83,0.01)');

    new Chart(chartCanvas, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Verified activities',
                data: values,
                fill: true,
                backgroundColor: gradient,
                borderColor: '#218653',
                borderWidth: 3,
                tension: 0.38,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: '#218653',
                pointBorderWidth: 3,
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {display: false},
                tooltip: {
                    backgroundColor: '#173f2c',
                    padding: 12,
                    displayColors: false
                }
            },
            scales: {
                x: {
                    grid: {display: false},
                    ticks: {color: '#829187', font: {size: 10}}
                },
                y: {
                    beginAtZero: true,
                    ticks: {precision: 0, color: '#829187', font: {size: 10}},
                    grid: {color: '#edf2ee'}
                }
            }
        }
    });
}
</script>
</body>
</html>
