
<?php
$host = "localhost";
$dbname = "ecoquest_db";
$db_username = "root";
$db_password = ""; // Default XAMPP password is often empty

$conn = new mysqli(
    $host,
    $db_username,
    $db_password,
    $dbname
);

if ($conn->connect_error) {
    die("Database connection failed. Please check your XAMPP MySQL settings.");
}

$conn->set_charset("utf8mb4");
?>
