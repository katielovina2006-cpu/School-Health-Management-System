<?php
// create_admin.php

include 'db.php';

// Admin credentials
$first_name = 'Admin';
$last_name  = 'Admin';
$email      = 'admin@email.com';
$username   = 'admin';
$password   = 'admin';
$role       = 'admin';

// Hash password using bcrypt
$hashedPassword = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

// Check if admin already exists
$check = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
$check->execute([$username]);

if ($check->fetch()) {
    die("Admin account already exists.");
}

// Insert admin account
$stmt = $pdo->prepare("
    INSERT INTO users 
    (first_name, last_name, course, email, username, password, role)
    VALUES
    (?, ?, NULL, ?, ?, ?, ?)
");

$success = $stmt->execute([
    $first_name,
    $last_name,
    $email,
    $username,
    $hashedPassword,
    $role
]);

if ($success) {
    echo "Admin account created successfully.<br><br>";
    echo "Username: admin<br>";
    echo "Password: admin";
} else {
    echo "Failed to create admin account.";
}
?>