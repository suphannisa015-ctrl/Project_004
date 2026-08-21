<?php
// ทดสอบการเข้าสู่ระบบ

require_once 'config/database.php';

// ค้นหา admin user
$stmt = $conn->prepare('SELECT id, username, password, full_name, role FROM users WHERE username = ?');
$username = 'admin';
$stmt->bind_param('s', $username);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

echo "User found: " . ($user ? "Yes" : "No") . "\n";

if ($user) {
    echo "Username: " . $user['username'] . "\n";
    echo "Password hash: " . $user['password'] . "\n";
    
    // ทดสอบ password_verify
    $password = 'admin';
    $isValid = password_verify($password, $user['password']);
    echo "Password 'admin' is valid: " . ($isValid ? "Yes" : "No") . "\n";
    
    // ทดสอบสร้าง hash ใหม่
    $newHash = password_hash($password, PASSWORD_BCRYPT);
    echo "New hash: " . $newHash . "\n";
    echo "New hash is valid: " . (password_verify($password, $newHash) ? "Yes" : "No") . "\n";
}
?>
