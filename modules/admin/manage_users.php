<?php
require_once '../../includes/functions.php';
require_once '../../config/database.php';
requireLogin('admin');

function respond(array $payload): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'list') {
    $result = $conn->query("SELECT id, username, full_name, role, student_id, created_at
        FROM users WHERE role IN ('student', 'teacher') ORDER BY role, full_name");
    respond(['success' => true, 'data' => $result->fetch_all(MYSQLI_ASSOC)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $action = $input['action'] ?? '';

    if ($action === 'reset_password') {
        $userId = (int)($input['user_id'] ?? 0);
        $newPassword = (string)($input['new_password'] ?? '');
        if ($userId <= 0 || strlen($newPassword) < 6) {
            respond(['success' => false, 'message' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร']);
        }

        $check = $conn->prepare("SELECT id, username, full_name, role FROM users WHERE id = ? AND role IN ('student', 'teacher')");
        $check->bind_param('i', $userId);
        $check->execute();
        $user = $check->get_result()->fetch_assoc();
        if (!$user) {
            respond(['success' => false, 'message' => 'ไม่พบบัญชีนักเรียนหรือครู']);
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->bind_param('si', $hash, $userId);
        if (!$stmt->execute()) {
            respond(['success' => false, 'message' => 'รีเซ็ตรหัสผ่านไม่สำเร็จ']);
        }

        $log = $conn->prepare('INSERT INTO activity_log (user_id, action, details) VALUES (?, ?, ?)');
        $logAction = 'reset_password';
        $details = 'แอดมินรีเซ็ตรหัสผ่านบัญชี ' . $user['username'];
        $log->bind_param('iss', $_SESSION['user_id'], $logAction, $details);
        $log->execute();
        respond(['success' => true, 'message' => 'รีเซ็ตรหัสผ่านของ ' . $user['full_name'] . ' เรียบร้อย']);
    }

    respond(['success' => false, 'message' => 'คำสั่งไม่ถูกต้อง']);
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการบัญชีผู้ใช้</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="dashboard.php">👨‍💼 ผู้ดูแลระบบ</a>
    <div class="ms-auto d-flex align-items-center gap-3">
      <span class="text-light">👤 <?= e(getUserName()) ?></span>
      <a class="btn btn-outline-light btn-sm" href="../../logout.php">ออกจากระบบ</a>
    </div>
  </div>
</nav>
<div class="container-fluid py-4 page-shell">
    <div class="mb-4">
        <h2 class="page-title mb-1">🔐 จัดการบัญชีผู้ใช้</h2>
        <p class="text-muted mb-0">ดูชื่อผู้ใช้และตั้งรหัสผ่านใหม่ให้นักเรียนหรือครู</p>
    </div>
    <div class="alert alert-info">รหัสผ่านเดิมจะไม่ถูกเปิดเผย ระบบจะแสดงเฉพาะข้อมูลบัญชี และให้แอดมินกำหนดรหัสผ่านใหม่เท่านั้น</div>
    <div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>#</th><th>ชื่อผู้ใช้</th><th>ชื่อ-นามสกุล</th><th>ประเภท</th><th>รหัสนักเรียน</th><th>จัดการ</th></tr></thead>
        <tbody id="usersTable"><tr><td colspan="6" class="text-center py-4">กำลังโหลด...</td></tr></tbody>
    </table></div></div>
</div>
<div class="modal fade" id="resetModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">รีเซ็ตรหัสผ่าน</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <form id="resetForm"><div class="modal-body">
        <input type="hidden" id="resetUserId">
        <p class="mb-3">บัญชี: <strong id="resetUserName"></strong></p>
        <label class="form-label" for="newPassword">รหัสผ่านใหม่</label>
        <div class="input-group"><input type="password" class="form-control" id="newPassword" minlength="6" required><button type="button" class="btn btn-outline-secondary" onclick="togglePassword()">แสดง</button></div>
        <small class="text-muted">อย่างน้อย 6 ตัวอักษร</small>
    </div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button><button class="btn btn-primary">บันทึกรหัสผ่านใหม่</button></div></form>
</div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
let users = [];
const resetModal = new bootstrap.Modal(document.getElementById('resetModal'));
const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[char]));
function roleLabel(role) { return role === 'teacher' ? 'ครู' : 'นักเรียน'; }
function openReset(user) { document.getElementById('resetUserId').value = user.id; document.getElementById('resetUserName').textContent = `${user.full_name} (${user.username})`; document.getElementById('newPassword').value = ''; document.getElementById('newPassword').type = 'password'; resetModal.show(); }
function togglePassword() { const input = document.getElementById('newPassword'); input.type = input.type === 'password' ? 'text' : 'password'; }
async function loadUsers() { const response = await fetch('?action=list'); const result = await response.json(); users = result.data || []; document.getElementById('usersTable').innerHTML = users.length ? users.map((user, index) => `<tr><td>${index + 1}</td><td><strong>${esc(user.username)}</strong></td><td>${esc(user.full_name)}</td><td>${roleLabel(user.role)}</td><td>${esc(user.student_id || '-')}</td><td><button class="btn btn-sm btn-outline-primary" onclick="openReset(users[${index}])">รีเซ็ตรหัสผ่าน</button></td></tr>`).join('') : '<tr><td colspan="6" class="text-center py-4 text-muted">ไม่พบบัญชีนักเรียนหรือครู</td></tr>'; }
document.getElementById('resetForm').addEventListener('submit', async event => { event.preventDefault(); const response = await fetch('', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action:'reset_password', user_id:document.getElementById('resetUserId').value, new_password:document.getElementById('newPassword').value})}); const result = await response.json(); alert(result.message); if (result.success) { resetModal.hide(); } });
loadUsers();
</script>
</body>
</html>
