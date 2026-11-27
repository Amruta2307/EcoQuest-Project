
<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    exit('Database connection error. Check db.php and ensure your MySQLi connection variable is $conn.');
}
$conn->set_charset('utf8mb4');

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$studentName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Eco Explorer';

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function respond($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/* Create a separate table for real arcade-game results. */
$sql = "CREATE TABLE IF NOT EXISTS ecoquest_arcade_scores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    game_key VARCHAR(40) NOT NULL,
    score INT NOT NULL DEFAULT 0,
    level_reached INT NOT NULL DEFAULT 1,
    duration_seconds INT NOT NULL DEFAULT 1,
    xp_earned INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_arcade_user (user_id),
    INDEX idx_arcade_score (score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if (!$conn->query($sql)) {
    exit('Unable to create arcade scores table: ' . h($conn->error));
}

if (empty($_SESSION['ecoquest_arcade_csrf'])) {
    $_SESSION['ecoquest_arcade_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['ecoquest_arcade_csrf'];

/* Save completed games through a validated POST request. */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'save_game') {

    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        respond(['ok' => false, 'message' => 'Session expired. Refresh the page.'], 403);
    }

    $allowed = [
        'waste_catcher',
        'eco_runner',
        'water_guardian',
        'bee_rescue'
    ];

    $game = (string)($_POST['game_key'] ?? '');
    $score = filter_var($_POST['score'] ?? null, FILTER_VALIDATE_INT);
    $level = filter_var($_POST['level_reached'] ?? null, FILTER_VALIDATE_INT);
    $duration = filter_var($_POST['duration_seconds'] ?? null, FILTER_VALIDATE_INT);

    if (!in_array($game, $allowed, true)
        || $score === false || $score < 0 || $score > 100000
        || $level === false || $level < 1 || $level > 10
        || $duration === false || $duration < 1 || $duration > 3600) {
        respond(['ok' => false, 'message' => 'Invalid game result.'], 422);
    }

    /* XP reward is capped per round. */
    $xp = min(100, max(5, (int)floor($score / 10) + (($level - 1) * 3)));

    $stmt = $conn->prepare(
        "INSERT INTO ecoquest_arcade_scores
        (user_id, game_key, score, level_reached, duration_seconds, xp_earned)
        VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        respond(['ok' => false, 'message' => 'Could not prepare score saving.'], 500);
    }

    $stmt->bind_param('isiiii', $userId, $game, $score, $level, $duration, $xp);

    if (!$stmt->execute()) {
        $stmt->close();
        respond(['ok' => false, 'message' => 'Could not save your score.'], 500);
    }
    $stmt->close();

    /* Update the existing EcoQuest XP account. */
    $update = $conn->prepare(
        "UPDATE users
         SET total_xp = COALESCE(total_xp, 0) + ?,
             level = FLOOR((COALESCE(total_xp, 0) + ?) / 100) + 1
         WHERE id = ?"
    );

    if ($update) {
        $update->bind_param('iii', $xp, $xp, $userId);
        $update->execute();
        $update->close();
    }

    respond([
        'ok' => true,
        'xp' => $xp,
        'message' => 'Game score saved successfully!'
    ]);
}

/* Player information. */
$totalXp = 0;
$userLevel = 1;

$stmt = $conn->prepare(
    "SELECT total_xp, level FROM users WHERE id = ? LIMIT 1"
);
if ($stmt) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $totalXp = (int)($row['total_xp'] ?? 0);
        $userLevel = (int)($row['level'] ?? 1);
    }
    $stmt->close();
}

$gamesPlayed = 0;
$bestScore = 0;

$stmt = $conn->prepare(
    "SELECT COUNT(*) AS played, COALESCE(MAX(score),0) AS best
     FROM ecoquest_arcade_scores WHERE user_id = ?"
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$gamesPlayed = (int)$stats['played'];
$bestScore = (int)$stats['best'];
$stmt->close();

/* Recent games. */
$recent = [];
$stmt = $conn->prepare(
    "SELECT game_key, score, level_reached, xp_earned, created_at
     FROM ecoquest_arcade_scores
     WHERE user_id = ?
     ORDER BY created_at DESC LIMIT 6"
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $recent[] = $r;
}
$stmt->close();

/* Leaderboard: highest single-game score per player. */
$leaders = [];
$res = $conn->query(
    "SELECT user_id, MAX(score) AS best_score
     FROM ecoquest_arcade_scores
     GROUP BY user_id
     ORDER BY best_score DESC LIMIT 5"
);
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $leaders[] = $r;
    }
}

$gameNames = [
    'waste_catcher' => 'Waste Catcher',
    'eco_runner' => 'Eco Runner',
    'water_guardian' => 'Water Guardian',
    'bee_rescue' => 'Bee Rescue'
];
$gameIcons = [
    'waste_catcher' => '♻️',
    'eco_runner' => '🏃',
    'water_guardian' => '💧',
    'bee_rescue' => '🐝'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>EcoQuest Arcade | Play for the Planet</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Outfit:wght@500;600;700;800&display=swap" rel="stylesheet">
<style>
:root {
 --forest:#123e2b;--green:#287b4c;--lime:#c7f27c;
 --cream:#f4f8f1;--muted:#718178;--ink:#193327;
}
*{box-sizing:border-box}
body{margin:0;background:var(--cream);color:var(--ink);font-family:'DM Sans',sans-serif}
h1,h2,h3,.brand{font-family:'Outfit',sans-serif}
a{text-decoration:none}
.navbar{position:sticky;top:0;z-index:30;background:#ffffffed;backdrop-filter:blur(12px);border-bottom:1px solid #e4ece2;padding:12px 0}
.brand{font-size:23px;font-weight:800;color:var(--forest)}
.brand span{color:#459d60}
.brand-icon{display:grid;place-items:center;width:43px;height:43px;border-radius:14px;background:linear-gradient(135deg,#17452f,#4eaa6a);color:white}
.nav-link{font-size:13px;font-weight:700;color:#5c7164}
.page{max-width:1360px;padding:0 24px;margin:auto}
.hero{margin-top:26px;position:relative;overflow:hidden;min-height:335px;padding:45px 48px;border-radius:28px;color:white;background:linear-gradient(100deg,#082e20f5,#155b39db,#175b37a1),url('https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=1800&q=85') center/cover;box-shadow:0 18px 45px #143b2817}
.hero-content{position:relative;z-index:2;max-width:700px}
.eyebrow{display:inline-block;background:#ffffff19;border:1px solid #ffffff30;padding:8px 13px;border-radius:30px;color:#d8ffb6;font-size:11px;letter-spacing:1.3px;font-weight:800}
.hero h1{font-size:clamp(35px,4.6vw,56px);line-height:1.07;font-weight:800;letter-spacing:-1px;margin:20px 0 14px}
.hero h1 span{color:var(--lime)}
.hero p{max-width:590px;color:#dcece0;line-height:1.75;font-size:14px}
.hero-orb{position:absolute;right:9%;bottom:18px;font-size:115px;animation:float 4s ease-in-out infinite}
@keyframes float{50%{transform:translateY(-13px) rotate(4deg)}}
.btn-lime{background:var(--lime);border:0;border-radius:12px;padding:12px 18px;font-weight:800;color:#183e2a}
.btn-lime:hover{background:#dcffad;color:#183e2a}
.btn-glass{border:1px solid #ffffff65;color:white;background:#ffffff10;border-radius:12px;padding:12px 18px;font-weight:700}
.btn-glass:hover{color:white;background:#ffffff24}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin:22px 0 34px}
.stat{background:white;border:1px solid #e5ede3;border-radius:18px;padding:18px;display:flex;align-items:center;gap:13px}
.stat-icon{width:45px;height:45px;border-radius:14px;display:grid;place-items:center;font-size:20px;background:#e3f7e8;color:#287b4c}
.stat small{display:block;color:var(--muted);font-weight:700;font-size:11px}
.stat strong{font-family:'Outfit';font-size:25px}
.section-head{margin:32px 0 17px}
.kicker{font-size:11px;font-weight:800;letter-spacing:1.5px;color:#39844f;text-transform:uppercase}
.section-head h2{font-weight:800;font-size:29px;margin:5px 0}
.sub{color:var(--muted);font-size:13px}
.game-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:17px}
.game-card{background:white;border:1px solid #e2ebe0;border-radius:22px;overflow:hidden;transition:.25s;display:flex;flex-direction:column;box-shadow:0 8px 24px #153c2907}
.game-card:hover{transform:translateY(-5px);box-shadow:0 17px 35px #153c2917}
.art{height:160px;display:grid;place-items:center;position:relative;overflow:hidden}
.art:before{content:"";position:absolute;width:210px;height:210px;border:1px solid #ffffff65;border-radius:50%;box-shadow:0 0 0 28px #ffffff16,0 0 0 56px #ffffff10}
.art span{font-size:76px;z-index:1;filter:drop-shadow(0 12px 10px #23472a25);animation:float 3.5s ease-in-out infinite}
.art label{position:absolute;top:12px;left:12px;background:#ffffffdc;border-radius:20px;padding:6px 9px;font-size:10px;font-weight:800;color:#244d34;z-index:2}
.waste{background:linear-gradient(135deg,#b8efd0,#65b98b)}
.runner{background:linear-gradient(135deg,#d0edff,#87c4ed)}
.water{background:linear-gradient(135deg,#c1f2f3,#64cbd2)}
.bee{background:linear-gradient(135deg,#ffebad,#f5b65b)}
.card-body{padding:18px;display:flex;flex-direction:column;flex:1}
.card-body h3{font-size:19px;font-weight:800}
.card-body p{font-size:12px;color:var(--muted);line-height:1.65;min-height:58px}
.meta{font-size:11px;color:#718178;font-weight:700;display:flex;justify-content:space-between;margin:4px 0 14px}
.play{border:0;border-radius:11px;padding:12px;background:var(--forest);color:white;font-size:12px;font-weight:800;width:100%;margin-top:auto}
.play:hover{background:#2a7c4d}
.lower{display:grid;grid-template-columns:1.2fr .8fr;gap:18px;margin:25px 0 40px}
.panel{background:white;border:1px solid #e5ece3;border-radius:20px;padding:22px}
.panel h3{font-size:20px;font-weight:800}
.panel-note{font-size:12px;color:var(--muted)}
.history,.leader{display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid #edf1eb}
.history:last-child,.leader:last-child{border-bottom:0}
.mini{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:#e7f6e8;font-size:19px}
.hist-title,.leader-name{font-size:12px;font-weight:800}
.hist-date{font-size:10px;color:var(--muted);margin-top:3px}
.hist-score{margin-left:auto;text-align:right;font-weight:800;font-size:13px}
.hist-score small{display:block;color:#38894f}
.rank{display:grid;place-items:center;width:30px;height:30px;border-radius:10px;background:#eff4ec;font-weight:800}
.rank.first{background:#fff0c7}
.leader-score{margin-left:auto;color:#39844f;font-size:12px;font-weight:800}
.empty{text-align:center;padding:22px 0;color:var(--muted);font-size:13px}
footer{text-align:center;padding:20px 0 30px;color:#7c8a80;font-size:12px}
/* Arcade */
.modal-game{position:fixed;inset:0;z-index:1000;display:none;align-items:center;justify-content:center;padding:15px;background:#061e15d9;backdrop-filter:blur(10px)}
.modal-game.open{display:flex}
.window{width:min(100%,1000px);max-height:96vh;overflow:auto;border-radius:22px;background:#f6faf3;box-shadow:0 25px 90px #0005}
.gamebar{display:flex;align-items:center;gap:12px;background:white;padding:13px 17px;border-bottom:1px solid #e6ede4}
.close{width:38px;height:38px;border:0;border-radius:10px;background:#edf2eb}
.game-title{font-family:'Outfit';font-size:17px;font-weight:800}
.game-sub{font-size:10px;color:var(--muted)}
.hud{display:flex;gap:8px;margin-left:auto}
.hud span{background:#edf7eb;border-radius:10px;padding:8px 10px;font-size:12px;font-weight:800;white-space:nowrap}
.stage-wrap{padding:15px}
.stage{position:relative;overflow:hidden;border-radius:16px;background:#b9e8c4}
canvas{display:block;width:100%;height:auto;aspect-ratio:16/7;touch-action:none}
.overlay{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;padding:15px;background:linear-gradient(130deg,#0b3725e8,#185c39cf);color:white;text-align:center}
.overlay-card{max-width:450px}
.overlay-emoji{font-size:48px}
.overlay h2{font-size:29px;font-weight:800;margin:8px 0}
.overlay p{font-size:12px;color:#e2f1e4;line-height:1.7}
.overlay-actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.help{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:12px 2px 0;color:#6e7f72;font-size:11px}
.touch{display:none;gap:10px;justify-content:center;padding-top:10px}
.touch button{border:0;border-radius:11px;background:var(--forest);color:white;padding:11px 19px}
.result-score{font-family:'Outfit';font-size:40px;font-weight:800;color:#d4ff9c}
.toast{position:fixed;z-index:1200;right:18px;bottom:18px;display:none;background:#153d2a;color:white;padding:14px 18px;border-radius:13px;font-weight:700;font-size:13px}
.toast.show{display:block}
@media(max-width:1050px){.game-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.hero-orb{opacity:.35}.stats{grid-template-columns:repeat(2,1fr)}}
@media(max-width:700px){.page{padding:0 13px}.hero{padding:28px 22px;min-height:325px}.hero h1{font-size:36px}.hero-orb{font-size:75px;right:4%;opacity:.24}.stat{padding:12px;gap:8px}.stat-icon{width:36px;height:36px;font-size:16px}.stat strong{font-size:21px}.game-grid{gap:10px}.art{height:120px}.art span{font-size:57px}.card-body{padding:12px}.card-body h3{font-size:16px}.card-body p{font-size:11px;min-height:74px}.meta{font-size:9px}.lower{grid-template-columns:1fr}.modal-game{padding:5px}.window{max-height:98vh}.gamebar{padding:10px;flex-wrap:wrap}.hud{order:3;width:100%;margin:0}.hud span{flex:1;text-align:center;padding:7px}.stage-wrap{padding:8px}.stage canvas{aspect-ratio:4/3}.touch{display:flex}.overlay h2{font-size:23px}.overlay p{font-size:11px}}
@media(max-width:390px){.game-grid{grid-template-columns:1fr}.art{height:145px}.card-body p{min-height:0}}
</style>
</head>
<body>

<nav class="navbar">
 <div class="container-fluid page d-flex align-items-center justify-content-between">
  <a href="student_dashboard.php" class="d-flex align-items-center gap-2">
   <span class="brand-icon"><i class="fa-solid fa-leaf"></i></span>
   <span class="brand">Eco<span>Quest</span></span>
  </a>
  <div class="d-none d-md-flex gap-4">
    <a class="nav-link" href="dashboard.php">Dashboard</a>
                <a class="nav-link active" href="learning.php">Learning Center</a>
                <a class="nav-link" href="missions.php">Missions</a>
                <a class="nav-link" href="quiz.php">Quizzes</a>
   
  </div>
  <div class="d-flex align-items-center gap-2">
   <span class="badge rounded-pill text-bg-success p-2">
    <i class="fa-solid fa-bolt"></i> <?= number_format($totalXp) ?> XP
   </span>
   <a class="btn btn-sm btn-outline-success rounded-pill fw-bold" href="logout.php">Logout</a>
  </div>
 </div>
</nav>

<main class="page">
 <section class="hero">
  <div class="hero-content">
   <span class="eyebrow"><i class="fa-solid fa-gamepad"></i> ECOQUEST ARCADE · PLAY FOR EARTH</span>
   <h1>Small actions.<br><span>Big planet energy.</span></h1>
   <p>Race through green worlds, catch recyclable items, protect precious water and rescue pollinators. Play exciting mini-games, improve your score and earn Eco XP!</p>
   <div class="d-flex gap-2 flex-wrap mt-4">
    <button class="btn btn-lime" onclick="openGame('waste_catcher')"><i class="fa-solid fa-play me-2"></i>Play Now</button>
    <a class="btn btn-glass" href="#arcade"><i class="fa-solid fa-compass me-2"></i>Explore Games</a>
   </div>
  </div>
  <div class="hero-orb" aria-hidden="true">🌎</div>
 </section>

 <section class="stats">
  <div class="stat"><div class="stat-icon"><i class="fa-solid fa-gamepad"></i></div><div><small>GAMES PLAYED</small><strong><?= number_format($gamesPlayed) ?></strong></div></div>
  <div class="stat"><div class="stat-icon" style="background:#fff0d9;color:#b77819"><i class="fa-solid fa-trophy"></i></div><div><small>PERSONAL BEST</small><strong><?= number_format($bestScore) ?></strong></div></div>
  <div class="stat"><div class="stat-icon" style="background:#e2f4ff;color:#287eb2"><i class="fa-solid fa-bolt"></i></div><div><small>TOTAL ECO XP</small><strong><?= number_format($totalXp) ?></strong></div></div>
  <div class="stat"><div class="stat-icon" style="background:#f0e6ff;color:#8752b3"><i class="fa-solid fa-seedling"></i></div><div><small>YOUR LEVEL</small><strong><?= number_format(max(1,$userLevel)) ?></strong></div></div>
 </section>

 <section id="arcade">
  <div class="section-head">
   <div class="kicker">Choose your adventure</div>
   <h2>The EcoQuest Arcade</h2>
   <div class="sub">Four playable mini-games. Real-time action. One greener planet.</div>
  </div>
  <div class="game-grid">
   <article class="game-card">
    <div class="art waste"><label>♻️ RECYCLING</label><span>🗑️</span></div>
    <div class="card-body"><h3>Waste Catcher</h3><p>Move your recycling bin to catch bottles, paper and cans. Avoid toxic waste and clean up your city!</p><div class="meta"><span>⏱ 60 seconds</span><span>🎯 Catch & dodge</span></div><button class="play" onclick="openGame('waste_catcher')">Play Waste Catcher <i class="fa-solid fa-arrow-right ms-1"></i></button></div>
   </article>
   <article class="game-card">
    <div class="art runner"><label>🌳 ADVENTURE</label><span>🏃</span></div>
    <div class="card-body"><h3>Eco Runner</h3><p>Run through a forest, jump over litter and collect glowing leaves to restore the natural world.</p><div class="meta"><span>⏱ 60 seconds</span><span>🏃 Jump & run</span></div><button class="play" onclick="openGame('eco_runner')">Play Eco Runner <i class="fa-solid fa-arrow-right ms-1"></i></button></div>
   </article>
   <article class="game-card">
    <div class="art water"><label>💧 WATER CARE</label><span>💦</span></div>
    <div class="card-body"><h3>Water Guardian</h3><p>Catch clean water drops and avoid oil spills. Every drop matters when we protect our rivers.</p><div class="meta"><span>⏱ 60 seconds</span><span>💧 Save water</span></div><button class="play" onclick="openGame('water_guardian')">Play Water Guardian <i class="fa-solid fa-arrow-right ms-1"></i></button></div>
   </article>
   <article class="game-card">
    <div class="art bee"><label>🐝 BIODIVERSITY</label><span>🐝</span></div>
    <div class="card-body"><h3>Bee Rescue</h3><p>Guide a bee through a flower garden, collect pollen and avoid storm clouds to help pollinators thrive.</p><div class="meta"><span>⏱ 60 seconds</span><span>🌼 Fly & collect</span></div><button class="play" onclick="openGame('bee_rescue')">Play Bee Rescue <i class="fa-solid fa-arrow-right ms-1"></i></button></div>
   </article>
  </div>
 </section>

 <section class="lower">
  <div class="panel">
   <h3>Your recent adventures</h3><div class="panel-note">Your latest scores and earned XP.</div>
   <?php if (!$recent): ?>
    <div class="empty"><div style="font-size:30px">🎮</div>No games played yet. Choose an adventure to begin!</div>
   <?php else: foreach ($recent as $g): ?>
    <div class="history">
     <div class="mini"><?= $gameIcons[$g['game_key']] ?? '🎮' ?></div>
     <div><div class="hist-title"><?= h($gameNames[$g['game_key']] ?? 'EcoQuest Game') ?></div><div class="hist-date"><?= h(date('d M Y, h:i A', strtotime($g['created_at']))) ?> · Level <?= (int)$g['level_reached'] ?></div></div>
     <div class="hist-score"><?= number_format((int)$g['score']) ?><small>+<?= (int)$g['xp_earned'] ?> XP</small></div>
    </div>
   <?php endforeach; endif; ?>
  </div>

  <div class="panel">
   <h3>Arcade leaderboard</h3><div class="panel-note">Best single-game score per player.</div>
   <?php if (!$leaders): ?>
    <div class="empty"><div style="font-size:30px">🏆</div>Be the first Eco Hero on the leaderboard!</div>
   <?php else: $i=1; foreach ($leaders as $leader): ?>
    <div class="leader">
     <div class="rank <?= $i===1?'first':'' ?>"><?= $i===1?'👑':$i ?></div>
     <div class="leader-name"><?= (int)$leader['user_id']===$userId ? h($studentName) : 'Eco Explorer #'.(int)$leader['user_id'] ?></div>
     <div class="leader-score"><?= number_format((int)$leader['best_score']) ?> pts</div>
    </div>
   <?php $i++; endforeach; endif; ?>
  </div>
 </section>

 <footer><strong>EcoQuest</strong> · Learn by playing. Play to protect our planet. 🌱</footer>
</main>

<!-- Actual playable games -->
<div class="modal-game" id="gameModal" role="dialog" aria-modal="true" aria-label="EcoQuest game">
 <div class="window">
  <div class="gamebar">
   <button class="close" onclick="closeGame()" aria-label="Close game"><i class="fa-solid fa-xmark"></i></button>
   <div><div class="game-title" id="gameTitle">Waste Catcher</div><div class="game-sub">ECOQUEST ARCADE · PLAY FOR EARTH</div></div>
   <div class="hud"><span>⭐ <b id="hudScore">0</b></span><span>⏱ <b id="hudTime">60</b>s</span><span>🌿 Level <b id="hudLevel">1</b></span></div>
  </div>
  <div class="stage-wrap">
   <div class="stage">
    <canvas id="gameCanvas" width="960" height="420"></canvas>
    <div class="overlay" id="stageOverlay">
     <div class="overlay-card">
      <div class="overlay-emoji" id="overlayEmoji">♻️</div>
      <h2 id="overlayTitle">Ready, Eco Hero?</h2>
      <p id="overlayText">Collect good items, avoid hazards and help the planet.</p>
      <div class="overlay-actions">
       <button class="btn btn-lime" id="startButton" onclick="startGame()"><i class="fa-solid fa-play me-2"></i>Start Game</button>
       <button class="btn btn-glass" onclick="closeGame()">Close</button>
      </div>
     </div>
    </div>
   </div>
   <div class="touch" id="touchControls">
    <button id="leftButton" aria-label="Move left"><i class="fa-solid fa-arrow-left"></i></button>
    <button id="actionButton" aria-label="Jump or move up"><i class="fa-solid fa-arrow-up"></i> Action</button>
    <button id="rightButton" aria-label="Move right"><i class="fa-solid fa-arrow-right"></i></button>
   </div>
   <div class="help"><span id="controlHelp">Use arrow keys to move.</span><span>❤️ Lives: <b id="livesText">3</b> · Collect good items for points</span></div>
  </div>
 </div>
</div>
<div class="toast" id="toast"></div>

<script>
'use strict';

const CSRF = <?= json_encode($csrf) ?>;
const INFO = {
 waste_catcher: {
  title:'Waste Catcher',emoji:'♻️',
  intro:'Move the bin to catch bottles, paper and cans. Avoid toxic waste! Use ← → or A/D. On mobile, use the buttons.',
  help:'← → or A/D to move · Catch recyclable items · Avoid ☣️ hazards'
 },
 eco_runner: {
  title:'Eco Runner',emoji:'🏃',
  intro:'Run through the forest, collect glowing leaves and jump over litter. Press Space, ↑ or Action to jump.',
  help:'← → to move · Space / ↑ / Action to jump · Avoid obstacles'
 },
 water_guardian: {
  title:'Water Guardian',emoji:'💧',
  intro:'Move your bucket to collect clean water drops and avoid oily pollution. Every clean drop counts!',
  help:'← → or A/D to move · Catch 💧 · Avoid oil spills'
 },
 bee_rescue: {
  title:'Bee Rescue',emoji:'🐝',
  intro:'Guide the bee around the garden, collect flowers and avoid storm clouds. Use arrows or WASD.',
  help:'Arrow keys / WASD to fly · Collect 🌼 · Avoid storm clouds'
 }
};

const canvas = document.getElementById('gameCanvas');
const ctx = canvas.getContext('2d');
const modal = document.getElementById('gameModal');
const overlay = document.getElementById('stageOverlay');
const W = canvas.width, H = canvas.height;

let gameKey='waste_catcher', running=false, raf=0, lastFrame=0;
let score=0, timeLeft=60, level=1, lives=3, elapsed=0;
let items=[], particles=[], keys={}, touchDir=0, jumpQueued=false;
let player={x:W/2,y:H-70,vy:0,onGround:true,invulnerable:0};
let lastSaved=false;

const goodItems = {
 waste_catcher:['♻️','🧴','📰','🥫','🍾'],
 eco_runner:['🍃','🌿','🌱','🌼','✨'],
 water_guardian:['💧','💦','💧','🫧'],
 bee_rescue:['🌼','🌸','🌻','🌺','🌷']
};
const hazards = {
 waste_catcher:['☣️','🛢️','🗑️'],
 eco_runner:['🪨','🛢️','🗑️'],
 water_guardian:['🛢️','☣️','🧪'],
 bee_rescue:['⛈️','🌩️','🕸️']
};

function openGame(key) {
 if (!INFO[key]) return;
 stopLoop();
 gameKey=key; score=0; timeLeft=60; level=1; lives=3;
 elapsed=0; items=[]; particles=[]; lastSaved=false;
 keys={}; touchDir=0;
 player={x:W/2,y:key==='eco_runner'?H-105:H-70,vy:0,onGround:true,invulnerable:0};

 document.getElementById('gameTitle').textContent=INFO[key].title;
 document.getElementById('overlayEmoji').textContent=INFO[key].emoji;
 document.getElementById('overlayTitle').textContent='Ready, Eco Hero?';
 document.getElementById('overlayText').textContent=INFO[key].intro;
 document.getElementById('controlHelp').textContent=INFO[key].help;
 document.getElementById('startButton').innerHTML='<i class="fa-solid fa-play me-2"></i>Start Game';
 document.getElementById('startButton').onclick=startGame;
 updateHud();
 document.getElementById('touchControls').style.display=innerWidth<=700?'flex':'none';
 modal.classList.add('open');
 document.body.style.overflow='hidden';
 overlay.style.display='flex';
 drawScene();
}

function closeGame() {
 stopLoop();
 modal.classList.remove('open');
 document.body.style.overflow='';
 keys={}; touchDir=0;
}

function startGame() {
 if (running) return;
 score=0; timeLeft=60; level=1; lives=3;
 elapsed=0; items=[]; particles=[]; lastSaved=false;
 keys={}; touchDir=0;
 player={x:W/2,y:gameKey==='eco_runner'?H-105:H-70,vy:0,onGround:true,invulnerable:0};
 updateHud();
 overlay.style.display='none';
 running=true;
 lastFrame=performance.now();
 raf=requestAnimationFrame(loop);
}

function stopLoop() {
 if (raf) cancelAnimationFrame(raf);
 raf=0; running=false;
}

function updateHud() {
 document.getElementById('hudScore').textContent=score;
 document.getElementById('hudTime').textContent=Math.max(0,Math.ceil(timeLeft));
 document.getElementById('hudLevel').textContent=level;
 document.getElementById('livesText').textContent=lives;
}

function loop(now) {
 if (!running) return;
 const dt=Math.min(.04,Math.max(0,(now-lastFrame)/1000));
 lastFrame=now;
 elapsed+=dt;
 timeLeft-=dt;

 if (timeLeft<=0) {
  timeLeft=0; updateHud(); endGame(); return;
 }

 level=Math.min(10,1+Math.floor(score/100));
 updateGame(dt);
 drawScene();
 updateHud();

 if (running) raf=requestAnimationFrame(loop);
}

function updateGame(dt) {
 const speed=350;
 if (keys.ArrowLeft||keys.a||keys.A||touchDir===-1) player.x-=speed*dt;
 if (keys.ArrowRight||keys.d||keys.D||touchDir===1) player.x+=speed*dt;

 if (gameKey==='bee_rescue') {
  if (keys.ArrowUp||keys.w||keys.W) player.y-=speed*dt;
  if (keys.ArrowDown||keys.s||keys.S) player.y+=speed*dt;
  if (jumpQueued) player.y-=35;
  player.y=Math.max(55,Math.min(H-55,player.y));
 }

 if (gameKey==='eco_runner') {
  if (jumpQueued && player.onGround) {
   player.vy=-510; player.onGround=false;
  }
  player.vy+=1050*dt;
  player.y+=player.vy*dt;
  const ground=H-65;
  if (player.y>=ground-35) {
   player.y=ground-35; player.vy=0; player.onGround=true;
  }
 } else if (gameKey!=='bee_rescue') {
  player.y=H-70;
 }

 jumpQueued=false;
 player.x=Math.max(35,Math.min(W-35,player.x));
 if (player.invulnerable>0) player.invulnerable-=dt;

 const interval=Math.max(.26,.78-(level-1)*.045);
 if (Math.random()<dt/interval) {
  const hazard=Math.random()<.25;
  const list=hazard?hazards[gameKey]:goodItems[gameKey];
  items.push({
   x:45+Math.random()*(W-90),
   y:-40,
   size:30+Math.random()*12,
   emoji:list[Math.floor(Math.random()*list.length)],
   hazard,
   speed:110+Math.random()*75+(level-1)*14,
   drift:(Math.random()-.5)*50,
   phase:Math.random()*6
  });
 }

 for (let i=items.length-1;i>=0;i--) {
  const it=items[i];
  it.y+=it.speed*dt;
  it.x+=Math.sin(elapsed*2+it.phase)*it.drift*dt;

  let hit;
  if (gameKey==='eco_runner') {
   hit=Math.abs(it.x-player.x)<it.size+24 &&
        Math.abs(it.y-(player.y+10))<it.size+20;
  } else {
   hit=Math.abs(it.x-player.x)<it.size+24 &&
        Math.abs(it.y-player.y)<it.size+24;
  }

  if (hit) {
   if (it.hazard) {
    if (player.invulnerable<=0) {
     lives--; player.invulnerable=1.2;
     burst(player.x,player.y,'💥');
     if (lives<=0) {
      items.splice(i,1);
      endGame();
      return;
     }
    }
   } else {
    score+=10;
    burst(it.x,it.y,'✨');
   }
   items.splice(i,1);
   continue;
  }

  if (it.y>H+50) items.splice(i,1);
 }

 for (let i=particles.length-1;i>=0;i--) {
  const p=particles[i];
  p.life-=dt; p.x+=p.vx*dt; p.y+=p.vy*dt;
  if (p.life<=0) particles.splice(i,1);
 }
}

function burst(x,y,emoji) {
 particles.push({
  x,y,emoji,life:.7,max:.7,
  vx:(Math.random()-.5)*70,vy:-45-Math.random()*40
 });
}

function drawScene() {
 let top='#c8f0d3',bottom='#8dd3a3';
 if(gameKey==='water_guardian'){top='#c8f5f5';bottom='#5abfcf';}
 if(gameKey==='bee_rescue'){top='#ffedbd';bottom='#b8e89b';}
 if(gameKey==='eco_runner'){top='#c8efff';bottom='#a5dbad';}

 const gradient=ctx.createLinearGradient(0,0,0,H);
 gradient.addColorStop(0,top);gradient.addColorStop(1,bottom);
 ctx.fillStyle=gradient;ctx.fillRect(0,0,W,H);

 /* Sun and drifting clouds. */
 ctx.fillStyle='#fff3b7';
 ctx.beginPath();ctx.arc(W-95,70,33,0,Math.PI*2);ctx.fill();

 for(let i=0;i<5;i++) {
  const x=((i*235+elapsed*10)%(W+120))-60;
  const y=45+(i%3)*30;
  ctx.fillStyle='#ffffff80';
  ctx.beginPath();
  ctx.ellipse(x,y,40,13,0,0,Math.PI*2);
  ctx.ellipse(x+20,y-6,22,15,0,0,Math.PI*2);
  ctx.ellipse(x-20,y-3,22,13,0,0,Math.PI*2);
  ctx.fill();
 }

 if(gameKey==='eco_runner') {
  for(let i=0;i<10;i++) {
   const x=i*120-((elapsed*55)%120);
   ctx.fillStyle=i%2?'#579b6b':'#3d8557';
   ctx.beginPath();
   ctx.moveTo(x,H-60);
   ctx.lineTo(x+38,H-180-(i%3)*20);
   ctx.lineTo(x+78,H-60);
   ctx.fill();
   ctx.fillRect(x+34,H-80,10,25);
  }
  ctx.fillStyle='#347b49';ctx.fillRect(0,H-55,W,55);
  ctx.fillStyle='#a2d97d';ctx.fillRect(0,H-55,W,7);
 } else {
  ctx.fillStyle=gameKey==='water_guardian'?'#41adbd':
                gameKey==='bee_rescue'?'#7cbf59':'#58a86e';
  ctx.fillRect(0,H-25,W,25);
 }

 items.forEach(it=>{
  ctx.save();
  ctx.translate(it.x,it.y);
  ctx.rotate(Math.sin(elapsed*2+it.phase)*.12);
  ctx.font=(it.size+5)+'px "Apple Color Emoji","Segoe UI Emoji",sans-serif';
  ctx.textAlign='center';ctx.textBaseline='middle';
  ctx.shadowBlur=8;ctx.shadowColor='#ffffff88';
  ctx.fillText(it.emoji,0,0);
  ctx.restore();
 });

 ctx.save();
 if(player.invulnerable>0 && Math.floor(elapsed*15)%2===0) ctx.globalAlpha=.35;
 const character={
  waste_catcher:'🗑️',
  eco_runner:'🏃',
  water_guardian:'🪣',
  bee_rescue:'🐝'
 }[gameKey];
 ctx.font='60px "Apple Color Emoji","Segoe UI Emoji",sans-serif';
 ctx.textAlign='center';ctx.textBaseline='middle';
 ctx.fillText(character,player.x,player.y);
 ctx.restore();

 particles.forEach(p=>{
  ctx.globalAlpha=Math.max(0,p.life/p.max);
  ctx.font='24px sans-serif';
  ctx.textAlign='center';ctx.fillText(p.emoji,p.x,p.y);
 });
 ctx.globalAlpha=1;

 /* Timer bar. */
 ctx.fillStyle='#16472b40';
 ctx.beginPath();ctx.roundRect(18,16,170,10,5);ctx.fill();
 ctx.fillStyle='#ffffffed';
 ctx.beginPath();ctx.roundRect(18,16,170*Math.max(0,timeLeft/60),10,5);ctx.fill();
}

function endGame() {
 if (!running || lastSaved) return;
 stopLoop();
 updateHud();

 const estimatedXP=Math.min(100,Math.max(5,Math.floor(score/10)+((level-1)*3)));
 overlay.style.display='flex';
 document.getElementById('overlayEmoji').textContent=score>=100?'🏆':'🌱';
 document.getElementById('overlayTitle').textContent=lives<=0?'Nice try, Eco Hero!':'Adventure complete!';
 document.getElementById('overlayText').innerHTML=
  '<div class="result-score">'+score+' pts</div>'+
  '<p>You reached level '+level+'. Potential reward: +'+estimatedXP+' XP.</p>'+
  '<p id="saveStatus">Saving your score…</p>';

 document.getElementById('startButton').innerHTML='<i class="fa-solid fa-rotate-right me-2"></i>Play Again';
 document.getElementById('startButton').onclick=()=>{
  document.getElementById('startButton').onclick=startGame;
  startGame();
 };
 saveResult();
}

async function saveResult() {
 if(lastSaved) return;
 lastSaved=true;
 const form=new URLSearchParams({
  action:'save_game',
  csrf_token:CSRF,
  game_key:gameKey,
  score:String(score),
  level_reached:String(level),
  duration_seconds:String(Math.max(1,Math.min(3600,Math.round(60-timeLeft))))
 });

 const status=document.getElementById('saveStatus');
 try {
  const response=await fetch(window.location.href,{
   method:'POST',
   headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},
   body:form.toString()
  });
  const data=await response.json();
  if(!response.ok||!data.ok) throw new Error(data.message||'Could not save score');
  status.textContent='✓ Score saved! You earned +'+data.xp+' XP.';
  document.getElementById('toast').textContent='+'+data.xp+' XP earned! Great work, Eco Hero 🌿';
  document.getElementById('toast').classList.add('show');
  setTimeout(()=>document.getElementById('toast').classList.remove('show'),3500);
 } catch(error) {
  status.textContent='Could not save score: '+error.message+'. Please refresh and try again.';
  lastSaved=false;
 }
}

/* Keyboard controls. */
document.addEventListener('keydown',e=>{
 if(!modal.classList.contains('open'))return;
 if(['ArrowLeft','ArrowRight','ArrowUp','ArrowDown',' '].includes(e.key))e.preventDefault();
 keys[e.key]=true;
 if(e.key===' '||e.key==='ArrowUp'||e.key==='w'||e.key==='W')jumpQueued=true;
 if(e.key==='Escape')closeGame();
});
document.addEventListener('keyup',e=>{keys[e.key]=false;});

/* Hold-to-move mobile buttons. */
function bindHold(id,dir) {
 const el=document.getElementById(id);
 const down=e=>{e.preventDefault();touchDir=dir;};
 const up=e=>{e.preventDefault();if(touchDir===dir)touchDir=0;};
 el.addEventListener('pointerdown',down);
 ['pointerup','pointercancel','pointerleave'].forEach(ev=>el.addEventListener(ev,up));
}
bindHold('leftButton',-1);
bindHold('rightButton',1);

document.getElementById('actionButton').addEventListener('pointerdown',e=>{
 e.preventDefault();
 jumpQueued=true;
 if(gameKey==='bee_rescue')player.y=Math.max(55,player.y-40);
});

canvas.addEventListener('pointerdown',e=>{
 if(!running)return;
 const rect=canvas.getBoundingClientRect();
 player.x=(e.clientX-rect.left)/rect.width*W;
});
canvas.addEventListener('pointermove',e=>{
 if(!running||e.buttons===0)return;
 const rect=canvas.getBoundingClientRect();
 player.x=(e.clientX-rect.left)/rect.width*W;
});

modal.addEventListener('click',e=>{
 if(e.target===modal)closeGame();
});
window.addEventListener('resize',()=>{
 if(modal.classList.contains('open'))
  document.getElementById('touchControls').style.display=innerWidth<=700?'flex':'none';
});

/* Draw a quiet scene before the first game opens. */
drawScene();
</script>
</body>
</html>
