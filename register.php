<?php
require_once 'includes/functions.php';
require_once 'config/database.php';

// ถ้าเข้าสู่ระบบแล้วให้ไปหน้าแรก
if (isLoggedIn()) {
    redirectTo('index.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $password_confirm = trim($_POST['password_confirm'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $student_id = trim($_POST['student_id'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $role = trim($_POST['role'] ?? 'student');

    // ตรวจสอบข้อมูล
    if (empty($username) || empty($password) || empty($full_name)) {
        $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    } elseif (strlen($username) < 3) {
        $error = 'ชื่อผู้ใช้ต้องมีความยาวอย่างน้อย 3 ตัวอักษร';
    } elseif (strlen($password) < 6) {
        $error = 'รหัสผ่านต้องมีความยาวอย่างน้อย 6 ตัวอักษร';
    } elseif ($password !== $password_confirm) {
        $error = 'รหัสผ่านไม่ตรงกัน';
    } else {
        if (!in_array($role, ['student', 'teacher'], true)) {
            $error = 'ประเภทสมาชิกไม่ถูกต้อง';
        }

        // ตรวจสอบชื่อผู้ใช้ซ้ำ
        $stmt = $conn->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $error = 'ชื่อผู้ใช้นี้มีการใช้งานแล้ว';
        } else {
            if (empty($error)) {
                // เข้ารหัสรหัสผ่าน
                $password_hashed = password_hash($password, PASSWORD_BCRYPT);

                // บันทึกผู้ใช้ใหม่
                $stmt = $conn->prepare(
                    'INSERT INTO users (username, password, full_name, role, student_id, email, phone) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('sssssss', $username, $password_hashed, $full_name, $role, $student_id, $email, $phone);

                if ($stmt->execute()) {
                    $user_id = $stmt->insert_id;

                    // เพิ่มข้อมูลเสริมตามบทบาท
                    if ($role === 'teacher') {
                        $stmt = $conn->prepare('INSERT INTO teachers (user_id) VALUES (?)');
                        $stmt->bind_param('i', $user_id);
                        $stmt->execute();
                    }

                    $success = 'สมัครสมาชิกสำเร็จ! โปรดเข้าสู่ระบบด้วยชื่อผู้ใช้และรหัสผ่านของคุณ';
                } else {
                    $error = 'เกิดข้อผิดพลาดในการสมัครสมาชิก: ' . $stmt->error;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>สมัครสมาชิก - ระบบติดตามสถานะการแก้ไขผลการเรียน</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 0; }
        .register-container { width: min(1120px, 100%); }
        .register-layout { overflow: hidden; border: 1px solid rgba(226, 230, 245, .9); }
        .register-intro { background: linear-gradient(150deg, #edf5ff 0%, #f0edff 100%); padding: 42px; }
        .register-intro h1 { color: #48529d; font-size: clamp(1.8rem, 3vw, 2.55rem); font-weight: 800; line-height: 1.2; }
        .register-intro p { color: #606a91; line-height: 1.8; }
        .brand-mark { width: 58px; height: 58px; display: grid; place-items: center; border-radius: 16px; background: #fff; box-shadow: 0 8px 20px rgba(72,82,157,.12); font-size: 1.8rem; margin-bottom: 24px; }
        .status-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 28px; }
        .status-item { background: rgba(255,255,255,.78); border: 1px solid rgba(255,255,255,.95); border-radius: 12px; padding: 12px 14px; color: #3e477d; font-weight: 700; }
        .status-item small { display: block; color: #7b83a5; font-weight: 400; margin-top: 2px; }
        .register-form-panel { background: #fff; padding: 42px; }
        .register-form-panel h2 { color: #303754; font-weight: 800; }
        .register-form-panel .form-label { color: #4b5478; font-weight: 600; }
        .register-form-panel .btn-register { padding: 12px; }
        .login-link a { color: #5965b0; font-weight: 600; }
        @media (max-width: 767.98px) { .register-intro, .register-form-panel { padding: 28px 24px; } }
    </style>
</head>
<body>
    <main class="register-container">
      <div class="card register-layout">
        <div class="row g-0">
          <aside class="col-lg-5 register-intro d-flex flex-column justify-content-center">
            <div class="brand-mark">📝</div>
            <h1>เข้าร่วมระบบแก้ผลการเรียน</h1>
            <p class="mb-0">สร้างบัญชีเพื่อจัดการและติดตามการแก้ผลการเรียน 0, ร, มส และ มผ ได้สะดวกในที่เดียว</p>
            <div class="status-list">
              <div class="status-item">ติด 0<small>แก้ผลการเรียนติดศูนย์</small></div>
              <div class="status-item">ติด ร<small>แก้ผลการเรียน ร</small></div>
              <div class="status-item">ติด มส<small>แก้ผลการเรียน มส</small></div>
              <div class="status-item">ติด มผ<small>แก้ผลการเรียน มผ</small></div>
            </div>
          </aside>
          <section class="col-lg-7 register-form-panel">
            <h2 class="mb-2">สมัครสมาชิก</h2>
            <p class="text-muted mb-4">กรอกข้อมูลเพื่อสร้างบัญชีผู้ใช้งาน</p>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle"></i> <?= htmlspecialchars($success) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <div class="text-center mt-4">
                <a href="index.php" class="btn btn-primary">เข้าสู่ระบบ</a>
            </div>
        <?php else: ?>
            <form method="POST" action="">
                <!-- เลือกประเภทสมาชิก -->
                <div class="mb-3">
                    <label class="form-label">ประเภทสมาชิก</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="role" id="role_student" value="student" 
                               checked onchange="updateRoleDisplay()">
                        <label class="btn btn-outline-primary" for="role_student">นักเรียน</label>

                           <input type="radio" class="btn-check" name="role" id="role_teacher" value="teacher" 
                               onchange="updateRoleDisplay()">
                           <label class="btn btn-outline-primary" for="role_teacher">ครู</label>
                    </div>
                </div>

                <!-- ชื่อผู้ใช้ -->
                <div class="mb-3">
                    <label for="username" class="form-label">ชื่อผู้ใช้</label>
                    <input type="text" class="form-control" id="username" name="username" 
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
                    <small class="text-muted">ต้องมีความยาวอย่างน้อย 3 ตัวอักษร</small>
                </div>

                <!-- รหัสผ่าน -->
                <div class="mb-3">
                    <label for="password" class="form-label">รหัสผ่าน</label>
                    <input type="password" class="form-control" id="password" name="password" required>
                    <small class="text-muted">ต้องมีความยาวอย่างน้อย 6 ตัวอักษร</small>
                </div>

                <!-- ยืนยันรหัสผ่าน -->
                <div class="mb-3">
                    <label for="password_confirm" class="form-label">ยืนยันรหัสผ่าน</label>
                    <input type="password" class="form-control" id="password_confirm" name="password_confirm" required>
                </div>

                <!-- ชื่อ-นามสกุล -->
                <div class="mb-3">
                    <label for="full_name" class="form-label">ชื่อ-นามสกุล</label>
                    <input type="text" class="form-control" id="full_name" name="full_name" 
                           value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" required>
                </div>

                <!-- รหัสนักเรียน (สำหรับนักเรียน) -->
                <div class="mb-3" id="student_id_field">
                    <label for="student_id" class="form-label">รหัสนักเรียน</label>
                    <input type="text" class="form-control" id="student_id" name="student_id" 
                           value="<?= htmlspecialchars($_POST['student_id'] ?? '') ?>">
                </div>

                <!-- อีเมล -->
                <div class="mb-3">
                    <label for="email" class="form-label">อีเมล</label>
                    <input type="email" class="form-control" id="email" name="email" 
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>

                <!-- เบอร์โทรศัพท์ -->
                <div class="mb-3">
                    <label for="phone" class="form-label">เบอร์โทรศัพท์</label>
                    <input type="tel" class="form-control" id="phone" name="phone" 
                           value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                </div>

                <!-- ปุ่มสมัคร -->
                <button type="submit" class="btn btn-register btn-primary">สมัครสมาชิก</button>
            </form>

            <div class="login-link">
                มีบัญชีอยู่แล้ว? <a href="index.php">เข้าสู่ระบบที่นี่</a>
            </div>
        <?php endif; ?>
                    </section>
                </div>
            </div>
        </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateRoleDisplay() {
            const role = document.querySelector('input[name="role"]:checked').value;
            const studentIdField = document.getElementById('student_id_field');

            studentIdField.style.display = role === 'student' ? 'block' : 'none';
        }

        // เรียก updateRoleDisplay เมื่อหน้าโหลด
        updateRoleDisplay();
    </script>
</body>
</html>
