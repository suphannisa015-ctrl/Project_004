<?php
require_once '../../includes/functions.php';
require_once '../../config/database.php';
requireLogin('admin');

$studentCount = $conn->query('SELECT COUNT(*) as total FROM users WHERE role = "student"')->fetch_assoc()['total'];
$teacherCount = $conn->query('SELECT COUNT(*) as total FROM users WHERE role = "teacher"')->fetch_assoc()['total'];
$statusCount = $conn->query('SELECT COUNT(*) as total FROM student_academic_status')->fetch_assoc()['total'];
$passedCount = $conn->query('SELECT COUNT(*) as total FROM student_academic_status WHERE repair_status_code = "passed"')->fetch_assoc()['total'];
$activeCount = $conn->query('SELECT COUNT(*) as total FROM student_academic_status WHERE repair_status_code != "passed"')->fetch_assoc()['total'];

// คำนวณเปอร์เซ็นต์
$passedPercent = $statusCount > 0 ? round(($passedCount / $statusCount) * 100) : 0;
$activePercent = $statusCount > 0 ? round(($activeCount / $statusCount) * 100) : 0;

// นับจำนวนแต่ละประเภท
$type0 = $conn->query('SELECT COUNT(*) as total FROM student_academic_status WHERE academic_type_code = "0"')->fetch_assoc()['total'];
$typeR = $conn->query('SELECT COUNT(*) as total FROM student_academic_status WHERE academic_type_code = "ร"')->fetch_assoc()['total'];
$typeMS = $conn->query('SELECT COUNT(*) as total FROM student_academic_status WHERE academic_type_code = "มส"')->fetch_assoc()['total'];
$typeMP = $conn->query('SELECT COUNT(*) as total FROM student_academic_status WHERE academic_type_code = "มผ"')->fetch_assoc()['total'];

$studentDetails = $conn->query('SELECT student_id, username, full_name, email FROM users WHERE role = "student" ORDER BY full_name')->fetch_all(MYSQLI_ASSOC);
$teacherDetails = $conn->query('SELECT u.username, u.full_name, u.email,
    GROUP_CONCAT(DISTINCT CONCAT(s.subject_code, " - ", s.subject_name,
        IF(c.classroom_name IS NULL, "", CONCAT(" (", c.classroom_name, ")"))) SEPARATOR "||") AS assignments
    FROM users u
    LEFT JOIN teachers t ON t.user_id = u.id
    LEFT JOIN teacher_subjects ts ON ts.teacher_id = t.id
    LEFT JOIN subjects s ON s.id = ts.subject_id
    LEFT JOIN classrooms c ON c.id = ts.class_id
    WHERE u.role = "teacher"
    GROUP BY u.id, u.username, u.full_name, u.email
    ORDER BY u.full_name')->fetch_all(MYSQLI_ASSOC);
$recordDetails = $conn->query('SELECT sas.student_name, sas.student_id, s.subject_code,
    s.subject_name, sas.academic_type_code, sas.repair_status_code
    FROM student_academic_status sas
    LEFT JOIN subjects s ON s.id = sas.subject_id
    ORDER BY sas.created_at DESC')->fetch_all(MYSQLI_ASSOC);
$statusDetails = [];
foreach (['0', 'ร', 'มส', 'มผ'] as $statusCode) {
    $statusDetails[$statusCode] = array_values(array_filter($recordDetails, static fn($record) => $record['academic_type_code'] === $statusCode));
}
$statusDetails['passed'] = array_values(array_filter($recordDetails, static fn($record) => $record['repair_status_code'] === 'passed'));
$statusDetails['active'] = array_values(array_filter($recordDetails, static fn($record) => $record['repair_status_code'] !== 'passed'));
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แดชบอร์ดผู้ดูแล</title>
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
            padding-bottom: 30px;
        }
        
        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .navbar-brand { font-weight: 700; font-size: 1.3rem; }
        
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            overflow: hidden;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-align: center;
            padding: 25px;
            border-radius: 15px;
            margin-bottom: 20px;
        }
        
        .stat-card.type-0 { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .stat-card.type-r { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }
        .stat-card.type-ms { background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); }
        .stat-card.type-mp { background: linear-gradient(135deg, #fa709a 0%, #fee140 100%); }
        
        .stat-card h5 { font-weight: 600; margin-bottom: 10px; }
        .stat-card .display-4 { font-weight: 700; margin: 0; }
        .stat-card .stat-sub { font-size: 0.9rem; margin-top: 10px; opacity: 0.9; }
        .stat-card-button { width: 100%; border: 0; cursor: pointer; font: inherit; }
        .stat-card-button:focus-visible { outline: 3px solid rgba(255,255,255,0.9); outline-offset: 3px; }
        
        .page-title {
            color: white;
            font-weight: 700;
            margin: 20px 0;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }
        
        .management-list { list-style: none; padding: 0; }
        .management-list li {
            padding: 12px;
            margin-bottom: 10px;
            border-radius: 10px;
            background: #f8f9fa;
            transition: all 0.3s ease;
        }
        .management-list li:hover {
            background: #667eea;
            transform: translateX(10px);
        }
        .management-list li:hover a { color: white; }
        .management-list a {
            text-decoration: none;
            color: #667eea;
            font-weight: 600;
            transition: color 0.3s ease;
        }
    </style>
    <link href="../../assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="#">👨‍💼 ผู้ดูแลระบบ</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item">
          <a class="nav-link active" href="dashboard.php">📊 แดชบอร์ด</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="manage_records.php">📚 จัดการบันทึกนักเรียน</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="manage_teachers.php">👨‍🏫 จัดการครู</a>
        </li>
                <li class="nav-item">
                    <a class="nav-link" href="manage_subjects.php">📘 จัดการรายวิชา</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="manage_users.php">🔐 จัดการบัญชี</a>
                </li>
        <li class="nav-item">
          <span class="nav-link text-white"><?= getUserName() ?></span>
        </li>
        <li class="nav-item">
          <a class="nav-link btn btn-outline-light btn-sm ms-2" href="../../logout.php">🚪 Logout</a>
        </li>
      </ul>
    </div>
  </div>
</nav>

<div class="container-fluid py-4">
    <h1 class="page-title">📊 แดชบอร์ดผู้ดูแลระบบ</h1>
    
    <!-- ข้อมูลผู้ใช้ -->
    <div class="row mb-4">
        <div class="col-md-3">
            <button type="button" class="stat-card stat-card-button" onclick="showDetails('นักเรียน', dashboardData.students, 'students')">
                <h5>👨‍🎓 นักเรียน</h5>
                <div class="display-4"><?= $studentCount ?></div>
                <div class="stat-sub">คน · คลิกเพื่อดูรายชื่อ</div>
            </button>
        </div>
        <div class="col-md-3">
            <button type="button" class="stat-card stat-card-button" onclick="showDetails('ครู', dashboardData.teachers, 'teachers')">
                <h5>👨‍🏫 ครู</h5>
                <div class="display-4"><?= $teacherCount ?></div>
                <div class="stat-sub">คน · คลิกเพื่อดูรายชื่อ</div>
            </button>
        </div>
        <div class="col-md-3">
            <button type="button" class="stat-card stat-card-button" onclick="showDetails('ระเบียนทั้งหมด', dashboardData.records, 'records')">
                <h5>📋 ทั้งหมด</h5>
                <div class="display-4"><?= $statusCount ?></div>
                <div class="stat-sub">บันทึก · คลิกเพื่อดูรายละเอียด</div>
            </button>
        </div>
    </div>
    
    <!-- สถานะการแก้ไข -->
    <div class="row mb-4">
        <div class="col-md-2">
            <button type="button" class="stat-card stat-card-button type-0" onclick="showDetails('ติด 0', dashboardData.statuses.zero, 'records')">
                <h5>ติด 0️⃣</h5>
                <div class="display-4"><?= $type0 ?></div>
                <div class="stat-sub"><?= $statusCount > 0 ? round(($type0/$statusCount)*100) : 0 ?>% · ดูรายชื่อ</div>
            </button>
        </div>
        <div class="col-md-2">
            <button type="button" class="stat-card stat-card-button type-r" onclick="showDetails('ติด ร', dashboardData.statuses.r, 'records')">
                <h5>ติด ร</h5>
                <div class="display-4"><?= $typeR ?></div>
                <div class="stat-sub"><?= $statusCount > 0 ? round(($typeR/$statusCount)*100) : 0 ?>% · ดูรายชื่อ</div>
            </button>
        </div>
        <div class="col-md-2">
            <button type="button" class="stat-card stat-card-button type-ms" onclick="showDetails('ติด มส', dashboardData.statuses.ms, 'records')">
                <h5>ติด มส</h5>
                <div class="display-4"><?= $typeMS ?></div>
                <div class="stat-sub"><?= $statusCount > 0 ? round(($typeMS/$statusCount)*100) : 0 ?>% · ดูรายชื่อ</div>
            </button>
        </div>
        <div class="col-md-2">
            <button type="button" class="stat-card stat-card-button type-mp" onclick="showDetails('ติด มผ', dashboardData.statuses.mp, 'records')">
                <h5>ติด มผ</h5>
                <div class="display-4"><?= $typeMP ?></div>
                <div class="stat-sub"><?= $statusCount > 0 ? round(($typeMP/$statusCount)*100) : 0 ?>% · ดูรายชื่อ</div>
            </button>
        </div>
        <div class="col-md-2">
            <button type="button" class="stat-card stat-card-button" onclick="showDetails('ผ่านแล้ว', dashboardData.statuses.passed, 'records')">
                <h5>✅ ผ่าน</h5>
                <div class="display-4"><?= $passedCount ?></div>
                <div class="stat-sub"><?= $passedPercent ?>% · ดูรายชื่อ</div>
            </button>
        </div>
        <div class="col-md-2">
            <button type="button" class="stat-card stat-card-button" onclick="showDetails('กำลังแก้ไข', dashboardData.statuses.active, 'records')">
                <h5>⏳ กำลังแก้ไข</h5>
                <div class="display-4"><?= $activeCount ?></div>
                <div class="stat-sub"><?= $activePercent ?>% · ดูรายชื่อ</div>
            </button>
        </div>
    </div>
    
    <!-- ฟังก์ชันการจัดการ -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">⚙️ ฟังก์ชันการจัดการระบบ</h5>
        </div>
        <div class="card-body">
            <ul class="management-list">
                <li><a href="manage_records.php">📚 จัดการบันทึกสถานะผลการเรียนของนักเรียน</a></li>
                <li><a href="manage_teachers.php">👨‍🏫 จัดการข้อมูลครู (เพิ่ม/ลบ/แก้ไข)</a></li>
                <li><a href="manage_subjects.php">📘 จัดการรายวิชาและครูผู้สอน</a></li>
                <li><a href="manage_users.php">🔐 ดูบัญชีและรีเซ็ตรหัสผ่านนักเรียน/ครู</a></li>
                <li><a href="#">📊 ดูรายงานสรุปอัตรา</a></li>
            </ul>
        </div>
    </div>
</div>

<div class="modal fade" id="detailsModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="detailsTitle">รายละเอียด</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="detailsBody"></div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const dashboardData = {
        students: <?= json_encode($studentDetails, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        teachers: <?= json_encode($teacherDetails, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        records: <?= json_encode($recordDetails, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        statuses: {
                zero: <?= json_encode($statusDetails['0'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                r: <?= json_encode($statusDetails['ร'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                ms: <?= json_encode($statusDetails['มส'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                mp: <?= json_encode($statusDetails['มผ'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
                passed: <?= json_encode($statusDetails['passed'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                active: <?= json_encode($statusDetails['active'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
        }
};
const detailsModal = new bootstrap.Modal(document.getElementById('detailsModal'));
const escapeHtml = value => String(value ?? '-').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
function showDetails(title, rows, type) {
        document.getElementById('detailsTitle').textContent = title;
        const body = document.getElementById('detailsBody');
        if (!rows.length) {
                body.innerHTML = '<div class="text-center text-muted py-4">ยังไม่มีข้อมูล</div>';
                detailsModal.show();
                return;
        }
        if (type === 'students') {
                body.innerHTML = `<div class="table-responsive"><table class="table table-hover"><thead><tr><th>#</th><th>ชื่อ-นามสกุล</th><th>รหัสนักเรียน</th><th>ชื่อผู้ใช้</th><th>อีเมล</th></tr></thead><tbody>${rows.map((row, index) => `<tr><td>${index + 1}</td><td>${escapeHtml(row.full_name)}</td><td>${escapeHtml(row.student_id)}</td><td>${escapeHtml(row.username)}</td><td>${escapeHtml(row.email)}</td></tr>`).join('')}</tbody></table></div>`;
        } else if (type === 'teachers') {
                body.innerHTML = `<div class="table-responsive"><table class="table table-hover"><thead><tr><th>#</th><th>ชื่อ-นามสกุล</th><th>ชื่อผู้ใช้</th><th>วิชาและห้องที่สอน</th><th>อีเมล</th></tr></thead><tbody>${rows.map((row, index) => `<tr><td>${index + 1}</td><td>${escapeHtml(row.full_name)}</td><td>${escapeHtml(row.username)}</td><td>${(row.assignments || '').split('||').filter(Boolean).map(escapeHtml).join('<br>') || '<span class="text-muted">ยังไม่กำหนด</span>'}</td><td>${escapeHtml(row.email)}</td></tr>`).join('')}</tbody></table></div>`;
        } else {
                body.innerHTML = `<div class="table-responsive"><table class="table table-hover"><thead><tr><th>#</th><th>นักเรียน</th><th>รหัสนักเรียน</th><th>รหัสวิชา</th><th>รายวิชา</th><th>สถานะการแก้ไข</th></tr></thead><tbody>${rows.map((row, index) => `<tr><td>${index + 1}</td><td>${escapeHtml(row.student_name)}</td><td>${escapeHtml(row.student_id)}</td><td>${escapeHtml(row.subject_code)}</td><td>${escapeHtml(row.subject_name)}</td><td>${escapeHtml(row.repair_status_code)}</td></tr>`).join('')}</tbody></table></div>`;
        }
        detailsModal.show();
}
</script>
</body>
</html>
