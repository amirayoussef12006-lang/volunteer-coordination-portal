<?php
/**
 * controllers/logout.php  (العضو الثاني)
 * بيمسح الجلسة بالكامل ويرجّع لصفحة الدخول.
 */
require_once __DIR__ . '/../includes/auth.php';

$_SESSION = [];   // مسح بيانات الجلسة

if (ini_get('session.use_cookies')) {   // مسح كوكي الجلسة من المتصفح
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

redirect('login.html?loggedout=1');
