<?php
/**
 * includes/auth.php  (العضو الثاني)
 * إدارة الجلسات + فحص تسجيل الدخول + فحص الصلاحيات (volunteer / organizer / admin).
 *
 * الاستخدام في أي صفحة PHP محمية:
 *     require_once __DIR__ . '/includes/auth.php';
 *     requireRole('organizer', 'admin');
 */
require_once __DIR__ . '/../config/db.php';   // بيجيب $pdo و BASE_URL

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,          // الكوكي تنتهي بقفل المتصفح
        'path'     => '/',
        'httponly' => true,       // JavaScript ما يقدرش يقرأ كوكي الجلسة (حماية من XSS)
        'samesite' => 'Lax',      // حماية جزئية من CSRF
    ]);
    session_start();
}

/** تحويل لمسار داخل المشروع ثم إنهاء السكربت */
function redirect(string $path): void
{
    header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
    exit;
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['role']);
}

/** بيانات المستخدم الحالي أو null لو مش مسجل دخول */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'user_id'   => (int) $_SESSION['user_id'],
        'full_name' => $_SESSION['full_name'] ?? '',
        'role'      => $_SESSION['role'],
    ];
}

/**
 * اسم صفحة لوحة التحكم حسب الدور.
 * لو العضو الخامس/السادس حوّلوها .php بيستخدمها، ولو لسه .html بيستخدم الـ .html.
 */
function dashboardFor(string $role): string
{
    $map = [
        'admin'     => 'admin_dashboard',
        'organizer' => 'organizer_dashboard',
        'volunteer' => 'volunteer_dashboard',
    ];
    $base = $map[$role] ?? 'volunteer_dashboard';
    return file_exists(dirname(__DIR__) . "/$base.php") ? "$base.php" : "$base.html";
}


function requireLogin(): void
{
    if (!isLoggedIn()) {
        redirect('login.html?error=login_required');
    }
}


function requireRole(string ...$roles): void
{
    requireLogin();
    if (!in_array($_SESSION['role'], $roles, true)) {
        http_response_code(403);
        $home = BASE_URL . '/' . dashboardFor($_SESSION['role']);
        die('<!DOCTYPE html><meta charset="UTF-8"><title>403</title>'
          . '<h1>403 - Access denied</h1>'
          . '<p>You do not have permission to view this page.</p>'
          . '<p><a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '">Back to my dashboard</a></p>');
    }
}
