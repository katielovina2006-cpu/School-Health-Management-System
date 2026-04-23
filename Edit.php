<?php
/**
 * edit_student.php
 * ─────────────────────────────────────────────────────────────
 * AJAX endpoint — called by the Edit Student modal (POST).
 * Returns JSON: { success: true } or { success: false, message: "..." }
 *
 * Only admins can hit this endpoint (session + DB check).
 * ─────────────────────────────────────────────────────────────
 */
header('Content-Type: application/json');
session_start();


if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit();
}

try {
    $pdo = new PDO("mysql:host=localhost;dbname=shms;charset=utf8", "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    /* Re-verify admin role from DB */
    $chk = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
    $chk->execute([$_SESSION['user_id']]);
    $row = $chk->fetch(PDO::FETCH_ASSOC);

    if (!$row || strtolower(trim($row['role'])) !== 'admin') {
        echo json_encode(['success' => false, 'message' => 'Access denied.']);
        exit();
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit();
}


$id       = isset($_POST['id'])       ? (int) $_POST['id']                        : 0;
$username = isset($_POST['username']) ? trim(strip_tags($_POST['username']))       : '';
$email    = isset($_POST['email'])    ? trim(strtolower(strip_tags($_POST['email']))) : '';
$course   = isset($_POST['course'])   ? trim(strip_tags($_POST['course']))         : '';
$year     = isset($_POST['year_level'])? (int) $_POST['year_level']               : null;
$contact  = isset($_POST['contact'])  ? trim(strip_tags($_POST['contact']))        : '';
$password = isset($_POST['password']) ? $_POST['password']                         : '';


if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid student ID.']);
    exit();
}
if (empty($username)) {
    echo json_encode(['success' => false, 'message' => 'Full name is required.']);
    exit();
}
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'A valid email address is required.']);
    exit();
}
if (!empty($password) && strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters.']);
    exit();
}


try {
    $chkTarget = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
    $chkTarget->execute([$id]);
    $target = $chkTarget->fetch(PDO::FETCH_ASSOC);

    if (!$target || strtolower(trim($target['role'])) !== 'student') {
        echo json_encode(['success' => false, 'message' => 'Target user not found or is not a student.']);
        exit();
    }

  
    $emailChk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
    $emailChk->execute([$email, $id]);
    if ($emailChk->fetch()) {
        echo json_encode(['success' => false, 'message' => 'That email is already used by another account.']);
        exit();
    }

  
    if (!empty($password)) {
        /* Hash the new password with bcrypt */
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare(
            "UPDATE users
             SET username = ?, email = ?, course = ?, year_level = ?, contact = ?, password = ?, updated_at = NOW()
             WHERE id = ? AND LOWER(TRIM(role)) = 'student'
             LIMIT 1"
        );
        $stmt->execute([$username, $email, $course, $year ?: null, $contact, $hash, $id]);
    } else {
        $stmt = $pdo->prepare(
            "UPDATE users
             SET username = ?, email = ?, course = ?, year_level = ?, contact = ?, updated_at = NOW()
             WHERE id = ? AND LOWER(TRIM(role)) = 'student'
             LIMIT 1"
        );
        $stmt->execute([$username, $email, $course, $year ?: null, $contact, $id]);
    }

    if ($stmt->rowCount() >= 0) {   /* rowCount 0 = no change, still success */
        echo json_encode(['success' => true, 'message' => 'Student updated successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'No rows updated. The student may not exist.']);
    }

} catch (PDOException $e) {
    error_log("SHMS edit_student error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error. Please try again.']);
}