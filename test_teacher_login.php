<?php
// Force login for testing teacher
$_SESSION = [];
session_destroy();
session_start();

require_once 'config/database.php';

// ล็อกอินในนาม teacher
$_SESSION['user_id'] = 2;
$_SESSION['username'] = 'teacher1';
$_SESSION['full_name'] = 'ครูสมศรี';
$_SESSION['role'] = 'teacher';
$_SESSION['student_id'] = NULL;

echo "Teacher session created successfully!<br>";
echo "Redirecting to teacher dashboard...";

// ไป teacher dashboard
header('Location: /test004/modules/teacher/dashboard.php');
exit;
?>
