<?php
/**
 * controllers/register.php  (العضو الثاني)
 * بيستقبل فورم register.html (POST): full_name, email, role, password, confirm_password
 * النجاح  -> login.html?registered=1
 * الفشل   -> register.html?error=<code>
 */
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('register.html');
}

$fullName = trim($_POST['full_name'] ?? '');
$email    = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$confirm  = $_POST['confirm_password'] ?? '';
$role     = $_POST['role'] ?? 'volunteer';

// الأدمن ما يتسجلش من الفورم أبداً (منع تصعيد الصلاحيات حتى لو حد عدّل الـ HTML)
if (!in_array($role, ['volunteer', 'organizer'], true)) {
    $role = 'volunteer';
}

// ---------- التحقق من المدخلات في السيرفر ----------
if ($fullName === '' || $email === '' || $password === '') {
    redirect('register.html?error=empty_fields');
}
if (mb_strlen($fullName) > 120 || mb_strlen($email) > 150) {
    redirect('register.html?error=too_long');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    redirect('register.html?error=invalid_email');
}
if (strlen($password) < 8) {
    redirect('register.html?error=short_password');
}
if ($password !== $confirm) {
    redirect('register.html?error=password_mismatch');
}

try {
    // هل الإيميل مستخدم قبل كده؟ (Prepared Statement)
    $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        redirect('register.html?error=email_taken');
    }

    // تشفير الباسورد (bcrypt + salt تلقائي) — عمر ما بنخزن الباسورد الأصلي
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$fullName, $email, $hash, $role]);
} catch (PDOException $e) {
    // 23000 = تكرار قيمة UNIQUE (لو اتسجل نفس الإيميل في نفس اللحظة)
    if ($e->getCode() === '23000') {
        redirect('register.html?error=email_taken');
    }
    error_log('Register error: ' . $e->getMessage());
    redirect('register.html?error=server_error');
}

redirect('login.html?registered=1');
