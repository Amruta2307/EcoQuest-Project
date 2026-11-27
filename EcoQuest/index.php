

<?php
session_start();
require_once __DIR__ . "/db.php";

$pageTitle = "EcoQuest | Environmental Education for a Greener Future";
$authMessage = "";
$authMode = "register";

if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["auth_action"])) {

    $authMode = $_POST["auth_action"] === "login"
        ? "login" : "register";

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
        $password === "") {
        $authMessage = "Please enter a valid email and password.";
    } elseif ($authMode === "register") {
        $fullName = trim($_POST["full_name"] ?? "");
        $username = trim($_POST["username"] ?? "");
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if ($fullName === "" || $username === "") {
            $authMessage = "Please complete all required fields.";
        } elseif (strlen($username) < 3 ||
                  strlen($username) > 50) {
            $authMessage = "Username must be 3–50 characters.";
        } elseif (strlen($password) < 8) {
            $authMessage = "Password must be at least 8 characters.";
        } elseif ($password !== $confirmPassword) {
            $authMessage = "Passwords do not match.";
        } else {
            $check = $conn->prepare(
                "SELECT id FROM users WHERE email = ? OR username = ?"
            );
            $check->bind_param("ss", $email, $username);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                $authMessage = "That email or username is already registered.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $role = "student";

                $stmt = $conn->prepare(
                    "INSERT INTO users
                    (full_name, username, email, password_hash, role)
                    VALUES (?, ?, ?, ?, ?)"
                );
                $stmt->bind_param(
                    "sssss", $fullName, $username, $email, $hash, $role
                );

                if ($stmt->execute()) {
                    session_regenerate_id(true);
                    $_SESSION["user_id"] = $stmt->insert_id;
                    $_SESSION["full_name"] = $fullName;
                    $_SESSION["username"] = $username;
                    $_SESSION["email"] = $email;
                    $_SESSION["role"] = $role;

                    $stmt->close();
                    $check->close();
                    header("Location: dashboard.php");
                    exit;
                } else {
                    $authMessage = "Registration failed. Please try again.";
                }
                $stmt->close();
            }
            $check->close();
        }
    } else {
        $requestedRole = $_POST["requested_role"] ?? "student";

        $stmt = $conn->prepare(
            "SELECT id, full_name, username, email, password_hash,
                    role, total_xp, level
             FROM users WHERE email = ? LIMIT 1"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows === 1) {
            $stmt->bind_result(
                $id, $fullName, $username, $dbEmail,
                $passwordHash, $role, $totalXp, $level
            );
            $stmt->fetch();

            $roleAllowed = (
    $requestedRole === "student" && $role === "student"
) || (
    $requestedRole === "teacher" &&
    in_array($role, ["teacher", "admin"], true)
);
            
if (password_verify($password, $passwordHash) &&
    $roleAllowed) {

    session_regenerate_id(true);

    $_SESSION["user_id"] = (int) $id;
    $_SESSION["full_name"] = $fullName;
    $_SESSION["username"] = $username;
    $_SESSION["email"] = $dbEmail;
    $_SESSION["role"] = $role;
    $_SESSION["total_xp"] = $totalXp;
    $_SESSION["level"] = $level;

    $stmt->close();

    // Redirect according to the verified database role.
    if ($role === "admin") {
        header("Location: admin_dashboard.php");
        exit;
    }

    if ($role === "teacher") {
        header("Location: teacher_dashboard.php");
        exit;
    }

    if ($role === "student") {
        header("Location: dashboard.php");
        exit;
    }

    // Fallback for an unexpected role.
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}

        }

        $authMessage = "Invalid login details or account type.";
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#073d2c">
<meta name="description" content="EcoQuest is a gamified environmental education platform for schools and colleges.">
<title><?= htmlspecialchars($pageTitle) ?></title>

<!-- Bootstrap 5 and Bootstrap Icons -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --forest: #073d2c;
    --forest2: #0d593b;
    --green: #18864b;
    --lime: #b9f27c;
    --pale: #eff8f1;
    --cream: #f7faf7;
    --text: #193a2b;
    --muted: #66766b;
    --border: #e2ebe4;
}

* { box-sizing: border-box; }

html {
    scroll-behavior: smooth;
    scroll-padding-top: 90px;
}

body {
    margin: 0;
    font-family: "DM Sans", sans-serif;
    color: var(--text);
    overflow-x: hidden;
}

h1, h2, h3, h4, .navbar-brand {
    font-family: "Outfit", sans-serif;
}

a { text-decoration: none; }

.top-strip {
    background: #062c21;
    color: #e5f5e9;
    padding: 9px 0;
    font-size: .76rem;
}

.top-strip a { color: white; }
.top-strip a:hover { color: var(--lime); }

.main-nav {
    background: rgba(255,255,255,.97);
    box-shadow: 0 4px 22px rgba(0,0,0,.055);
    position: sticky;
    top: 0;
    z-index: 1000;
}

.navbar { padding: 13px 0; }

.brand-icon {
    height: 45px;
    width: 45px;
    display: inline-grid;
    place-items: center;
    background: linear-gradient(140deg, #32c878, #087342);
    border-radius: 14px;
    color: white;
    font-size: 1.5rem;
    margin-right: 9px;
}

.navbar-brand {
    display: flex;
    align-items: center;
    font-size: 1.55rem;
    font-weight: 800;
    color: var(--forest);
    letter-spacing: -.7px;
}

.brand-caption {
    display: block;
    font-family: "DM Sans", sans-serif;
    font-size: .64rem;
    font-weight: 600;
    letter-spacing: 0;
    color: #75847a;
    margin-top: -3px;
}

.navbar-nav { gap: 3px; }

.nav-link {
    font-size: .86rem;
    font-weight: 700;
    color: #40564a;
    border-radius: 9px;
    padding: 11px 12px !important;
    transition: .2s;
}

.nav-link:hover, .nav-link.active {
    color: var(--green);
    background: #edf7ef;
}

.btn-eco {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    background: var(--green);
    border: 1px solid var(--green);
    color: white;
    border-radius: 50px;
    padding: 12px 22px;
    font-weight: 800;
    font-size: .88rem;
    transition: .25s;
}

.btn-eco:hover {
    background: #106a3a;
    border-color: #106a3a;
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px #18864b35;
}

.btn-outline-eco {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    color: var(--forest);
    border: 1px solid #cbded0;
    border-radius: 50px;
    padding: 12px 22px;
    background: white;
    font-weight: 800;
    font-size: .88rem;
    transition: .25s;
}

.btn-outline-eco:hover {
    background: var(--pale);
    color: var(--green);
    border-color: var(--green);
}

/* HERO */
.hero {
    min-height: 640px;
    display: flex;
    align-items: center;
    position: relative;
    color: white;
    background:
        linear-gradient(90deg,
            rgba(3,35,25,.95) 0%,
            rgba(4,47,31,.85) 42%,
            rgba(4,47,31,.40) 72%,
            rgba(4,47,31,.15) 100%),
        url("https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=2000&q=85")
        center / cover no-repeat;
}

.hero-content {
    max-width: 740px;
    padding: 78px 0 85px;
    animation: enter .8s ease both;
}

.hero-label {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 10px 16px;
    background: #ffffff15;
    border: 1px solid #ffffff50;
    border-radius: 50px;
    font-size: .77rem;
    font-weight: 800;
    letter-spacing: 1px;
    color: #e3ffea;
    backdrop-filter: blur(8px);
}

.live-dot {
    width: 9px;
    height: 9px;
    background: #81f3a6;
    border-radius: 50%;
    box-shadow: 0 0 0 5px #81f3a620;
}

.hero h1 {
    margin: 27px 0 20px;
    color: white;
    font-size: clamp(3rem, 6.4vw, 5.5rem);
    font-weight: 800;
    letter-spacing: -2.8px;
    line-height: 1.03;
}

.hero h1 span { color: var(--lime); }

.hero-subtitle {
    font-size: clamp(1.05rem, 2vw, 1.35rem);
    font-weight: 700;
    line-height: 1.5;
    max-width: 650px;
}

.hero-description {
    max-width: 580px;
    margin-top: 16px;
    color: #dfede4;
    line-height: 1.9;
    font-size: .97rem;
}

.hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 13px;
    margin-top: 28px;
}

.hero .btn-eco {
    padding: 15px 25px;
}

.btn-glass {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    border: 1px solid #ffffffa0;
    border-radius: 50px;
    color: white;
    background: #ffffff12;
    padding: 14px 24px;
    font-size: .9rem;
    font-weight: 800;
    transition: .25s;
}

.btn-glass:hover {
    background: white;
    color: var(--forest);
}

.hero-trust {
    margin-top: 26px;
    color: #d9e9de;
    font-size: .82rem;
}

.hero-trust i {
    color: var(--lime);
    font-size: 1.05rem;
    margin-right: 7px;
}

/* QUICK HIGHLIGHTS */
.highlights {
    background: white;
    border-bottom: 1px solid var(--border);
    padding: 25px 0;
}

.highlight {
    text-align: center;
    padding: 12px;
    height: 100%;
    border-right: 1px solid var(--border);
}

.highlight:last-child { border: 0; }

.highlight i {
    color: var(--green);
    font-size: 1.9rem;
}

.highlight h3 {
    font-size: .94rem;
    font-weight: 800;
    margin: 9px 0 5px;
}

.highlight p {
    color: var(--muted);
    font-size: .78rem;
    margin: 0;
    line-height: 1.6;
}

/* SHARED SECTION STYLES */
.section-space { padding: 85px 0; }

.section-label {
    text-transform: uppercase;
    letter-spacing: 2px;
    font-size: .76rem;
    font-weight: 800;
    color: var(--green);
    margin-bottom: 13px;
}

.section-title {
    font-size: clamp(2rem, 4vw, 3.1rem);
    font-weight: 800;
    letter-spacing: -1.1px;
    line-height: 1.15;
    color: var(--forest);
}

.section-text {
    color: var(--muted);
    line-height: 1.9;
    font-size: .94rem;
}

.section-heading {
    max-width: 720px;
    margin: 0 auto 45px;
}

/* ABOUT */
.about-image-wrap {
    position: relative;
    padding: 0 16px 17px 0;
}

.about-image {
    height: 420px;
    width: 100%;
    object-fit: cover;
    border-radius: 23px;
    display: block;
}

.image-note {
    position: absolute;
    right: 0;
    bottom: 0;
    display: flex;
    align-items: center;
    gap: 12px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 16px;
    box-shadow: 0 12px 30px #183c2612;
}

.image-note-icon {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    background: #e4f6e9;
    display: grid;
    place-items: center;
    color: var(--green);
    font-size: 1.4rem;
}

.image-note strong {
    display: block;
    font-size: .94rem;
    font-family: "Outfit", sans-serif;
}

.image-note small { color: var(--muted); }

.about-point {
    display: flex;
    gap: 13px;
    margin-top: 21px;
}

.about-point > i {
    font-size: 1.25rem;
    color: var(--green);
    margin-top: 2px;
}

.about-point h3 {
    font-size: 1rem;
    font-weight: 800;
    margin-bottom: 5px;
}

.about-point p {
    font-size: .86rem;
    line-height: 1.7;
    color: var(--muted);
    margin: 0;
}

/* FEATURE CARDS */
.features-section { background: var(--cream); }

.feature-card {
    background: white;
    height: 100%;
    padding: 27px;
    border: 1px solid var(--border);
    border-radius: 19px;
    transition: .3s;
}

.feature-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 17px 38px #123b2512;
    border-color: #c2e3cc;
}

.feature-icon {
    height: 54px;
    width: 54px;
    display: grid;
    place-items: center;
    border-radius: 16px;
    font-size: 1.5rem;
    margin-bottom: 20px;
}

.feature-card h3 {
    font-size: 1.13rem;
    font-weight: 800;
    margin-bottom: 10px;
}

.feature-card p {
    color: var(--muted);
    line-height: 1.8;
    font-size: .86rem;
    margin: 0;
}

.c-green { background: #e1f6e8; color: #16864b; }
.c-blue { background: #e5f0ff; color: #1c68ac; }
.c-gold { background: #fff2d5; color: #a66d00; }
.c-purple { background: #f0e7ff; color: #8151b7; }
.c-red { background: #ffe9e3; color: #c05b43; }
.c-teal { background: #def5f0; color: #087b67; }

/* PORTAL CARDS */
.portal-section {
    background: linear-gradient(180deg, white, #f3f8f4);
}

.portal-card {
    height: 100%;
    background: white;
    border: 1px solid var(--border);
    border-radius: 22px;
    overflow: hidden;
    box-shadow: 0 8px 25px #183d2810;
    transition: .3s;
}

.portal-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 18px 40px #183d2818;
}

.portal-banner {
    height: 225px;
    overflow: hidden;
    position: relative;
}

.portal-banner img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .5s;
}

.portal-card:hover .portal-banner img { transform: scale(1.05); }

.portal-banner::after {
    content: "";
    position: absolute;
    inset: 50% 0 0;
    background: linear-gradient(transparent, #062b20a0);
}

.portal-content { padding: 27px; }

.portal-tag {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 12px;
    border-radius: 50px;
    font-size: .73rem;
    font-weight: 800;
    background: #e4f6e9;
    color: #147442;
    margin-bottom: 13px;
}

.portal-tag.blue {
    color: #165ca3;
    background: #e6f0ff;
}

.portal-content h3 {
    font-size: 1.48rem;
    font-weight: 800;
    margin-bottom: 10px;
}

.portal-content > p {
    color: var(--muted);
    font-size: .88rem;
    line-height: 1.8;
}

.portal-list {
    list-style: none;
    padding: 0;
    margin: 19px 0 24px;
}

.portal-list li {
    display: flex;
    gap: 10px;
    margin: 12px 0;
    color: #43564a;
    font-size: .85rem;
}

.portal-list i {
    color: var(--green);
    margin-top: 2px;
}

.portal-button {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: none;
    border-radius: 50px;
    padding: 14px;
    background: var(--forest);
    color: white;
    font-weight: 800;
    transition: .25s;
}

.portal-button:hover { background: var(--green); color: white; }
.portal-button.blue { background: #185fa8; }
.portal-button.blue:hover { background: #104b88; }

/* MISSIONS */
.mission-card {
    border: 1px solid var(--border);
    border-radius: 19px;
    overflow: hidden;
    height: 100%;
    background: white;
    transition: .3s;
}

.mission-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 16px 38px #173c2512;
}

.mission-image-wrap {
    height: 205px;
    overflow: hidden;
    position: relative;
}

.mission-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .5s;
}

.mission-card:hover .mission-image { transform: scale(1.06); }

.mission-tag {
    position: absolute;
    left: 14px;
    top: 14px;
    padding: 7px 12px;
    border-radius: 50px;
    background: white;
    color: var(--forest);
    font-size: .75rem;
    font-weight: 800;
}

.mission-body { padding: 22px; }

.mission-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    font-size: .76rem;
    color: var(--muted);
}

.xp {
    background: #fff3d4;
    color: #946300;
    padding: 6px 10px;
    border-radius: 50px;
    font-weight: 800;
}

.mission-body h3 {
    font-size: 1.2rem;
    font-weight: 800;
    margin: 15px 0 9px;
}

.mission-body p {
    font-size: .86rem;
    color: var(--muted);
    line-height: 1.8;
    min-height: 76px;
}

/* SDG STRIP */
.sdg-section {
    background:
        linear-gradient(100deg, #063b2bdf, #0d7548e8),
        url("https://images.unsplash.com/photo-1448375240586-882707db888b?auto=format&fit=crop&w=1800&q=80")
        center / cover;
    color: white;
    padding: 48px 0;
}

.sdg-box {
    height: 100%;
    text-align: center;
    padding: 15px 10px;
}

.sdg-box i {
    font-size: 2rem;
    color: var(--lime);
}

.sdg-box h3 {
    font-size: 1rem;
    font-weight: 800;
    margin: 10px 0 6px;
}

.sdg-box p {
    color: #d8eee0;
    font-size: .78rem;
    line-height: 1.7;
    margin: 0;
}

/* CALL TO ACTION */
.cta {
    color: white;
    background:
        radial-gradient(circle at 90% 20%, #6ae99d25, transparent 32%),
        linear-gradient(120deg, #073d2c, #147c49);
    border-radius: 26px;
    padding: 52px;
}

.cta h2 {
    font-size: clamp(2rem, 4vw, 3rem);
    font-weight: 800;
    line-height: 1.15;
}

.cta p {
    color: #d8eee0;
    line-height: 1.8;
    max-width: 590px;
}

.btn-white {
    background: white;
    color: var(--forest);
    border-radius: 50px;
    padding: 14px 23px;
    border: none;
    font-weight: 800;
    transition: .25s;
}

.btn-white:hover {
    background: var(--lime);
    color: var(--forest);
    transform: translateY(-2px);
}

/* FOOTER */
.footer {
    background: #052a20;
    color: #d9e9de;
    padding: 55px 0 20px;
}

.footer-brand {
    color: white;
    font-family: "Outfit", sans-serif;
    font-size: 1.5rem;
    font-weight: 800;
}

.footer-description {
    max-width: 370px;
    color: #b9d0c0;
    line-height: 1.9;
    font-size: .86rem;
}

.footer h3 {
    color: white;
    font-size: 1rem;
    font-weight: 800;
    margin-bottom: 18px;
}

.footer-links {
    display: grid;
    gap: 13px;
}

.footer-links a {
    color: #c8dbcf;
    font-size: .85rem;
}

.footer-links a:hover { color: var(--lime); }

.footer-bottom {
    border-top: 1px solid #ffffff20;
    margin-top: 35px;
    padding-top: 20px;
    font-size: .76rem;
    color: #b9d0c0;
}

/* AUTH MODAL */
.modal-content {
    border: none;
    border-radius: 21px;
    overflow: hidden;
}

.modal-header {
    background: var(--pale);
    border-bottom: 1px solid var(--border);
    padding: 22px;
}

.modal-body { padding: 28px; }

.form-label {
    font-size: .86rem;
    font-weight: 700;
}

.form-control, .form-select {
    min-height: 46px;
    border-radius: 11px;
    border: 1px solid #d8e5db;
}

.form-control:focus, .form-select:focus {
    border-color: var(--green);
    box-shadow: 0 0 0 .2rem #18864b20;
}

.auth-switch {
    color: var(--green);
    background: none;
    border: none;
    font-weight: 800;
}

/* SCROLL REVEAL */
.reveal {
    opacity: 0;
    transform: translateY(22px);
    transition: opacity .7s ease, transform .7s ease;
}

.reveal.visible {
    opacity: 1;
    transform: translateY(0);
}

@keyframes enter {
    from { opacity: 0; transform: translateY(22px); }
    to { opacity: 1; transform: translateY(0); }
}

@media(max-width: 991px) {
    .navbar-collapse { padding-top: 15px; }
    .navbar-nav { align-items: stretch !important; }
    .nav-link { padding: 12px !important; }
    .nav-actions { padding-top: 12px; }
    .highlight { border-right: 0; }
}

@media(max-width: 767px) {
    .section-space { padding: 62px 0; }

    .hero {
        min-height: 600px;
        background-image:
            linear-gradient(90deg, #03291feF, #063c2eb5),
            url("https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=1200&q=80");
        background-position: center;
    }

    .hero-content { padding: 62px 0; }

    .hero h1 {
        font-size: clamp(2.8rem, 11vw, 4rem);
        letter-spacing: -1.5px;
    }

    .hero-actions .btn { width: 100%; }

    .about-image { height: 310px; }

    .cta { padding: 32px 24px; }

    .mission-body p { min-height: auto; }
}

@media(prefers-reduced-motion: reduce) {
    html { scroll-behavior: auto; }
    *, *::before, *::after {
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
    }
    .reveal { opacity: 1; transform: none; }
}
</style>
</head>

<body>

<!-- TOP INFORMATION BAR -->
<div class="top-strip">
    <div class="container d-flex justify-content-between align-items-center gap-3">
        <span><i class="bi bi-globe-asia-australia me-2"></i>Environmental Education for Schools &amp; Colleges</span>
        <div class="d-flex gap-3">
            <a href="#portals" data-auth="login" data-role="student"><i class="bi bi-box-arrow-in-right me-1"></i>Login</a>
            <a href="#portals" data-auth="register"><i class="bi bi-person-plus me-1"></i>Register</a>
        </div>
    </div>
</div>

<!-- NAVBAR -->
<header class="main-nav">
<nav class="navbar navbar-expand-lg">
<div class="container">

    <a class="navbar-brand" href="#home">
        <span class="brand-icon"><i class="bi bi-leaf-fill"></i></span>
        <span>
            EcoQuest<span style="color:#18864b">.</span>
            <span class="brand-caption">Gamified Environmental Education</span>
        </span>
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
        data-bs-target="#mainNavbar" aria-controls="mainNavbar"
        aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNavbar">
        <ul class="navbar-nav mx-auto align-items-lg-center mt-3 mt-lg-0">
            <li class="nav-item"><a class="nav-link active" href="#home">Home</a></li>
            <li class="nav-item"><a class="nav-link" href="#about">About Us</a></li>
            <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
            <li class="nav-item"><a class="nav-link" href="#missions">Eco Missions</a></li>
            <li class="nav-item"><a class="nav-link" href="#portals">Portals</a></li>
            <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
        </ul>

        <button class="btn btn-eco mt-3 mt-lg-0" data-auth="register">
            Get Started <i class="bi bi-arrow-up-right"></i>
        </button>
    </div>

</div>
</nav>
</header>

<main>

<!-- HERO SECTION -->
<section class="hero" id="home">
<div class="container">
    <div class="hero-content">

        <div class="hero-label">
            <span class="live-dot"></span>
            LEARN • PLAY • PROTECT
        </div>

        <h1>Small Actions.<br><span>Greener Future.</span></h1>

        <div class="hero-subtitle">
            Gamified Environmental Education for Schools &amp; Colleges
        </div>

        <p class="hero-description">
            Discover the environment through interactive quizzes, exciting
            eco-missions and collaborative challenges. Earn rewards, build
            sustainable habits and turn your learning into real-world action.
            Together, let's make our planet greener.
        </p>

        <div class="hero-actions">
            <button class="btn btn-eco" data-auth="register">
                Start Your Journey <i class="bi bi-arrow-right"></i>
            </button>
            <a href="#features" class="btn-glass">
                <i class="bi bi-play-circle"></i> Explore Platform
            </a>
        </div>

        <div class="hero-trust">
            <i class="bi bi-patch-check-fill"></i>
            Empowering the next generation of environmental leaders
        </div>
    </div>
</div>
</section>

<!-- QUICK HIGHLIGHTS -->
<section class="highlights">
<div class="container">
<div class="row g-3">

    <div class="col-6 col-lg">
        <div class="highlight">
            <i class="bi bi-controller"></i>
            <h3>Gamified Learning</h3>
            <p>Learn through interactive activities.</p>
        </div>
    </div>

    <div class="col-6 col-lg">
        <div class="highlight">
            <i class="bi bi-tree"></i>
            <h3>Eco Missions</h3>
            <p>Practise sustainable habits.</p>
        </div>
    </div>

    <div class="col-6 col-lg">
        <div class="highlight">
            <i class="bi bi-trophy"></i>
            <h3>Rewards &amp; Badges</h3>
            <p>Celebrate every achievement.</p>
        </div>
    </div>

    <div class="col-6 col-lg">
        <div class="highlight">
            <i class="bi bi-people"></i>
            <h3>Team Challenges</h3>
            <p>Learn and grow together.</p>
        </div>
    </div>

    <div class="col-12 col-lg">
        <div class="highlight">
            <i class="bi bi-graph-up-arrow"></i>
            <h3>Track Progress</h3>
            <p>Follow learning milestones.</p>
        </div>
    </div>

</div>
</div>
</section>

<!-- ABOUT -->
<section class="section-space" id="about">
<div class="container">
<div class="row align-items-center g-5">

    <div class="col-lg-6 reveal">
        <div class="about-image-wrap">
            <img class="about-image"
                src="https://images.unsplash.com/photo-1472396961693-142e6e269027?auto=format&fit=crop&w=1100&q=85"
                alt="Wildlife in a beautiful natural forest" loading="lazy">

            <div class="image-note">
                <div class="image-note-icon"><i class="bi bi-globe-asia-australia"></i></div>
                <div>
                    <strong>One Planet. One Future.</strong>
                    <small>Knowledge inspires action.</small>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-6 reveal">
        <div class="section-label">About EcoQuest</div>
        <h2 class="section-title">Learning about the planet should be an adventure.</h2>

        <p class="section-text mt-3">
            EcoQuest is a proposed educational platform that makes environmental
            learning engaging, interactive and action-oriented. It combines
            learning activities with game mechanics to encourage students to
            understand environmental challenges and develop responsible habits.
        </p>

        <div class="about-point">
            <i class="bi bi-check-circle-fill"></i>
            <div>
                <h3>Learn by doing</h3>
                <p>Explore climate change, biodiversity, recycling, renewable
                energy and water conservation.</p>
            </div>
        </div>

        <div class="about-point">
            <i class="bi bi-check-circle-fill"></i>
            <div>
                <h3>Take meaningful action</h3>
                <p>Participate in activities that encourage responsible
                choices at home, school and college.</p>
            </div>
        </div>

        <div class="about-point">
            <i class="bi bi-check-circle-fill"></i>
            <div>
                <h3>Build a green community</h3>
                <p>Connect learners and educators through collaborative
                missions, competitions and shared goals.</p>
            </div>
        </div>

        <a href="#portals" class="btn btn-eco mt-4">
            Explore the Portals <i class="bi bi-arrow-right"></i>
        </a>
    </div>

</div>
</div>
</section>

<!-- FEATURES -->
<section class="section-space features-section" id="features">
<div class="container">

    <div class="section-heading text-center reveal">
        <div class="section-label">Platform Features</div>
        <h2 class="section-title">A smarter way to learn green.</h2>
        <p class="section-text mt-3 mx-auto">
            Bring environmental knowledge to life through learning,
            friendly competition, practical activities and rewards.
        </p>
    </div>

    <div class="row g-4">

        <div class="col-md-6 col-lg-4 reveal">
            <article class="feature-card">
                <div class="feature-icon c-green"><i class="bi bi-controller"></i></div>
                <h3>Interactive Eco Games</h3>
                <p>Learn through quizzes, puzzles, environmental trivia
                and interactive educational activities.</p>
            </article>
        </div>

        <div class="col-md-6 col-lg-4 reveal">
            <article class="feature-card">
                <div class="feature-icon c-gold"><i class="bi bi-trophy-fill"></i></div>
                <h3>XP Points &amp; Levels</h3>
                <p>Earn experience points for completed activities,
                unlock levels and celebrate learning milestones.</p>
            </article>
        </div>

        <div class="col-md-6 col-lg-4 reveal">
            <article class="feature-card">
                <div class="feature-icon c-blue"><i class="bi bi-bar-chart-line-fill"></i></div>
                <h3>Progress Analytics</h3>
                <p>Review quiz scores, mission completion and
                personal learning progress.</p>
            </article>
        </div>

        <div class="col-md-6 col-lg-4 reveal">
            <article class="feature-card">
                <div class="feature-icon c-purple"><i class="bi bi-people-fill"></i></div>
                <h3>Team Competitions</h3>
                <p>Organise class challenges, eco-club activities
                and friendly inter-institution competitions.</p>
            </article>
        </div>

        <div class="col-md-6 col-lg-4 reveal">
            <article class="feature-card">
                <div class="feature-icon c-red"><i class="bi bi-patch-check-fill"></i></div>
                <h3>Achievement Badges</h3>
                <p>Recognise learning milestones and teacher-approved
                environmental activity submissions.</p>
            </article>
        </div>

        <div class="col-md-6 col-lg-4 reveal">
            <article class="feature-card">
                <div class="feature-icon c-teal"><i class="bi bi-mortarboard-fill"></i></div>
                <h3>Educator Dashboard</h3>
                <p>Enable teachers to manage missions, review submissions
                and monitor student learning.</p>
            </article>
        </div>

    </div>
</div>
</section>

<!-- STUDENT AND TEACHER PORTALS -->
<section class="section-space portal-section" id="portals">
<div class="container">

    <div class="section-heading text-center reveal">
        <div class="section-label">Dedicated Portals</div>
        <h2 class="section-title">One platform. Two experiences.</h2>
        <p class="section-text mt-3 mx-auto">
            A dedicated space for students to learn and educators
            to guide environmental education.
        </p>
    </div>

    <div class="row g-4 justify-content-center">

        <!-- STUDENT -->
        <div class="col-lg-6 reveal">
            <article class="portal-card">
                <div class="portal-banner">
                    <img src="https://images.unsplash.com/photo-1529390079861-591de354faf5?auto=format&fit=crop&w=1000&q=85"
                        alt="Students learning together" loading="lazy">
                </div>

                <div class="portal-content">
                    <span class="portal-tag">
                        <i class="bi bi-mortarboard-fill"></i> STUDENT PORTAL
                    </span>
                    <h3>Student Dashboard</h3>
                    <p>
                        Explore environmental topics, complete challenges
                        and track your journey towards a greener future.
                    </p>

                    <ul class="portal-list">
                        <li><i class="bi bi-check-circle-fill"></i> Environmental lessons and learning modules</li>
                        <li><i class="bi bi-check-circle-fill"></i> Interactive quizzes and mini-games</li>
                        <li><i class="bi bi-check-circle-fill"></i> XP points, levels and badges</li>
                        <li><i class="bi bi-check-circle-fill"></i> Leaderboards and personal progress</li>
                        <li><i class="bi bi-check-circle-fill"></i> Eco-mission submissions for review</li>
                    </ul>

                    <button class="portal-button" data-auth="login" data-role="student">
                        Login as Student <i class="bi bi-arrow-up-right"></i>
                    </button>
                </div>
            </article>
        </div>

        <!-- TEACHER / ADMIN -->
        <div class="col-lg-6 reveal">
            <article class="portal-card">
                <div class="portal-banner">
                    <img src="https://images.unsplash.com/photo-1577896851231-70ef18881754?auto=format&fit=crop&w=1000&q=85"
                        alt="Teacher guiding students in a classroom" loading="lazy">
                </div>

                <div class="portal-content">
                    <span class="portal-tag blue">
                        <i class="bi bi-shield-check"></i> EDUCATOR PORTAL
                    </span>
                    <h3>Teacher / Admin Dashboard</h3>
                    <p>
                        Organise activities, guide learners and monitor
                        environmental education across your institution.
                    </p>

                    <ul class="portal-list">
                        <li><i class="bi bi-check-circle-fill"></i> Manage students and classes</li>
                        <li><i class="bi bi-check-circle-fill"></i> Create quizzes and eco-missions</li>
                        <li><i class="bi bi-check-circle-fill"></i> Review activity submissions</li>
                        <li><i class="bi bi-check-circle-fill"></i> View class performance reports</li>
                        <li><i class="bi bi-check-circle-fill"></i> Manage platform settings as admin</li>
                    </ul>

                    <button class="portal-button blue" data-auth="login" data-role="teacher">
                        Login as Teacher / Admin <i class="bi bi-arrow-up-right"></i>
                    </button>
                </div>
            </article>
        </div>

    </div>
</div>
</section>

<!-- ECO MISSIONS -->
<section class="section-space" id="missions">
<div class="container">

    <div class="row align-items-end mb-5 g-3 reveal">
        <div class="col-lg-8">
            <div class="section-label">Discover &amp; Participate</div>
            <h2 class="section-title">Your next eco-adventure awaits.</h2>
            <p class="section-text mt-3 mb-0">
                These sample missions can later become database-driven
                activities managed by teachers.
            </p>
        </div>
        <div class="col-lg-4 text-lg-end">
            <button class="btn btn-outline-eco" data-auth="register">
                Join EcoQuest <i class="bi bi-arrow-right"></i>
            </button>
        </div>
    </div>

    <div class="row g-4">

        <div class="col-md-6 col-lg-4 reveal">
            <article class="mission-card">
                <div class="mission-image-wrap">
                    <img class="mission-image"
                        src="https://images.unsplash.com/photo-1416879595882-3373a0480b5b?auto=format&fit=crop&w=850&q=85"
                        alt="Growing plants in a garden" loading="lazy">
                    <span class="mission-tag">🌱 Biodiversity</span>
                </div>
                <div class="mission-body">
                    <div class="mission-meta">
                        <span><i class="bi bi-clock me-1"></i>20 minutes</span>
                        <span class="xp">100 XP*</span>
                    </div>
                    <h3>Green Guardian</h3>
                    <p>Learn about plant care, observe growth and
                    understand why biodiversity matters.</p>
                    <button class="btn btn-outline-eco w-100" data-auth="register">
                        Take Mission <i class="bi bi-arrow-right"></i>
                    </button>
                </div>
            </article>
        </div>

        <div class="col-md-6 col-lg-4 reveal">
            <article class="mission-card">
                <div class="mission-image-wrap">
                    <img class="mission-image"
                        src="https://images.unsplash.com/photo-1532996122724-e3c354a0b15b?auto=format&fit=crop&w=850&q=85"
                        alt="Materials collected for recycling" loading="lazy">
                    <span class="mission-tag">♻️ Waste Management</span>
                </div>
                <div class="mission-body">
                    <div class="mission-meta">
                        <span><i class="bi bi-clock me-1"></i>15 minutes</span>
                        <span class="xp">80 XP*</span>
                    </div>
                    <h3>Waste Warrior</h3>
                    <p>Identify recyclable materials and practise
                    responsible waste segregation.</p>
                    <button class="btn btn-outline-eco w-100" data-auth="register">
                        Take Mission <i class="bi bi-arrow-right"></i>
                    </button>
                </div>
            </article>
        </div>

        <div class="col-md-6 col-lg-4 reveal">
            <article class="mission-card">
                <div class="mission-image-wrap">
                    <img class="mission-image"
                        src="https://images.unsplash.com/photo-1466611653911-95081537e5b7?auto=format&fit=crop&w=850&q=85"
                        alt="Wind turbines generating clean energy" loading="lazy">
                    <span class="mission-tag">⚡ Clean Energy</span>
                </div>
                <div class="mission-body">
                    <div class="mission-meta">
                        <span><i class="bi bi-clock me-1"></i>10 minutes</span>
                        <span class="xp">60 XP*</span>
                    </div>
                    <h3>Energy Explorer</h3>
                    <p>Explore renewable energy and discover ways
                    to avoid unnecessary electricity use.</p>
                    <button class="btn btn-outline-eco w-100" data-auth="register">
                        Take Mission <i class="bi bi-arrow-right"></i>
                    </button>
                </div>
            </article>
        </div>

    </div>

    <p class="text-secondary small mt-3">*Illustrative XP values for the landing-page prototype.</p>
</div>
</section>

<!-- SDG / ENVIRONMENTAL GOALS -->
<section class="sdg-section">
<div class="container">
    <div class="text-center mb-4">
        <div class="section-label" style="color:#c8f5d6">Sustainability Learning</div>
        <h2 class="h2 fw-bold text-white">Learning for a sustainable future</h2>
        <p class="text-white-50 mb-0">Explore environmental themes aligned with global sustainability goals.</p>
    </div>

    <div class="row g-3">
        <div class="col-6 col-md-3">
            <div class="sdg-box">
                <i class="bi bi-droplet-half"></i>
                <h3>Clean Water</h3>
                <p>Understand water conservation and responsible use.</p>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="sdg-box">
                <i class="bi bi-lightning-charge"></i>
                <h3>Clean Energy</h3>
                <p>Explore renewables and energy efficiency.</p>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="sdg-box">
                <i class="bi bi-recycle"></i>
                <h3>Responsible Consumption</h3>
                <p>Learn reuse, recycling and waste reduction.</p>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="sdg-box">
                <i class="bi bi-tree"></i>
                <h3>Climate &amp; Nature</h3>
                <p>Discover biodiversity and climate action.</p>
            </div>
        </div>
    </div>
</div>
</section>

<!-- CALL TO ACTION -->
<section class="section-space">
<div class="container">
    <div class="cta reveal">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <div class="section-label" style="color:#b9f27c">Your Journey Starts Here</div>
                <h2>Be a changemaker.<br>Build a greener tomorrow.</h2>
                <p class="mt-3 mb-0">
                    Discover environmental learning through challenges,
                    teamwork and meaningful action. Every greener habit counts.
                </p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <button class="btn btn-white btn-lg" data-auth="register">
                    Join EcoQuest <i class="bi bi-arrow-up-right ms-1"></i>
                </button>
            </div>
        </div>
    </div>
</div>
</section>

</main>

<!-- FOOTER -->
<footer class="footer" id="contact">
<div class="container">
    <div class="row g-4">

        <div class="col-lg-5">
            <a class="footer-brand" href="#home">
                <i class="bi bi-leaf-fill" style="color:#b9f27c"></i> EcoQuest.
            </a>
            <p class="footer-description mt-3">
                A gamified environmental education platform concept for
                schools and colleges, designed to encourage sustainable
                knowledge, practical learning and environmental awareness.
            </p>
        </div>

        <div class="col-6 col-lg-2">
            <h3>Explore</h3>
            <div class="footer-links">
                <a href="#about">About Us</a>
                <a href="#features">Features</a>
                <a href="#missions">Eco Missions</a>
                <a href="#portals">Portals</a>
            </div>
        </div>

        <div class="col-6 col-lg-2">
            <h3>Portals</h3>
            <div class="footer-links">
                <a href="#portals" data-auth="login" data-role="student">Student Login</a>
                <a href="#portals" data-auth="login" data-role="teacher">Teacher Login</a>
                <a href="#portals" data-auth="register">Register</a>
            </div>
        </div>

        <div class="col-lg-3">
            <h3>Our Vision</h3>
            <p class="footer-description">
                Learn green, act responsibly and inspire communities
                to protect our shared future.
            </p>
        </div>
    </div>

    <div class="footer-bottom d-flex flex-column flex-md-row justify-content-between gap-2">
        <span>&copy; <?= date("Y") ?> EcoQuest. Educational project prototype.</span>
        <span>Learn Green. Live Green. Protect Our Future. <i class="bi bi-heart-fill"></i></span>
    </div>
</div>
</footer>


<!-- LOGIN / REGISTRATION MODAL -->
<div class="modal fade" id="authModal" tabindex="-1"
     aria-labelledby="authTitle" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content">

    <div class="modal-header">
        <div>
            <h2 class="modal-title h4 mb-1" id="authTitle">Join EcoQuest</h2>
            <small class="text-secondary" id="authDescription">
                Create your student account.
            </small>
        </div>
        <button type="button" class="btn-close"
                data-bs-dismiss="modal" aria-label="Close"></button>
    </div>

    <div class="modal-body">
        <form id="authForm" method="POST" action="index.php">
            <input type="hidden" name="auth_action" id="authAction" value="register">
            <input type="hidden" name="requested_role" id="requestedRole" value="student">

            <div class="mb-3" id="nameGroup">
                <label class="form-label" for="fullName">Full Name</label>
                <input class="form-control" id="fullName" name="full_name"
                       type="text" maxlength="100"
                       autocomplete="name">
            </div>

            <div class="mb-3" id="usernameGroup">
                <label class="form-label" for="username">Username</label>
                <input class="form-control" id="username" name="username"
                       type="text" minlength="3" maxlength="50"
                       autocomplete="username">
            </div>

            <div class="mb-3">
                <label class="form-label" for="email">Email Address</label>
                <input class="form-control" id="email" name="email"
                       type="email" maxlength="150"
                       autocomplete="email" required>
            </div>

            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input class="form-control" id="password" name="password"
                       type="password" minlength="8"
                       autocomplete="new-password" required>
            </div>

            <div class="mb-3" id="confirmGroup">
                <label class="form-label" for="confirmPassword">
                    Confirm Password
                </label>
                <input class="form-control" id="confirmPassword"
                       name="confirm_password" type="password"
                       minlength="8" autocomplete="new-password">
            </div>

            <?php if ($authMessage !== ""): ?>
                <div class="alert alert-danger" role="alert">
                    <?= htmlspecialchars($authMessage, ENT_QUOTES, "UTF-8") ?>
                </div>
            <?php endif; ?>

            <button class="btn btn-eco w-100 mt-2" type="submit" id="authSubmit">
                Create Account <i class="bi bi-arrow-right"></i>
            </button>
        </form>

        <div class="text-center mt-3 small">
            <span id="switchText">Already registered?</span>
            <button type="button" class="auth-switch" id="switchAuth">
                Log in
            </button>
        </div>

        <p class="text-secondary text-center mt-3 mb-0"
           style="font-size:.73rem;line-height:1.7">
            Your password is securely hashed before it is stored.
        </p>
    </div>

</div>
</div>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Reveal cards smoothly as the user scrolls.
const revealItems = document.querySelectorAll(".reveal");

if ("IntersectionObserver" in window) {
    const revealObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add("visible");
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12 });

    revealItems.forEach(item => revealObserver.observe(item));
} else {
    revealItems.forEach(item => item.classList.add("visible"));
}

// Close the mobile navigation after selecting a section.
document.querySelectorAll("#mainNavbar .nav-link").forEach(link => {
    link.addEventListener("click", () => {
        const nav = document.getElementById("mainNavbar");
        if (nav.classList.contains("show")) {
            bootstrap.Collapse.getOrCreateInstance(nav).hide();
        }
    });
});

// Login and registration modal.

const authModalElement = document.getElementById("authModal");
const authModal = bootstrap.Modal.getOrCreateInstance(authModalElement);

const authForm = document.getElementById("authForm");
const authAction = document.getElementById("authAction");
const requestedRole = document.getElementById("requestedRole");
const fullName = document.getElementById("fullName");
const username = document.getElementById("username");
const password = document.getElementById("password");
const confirmPassword = document.getElementById("confirmPassword");

const nameGroup = document.getElementById("nameGroup");
const usernameGroup = document.getElementById("usernameGroup");
const confirmGroup = document.getElementById("confirmGroup");

const authTitle = document.getElementById("authTitle");
const authDescription = document.getElementById("authDescription");
const authSubmit = document.getElementById("authSubmit");
const switchText = document.getElementById("switchText");
const switchAuth = document.getElementById("switchAuth");

let mode = "register";
let selectedRole = "student";

function setMode(nextMode, role = "student") {
    mode = nextMode === "login" ? "login" : "register";
    selectedRole = role === "teacher" ? "teacher" : "student";

    const registering = mode === "register";

    authAction.value = mode;
    requestedRole.value = selectedRole;

    authTitle.textContent = registering
        ? "Join EcoQuest" : "Welcome Back";

    authDescription.textContent = registering
        ? "Create your student account to begin."
        : selectedRole === "teacher"
            ? "Log in with your authorized teacher/admin account."
            : "Log in to continue your EcoQuest journey.";

    authSubmit.innerHTML = registering
        ? 'Create Account <i class="bi bi-arrow-right"></i>'
        : 'Log In <i class="bi bi-arrow-right"></i>';

    nameGroup.classList.toggle("d-none", !registering);
    usernameGroup.classList.toggle("d-none", !registering);
    confirmGroup.classList.toggle("d-none", !registering);

    fullName.required = registering;
    username.required = registering;
    confirmPassword.required = registering;

    fullName.disabled = !registering;
    username.disabled = !registering;
    confirmPassword.disabled = !registering;

    password.autocomplete = registering
        ? "new-password" : "current-password";

    switchText.textContent = registering
        ? "Already registered?" : "New to EcoQuest?";

    switchAuth.textContent = registering
        ? "Log in" : "Create account";
}

document.querySelectorAll("[data-auth]").forEach(button => {
    button.addEventListener("click", event => {
        event.preventDefault();

        const nextMode = button.dataset.auth === "login"
            ? "login" : "register";

        setMode(nextMode, button.dataset.role || "student");
        authForm.reset();
        setMode(nextMode, button.dataset.role || "student");
        authModal.show();
    });
});

switchAuth.addEventListener("click", () => {
    const nextMode = mode === "register" ? "login" : "register";
    authForm.reset();
    setMode(nextMode, selectedRole);
});

authForm.addEventListener("submit", event => {
    if (mode === "register" &&
        password.value !== confirmPassword.value) {
        event.preventDefault();
        confirmPassword.setCustomValidity("Passwords do not match.");
        confirmPassword.reportValidity();
        return;
    }

    confirmPassword.setCustomValidity("");

    // Do not prevent submission: PHP must receive this form.
});

confirmPassword.addEventListener("input", () => {
    confirmPassword.setCustomValidity("");
});

// If PHP returned a validation error, reopen the modal.
<?php if ($authMessage !== ""): ?>
setMode(<?= json_encode($authMode) ?>,
        <?= json_encode($_POST["requested_role"] ?? "student") ?>);
authModal.show();
<?php endif; ?>

</script>

</body>
</html>
