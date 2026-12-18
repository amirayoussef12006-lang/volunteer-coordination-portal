<?php
/**
 * controllers/login.php  (العضو الثاني)
 * بيستقبل فورم login.html (POST): email, password
 * النجاح  -> لوحة التحكم حسب الدور (admin / organizer / volunteer)
 * الفشل   -> login.html?error=<code>
 */
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.html');
}

$email    = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';

if ($email === '' || $password === '') {
    redirect('login.html?error=empty_fields');
}

try {
    $stmt = $pdo->prepare(
        'SELECT user_id, full_name, password_hash, role FROM users WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();
} catch (PDOException $e) {
    error_log('Login error: ' . $e->getMessage());
    redirect('login.html?error=server_error');
}

// رسالة واحدة للحالتين (إيميل غلط / باسورد غلط) عشان ما نكشفش مين مسجل عندنا
if (!$user || !password_verify($password, $user['password_hash'])) {
    redirect('login.html?error=invalid_credentials');
}

session_regenerate_id(true);   // جلسة جديدة بعد الدخول (حماية من Session Fixation)
$_SESSION['user_id']   = (int) $user['user_id'];
$_SESSION['full_name'] = $user['full_name'];
$_SESSION['role']      = $user['role'];

redirect(dashboardFor($user['role']));
