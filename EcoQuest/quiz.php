
<?php
session_start();
require_once __DIR__ . "/db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];
$studentName = $_SESSION['full_name'] ?? 'Eco Explorer';
$studentName = trim((string)$studentName);

if (empty($_SESSION['ecoquest_csrf'])) {
    $_SESSION['ecoquest_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['ecoquest_csrf'];

function qh($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectToQuiz(int $teacherQuizId = 0): void {
    $page = basename($_SERVER['PHP_SELF']);
    $url = $page . ($teacherQuizId > 0 ? '?teacher_quiz=' . $teacherQuizId : '');
    header("Location: " . $url);
    exit;
}

$teacherQuizId = isset($_GET['teacher_quiz']) ? (int)$_GET['teacher_quiz'] : 0;

/*
|--------------------------------------------------------------------------
| Ensure the student quiz tables exist
|--------------------------------------------------------------------------
| Your teacher dashboard already creates the eco_teacher_* tables.
| These CREATE TABLE statements are safe to run on each page visit.
*/
$conn->query("
    CREATE TABLE IF NOT EXISTS quiz_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        quiz_title VARCHAR(180) NOT NULL,
        score INT NOT NULL DEFAULT 0,
        total_questions INT NOT NULL DEFAULT 0,
        xp_earned INT NOT NULL DEFAULT 0,
        attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_quiz_user (user_id),
        INDEX idx_quiz_date (attempted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->query("
    CREATE TABLE IF NOT EXISTS eco_teacher_quiz_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        quiz_id INT NOT NULL,
        student_id INT NOT NULL,
        score INT NOT NULL DEFAULT 0,
        total_questions INT NOT NULL DEFAULT 0,
        submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (quiz_id),
        INDEX (student_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/*
|--------------------------------------------------------------------------
| Original EcoQuest Green Planet Challenge
|--------------------------------------------------------------------------
| Keep the answers on the server. Do not put correct answers into HTML.
*/
$originalQuestions = [
    [
        'category' => 'Climate Action',
        'question' => 'Which gas is a major contributor to human-caused global warming?',
        'options' => ['Oxygen', 'Carbon dioxide', 'Helium', 'Neon'],
        'answer' => 1,
        'fact' => 'Burning fossil fuels releases carbon dioxide, a major greenhouse gas.',
        'image' => '🌍',
        'points' => 10
    ],
    [
        'category' => 'Waste Management',
        'question' => 'Which item is generally suitable for a recycling bin?',
        'options' => ['Clean cardboard', 'Food-soiled tissue', 'Used cooking oil poured into a drain', 'Mixed wet waste'],
        'answer' => 0,
        'fact' => 'Clean, dry cardboard is commonly recyclable. Follow your local recycling rules.',
        'image' => '♻️',
        'points' => 10
    ],
    [
        'category' => 'Water Conservation',
        'question' => 'Which action helps conserve water at home?',
        'options' => ['Leaving taps running', 'Fixing leaking taps', 'Washing the driveway with a hose every day', 'Ignoring pipe leaks'],
        'answer' => 1,
        'fact' => 'Repairing leaks prevents unnecessary water loss.',
        'image' => '💧',
        'points' => 10
    ],
    [
        'category' => 'Biodiversity',
        'question' => 'Why are bees important to many ecosystems?',
        'options' => ['They produce plastic', 'They pollinate many plants', 'They stop all wildfires', 'They remove all air pollution'],
        'answer' => 1,
        'fact' => 'Pollinators help many plants reproduce and support food systems.',
        'image' => '🐝',
        'points' => 10
    ],
    [
        'category' => 'Clean Energy',
        'question' => 'Which is a renewable source of energy?',
        'options' => ['Coal', 'Diesel', 'Solar energy', 'Petroleum'],
        'answer' => 2,
        'fact' => 'Solar energy uses sunlight, a renewable natural resource.',
        'image' => '☀️',
        'points' => 10
    ],
    [
        'category' => 'Plastic Pollution',
        'question' => 'What is a good way to reduce single-use plastic?',
        'options' => ['Use a reusable water bottle', 'Use more plastic bags', 'Burn plastic at home', 'Throw plastic into rivers'],
        'answer' => 0,
        'fact' => 'Reusable bags and bottles can reduce demand for disposable plastic.',
        'image' => '🌊',
        'points' => 10
    ],
    [
        'category' => 'Forest Protection',
        'question' => 'Which is an important benefit of forests?',
        'options' => ['They increase plastic waste', 'They support biodiversity and store carbon', 'They prevent all natural disasters', 'They create fossil fuels instantly'],
        'answer' => 1,
        'fact' => 'Forests provide habitats and store carbon in vegetation and soils.',
        'image' => '🌳',
        'points' => 10
    ],
    [
        'category' => 'Sustainable Living',
        'question' => 'Which habit can help save electricity?',
        'options' => ['Leaving every light on', 'Keeping unused devices running', 'Switching off unused lights', 'Opening the refrigerator for a long time'],
        'answer' => 2,
        'fact' => 'Switching off unused lights and devices reduces electricity use.',
        'image' => '💡',
        'points' => 10
    ],
    [
        'category' => 'Soil Health',
        'question' => 'What can composting food scraps help produce?',
        'options' => ['Useful organic compost', 'Plastic pellets', 'Petrol', 'Electronic waste'],
        'answer' => 0,
        'fact' => 'Proper composting turns many organic scraps into a soil amendment.',
        'image' => '🌱',
        'points' => 10
    ],
    [
        'category' => 'Responsible Consumption',
        'question' => 'What should you do with a reusable item that is still in good condition but no longer needed?',
        'options' => ['Throw it away immediately', 'Consider donating or reusing it', 'Burn it', 'Put it in a river'],
        'answer' => 1,
        'fact' => 'Reuse and donation can extend a product’s useful life and reduce waste.',
        'image' => '🤝',
        'points' => 10
    ],
    [
        'category' => 'Air Quality',
        'question' => 'Which choice can help reduce vehicle emissions for a short trip?',
        'options' => ['Walk or cycle when safe', 'Drive alone for every trip', 'Keep the engine running while parked', 'Make unnecessary trips'],
        'answer' => 0,
        'fact' => 'Walking, cycling and public transport can reduce emissions from travel.',
        'image' => '🚲',
        'points' => 10
    ],
    [
        'category' => 'Environmental Citizenship',
        'question' => 'What is a responsible action when you notice litter in a public area?',
        'options' => ['Push it into a drain', 'Throw more litter nearby', 'Dispose of it safely when possible', 'Set it on fire'],
        'answer' => 2,
        'fact' => 'Safe waste disposal helps keep public spaces and waterways cleaner.',
        'image' => '🌿',
        'points' => 10
    ]
];

$questions = $originalQuestions;
$quizTitle = 'Green Planet Challenge';
$quizDescription = 'Test your environmental knowledge and earn XP.';
$quizMode = 'original';
$teacherQuiz = null;
$pageError = '';

/*
|--------------------------------------------------------------------------
| Load a published teacher quiz when a student selects one
|--------------------------------------------------------------------------
*/
if ($teacherQuizId > 0) {
    $stmt = $conn->prepare("
        SELECT id, title, description, topic
        FROM eco_teacher_quizzes
        WHERE id = ? AND status = 'published'
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param("i", $teacherQuizId);
        $stmt->execute();
        $teacherQuiz = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if (!$teacherQuiz) {
        $pageError = "This quiz is not available. It may be unpublished or deleted.";
        $teacherQuizId = 0;
    } else {
        $stmt = $conn->prepare("
            SELECT id, question_text, option_a, option_b, option_c, option_d,
                   correct_option, points
            FROM eco_teacher_questions
            WHERE quiz_id = ?
            ORDER BY id ASC
        ");

        if ($stmt) {
            $stmt->bind_param("i", $teacherQuizId);
            $stmt->execute();
            $result = $stmt->get_result();
            $teacherQuestions = [];

            while ($row = $result->fetch_assoc()) {
                $correctIndex = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3][$row['correct_option']] ?? 0;

                $teacherQuestions[] = [
                    'db_id' => (int)$row['id'],
                    'category' => $teacherQuiz['topic'],
                    'question' => $row['question_text'],
                    'options' => [
                        $row['option_a'],
                        $row['option_b'],
                        $row['option_c'],
                        $row['option_d']
                    ],
                    'answer' => $correctIndex,
                    'fact' => 'Review the question and the correct option to strengthen your environmental knowledge.',
                    'image' => '🌱',
                    'points' => max(1, (int)$row['points'])
                ];
            }
            $stmt->close();

            if (!$teacherQuestions) {
                $pageError = "This quiz does not have any questions yet.";
                $teacherQuizId = 0;
                $teacherQuiz = null;
            } else {
                $questions = $teacherQuestions;
                $quizTitle = $teacherQuiz['title'];
                $quizDescription = $teacherQuiz['description'] ?: 'A teacher-created EcoQuest challenge.';
                $quizMode = 'teacher';
            }
        } else {
            $pageError = "Could not load this quiz. Please check your database tables.";
        }
    }
}

/*
|--------------------------------------------------------------------------
| Published teacher quiz cards
|--------------------------------------------------------------------------
*/
$publishedQuizzes = [];
$publishedQuery = $conn->query("
    SELECT q.id, q.title, q.description, q.topic, q.created_at,
           u.full_name AS teacher_name,
           (SELECT COUNT(*) FROM eco_teacher_questions tq WHERE tq.quiz_id = q.id) AS question_count
    FROM eco_teacher_quizzes q
    LEFT JOIN users u ON u.id = q.teacher_id
    WHERE q.status = 'published'
    ORDER BY q.created_at DESC
");

if ($publishedQuery) {
    while ($row = $publishedQuery->fetch_assoc()) {
        $publishedQuizzes[] = $row;
    }
}

$totalQuestions = count($questions);
$xpPerCorrect = 10;
$maxPossibleXP = 0;

foreach ($questions as $question) {
    $maxPossibleXP += ($quizMode === 'teacher')
        ? max(1, (int)($question['points'] ?? $xpPerCorrect))
        : $xpPerCorrect;
}

$resultData = $_SESSION['quiz_result'] ?? null;
unset($_SESSION['quiz_result']);

$showResult = is_array($resultData);

/*
|--------------------------------------------------------------------------
| Grade submitted answers on the server
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_quiz'])) {
    $postedQuizId = isset($_POST['teacher_quiz_id']) ? (int)$_POST['teacher_quiz_id'] : 0;

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['ecoquest_csrf'], (string)$_POST['csrf_token'])
    ) {
        $_SESSION['quiz_error'] = "Your session token expired. Please try again.";
        redirectToQuiz($postedQuizId);
    }

    // Reload the quiz questions from the database for teacher quizzes.
    // Never trust the question answers or points sent by the browser.
    if ($postedQuizId > 0) {
        $stmt = $conn->prepare("
            SELECT id, title
            FROM eco_teacher_quizzes
            WHERE id = ? AND status = 'published'
            LIMIT 1
        ");
        $stmt->bind_param("i", $postedQuizId);
        $stmt->execute();
        $postQuiz = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$postQuiz) {
            $_SESSION['quiz_error'] = "This teacher quiz is no longer available.";
            redirectToQuiz();
        }

        $stmt = $conn->prepare("
            SELECT id, question_text, option_a, option_b, option_c, option_d,
                   correct_option, points
            FROM eco_teacher_questions
            WHERE quiz_id = ?
            ORDER BY id ASC
        ");
        $stmt->bind_param("i", $postedQuizId);
        $stmt->execute();
        $rs = $stmt->get_result();
        $postQuestions = [];

        while ($row = $rs->fetch_assoc()) {
            $postQuestions[] = [
                'db_id' => (int)$row['id'],
                'category' => 'Teacher Quiz',
                'question' => $row['question_text'],
                'options' => [$row['option_a'], $row['option_b'], $row['option_c'], $row['option_d']],
                'answer' => ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3][$row['correct_option']] ?? 0,
                'fact' => 'Review this question to strengthen your environmental knowledge.',
                'image' => '🌱',
                'points' => max(1, (int)$row['points'])
            ];
        }
        $stmt->close();

        $questionsToGrade = $postQuestions;
        $postQuizTitle = $postQuiz['title'];
        $modeToGrade = 'teacher';
    } else {
        $questionsToGrade = $originalQuestions;
        $postQuizTitle = 'Green Planet Challenge';
        $modeToGrade = 'original';
    }

    if (empty($questionsToGrade)) {
        $_SESSION['quiz_error'] = "There are no questions available for this quiz.";
        redirectToQuiz($postedQuizId);
    }

    $submittedAnswers = $_POST['answers'] ?? [];
    if (!is_array($submittedAnswers)) {
        $submittedAnswers = [];
    }

    $correctCount = 0;
    $xpEarned = 0;
    $review = [];

    foreach ($questionsToGrade as $index => $question) {
        $given = isset($submittedAnswers[$index]) ? (int)$submittedAnswers[$index] : -1;
        $correct = (int)$question['answer'];
        $isCorrect = ($given === $correct);

        if ($isCorrect) {
            $correctCount++;
            $xpEarned += ($modeToGrade === 'teacher')
                ? max(1, (int)$question['points'])
                : $xpPerCorrect;
        }

        $review[] = [
            'question' => $question['question'],
            'options' => $question['options'],
            'selected' => $given,
            'answer' => $correct,
            'correct' => $isCorrect,
            'fact' => $question['fact'],
            'category' => $question['category']
        ];
    }

    $questionCount = count($questionsToGrade);
    $percentage = $questionCount > 0 ? (int)round(($correctCount / $questionCount) * 100) : 0;

    try {
        $conn->begin_transaction();

        if ($modeToGrade === 'teacher') {
            $stmt = $conn->prepare("
                INSERT INTO eco_teacher_quiz_attempts (quiz_id, student_id, score, total_questions)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->bind_param("iiii", $postedQuizId, $userId, $correctCount, $questionCount);
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare("
                INSERT INTO quiz_attempts (user_id, quiz_title, score, total_questions, xp_earned)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("isiii", $userId, $postQuizTitle, $correctCount, $questionCount, $xpEarned);
            $stmt->execute();
            $stmt->close();
        }

        if ($xpEarned > 0) {
            $stmt = $conn->prepare("
                UPDATE users
                SET total_xp = COALESCE(total_xp, 0) + ?,
                    level = FLOOR((COALESCE(total_xp, 0) + ?) / 100) + 1
                WHERE id = ?
            ");
            $stmt->bind_param("iii", $xpEarned, $xpEarned, $userId);
            $stmt->execute();
            $stmt->close();
        }

        // Notifications are optional; add one only if the table is present.
        $notificationTable = $conn->query("SHOW TABLES LIKE 'notifications'");
        if ($notificationTable && $notificationTable->num_rows > 0) {
            $notificationTitle = "Quiz completed!";
            $notificationMessage = "You scored {$correctCount}/{$questionCount} in {$postQuizTitle} and earned {$xpEarned} XP.";
            $stmt = $conn->prepare("
                INSERT INTO notifications (user_id, title, message)
                VALUES (?, ?, ?)
            ");
            if ($stmt) {
                $stmt->bind_param("iss", $userId, $notificationTitle, $notificationMessage);
                $stmt->execute();
                $stmt->close();
            }
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log("EcoQuest quiz submission error: " . $e->getMessage());
        $_SESSION['quiz_error'] = "Your quiz could not be saved. Please try again.";
        redirectToQuiz($postedQuizId);
    }

    $_SESSION['quiz_result'] = [
        'title' => $postQuizTitle,
        'mode' => $modeToGrade,
        'teacher_quiz_id' => $postedQuizId,
        'score' => $correctCount,
        'total' => $questionCount,
        'percentage' => $percentage,
        'xp' => $xpEarned,
        'review' => $review,
        'completed_at' => date('d M Y, h:i A')
    ];

    redirectToQuiz($postedQuizId);
}

/*
|--------------------------------------------------------------------------
| Student stats and recent results
|--------------------------------------------------------------------------
*/
$totalXP = 0;
$studentLevel = 1;
$stmt = $conn->prepare("SELECT COALESCE(total_xp,0) AS total_xp, COALESCE(level,1) AS level FROM users WHERE id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    if ($profile) {
        $totalXP = (int)$profile['total_xp'];
        $studentLevel = (int)$profile['level'];
    }
    $stmt->close();
}

$originalAttemptCount = 0;
$originalBestScore = 0;
$stmt = $conn->prepare("SELECT COUNT(*) AS attempts, COALESCE(MAX(ROUND(score * 100 / NULLIF(total_questions,0))),0) AS best FROM quiz_attempts WHERE user_id = ?");
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
    $originalAttemptCount = (int)($stats['attempts'] ?? 0);
    $originalBestScore = (int)($stats['best'] ?? 0);
    $stmt->close();
}

$teacherAttemptCount = 0;
$stmt = $conn->prepare("SELECT COUNT(*) AS attempts FROM eco_teacher_quiz_attempts WHERE student_id = ?");
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
    $teacherAttemptCount = (int)($stats['attempts'] ?? 0);
    $stmt->close();
}

$recentAttempts = [];
$stmt = $conn->prepare("
    SELECT quiz_title AS title, score, total_questions, xp_earned, attempted_at
    FROM quiz_attempts
    WHERE user_id = ?
    ORDER BY attempted_at DESC
    LIMIT 5
");
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $rs = $stmt->get_result();
    while ($row = $rs->fetch_assoc()) {
        $row['source'] = 'Green Planet';
        $recentAttempts[] = $row;
    }
    $stmt->close();
}

$teacherRecent = [];
$stmt = $conn->prepare("
    SELECT q.title, a.score, a.total_questions, a.submitted_at
    FROM eco_teacher_quiz_attempts a
    INNER JOIN eco_teacher_quizzes q ON q.id = a.quiz_id
    WHERE a.student_id = ?
    ORDER BY a.submitted_at DESC
    LIMIT 5
");
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $rs = $stmt->get_result();
    while ($row = $rs->fetch_assoc()) {
        $row['xp_earned'] = null;
        $row['attempted_at'] = $row['submitted_at'];
        $row['source'] = 'Teacher quiz';
        $recentAttempts[] = $row;
    }
    $stmt->close();
}

usort($recentAttempts, function ($a, $b) {
    return strtotime($b['attempted_at'] ?? '') <=> strtotime($a['attempted_at'] ?? '');
});
$recentAttempts = array_slice($recentAttempts, 0, 5);

$leaderboard = [];
$leaderboardQuery = $conn->query("
    SELECT full_name, COALESCE(total_xp,0) AS total_xp
    FROM users
    WHERE role = 'student'
    ORDER BY total_xp DESC, id ASC
    LIMIT 5
");
if ($leaderboardQuery) {
    while ($row = $leaderboardQuery->fetch_assoc()) {
        $leaderboard[] = $row;
    }
}

$quizError = $_SESSION['quiz_error'] ?? '';
unset($_SESSION['quiz_error']);

$currentQuestions = $questions;
$currentQuestionCount = count($currentQuestions);
$currentPageName = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>EcoQuest | Green Planet Challenge</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<style>
:root{--green:#16834a;--green2:#24a663;--dark:#103c2b;--ink:#17352a;--muted:#6b8277;--cream:#f5fbf5;--line:#e1eee4;--gold:#ffca62}
*{box-sizing:border-box}
body{margin:0;font-family:Inter,system-ui,sans-serif;background:linear-gradient(140deg,#f1faf0,#f8fcf8 48%,#e9f7ed);color:var(--ink);min-height:100vh}
body:before{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;background:radial-gradient(circle at 5% 12%,#bce9c64d,transparent 26%),radial-gradient(circle at 95% 24%,#d8efb84d,transparent 25%)}
.navbar-eco{background:rgba(255,255,255,.94);backdrop-filter:blur(14px);border-bottom:1px solid var(--line);position:sticky;top:0;z-index:50}
.brand-mark{width:42px;height:42px;border-radius:14px;display:grid;place-items:center;background:linear-gradient(145deg,#1a9657,#0c633a);color:#fff;font-size:21px;box-shadow:0 8px 20px #16834a30}
.brand-name{font-weight:900;letter-spacing:-.7px;color:var(--dark);font-size:21px}
.brand-name span{color:var(--green)}
.nav-link-eco{color:#527062;text-decoration:none;font-weight:700;font-size:13px;padding:10px 12px;border-radius:10px}
.nav-link-eco:hover,.nav-link-eco.active{color:var(--green);background:#eaf7ed}
.user-pill{background:#eff8f0;border:1px solid #d7ebda;padding:8px 12px;border-radius:30px;font-size:12px;font-weight:800;color:#28633f}
.page-wrap{max-width:1240px;margin:auto;padding:28px 20px 60px}
.hero{position:relative;overflow:hidden;border-radius:30px;padding:38px;background:linear-gradient(115deg,rgba(8,54,36,.94),rgba(16,112,64,.88)),url('https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=1800&q=85') center/cover;color:#fff;box-shadow:0 20px 45px #154b2b24}
.hero:after{content:"";position:absolute;width:270px;height:270px;right:-65px;top:-100px;border:1px solid #ffffff24;border-radius:50%;box-shadow:0 0 0 35px #ffffff09,0 0 0 70px #ffffff07}
.hero-content{position:relative;z-index:1;max-width:720px}
.eyebrow{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border:1px solid #ffffff35;border-radius:30px;background:#ffffff12;font-size:11px;letter-spacing:1.4px;text-transform:uppercase;font-weight:800}
.hero h1{font-size:clamp(32px,4vw,51px);line-height:1.08;letter-spacing:-1.7px;font-weight:900;margin:18px 0 13px}
.hero p{color:#e1f3e6;line-height:1.75;max-width:600px}
.hero-stats{display:flex;gap:22px;flex-wrap:wrap;margin-top:25px}
.hero-stat{display:flex;align-items:center;gap:10px;font-size:12px;font-weight:800}
.hero-stat i{width:37px;height:37px;display:grid;place-items:center;background:#ffffff1b;border:1px solid #ffffff26;border-radius:12px;color:#d5ff9b}
.section-head{display:flex;align-items:end;justify-content:space-between;gap:15px;margin:32px 0 16px}
.section-head h2{font-size:22px;font-weight:900;letter-spacing:-.6px;margin:0}
.section-head p{margin:6px 0 0;color:var(--muted);font-size:12px}
.panel{background:#fff;border:1px solid var(--line);border-radius:22px;padding:22px;box-shadow:0 10px 28px #163b2010}
.stat-card{height:100%;display:flex;align-items:center;gap:14px;background:#fff;border:1px solid var(--line);padding:19px;border-radius:20px;box-shadow:0 8px 24px #163b2008}
.stat-icon{width:47px;height:47px;border-radius:15px;display:grid;place-items:center;font-size:19px;flex-shrink:0}
.stat-card strong{display:block;font-size:24px;font-weight:900;line-height:1.1}
.stat-card small{display:block;color:var(--muted);font-size:11px;font-weight:700;margin-top:5px}
.quiz-card{height:100%;background:#fff;border:1px solid var(--line);border-radius:22px;padding:22px;transition:.25s;display:flex;flex-direction:column;box-shadow:0 8px 25px #163b2008}
.quiz-card:hover{transform:translateY(-5px);box-shadow:0 18px 34px #163b2015;border-color:#b8dfc1}
.quiz-card .icon-box{width:52px;height:52px;display:grid;place-items:center;border-radius:17px;background:#e8f7eb;color:var(--green);font-size:23px;margin-bottom:17px}
.quiz-card h3{font-size:17px;font-weight:900;line-height:1.4}
.quiz-card p{font-size:12px;color:var(--muted);line-height:1.7}
.tag{display:inline-flex;padding:6px 10px;border-radius:30px;background:#eff8f0;color:#287346;font-size:10px;font-weight:800}
.btn-eco{background:linear-gradient(135deg,#1d9958,#11713f);border:0;color:#fff!important;border-radius:12px;padding:12px 17px;font-size:12px;font-weight:900;box-shadow:0 8px 17px #16834a20}
.btn-eco:hover{filter:brightness(.95);transform:translateY(-1px)}
.btn-light-eco{background:#f1f8f2;border:1px solid #dceee0;color:#27653f;border-radius:12px;padding:11px 15px;font-size:12px;font-weight:800}
.quiz-shell{background:#fff;border:1px solid var(--line);border-radius:25px;overflow:hidden;box-shadow:0 15px 35px #163b2010}
.quiz-top{padding:22px 25px;background:linear-gradient(110deg,#edf9ef,#f9fcf7);border-bottom:1px solid var(--line)}
.quiz-body{padding:25px}
.progress{height:8px;background:#e9f2e9;border-radius:20px}
.progress-bar{background:linear-gradient(90deg,#1b9555,#8acb53);border-radius:20px;transition:width .25s}
.question-label{font-size:10px;letter-spacing:1.3px;text-transform:uppercase;color:var(--green);font-weight:900}
.question-title{font-size:clamp(19px,2.4vw,25px);font-weight:900;line-height:1.4;margin:12px 0 22px}
.option{display:flex;align-items:center;gap:13px;padding:14px 15px;border:1.5px solid #e2eee4;border-radius:15px;margin-bottom:10px;cursor:pointer;transition:.18s;background:#fff}
.option:hover{border-color:#8bc99c;background:#f7fcf7}
.option.selected{border-color:var(--green);background:#edf9ef;box-shadow:0 0 0 3px #16834a0d}
.option input{accent-color:var(--green);width:17px;height:17px;flex-shrink:0}
.option-letter{width:30px;height:30px;display:grid;place-items:center;background:#f0f5f0;color:#476653;border-radius:9px;font-size:11px;font-weight:900;flex-shrink:0}
.option.selected .option-letter{background:var(--green);color:#fff}
.option-text{font-size:13px;font-weight:650;line-height:1.5}
.timer{font-size:13px;font-weight:900;color:#28633f;background:#fff;border:1px solid #dceee0;padding:10px 13px;border-radius:12px}
.timer.warning{color:#c0392b;background:#fff1ef;border-color:#ffd2cc}
.question-dots{display:flex;flex-wrap:wrap;gap:8px;margin:18px 0}
.question-dot{width:34px;height:34px;border-radius:10px;border:1px solid #dceadd;background:#fff;color:#5c7765;font-size:11px;font-weight:900}
.question-dot.answered{background:#e5f6e9;border-color:#b7e2c1;color:#176f3b}
.question-dot.current{outline:3px solid #c9edcf;border-color:var(--green)}
.result-banner{border-radius:22px;padding:25px;background:linear-gradient(120deg,#0d5b37,#209657);color:#fff}
.result-score{font-size:46px;font-weight:900;letter-spacing:-2px}
.review-item{padding:17px;border:1px solid var(--line);border-radius:15px;margin-bottom:12px}
.review-correct{background:#f0faf2;border-color:#ccebd2}
.review-wrong{background:#fff7f4;border-color:#f2d6ce}
.mini-label{font-size:10px;text-transform:uppercase;letter-spacing:1px;font-weight:900;color:var(--muted)}
.table-eco{font-size:12px}
.table-eco th{color:#71877a;font-size:10px;text-transform:uppercase;letter-spacing:.7px}
.empty-state{padding:26px;border:1px dashed #cfe3d2;border-radius:18px;text-align:center;color:var(--muted);background:#f9fcf9}
.footer{color:#829387;text-align:center;font-size:11px;padding:25px 0}
@media(max-width:767px){.hero{padding:27px 23px;border-radius:23px}.page-wrap{padding:20px 13px 45px}.quiz-body{padding:18px}.quiz-top{padding:18px}.section-head{align-items:start;flex-direction:column}.hero h1{letter-spacing:-1px}.nav-link-eco{padding:7px}.result-score{font-size:38px}}
</style>
</head>
<body>
<nav class="navbar-eco">
  <div class="container-fluid px-3 px-lg-5 py-2 d-flex align-items-center justify-content-between gap-3">
    <a href="dashboard.php" class="d-flex align-items-center gap-2 text-decoration-none">
      <div class="brand-mark"><i class="fa-solid fa-leaf"></i></div>
      <div class="brand-name">Eco<span>Quest</span><div style="font-size:9px;letter-spacing:1.5px;color:#819588;font-weight:800">LEARN • PLAY • PROTECT</div></div>
    </a>
    <div class="d-none d-lg-flex align-items-center gap-1">
      <a class="nav-link-eco" href="dashboard.php"><i class="fa-solid fa-house me-1"></i> Dashboard</a>
      <a class="nav-link-eco active" href="<?= qh($currentPageName) ?>"><i class="fa-solid fa-brain me-1"></i> Quizzes</a>
      <a class="nav-link-eco" href="missions.php"><i class="fa-solid fa-bullseye me-1"></i> Missions</a>
      <a class="nav-link-eco" href="impact.php"><i class="fa-solid fa-earth-asia me-1"></i> My Impact</a>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="user-pill d-none d-sm-inline"><i class="fa-solid fa-leaf me-1"></i><?= qh($studentName) ?></span>
      <a class="btn-light-eco text-decoration-none" href="logout.php">Logout <i class="fa-solid fa-arrow-right-from-bracket ms-1"></i></a>
    </div>
  </div>
</nav>

<main class="page-wrap">
  <section class="hero">
    <div class="hero-content">
      <span class="eyebrow"><i class="fa-solid fa-seedling"></i> EcoQuest Learning Arena</span>
      <h1>Small answers.<br>Big impact for our planet.</h1>
      <p>Challenge your environmental knowledge, discover teacher-created quizzes, earn experience points, and grow into a Planet Protector — one question at a time.</p>
      <div class="hero-stats">
        <div class="hero-stat"><i class="fa-solid fa-bolt"></i><span>Earn XP for correct answers</span></div>
        <div class="hero-stat"><i class="fa-solid fa-trophy"></i><span>Climb the leaderboard</span></div>
        <div class="hero-stat"><i class="fa-solid fa-earth-americas"></i><span>Learn to protect nature</span></div>
      </div>
    </div>
  </section>

  <?php if ($quizError !== ''): ?>
    <div class="alert alert-warning mt-4 rounded-4"><?= qh($quizError) ?></div>
  <?php endif; ?>
  <?php if ($pageError !== ''): ?>
    <div class="alert alert-warning mt-4 rounded-4"><?= qh($pageError) ?></div>
  <?php endif; ?>

  <section class="mt-4">
    <div class="row g-3">
      <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-icon" style="background:#e6f7e9;color:#16834a"><i class="fa-solid fa-bolt"></i></div><div><strong><?= number_format($totalXP) ?></strong><small>Total XP</small></div></div></div>
      <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-icon" style="background:#fff3d9;color:#ad7615"><i class="fa-solid fa-ranking-star"></i></div><div><strong><?= number_format($studentLevel) ?></strong><small>Current Level</small></div></div></div>
      <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-icon" style="background:#e9f2ff;color:#3976bd"><i class="fa-solid fa-clipboard-check"></i></div><div><strong><?= $originalAttemptCount + $teacherAttemptCount ?></strong><small>Quizzes Completed</small></div></div></div>
      <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-icon" style="background:#f5eaff;color:#8a4db4"><i class="fa-solid fa-medal"></i></div><div><strong><?= $originalBestScore ?>%</strong><small>Best Green Planet Score</small></div></div></div>
    </div>
  </section>

  <?php if (!$showResult): ?>
  <section>
    <div class="section-head">
      <div><h2><i class="fa-solid fa-book-open-reader me-2" style="color:var(--green)"></i>Choose your challenge</h2><p>Play the EcoQuest challenge or take a quiz published by your teacher.</p></div>
      <?php if ($quizMode === 'teacher'): ?>
        <a href="<?= qh($currentPageName) ?>" class="btn-light-eco text-decoration-none"><i class="fa-solid fa-arrow-left me-1"></i> All quizzes</a>
      <?php endif; ?>
    </div>
    <div class="row g-3">
      <?php if ($teacherQuizId === 0): ?>
      <div class="col-md-6 col-xl-4">
        <div class="quiz-card">
          <div class="icon-box"><i class="fa-solid fa-earth-americas"></i></div>
          <div class="d-flex gap-2 flex-wrap mb-3"><span class="tag">ECOQUEST ORIGINAL</span><span class="tag"><?= count($originalQuestions) ?> questions</span></div>
          <h3>Green Planet Challenge</h3>
          <p>Explore climate action, biodiversity, renewable energy, waste reduction, and everyday sustainable habits.</p>
          <div class="mt-auto pt-3 d-flex justify-content-between align-items-center"><span class="mini-label"><i class="fa-solid fa-bolt me-1"></i>10 XP per correct answer</span><a href="<?= qh($currentPageName) ?>#quizArea" class="btn btn-eco text-decoration-none">Play now <i class="fa-solid fa-arrow-right ms-1"></i></a></div>
        </div>
      </div>
      <?php endif; ?>

      <?php foreach ($publishedQuizzes as $pq): ?>
        <?php if ((int)$pq['question_count'] < 1) continue; ?>
        <div class="col-md-6 col-xl-4">
          <div class="quiz-card">
            <div class="icon-box"><i class="fa-solid fa-graduation-cap"></i></div>
            <div class="d-flex flex-wrap gap-2 mb-3"><span class="tag"><?= qh($pq['topic']) ?></span><span class="tag"><?= (int)$pq['question_count'] ?> questions</span></div>
            <h3><?= qh($pq['title']) ?></h3>
            <p><?= qh($pq['description'] ?: 'A special environmental quiz prepared by your teacher.') ?></p>
            <div class="mt-auto pt-3">
              <div class="mini-label mb-3"><i class="fa-solid fa-chalkboard-user me-1"></i><?= qh($pq['teacher_name'] ?: 'EcoQuest Teacher') ?></div>
              <a href="<?= qh($currentPageName) ?>?teacher_quiz=<?= (int)$pq['id'] ?>#quizArea" class="btn btn-eco w-100 text-decoration-none">Attempt teacher quiz <i class="fa-solid fa-arrow-right ms-1"></i></a>
            </div>
          </div>
        </div>
      <?php endforeach; ?>

      <?php if (!$publishedQuizzes): ?>
        <div class="col-12"><div class="empty-state"><div class="fs-2 mb-2">🌱</div><strong>No published teacher quizzes yet</strong><div class="small mt-1">Your teacher's quizzes will appear here after they are published.</div></div></div>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($showResult): ?>
  <section class="mt-4">
    <div class="result-banner">
      <div class="row align-items-center g-3">
        <div class="col-md">
          <span class="eyebrow"><i class="fa-solid fa-circle-check"></i> Challenge completed</span>
          <h2 class="fw-black mt-3 mb-2" style="font-weight:900"><?= qh($resultData['title'] ?? 'Quiz completed') ?></h2>
          <p class="mb-0" style="color:#d8f1df">Great effort, <?= qh($studentName) ?>! Every answer is a step toward a greener future.</p>
        </div>
        <div class="col-md-auto text-md-end">
          <div class="result-score"><?= (int)$resultData['percentage'] ?>%</div>
          <div class="small"><?= (int)$resultData['score'] ?> correct out of <?= (int)$resultData['total'] ?></div>
          <div class="mt-2"><span class="badge rounded-pill text-bg-warning text-dark px-3 py-2"><i class="fa-solid fa-bolt me-1"></i>+<?= (int)$resultData['xp'] ?> XP</span></div>
        </div>
      </div>
    </div>
    <div class="d-flex gap-2 flex-wrap mt-3">
      <a href="<?= qh($currentPageName) ?>" class="btn btn-eco text-decoration-none"><i class="fa-solid fa-rotate me-1"></i> Try another quiz</a>
      <?php if (!empty($resultData['teacher_quiz_id'])): ?>
        <a href="<?= qh($currentPageName) ?>?teacher_quiz=<?= (int)$resultData['teacher_quiz_id'] ?>" class="btn-light-eco text-decoration-none">Retry this quiz</a>
      <?php endif; ?>
    </div>
    <div class="section-head"><div><h2>Answer review</h2><p>Review the correct answers and reinforce what you learned.</p></div></div>
    <?php foreach (($resultData['review'] ?? []) as $i => $item): ?>
      <div class="review-item <?= !empty($item['correct']) ? 'review-correct' : 'review-wrong' ?>">
        <div class="d-flex align-items-start gap-3">
          <div class="fs-4"><?= !empty($item['correct']) ? '✅' : '📘' ?></div>
          <div class="flex-grow-1">
            <div class="mini-label mb-2">Question <?= $i + 1 ?> · <?= qh($item['category'] ?? 'Environment') ?></div>
            <div class="fw-bold mb-2"><?= qh($item['question']) ?></div>
            <div class="small mb-1">Your answer:
              <strong><?= isset($item['options'][$item['selected']]) && $item['selected'] >= 0 ? qh($item['options'][$item['selected']]) : 'Not answered' ?></strong>
            </div>
            <div class="small">Correct answer: <strong><?= qh($item['options'][$item['answer']] ?? '') ?></strong></div>
            <div class="small text-secondary mt-2"><?= qh($item['fact'] ?? '') ?></div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
  <?php else: ?>

  <section id="quizArea" class="mt-4">
    <div class="quiz-shell">
      <div class="quiz-top">
        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
          <div>
            <div class="question-label"><i class="fa-solid fa-leaf me-1"></i><?= $quizMode === 'teacher' ? 'TEACHER CHALLENGE' : 'ECOQUEST ORIGINAL' ?></div>
            <h2 class="h4 fw-bold mt-2 mb-1"><?= qh($quizTitle) ?></h2>
            <div class="small text-secondary"><?= qh($quizDescription) ?></div>
          </div>
          <div class="timer" id="timer"><i class="fa-regular fa-clock me-2"></i><span id="timerText">10:00</span></div>
        </div>
        <div class="d-flex justify-content-between small fw-bold mt-4 mb-2"><span id="progressLabel">Question 1 of <?= $currentQuestionCount ?></span><span id="progressPercent">0% complete</span></div>
        <div class="progress"><div class="progress-bar" id="progressBar" style="width:0%"></div></div>
      </div>
      <div class="quiz-body">
        <form method="POST" id="quizForm" autocomplete="off">
          <input type="hidden" name="csrf_token" value="<?= qh($csrf) ?>">
          <input type="hidden" name="submit_quiz" value="1">
          <input type="hidden" name="teacher_quiz_id" value="<?= $quizMode === 'teacher' ? (int)$teacherQuizId : 0 ?>">
          <div class="row g-4">
            <div class="col-lg-8">
              <div id="questionArea">
                <?php foreach ($currentQuestions as $index => $question): ?>
                  <div class="question-slide <?= $index === 0 ? '' : 'd-none' ?>" data-question="<?= $index ?>">
                    <div class="d-flex align-items-center gap-2 mb-2"><span style="font-size:24px"><?= qh($question['image'] ?? '🌱') ?></span><span class="tag"><?= qh($question['category']) ?></span></div>
                    <div class="question-label">QUESTION <?= $index + 1 ?></div>
                    <h3 class="question-title"><?= qh($question['question']) ?></h3>
                    <div class="options-list">
                      <?php foreach ($question['options'] as $optionIndex => $option): ?>
                        <label class="option" data-option>
                          <input type="radio" name="answers[<?= $index ?>]" value="<?= $optionIndex ?>">
                          <span class="option-letter"><?= chr(65 + $optionIndex) ?></span>
                          <span class="option-text"><?= qh($option) ?></span>
                        </label>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
              <div class="d-flex justify-content-between align-items-center gap-2 mt-4">
                <button type="button" class="btn-light-eco" id="prevBtn"><i class="fa-solid fa-arrow-left me-1"></i> Previous</button>
                <span class="small text-secondary" id="answeredLabel">0 answered</span>
                <button type="button" class="btn btn-eco" id="nextBtn">Next <i class="fa-solid fa-arrow-right ms-1"></i></button>
                <button type="submit" class="btn btn-eco d-none" id="submitBtn" onclick="return confirm('Submit your quiz now? You cannot change your answers after submission.')">Finish quiz <i class="fa-solid fa-check ms-1"></i></button>
              </div>
            </div>
            <div class="col-lg-4">
              <div class="panel">
                <div class="d-flex align-items-center justify-content-between"><strong class="small">Question navigator</strong><span class="tag">LIVE</span></div>
                <div class="question-dots" id="questionDots">
                  <?php foreach ($currentQuestions as $index => $question): ?>
                    <button type="button" class="question-dot <?= $index === 0 ? 'current' : '' ?>" data-go="<?= $index ?>"><?= $index + 1 ?></button>
                  <?php endforeach; ?>
                </div>
                <hr style="border-color:var(--line)">
                <div class="d-flex align-items-center gap-2 mb-3"><span class="tag">●</span><span class="small text-secondary">Answered</span><span class="ms-auto fw-bold" id="sideAnswered">0</span></div>
                <div class="d-flex align-items-center gap-2 mb-3"><span class="tag" style="background:#f3f5f3;color:#65796b">○</span><span class="small text-secondary">Not answered</span><span class="ms-auto fw-bold" id="sideUnanswered"><?= $currentQuestionCount ?></span></div>
                <div class="p-3 rounded-4 mt-3" style="background:#f0f9f1">
                  <div class="fw-bold small mb-1"><i class="fa-solid fa-lightbulb me-1" style="color:#c18a19"></i> Eco tip</div>
                  <div class="small text-secondary" style="line-height:1.7">Take your time, read each question carefully, and think about how small daily actions can protect the planet.</div>
                </div>
                <div class="small text-secondary mt-3"><i class="fa-solid fa-shield-halved me-1"></i> Your answers are checked securely on the server.</div>
              </div>
            </div>
          </div>
        </form>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <div class="row g-4 mt-3">
    <div class="col-lg-7">
      <div class="panel h-100">
        <div class="d-flex justify-content-between align-items-center mb-3"><div><h3 class="h5 fw-bold mb-1">Recent quiz activity</h3><div class="small text-secondary">Your latest EcoQuest attempts</div></div><i class="fa-solid fa-clock-rotate-left fs-4" style="color:var(--green)"></i></div>
        <?php if ($recentAttempts): ?>
          <div class="table-responsive"><table class="table table-eco align-middle mb-0"><thead><tr><th>Quiz</th><th>Score</th><th>XP</th><th>Date</th></tr></thead><tbody>
          <?php foreach ($recentAttempts as $attempt): ?>
            <tr>
              <td><div class="fw-bold"><?= qh($attempt['title']) ?></div><div class="text-secondary" style="font-size:10px"><?= qh($attempt['source']) ?></div></td>
              <td><span class="tag"><?= (int)$attempt['score'] ?>/<?= (int)$attempt['total_questions'] ?></span></td>
              <td><?= $attempt['xp_earned'] === null ? '—' : '+' . (int)$attempt['xp_earned'] ?></td>
              <td class="text-secondary"><?= qh(date('d M', strtotime($attempt['attempted_at']))) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody></table></div>
        <?php else: ?>
          <div class="empty-state"><div class="fs-3 mb-2">📝</div><strong>No attempts yet</strong><div class="small mt-1">Complete your first quiz to start building your learning record.</div></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="panel h-100">
        <div class="d-flex justify-content-between align-items-center mb-3"><div><h3 class="h5 fw-bold mb-1">Planet Protector leaderboard</h3><div class="small text-secondary">Students ranked by total XP</div></div><i class="fa-solid fa-trophy fs-4" style="color:#d9a12a"></i></div>
        <?php if ($leaderboard): ?>
          <?php foreach ($leaderboard as $i => $leader): ?>
            <div class="d-flex align-items-center gap-3 py-3 <?= $i < count($leaderboard)-1 ? 'border-bottom' : '' ?>" style="border-color:var(--line)!important">
              <div class="rounded-3 d-grid place-items-center text-center" style="width:36px;height:36px;line-height:36px;background:<?= $i===0?'#fff2cd':($i===1?'#edf1f3':($i===2?'#f9e6d8':'#edf8ef')) ?>;font-weight:900"><?= $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':($i+1))) ?></div>
              <div class="flex-grow-1 fw-bold small"><?= qh($leader['full_name']) ?><?= ((int)$leader['total_xp'] === $totalXP && $leader['full_name'] === $studentName) ? ' (You)' : '' ?></div>
              <div class="fw-bold small" style="color:var(--green)"><?= number_format((int)$leader['total_xp']) ?> XP</div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state">Leaderboard will appear once students start earning XP.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="footer">© <?= date('Y') ?> EcoQuest · Learn today, protect tomorrow <span class="mx-1">🌿</span></div>
</main>

<script>
(() => {
  const slides = Array.from(document.querySelectorAll('.question-slide'));
  const form = document.getElementById('quizForm');
  if (!form || !slides.length) return;

  const dots = Array.from(document.querySelectorAll('[data-go]'));
  const prevBtn = document.getElementById('prevBtn');
  const nextBtn = document.getElementById('nextBtn');
  const submitBtn = document.getElementById('submitBtn');
  const progressBar = document.getElementById('progressBar');
  const progressLabel = document.getElementById('progressLabel');
  const progressPercent = document.getElementById('progressPercent');
  const answeredLabel = document.getElementById('answeredLabel');
  const sideAnswered = document.getElementById('sideAnswered');
  const sideUnanswered = document.getElementById('sideUnanswered');
  const timerBox = document.getElementById('timer');
  const timerText = document.getElementById('timerText');

  let current = 0;
  let seconds = 600;
  let started = false;
  const total = slides.length;

  function answeredCount() {
    let count = 0;
    for (let i = 0; i < total; i++) {
      if (form.querySelector('input[name="answers[' + i + ']"]:checked')) count++;
    }
    return count;
  }

  function updateProgress() {
    const count = answeredCount();
    const percent = Math.round((count / total) * 100);
    progressBar.style.width = percent + '%';
    progressLabel.textContent = 'Question ' + (current + 1) + ' of ' + total;
    progressPercent.textContent = percent + '% answered';
    answeredLabel.textContent = count + ' answered';
    sideAnswered.textContent = count;
    sideUnanswered.textContent = total - count;

    dots.forEach((dot, i) => {
      dot.classList.toggle('current', i === current);
      dot.classList.toggle('answered', !!form.querySelector('input[name="answers[' + i + ']"]:checked'));
    });

    prevBtn.disabled = current === 0;
    nextBtn.classList.toggle('d-none', current === total - 1);
    submitBtn.classList.toggle('d-none', current !== total - 1);
  }

  function showQuestion(index) {
    current = Math.max(0, Math.min(total - 1, index));
    slides.forEach((slide, i) => slide.classList.toggle('d-none', i !== current));
    updateProgress();
  }

  function startTimer() {
    if (started) return;
    started = true;
    const tick = () => {
      const mins = Math.floor(seconds / 60);
      const secs = seconds % 60;
      timerText.textContent = String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
      if (seconds <= 60) timerBox.classList.add('warning');
      if (seconds <= 0) {
        clearInterval(timerInterval);
        alert('Time is up! Your quiz will be submitted now.');
        form.requestSubmit();
        return;
      }
      seconds--;
    };
    tick();
    const timerInterval = setInterval(tick, 1000);
  }

  form.addEventListener('change', (event) => {
    if (event.target.matches('input[type="radio"]')) {
      const slide = event.target.closest('.question-slide');
      if (slide) {
        slide.querySelectorAll('.option').forEach(label => label.classList.remove('selected'));
        const label = event.target.closest('.option');
        if (label) label.classList.add('selected');
      }
      updateProgress();
    }
  });

  prevBtn.addEventListener('click', () => showQuestion(current - 1));
  nextBtn.addEventListener('click', () => showQuestion(current + 1));
  dots.forEach(dot => dot.addEventListener('click', () => showQuestion(Number(dot.dataset.go))));

  form.addEventListener('submit', (event) => {
    if (answeredCount() === 0 && !confirm('You have not answered any questions. Submit anyway?')) {
      event.preventDefault();
      return;
    }
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Saving result...';
  });

  document.querySelectorAll('.option').forEach(label => {
    const radio = label.querySelector('input');
    if (radio && radio.checked) label.classList.add('selected');
  });

  showQuestion(0);
  startTimer();
})();
</script>
</body>
</html>
