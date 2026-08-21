<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

if (isLoggedIn()) {
    if ($_SESSION['role'] === 'admin') {
        redirectTo('modules/admin/dashboard.php');
    }
    if ($_SESSION['role'] === 'teacher') {
        redirectTo('modules/teacher/dashboard.php');
    }
    redirectTo('modules/student/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    
    error_log("Login attempt - Username: $username, Password length: " . strlen($password));

    $stmt = $conn->prepare('SELECT id, username, password, full_name, role, student_id FROM users WHERE username = ?');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    error_log("User found: " . ($user ? "Yes" : "No"));

    if ($user) {
        error_log("Password verify result: " . (password_verify($password, $user['password']) ? "True" : "False"));
        error_log("Stored hash: " . substr($user['password'], 0, 20) . "...");
    }

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['student_id'] = $user['student_id'];

        $conn->query("INSERT INTO activity_log (user_id, action, details) VALUES ({$user['id']}, 'login', 'เข้าสู่ระบบ')");

        if ($user['role'] === 'admin') {
            redirectTo('modules/admin/dashboard.php');
        }
        if ($user['role'] === 'teacher') {
            redirectTo('modules/teacher/dashboard.php');
        }
        redirectTo('modules/student/dashboard.php');
    }

    $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ระบบติดตามสถานะการแก้ไขผลการเรียน</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
    <style>
        .login-shell { width: min(1080px, 100%); }
        .login-panel { overflow: hidden; border: 1px solid rgba(226, 230, 245, 0.9); }
        .login-intro { background: linear-gradient(150deg, #edf5ff 0%, #f0edff 100%); padding: 42px; min-height: 100%; }
        .login-intro h1 { color: #48529d; font-size: clamp(1.8rem, 3vw, 2.65rem); font-weight: 800; line-height: 1.2; }
        .login-intro p { color: #606a91; line-height: 1.8; }
        .brand-mark { width: 58px; height: 58px; display: grid; place-items: center; border-radius: 16px; background: #fff; box-shadow: 0 8px 20px rgba(72,82,157,.12); font-size: 1.8rem; margin-bottom: 24px; }
        .status-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 28px; }
        .status-item { background: rgba(255,255,255,.78); border: 1px solid rgba(255,255,255,.95); border-radius: 12px; padding: 12px 14px; color: #3e477d; font-weight: 700; }
        .status-item small { display: block; color: #7b83a5; font-weight: 400; margin-top: 2px; }
        .login-form { padding: 42px; }
        .login-form h2 { color: #303754; font-weight: 800; }
        .login-form .form-label { color: #4b5478; font-weight: 600; }
        .login-form .btn-primary { padding: 12px; }
        @media (max-width: 767.98px) { .login-intro, .login-form { padding: 28px 24px; } .login-intro { min-height: auto; } }
    </style>
</head>
<body class="auth-page">
<main class="container login-shell py-4 py-md-5">
    <div class="card auth-card login-panel">
        <div class="row g-0">
            <section class="col-lg-6 login-intro d-flex flex-column justify-content-center">
                <div class="brand-mark">📚</div>
                <h1>ระบบแก้ผลการเรียน</h1>
                <p class="mb-0">ติดตามและจัดการการแก้ไขผลการเรียนของนักเรียนอย่างเป็นระบบ สำหรับครู นักเรียน และผู้ดูแลระบบ</p>
                <div class="status-list" aria-label="ประเภทผลการเรียนที่รองรับ">
                    <div class="status-item">ติด 0<small>แก้ผลการเรียนติดศูนย์</small></div>
                    <div class="status-item">ติด ร<small>แก้ผลการเรียน ร</small></div>
                    <div class="status-item">ติด มส<small>แก้ผลการเรียน มส</small></div>
                    <div class="status-item">ติด มผ<small>แก้ผลการเรียน มผ</small></div>
                </div>
            </section>
            <section class="col-lg-6 login-form">
                    <h2 class="mb-2">เข้าสู่ระบบ</h2>
                    <p class="text-muted mb-4">เข้าสู่ระบบเพื่อดูข้อมูลและติดตามสถานะการแก้ผลการเรียน</p>
                    <?php if (!empty($error)) : ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>
                    <form method="post">
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">เข้าสู่ระบบ</button>
                    </form>
                    <div class="mt-4 text-center">
                        <p class="text-muted small mb-0">
                            ยังไม่มีบัญชีใช่หรือ? <a href="register.php" class="text-decoration-none">สมัครสมาชิก</a>
                        </p>
                    </div>
            </section>
        </div>
    </div>
</main>
</body>
</html>
