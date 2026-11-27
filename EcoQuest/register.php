
<?php
session_start();
require_once "db.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $username  = trim($_POST["username"] ?? "");
    $email     = trim($_POST["email"] ?? "");
    $password  = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if (
        $full_name === "" ||
        $username === "" ||
        $email === "" ||
        $password === "" ||
        $confirm_password === ""
    ) {
        $message = "Please fill in all fields.";
        $messageType = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $messageType = "error";

    } elseif (strlen($username) < 3 || strlen($username) > 50) {
        $message = "Username must be between 3 and 50 characters.";
        $messageType = "error";

    } elseif (strlen($password) < 8) {
        $message = "Password must contain at least 8 characters.";
        $messageType = "error";

    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
        $messageType = "error";

    } else {
        // Check whether username or email already exists.
        $check = $conn->prepare(
            "SELECT id FROM users WHERE username = ? OR email = ?"
        );
        $check->bind_param("ss", $username, $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "Username or email is already registered.";
            $messageType = "error";
            $check->close();

        } else {
            $check->close();

            // Hash the password before saving it.
            $password_hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Public registration must always create a student.
            $role = "student";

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
    $message = "Registration successful! Your EcoQuest account has been created. You can now log in.";
    $messageType = "success";

    // Clear the form fields after successful registration.
    $_POST = [];
} else {
    $message = "Registration failed. Please try again.";
    $messageType = "error";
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EcoQuest | Student Registration</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>
        body {
            min-height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px 12px;
            font-family: Arial, sans-serif;
            background:
                linear-gradient(rgba(5, 35, 26, .72),
                                rgba(5, 35, 26, .82)),
                url("https://images.unsplash.com/photo-1441974231531-c6227db76b6e?auto=format&fit=crop&w=1800&q=85")
                center/cover fixed;
        }

        .register-card {
            width: 100%;
            max-width: 490px;
            padding: 35px;
            background: rgba(255, 255, 255, .97);
            border-radius: 22px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, .25);
        }

        .eco-logo {
            width: 62px;
            height: 62px;
            margin: 0 auto 12px;
            display: grid;
            place-items: center;
            border-radius: 18px;
            background: #e1f5e8;
            font-size: 32px;
        }

        .form-control {
            padding: 12px;
            border-radius: 10px;
        }

        .btn-eco {
            padding: 13px;
            color: white;
            background: #16834a;
            border: none;
            border-radius: 10px;
            font-weight: bold;
        }

        .btn-eco:hover {
            color: white;
            background: #106b3b;
        }

        .form-label {
            font-weight: 600;
        }
    </style>
</head>

<body>
<div class="register-card">
    <div class="text-center mb-4">
        <div class="eco-logo">🌿</div>
        <h2 class="fw-bold">Join EcoQuest</h2>
        <p class="text-secondary">
            Learn, play and make a difference for our planet.
        </p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?= $messageType === "success"
            ? "alert-success" : "alert-danger" ?>"
            role="alert">
            <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="register.php">
        <div class="mb-3">
            <label class="form-label" for="full_name">Full Name</label>
            <input class="form-control" type="text" id="full_name"
                   name="full_name" maxlength="100"
                   autocomplete="name" required
                   value="<?= htmlspecialchars($_POST["full_name"] ?? "", ENT_QUOTES, "UTF-8") ?>">
        </div>

        <div class="mb-3">
            <label class="form-label" for="username">Username</label>
            <input class="form-control" type="text" id="username"
                   name="username" minlength="3" maxlength="50"
                   autocomplete="username" required
                   value="<?= htmlspecialchars($_POST["username"] ?? "", ENT_QUOTES, "UTF-8") ?>">
        </div>

        <div class="mb-3">
            <label class="form-label" for="email">Email Address</label>
            <input class="form-control" type="email" id="email"
                   name="email" maxlength="150"
                   autocomplete="email" required
                   value="<?= htmlspecialchars($_POST["email"] ?? "", ENT_QUOTES, "UTF-8") ?>">
        </div>

        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password"
                   name="password" minlength="8"
                   autocomplete="new-password" required>
        </div>

        <div class="mb-4">
            <label class="form-label" for="confirm_password">
                Confirm Password
            </label>
            <input class="form-control" type="password"
                   id="confirm_password" name="confirm_password"
                   minlength="8" autocomplete="new-password" required>
        </div>

        <button type="submit" class="btn btn-eco w-100">
            Create My EcoQuest Account 🌱
        </button>
    </form>

    <p class="text-center mt-4 mb-0">
        Already registered?
        <a href="login.php" class="text-success fw-bold">Login</a>
    </p>

    <p class="text-center mt-3 mb-0">
        <a href="index.php" class="text-secondary text-decoration-none">
            ← Back to Home
        </a>
    </p>
</div>

<script>
    const form = document.querySelector("form");
    const password = document.getElementById("password");
    const confirmPassword = document.getElementById("confirm_password");

    form.addEventListener("submit", function(event) {
        if (password.value !== confirmPassword.value) {
            event.preventDefault();
            confirmPassword.setCustomValidity("Passwords do not match.");
            confirmPassword.reportValidity();
        } else {
            confirmPassword.setCustomValidity("");
        }
    });

    confirmPassword.addEventListener("input", function() {
        confirmPassword.setCustomValidity("");
    });
</script>
</body>
</html>
