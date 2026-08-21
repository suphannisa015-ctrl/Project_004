<?php
// ค่าตั้งค่าเชื่อมต่อฐานข้อมูล MySQL สำหรับ XAMPP
$host = '127.0.0.1';
$username = 'root';
$password = '';
$database = 'academic_deficiency_db';

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die('Connection failed: ' . $conn->connect_error);
}

$conn->set_charset('utf8mb4');
?>
