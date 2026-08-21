<?php
// Force login for testing
$_SESSION = [];
session_destroy();
session_start();

require_once 'config/database.php';

// ล็อกอินในนาม admin
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['full_name'] = 'ผู้ดูแลระบบ';
$_SESSION['role'] = 'admin';
$_SESSION['student_id'] = NULL;

echo "Admin session created successfully!<br>";
echo "Redirecting to admin dashboard...";

// ไป admin dashboard
header('Location: /test004/modules/admin/dashboard.php');
exit;
?>
