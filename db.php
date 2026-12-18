<?php
/**
 * config/db.php  (العضو الثاني)
 * الاتصال الموحد بقاعدة البيانات عبر PDO + Prepared Statements.
 * أي ملف في المشروع محتاج الداتابيز يعمل: require_once __DIR__ . '/../config/db.php';
 */

// اسم فولدر المشروع داخل htdocs (يُستخدم في كل عمليات التحويل redirect)
define('BASE_URL', '/volunteer-coordination-portal');

$DB_HOST = 'localhost';
$DB_NAME = 'volunteer_portal';
$DB_USER = 'root';   // الافتراضي في XAMPP
$DB_PASS = '';       // الافتراضي في XAMPP: بدون باسورد

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // أي خطأ SQL يرمي Exception
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // النتائج كمصفوفة بأسماء الأعمدة
            PDO::ATTR_EMULATE_PREPARES   => false,                    // Prepared Statements حقيقية من MySQL
        ]
    );
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage()); // التفاصيل في اللوج مش للمستخدم
    http_response_code(500);
    die('Database connection failed. Please make sure MySQL is running.');
}
