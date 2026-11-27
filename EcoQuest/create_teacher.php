
<?php
session_start();
require_once __DIR__ . "/db.php";

// Only an authenticated admin may create teacher accounts.
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {
    http_response_code(403);
    exit("Access denied. Only administrators can create teacher accounts.");
}

$message = "";
$messageType = "danger";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST["full_name"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if (
        $full_name === "" ||
        $username === "" ||
        $email === "" ||
        $password === "" ||
        $confirm_password === ""
    ) {
        $message = "Please fill in all fields.";

    } elseif (strlen($full_name) > 100) {
        $message = "Full name must not exceed 100 characters.";

    } elseif (strlen($username) < 3 || strlen($username) > 50) {
        $message = "Username must be 3–50 characters.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";

    } elseif (strlen($email) > 150) {
        $message = "Email address is too long.";

    } elseif (strlen($password) < 8) {
        $message = "Password must contain at least 8 characters.";

    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";

    } else {
        $check = $conn->prepare(
            "SELECT id FROM users WHERE username = ? OR email = ?"
        );
        $check->bind_param("ss", $username, $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "Username or email is already registered.";
            $check->close();

        } else {
            $check->close();

            $password_hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $role = "teacher";

            $stmt = $conn->prepare(
                "INSERT INTO users
                 (full_name, username, email, password_hash, role)
                 VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "sssss",
                $full_name,
                $username,
                $email,
                $password_hash,
                $role
            );

            if ($stmt->execute()) {
    $message = "Teacher account created successfully!";
    $messageType = "success";

    // Clear the form after successful creation.
    $_POST = [];
} else {
    $message = "Could not create the account. Please try again.";
}

            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>EcoQuest | Create Teacher Account</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            font-family: Arial, sans-serif;
            background:
                linear-gradient(rgba(5, 35, 26, .78),
                                rgba(5, 35, 26, .88)),
                url("https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=1800&q=85")
                center/cover fixed;
        }

        .account-card {
            width: 100%;
            max-width: 520px;
            padding: 32px;
            background: white;
            border-radius: 22px;
            box-shadow: 0 20px 60px rgba(0,0,0,.25);
        }

        .eco-logo {
            font-size: 38px;
        }

        .form-control {
            padding: 12px;
            border-radius: 10px;
        }

        .btn-eco {
            padding: 13px;
            color: white;
            background: #16834a;
            border: 0;
            border-radius: 10px;
            font-weight: bold;
        }

        .btn-eco:hover {
            background: #106b3b;
            color: white;
        }
    </style>
</head>
<body>

<div class="account-card">
    <div class="text-center mb-4">
        <div class="eco-logo">🌿</div>
        <h2 class="fw-bold">Create Teacher Account</h2>
        <p class="text-secondary">
            EcoQuest Administration Portal
        </p>
        <span class="badge text-bg-success">Admin Access Only</span>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert alert-<?= htmlspecialchars($messageType) ?>"
             role="alert">
            <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="create_teacher.php">
        <div class="mb-3">
            <label for="full_name" class="form-label">Teacher Full Name</label>
            <input type="text" class="form-control" id="full_name"
                   name="full_name" maxlength="100" required>
        </div>

        <div class="mb-3">
            <label for="username" class="form-label">Username</label>
            <input type="text" class="form-control" id="username"
                   name="username" minlength="3" maxlength="50" required>
        </div>

        <div class="mb-3">
            <label for="email" class="form-label">Email Address</label>
            <input type="email" class="form-control" id="email"
                   name="email" maxlength="150" required>
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Temporary Password</label>
            <input type="password" class="form-control" id="password"
                   name="password" minlength="8" required
                   autocomplete="new-password">
        </div>

        <div class="mb-4">
            <label for="confirm_password" class="form-label">
                Confirm Password
            </label>
            <input type="password" class="form-control"
                   id="confirm_password" name="confirm_password"
                   minlength="8" required autocomplete="new-password">
        </div>

        <button type="submit" class="btn btn-eco w-100">
            Create Teacher Account
        </button>
    </form>

    <div class="text-center mt-4">
        <a href="admin_dashboard.php"
           class="text-success text-decoration-none">
            ← Back to Admin Dashboard
        </a>
    </div>
</div>

<script>
const form = document.querySelector("form");
const password = document.getElementById("password");
const confirmPassword = document.getElementById("confirm_password");

form.addEventListener("submit", function (event) {
    if (password.value !== confirmPassword.value) {
        event.preventDefault();
        confirmPassword.setCustomValidity("Passwords do not match.");
        confirmPassword.reportValidity();
    }
});

confirmPassword.addEventListener("input", function () {
    confirmPassword.setCustomValidity("");
});
</script>

</body>
</html>
