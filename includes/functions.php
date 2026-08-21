<?php
session_start();

function redirectTo($path) {
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) {
        $location = $path;
    } else if (strpos($path, '/') === 0) {
        $location = $path;
    } else {
        $base = '/test004/';
        $location = $base . ltrim($path, '/');
    }

    $currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $locationPath = parse_url($location, PHP_URL_PATH);
    if ($locationPath === $currentPath) {
        return;
    }

    header('Location: ' . $location);
    exit;
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin($role = null) {
    if (!isLoggedIn()) {
        redirectTo('index.php');
    }

    $userRole = $_SESSION['role'] ?? '';
    if (!in_array($userRole, ['admin', 'teacher', 'student'], true)) {
        session_unset();
        session_destroy();
        redirectTo('index.php');
    }

    if ($role && $userRole !== $role) {
        redirectTo('index.php');
    }
}

function getUserName() {
    return $_SESSION['full_name'] ?? 'ผู้ใช้';
}

function getStatusLabel($code) {
    $labels = [
        '0' => 'ติด 0',
        'ร' => 'ติด ร',
        'มส' => 'ติด มส',
        'มผ' => 'ติด มผ',
    ];

    return $labels[$code] ?? $code;
}

function getRepairStatusLabel($code) {
    $labels = [
        'pending' => 'รอรับใบงาน',
        'received' => 'รับใบงานแล้ว',
        'working' => 'กำลังทำใบงาน',
        'submitted' => 'ส่งใบงานแล้ว',
        'review' => 'รอตรวจ',
        'exam' => 'สอบแก้ตัว',
        'passed' => 'ผ่าน',
        'failed' => 'ไม่ผ่าน',
        'cancelled' => 'ยกเลิก',
    ];

    return $labels[$code] ?? $code;
}

function formatProgress($value) {
    return min(max((int)$value, 0), 100);
}
?>
