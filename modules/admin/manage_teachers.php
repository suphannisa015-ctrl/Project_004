<?php
require_once '../../includes/functions.php';
require_once '../../config/database.php';

requireLogin('admin');

// Handle JSON API requests
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'list') {
    $result = $conn->query('SELECT * FROM users WHERE role = "teacher" ORDER BY full_name ASC');
    $teachers = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'data' => $teachers]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? '';
    
    if ($action === 'add') {
        $username = $input['username'] ?? '';
        $password = $input['password'] ?? '';
        $fullName = $input['full_name'] ?? '';
        $subjects = $input['subjects'] ?? '';
        $classrooms = $input['classrooms'] ?? '';
        
        // ตรวจสอบ username ซ้ำ
        $check = $conn->prepare('SELECT id FROM users WHERE username = ?');
        $check->bind_param('s', $username);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'ชื่อผู้ใช้มีอยู่แล้ว']);
            exit;
        }
        
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $conn->prepare('INSERT INTO users (username, password, full_name, role, student_id) VALUES (?, ?, ?, "teacher", ?)');
        $stmt->bind_param('ssss', $username, $hashedPassword, $fullName, $subjects);
        
        if ($stmt->execute()) {
            $teacher_id = $stmt->insert_id;
            $log_stmt = $conn->prepare('INSERT INTO activity_log (user_id, action, description) VALUES (?, ?, ?)');
            $desc = "เพิ่มครู: $fullName";
            $log_stmt->bind_param('iss', $_SESSION['user_id'], $action, $desc);
            $log_stmt->execute();
            
            echo json_encode(['success' => true, 'message' => 'เพิ่มครูสำเร็จ', 'id' => $teacher_id]);
        } else {
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $stmt->error]);
        }
        exit;
    }
    
    if ($action === 'update') {
        $id = $input['id'] ?? '';
        $username = $input['username'] ?? '';
        $fullName = $input['full_name'] ?? '';
        $subjects = $input['subjects'] ?? '';
        
        $stmt = $conn->prepare('UPDATE users SET username = ?, full_name = ?, student_id = ? WHERE id = ? AND role = "teacher"');
        $stmt->bind_param('sssi', $username, $fullName, $subjects, $id);
        
        if ($stmt->execute()) {
            $log_stmt = $conn->prepare('INSERT INTO activity_log (user_id, action, description) VALUES (?, ?, ?)');
            $desc = "แก้ไขครู: $fullName";
            $log_stmt->bind_param('iss', $_SESSION['user_id'], $action, $desc);
            $log_stmt->execute();
            
            echo json_encode(['success' => true, 'message' => 'แก้ไขครูสำเร็จ']);
        } else {
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
        }
        exit;
    }
    
    if ($action === 'delete') {
        $id = $input['id'] ?? '';
        
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ? AND role = "teacher"');
        $stmt->bind_param('i', $id);
        
        if ($stmt->execute()) {
            $log_stmt = $conn->prepare('INSERT INTO activity_log (user_id, action, description) VALUES (?, ?, ?)');
            $desc = "ลบครู ID: $id";
            $log_stmt->bind_param('iss', $_SESSION['user_id'], $action, $desc);
            $log_stmt->execute();
            
            echo json_encode(['success' => true, 'message' => 'ลบครูสำเร็จ']);
        } else {
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
        }
        exit;
    }
}

// Render HTML form
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการข้อมูลครู</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
        }
        
        * { font-family: 'Prompt', 'Segoe UI', sans-serif; }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        
        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .card { border: none; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .card:hover { transform: translateY(-5px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        
        .table-custom thead { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
        .table-custom tbody tr:hover { background: #f8f9fa; }
        
        .btn-add { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; }
        .btn-add:hover { background: linear-gradient(135deg, #764ba2 0%, #667eea 100%); color: white; }
        
        .modal-content { border-radius: 15px; }
        .modal-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 15px 15px 0 0; }
        
        .page-title { color: white; font-weight: 700; margin: 20px 0; text-shadow: 2px 2px 4px rgba(0,0,0,0.1); }
    </style>
      <link href="../../assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="dashboard.php">👨‍💼 ผู้ดูแลระบบ</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item"><a class="nav-link" href="dashboard.php">📊 แดชบอร์ด</a></li>
        <li class="nav-item"><a class="nav-link" href="manage_records.php">📚 จัดการบันทึกนักเรียน</a></li>
        <li class="nav-item"><a class="nav-link" href="manage_users.php">🔐 จัดการบัญชี</a></li>
        <li class="nav-item"><a class="nav-link active" href="#">👨‍🏫 จัดการครู</a></li>
        <li class="nav-item"><span class="nav-link text-white"><?= getUserName() ?></span></li>
        <li class="nav-item"><a class="nav-link btn btn-outline-light btn-sm" href="../../logout.php">🚪 Logout</a></li>
      </ul>
    </div>
  </div>
</nav>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="page-title mb-0">👨‍🏫 จัดการข้อมูลครู</h1>
        <button class="btn btn-add btn-lg" data-bs-toggle="modal" data-bs-target="#addTeacherModal">
            ➕ เพิ่มครูใหม่
        </button>
    </div>
    
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-custom mb-0" id="teachersTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>ชื่อผู้ใช้</th>
                            <th>ชื่อ-นามสกุล</th>
                            <th>วิชาที่สอน</th>
                            <th>ห้องที่สอน</th>
                            <th>จัดการ</th>
                        </tr>
                    </thead>
                    <tbody id="teachersList"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal เพิ่มครู -->
<div class="modal fade" id="addTeacherModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">➕ เพิ่มครูใหม่</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="addTeacherForm">
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">ชื่อผู้ใช้</label>
          <input type="text" class="form-control" name="username" required>
        </div>
        <div class="mb-3">
          <label class="form-label">รหัสผ่าน</label>
          <input type="password" class="form-control" name="password" required minlength="6">
        </div>
        <div class="mb-3">
          <label class="form-label">ชื่อ-นามสกุล</label>
          <input type="text" class="form-control" name="full_name" required>
        </div>
        <div class="mb-3">
          <label class="form-label">วิชาที่สอน</label>
          <input type="text" class="form-control" name="subjects" placeholder="เช่น ภาษาไทย, คณิตศาสตร์">
        </div>
        <div class="mb-3">
          <label class="form-label">ห้องที่สอน</label>
          <input type="text" class="form-control" name="classrooms" placeholder="เช่น ม.2/1, ม.2/2">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">บันทึก</button>
      </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal แก้ไขครู -->
<div class="modal fade" id="editTeacherModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">✏️ แก้ไขข้อมูลครู</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="editTeacherForm">
      <div class="modal-body">
        <input type="hidden" name="id" id="editTeacherId">
        <div class="mb-3">
          <label class="form-label">ชื่อผู้ใช้</label>
          <input type="text" class="form-control" name="username" id="editUsername" required>
        </div>
        <div class="mb-3">
          <label class="form-label">ชื่อ-นามสกุล</label>
          <input type="text" class="form-control" name="full_name" id="editFullName" required>
        </div>
        <div class="mb-3">
          <label class="form-label">วิชาที่สอน</label>
          <input type="text" class="form-control" name="subjects" id="editSubjects">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">บันทึก</button>
      </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const API_URL = 'manage_teachers.php';

function loadTeachers() {
    fetch(API_URL + '?action=list')
        .then(r => r.json())
        .then(data => {
            const tbody = document.getElementById('teachersList');
            tbody.innerHTML = '';
            data.data.forEach((teacher, idx) => {
                tbody.innerHTML += `
                <tr>
                    <td>${idx + 1}</td>
                    <td>${teacher.username}</td>
                    <td>${teacher.full_name}</td>
                    <td>${teacher.student_id || '-'}</td>
                    <td>-</td>
                    <td>
                        <button class="btn btn-sm btn-warning" onclick="editTeacher(${teacher.id}, '${teacher.username}', '${teacher.full_name}', '${teacher.student_id || ''}')">✏️ แก้ไข</button>
                        <button class="btn btn-sm btn-danger" onclick="deleteTeacher(${teacher.id})">🗑️ ลบ</button>
                    </td>
                </tr>
                `;
            });
        });
}

document.getElementById('addTeacherForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData);
    data.action = 'add';
    
    const res = await fetch(API_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });
    const result = await res.json();
    
    if (result.success) {
        alert('✅ ' + result.message);
        e.target.reset();
        bootstrap.Modal.getInstance(document.getElementById('addTeacherModal')).hide();
        loadTeachers();
    } else {
        alert('❌ ' + result.message);
    }
});

function editTeacher(id, username, fullName, subjects) {
    document.getElementById('editTeacherId').value = id;
    document.getElementById('editUsername').value = username;
    document.getElementById('editFullName').value = fullName;
    document.getElementById('editSubjects').value = subjects;
    new bootstrap.Modal(document.getElementById('editTeacherModal')).show();
}

document.getElementById('editTeacherForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData);
    data.action = 'update';
    
    const res = await fetch(API_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });
    const result = await res.json();
    
    if (result.success) {
        alert('✅ ' + result.message);
        bootstrap.Modal.getInstance(document.getElementById('editTeacherModal')).hide();
        loadTeachers();
    } else {
        alert('❌ ' + result.message);
    }
});

function deleteTeacher(id) {
    if (confirm('คุณแน่ใจหรือว่าต้องการลบครูนี้?')) {
        fetch(API_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id })
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                alert('✅ ' + result.message);
                loadTeachers();
            } else {
                alert('❌ ' + result.message);
            }
        });
    }
}

loadTeachers();
</script>
</body>
</html>
