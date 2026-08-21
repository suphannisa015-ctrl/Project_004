<?php
require_once '../../includes/functions.php';
require_once '../../config/database.php';

// ตรวจสอบว่า user เป็น teacher
requireLogin('teacher');

$teacherStmt = $conn->prepare('SELECT id FROM teachers WHERE user_id = ? LIMIT 1');
$teacherStmt->bind_param('i', $_SESSION['user_id']);
$teacherStmt->execute();
$teacherId = (int)($teacherStmt->get_result()->fetch_assoc()['id'] ?? 0);

// ดำเนินการเพิ่ม/แก้ไข/ลบระเบียน
$action = $_GET['action'] ?? '';

if ($action === 'search_students') {
    $query = trim($_GET['q'] ?? '');
    if (mb_strlen($query) < 2) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true, 'data' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $like = '%' . $query . '%';
    $stmt = $conn->prepare('SELECT DISTINCT u.student_id, u.full_name AS student_name,
        COALESCE(ss_class.classroom_name, legacy_class.classroom_name) AS classroom_name
        FROM users u
        LEFT JOIN (
            SELECT ss.student_id, c.classroom_name
            FROM student_subjects ss
            JOIN teacher_subjects ts ON ts.id = ss.teacher_subject_id
            JOIN classrooms c ON c.id = ts.class_id
            GROUP BY ss.student_id, c.classroom_name
        ) ss_class ON ss_class.student_id COLLATE utf8mb4_general_ci = u.student_id COLLATE utf8mb4_general_ci
        LEFT JOIN (
            SELECT student_id, classroom_name
            FROM student_academic_status
            WHERE classroom_name IS NOT NULL AND classroom_name <> ""
            GROUP BY student_id, classroom_name
        ) legacy_class ON legacy_class.student_id COLLATE utf8mb4_general_ci = u.student_id COLLATE utf8mb4_general_ci
        WHERE u.role = "student" AND (u.full_name LIKE ? OR u.student_id LIKE ?)
        ORDER BY u.full_name, u.student_id LIMIT 30');
    $stmt->bind_param('ss', $like, $like);
    $stmt->execute();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'data' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'search_subjects') {
    $query = trim($_GET['q'] ?? '');
    $like = '%' . $query . '%';
    $stmt = $conn->prepare('SELECT ts.id AS teacher_subject_id, s.id AS subject_id,
        s.subject_code, s.subject_name, ts.class_id, c.classroom_name
        FROM teacher_subjects ts
        JOIN subjects s ON s.id = ts.subject_id
        LEFT JOIN classrooms c ON c.id = ts.class_id
        WHERE ts.teacher_id = ? AND s.status = "active"
          AND (s.subject_code LIKE ? OR s.subject_name LIKE ?)
        ORDER BY s.subject_code, c.classroom_name LIMIT 30');
    $stmt->bind_param('iss', $teacherId, $like, $like);
    $stmt->execute();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'data' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'list') {
    $stmt = $conn->prepare('SELECT sas.*, s.subject_code, s.subject_name,
        c.classroom_name AS assigned_classroom,
        (SELECT GROUP_CONCAT(CONCAT(a.document_type, "|", a.file_name, "|", a.file_path) SEPARATOR "||") FROM attachments a WHERE a.record_id = sas.id) AS attachment_list
        FROM student_academic_status sas
        JOIN teacher_subjects ts ON ts.id = sas.teacher_subject_id
        JOIN subjects s ON s.id = ts.subject_id
        LEFT JOIN classrooms c ON c.id = ts.class_id
        WHERE ts.teacher_id = ? ORDER BY sas.created_at DESC');
    $stmt->bind_param('i', $teacherId);
    $stmt->execute();
    $result = $stmt->get_result();
    $records = [];
    while ($row = $result->fetch_assoc()) {
        $records[] = $row;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($records);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $action = $data['action'] ?? '';
    
    if ($action === 'add') {
        $teacherSubjectId = (int)($data['teacher_subject_id'] ?? 0);
        $assignmentStmt = $conn->prepare('SELECT ts.subject_id, s.subject_name, c.classroom_name
            FROM teacher_subjects ts JOIN subjects s ON s.id = ts.subject_id
            LEFT JOIN classrooms c ON c.id = ts.class_id
            WHERE ts.id = ? AND ts.teacher_id = ?');
        $assignmentStmt->bind_param('ii', $teacherSubjectId, $teacherId);
        $assignmentStmt->execute();
        $assignment = $assignmentStmt->get_result()->fetch_assoc();
        if (!$assignment) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'ไม่พบรายวิชาที่ได้รับมอบหมาย']);
            exit;
        }

        $studentId = trim($data['student_id'] ?? '');
        $studentStmt = $conn->prepare('SELECT full_name FROM users WHERE student_id = ? AND role = "student" LIMIT 1');
        $studentStmt->bind_param('s', $studentId);
        $studentStmt->execute();
        $student = $studentStmt->get_result()->fetch_assoc();
        if (!$student) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'ไม่พบนักเรียนจากฐานข้อมูล']);
            exit;
        }

        $duplicate = $conn->prepare('SELECT id FROM student_academic_status WHERE student_id = ? AND teacher_subject_id = ? LIMIT 1');
        $duplicate->bind_param('si', $studentId, $teacherSubjectId);
        $duplicate->execute();
        if ($duplicate->get_result()->num_rows > 0) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'นักเรียนคนนี้ติดรายวิชานี้แล้ว']);
            exit;
        }

        $studentName = $student['full_name'];
        $classroomName = $assignment['classroom_name'];

        // เพิ่มระเบียนใหม่
        $stmt = $conn->prepare('
            INSERT INTO student_academic_status 
            (student_id, student_name, subject_id, teacher_subject_id, classroom_name, subject_name, semester, academic_year, academic_type_code, reason, note, repair_status_code)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        
        $stmt->bind_param(
            'ssiissssssss',
            $studentId,
            $studentName,
            $assignment['subject_id'],
            $teacherSubjectId,
            $assignment['classroom_name'],
            $assignment['subject_name'],
            $data['semester'],
            $data['academic_year'],
            $data['academic_type_code'],
            $data['reason'],
            $data['note'],
            $data['repair_status_code']
        );
        
        $conn->begin_transaction();
        if ($stmt->execute()) {
            $enrollment = $conn->prepare("INSERT IGNORE INTO student_subjects (student_id, teacher_subject_id, enrollment_status) VALUES (?, ?, 'deficient')");
            $enrollment->bind_param('si', $studentId, $teacherSubjectId);
            if (!$enrollment->execute()) {
                $conn->rollback();
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'บันทึกความสัมพันธ์นักเรียนกับวิชาไม่สำเร็จ']);
                exit;
            }
            $conn->commit();
            // บันทึก activity log
            $user_id = $_SESSION['user_id'];
            $conn->query("INSERT INTO activity_log (user_id, action, details) VALUES ($user_id, 'add_academic_status', 'เพิ่มระเบียนสำหรับ {$studentName}')");
            
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'id' => $stmt->insert_id]);
        } else {
            $conn->rollback();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $stmt->error]);
        }
        exit;
    }
    
    if ($action === 'update') {
        $teacherSubjectId = (int)($data['teacher_subject_id'] ?? 0);
        $assignmentStmt = $conn->prepare('SELECT ts.subject_id, s.subject_name, c.classroom_name
            FROM teacher_subjects ts JOIN subjects s ON s.id = ts.subject_id
            LEFT JOIN classrooms c ON c.id = ts.class_id
            WHERE ts.id = ? AND ts.teacher_id = ?');
        $assignmentStmt->bind_param('ii', $teacherSubjectId, $teacherId);
        $assignmentStmt->execute();
        $assignment = $assignmentStmt->get_result()->fetch_assoc();
        if (!$assignment) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'ไม่พบรายวิชาที่ได้รับมอบหมาย']);
            exit;
        }

        $studentId = trim($data['student_id'] ?? '');
        $studentStmt = $conn->prepare('SELECT full_name FROM users WHERE student_id = ? AND role = "student" LIMIT 1');
        $studentStmt->bind_param('s', $studentId);
        $studentStmt->execute();
        $student = $studentStmt->get_result()->fetch_assoc();
        if (!$student) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'ไม่พบนักเรียนจากฐานข้อมูล']);
            exit;
        }

        $duplicate = $conn->prepare('SELECT id FROM student_academic_status WHERE student_id = ? AND teacher_subject_id = ? AND id <> ? LIMIT 1');
        $duplicate->bind_param('sii', $studentId, $teacherSubjectId, $data['id']);
        $duplicate->execute();
        if ($duplicate->get_result()->num_rows > 0) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'นักเรียนคนนี้ติดรายวิชานี้แล้ว']);
            exit;
        }

        // อัปเดตระเบียน
        $stmt = $conn->prepare('
            UPDATE student_academic_status SET
            student_id = ?, student_name = ?, subject_id = ?, teacher_subject_id = ?, classroom_name = ?, subject_name = ?,
            semester = ?, academic_year = ?, academic_type_code = ?, reason = ?,
            note = ?, repair_status_code = ?
            WHERE id = ? AND teacher_subject_id IN (SELECT id FROM teacher_subjects WHERE teacher_id = ?)
        ');
        
        $stmt->bind_param(
            'ssiissssssssii',
            $studentId,
            $student['full_name'],
            $assignment['subject_id'],
            $teacherSubjectId,
            $assignment['classroom_name'],
            $assignment['subject_name'],
            $data['semester'],
            $data['academic_year'],
            $data['academic_type_code'],
            $data['reason'],
            $data['note'],
            $data['repair_status_code'],
            $data['id'],
            $teacherId
        );
        
        if ($stmt->execute()) {
            $enrollment = $conn->prepare("INSERT IGNORE INTO student_subjects (student_id, teacher_subject_id, enrollment_status) VALUES (?, ?, 'deficient')");
            $enrollment->bind_param('si', $studentId, $teacherSubjectId);
            $enrollment->execute();
            $user_id = $_SESSION['user_id'];
            $conn->query("INSERT INTO activity_log (user_id, action, details) VALUES ($user_id, 'update_academic_status', 'อัปเดตระเบียนรหัส {$data['id']}')");
            
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true]);
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $stmt->error]);
        }
        exit;
    }
    
    if ($action === 'delete') {
        // ลบระเบียน
        $id = $data['id'];
        $stmt = $conn->prepare('DELETE FROM student_academic_status WHERE id = ? AND teacher_subject_id IN (SELECT id FROM teacher_subjects WHERE teacher_id = ?)');
        $stmt->bind_param('ii', $id, $teacherId);
        
        if ($stmt->execute()) {
            $user_id = $_SESSION['user_id'];
            $conn->query("INSERT INTO activity_log (user_id, action, details) VALUES ($user_id, 'delete_academic_status', 'ลบระเบียนรหัส $id')");
            
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true]);
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $stmt->error]);
        }
        exit;
    }
}

// ดึงข้อมูลอ้างอิง
$students = $conn->query('SELECT DISTINCT student_id, full_name as student_name FROM users WHERE role = "student" ORDER BY full_name');
$subjects = $conn->query("SELECT ts.id AS teacher_subject_id, s.subject_code, s.subject_name, c.classroom_name
    FROM teacher_subjects ts JOIN subjects s ON s.id = ts.subject_id
    LEFT JOIN classrooms c ON c.id = ts.class_id
    WHERE ts.teacher_id = $teacherId AND s.status = 'active'
    ORDER BY s.subject_code, c.classroom_name");
$classrooms = $conn->query('SELECT * FROM classrooms ORDER BY classroom_name');
$statusTypes = $conn->query('SELECT * FROM academic_status_types ORDER BY code');
$repairStatuses = $conn->query('SELECT * FROM repair_status ORDER BY code');
$records = $conn->query("SELECT sas.*, s.subject_code, s.subject_name, c.classroom_name AS assigned_classroom,
    (SELECT GROUP_CONCAT(CONCAT(a.document_type, '|', a.file_name, '|', a.file_path) SEPARATOR '||') FROM attachments a WHERE a.record_id = sas.id) AS attachment_list
    FROM student_academic_status sas JOIN teacher_subjects ts ON ts.id = sas.teacher_subject_id
    JOIN subjects s ON s.id = ts.subject_id LEFT JOIN classrooms c ON c.id = ts.class_id
    WHERE ts.teacher_id = $teacherId ORDER BY sas.created_at DESC");
$totalRecords = $records->num_rows;
$pendingCount = $conn->query("SELECT COUNT(*) AS total FROM student_academic_status sas JOIN teacher_subjects ts ON ts.id = sas.teacher_subject_id WHERE ts.teacher_id = $teacherId AND sas.repair_status_code = 'pending'")->fetch_assoc()['total'];
$workingCount = $conn->query("SELECT COUNT(*) AS total FROM student_academic_status sas JOIN teacher_subjects ts ON ts.id = sas.teacher_subject_id WHERE ts.teacher_id = $teacherId AND sas.repair_status_code = 'working'")->fetch_assoc()['total'];
$reviewCount = $conn->query("SELECT COUNT(*) AS total FROM student_academic_status sas JOIN teacher_subjects ts ON ts.id = sas.teacher_subject_id WHERE ts.teacher_id = $teacherId AND sas.repair_status_code = 'review'")->fetch_assoc()['total'];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการระเบียนสถานะผลการเรียน - ครู</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/css/app.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #f5fbff 0%, #eef7ff 100%); }
        .page-shell { max-width: 1400px; margin: 0 auto; }
        .hero-card { background: linear-gradient(135deg, #2b7fff 0%, #1f5fb8 100%); color: white; border-radius: 20px; box-shadow: 0 12px 30px rgba(31,95,184,0.2); }
        .summary-card { border-radius: 16px; border: 1px solid #dceeff; background: white; box-shadow: 0 8px 24px rgba(31,95,184,0.08); }
        .summary-card .value { font-size: 1.6rem; font-weight: 700; color: #1f5fb8; }
        .table-responsive { max-height: 72vh; overflow-y: auto; border-radius: 16px; }
        .table thead th { position: sticky; top: 0; z-index: 2; }
        .badge { padding: 6px 10px; border-radius: 999px; font-weight: 600; }
        .btn-action { min-width: 88px; }
        .search-results { position: relative; z-index: 5; }
        .search-result { padding: 10px 12px; border: 1px solid #e2e6f5; border-top: 0; background: #fff; cursor: pointer; }
        .search-result:hover { background: #f1f4ff; }
        .selected-item { margin-top: 8px; padding: 8px 10px; border-radius: 8px; background: #f1f4ff; color: #48529d; font-size: .9rem; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="dashboard.php">👩‍🏫 ระบบครู</a>
    <div class="ms-auto d-flex align-items-center">
      <span class="text-light me-3">👤 <?= getUserName() ?></span>
      <a class="btn btn-outline-light btn-sm" href="../../logout.php">🚪 Logout</a>
    </div>
  </div>
</nav>

<div class="container-fluid py-4 page-shell">
    <div class="hero-card p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h2 class="mb-1">📋 จัดการระเบียนสถานะผลการเรียน</h2>
                <p class="mb-0 opacity-75">เพิ่มและติดตามสถานะของนักเรียนตามรายวิชา</p>
            </div>
            <button class="btn btn-light text-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#addModal">
                ➕ เพิ่มบันทึกใหม่
            </button>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="summary-card p-3"><div class="text-muted small">รวมทั้งหมด</div><div class="value"><?= $totalRecords ?></div></div></div>
        <div class="col-md-3"><div class="summary-card p-3"><div class="text-muted small">รอรับใบงาน</div><div class="value"><?= $pendingCount ?></div></div></div>
        <div class="col-md-3"><div class="summary-card p-3"><div class="text-muted small">กำลังดำเนินการ</div><div class="value"><?= $workingCount ?></div></div></div>
        <div class="col-md-3"><div class="summary-card p-3"><div class="text-muted small">รอตรวจ</div><div class="value"><?= $reviewCount ?></div></div></div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>นักเรียน</th>
                            <th>ห้อง</th>
                            <th>รายวิชา</th>
                            <th>ประเภท</th>
                            <th>สถานะ</th>
                            <th>เอกสาร</th>
                            <th>จัดการ</th>
                        </tr>
                    </thead>
                    <tbody id="recordsTable">
                        <?php if ($records->num_rows === 0): ?>
                        <tr><td colspan="8" class="text-center py-4 text-muted">ยังไม่มีข้อมูลบันทึก</td></tr>
                        <?php else: ?>
                        <?php while ($row = $records->fetch_assoc()): ?>
                        <tr>
                            <td><?= $row['id'] ?></td>
                            <td><?= htmlspecialchars($row['student_name']) ?></td>
                            <td><?= htmlspecialchars($row['assigned_classroom'] ?? $row['classroom_name'] ?? '-') ?></td>
                            <td><strong><?= htmlspecialchars($row['subject_code'] ?? '-') ?></strong> - <?= htmlspecialchars($row['subject_name']) ?></td>
                            <td><span class="badge bg-info-subtle text-info-emphasis"><?= getStatusLabel($row['academic_type_code']) ?></span></td>
                            <td><span class="badge bg-warning-subtle text-warning-emphasis"><?= getRepairStatusLabel($row['repair_status_code']) ?></span></td>
                            <td>
                                <?php if (!empty($row['attachment_list'])): foreach (explode('||', $row['attachment_list']) as $attachment): $parts = explode('|', $attachment, 3); ?>
                                    <a class="d-block small" href="<?= htmlspecialchars($parts[2]) ?>" target="_blank" rel="noopener"><?= $parts[0] === 'contact_repair' ? 'เอกสารติดต่อแก้' : 'เอกสารส่งงาน' ?></a>
                                <?php endforeach; else: ?><span class="text-muted small">ยังไม่มี</span><?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-outline-primary btn-action me-2" onclick="editRecord(<?= $row['id'] ?>)">แก้ไข</button>
                                <button class="btn btn-sm btn-outline-danger btn-action" onclick="deleteRecord(<?= $row['id'] ?>)">ลบ</button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal เพิ่มระเบียน -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">เพิ่มระเบียนใหม่</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="addForm">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">นักเรียน</label>
                    <input type="hidden" name="student_id" id="addStudentId" required>
                    <input type="search" class="form-control" id="addStudentSearch" placeholder="พิมพ์ชื่อหรือนามสกุล" autocomplete="off">
                    <div class="search-results" id="addStudentResults"></div>
                    <div class="selected-item" id="addSelectedStudent">ยังไม่ได้เลือกนักเรียน</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">รหัสวิชา / รายวิชา</label>
                    <input type="hidden" name="teacher_subject_id" id="addTeacherSubjectId" required>
                    <input type="search" class="form-control" id="addSubjectSearch" placeholder="พิมพ์รหัสหรือชื่อวิชา" autocomplete="off">
                    <div class="search-results" id="addSubjectResults"></div>
                    <div class="selected-item" id="addSelectedSubject">ยังไม่ได้เลือกวิชา</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">ประเภท (0/ร/มส/มผ)</label>
                    <select class="form-select" name="academic_type_code" required>
                        <option value="">-- เลือกประเภท --</option>
                        <?php 
                        $statusTypes->data_seek(0);
                        while ($row = $statusTypes->fetch_assoc()): 
                        ?>
                        <option value="<?= $row['code'] ?>"><?= htmlspecialchars($row['name']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label">ภาคเรียน</label>
                    <input type="text" class="form-control" name="semester" placeholder="1">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">ปีการศึกษา</label>
                    <input type="text" class="form-control" name="academic_year" placeholder="2568">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">สถานะแก้ไข</label>
                    <select class="form-select" name="repair_status_code" required>
                        <option value="">-- เลือกสถานะ --</option>
                        <?php 
                        $repairStatuses->data_seek(0);
                        while ($row = $repairStatuses->fetch_assoc()): 
                        ?>
                        <option value="<?= $row['code'] ?>"><?= htmlspecialchars($row['name']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">สาเหตุ</label>
                <textarea class="form-control" name="reason" rows="2"></textarea>
            </div>

            <div class="mb-3">
                <label class="form-label">หมายเหตุ</label>
                <textarea class="form-control" name="note" rows="2"></textarea>
            </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary" onclick="submitAddForm()">บันทึก</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal แก้ไขระเบียน -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">แก้ไขระเบียน</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="editForm">
            <input type="hidden" name="id" id="editId">
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">นักเรียน</label>
                    <input type="hidden" name="student_id" id="editStudentId" required>
                    <input type="search" class="form-control" id="editStudentSearch" placeholder="พิมพ์ชื่อหรือนามสกุล" autocomplete="off">
                    <div class="search-results" id="editStudentResults"></div>
                    <div class="selected-item" id="editSelectedStudent">ยังไม่ได้เลือกนักเรียน</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">ห้องเรียน</label>
                    <input type="text" class="form-control" name="classroom_name" id="editClassroom" value="กำหนดตามรายวิชา" readonly>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">รหัสวิชา / รายวิชา</label>
                    <input type="hidden" name="teacher_subject_id" id="editSubject" required>
                    <input type="search" class="form-control" id="editSubjectSearch" placeholder="พิมพ์รหัสหรือชื่อวิชา" autocomplete="off">
                    <div class="search-results" id="editSubjectResults"></div>
                    <div class="selected-item" id="editSelectedSubject">ยังไม่ได้เลือกวิชา</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">ประเภท</label>
                    <select class="form-select" name="academic_type_code" id="editType" required>
                        <option value="">-- เลือกประเภท --</option>
                        <?php 
                        $typeStmt = $conn->query('SELECT * FROM academic_status_types ORDER BY code');
                        while ($row = $typeStmt->fetch_assoc()): 
                        ?>
                        <option value="<?= $row['code'] ?>"><?= htmlspecialchars($row['name']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label">ภาคเรียน</label>
                    <input type="text" class="form-control" name="semester" id="editSemester" placeholder="1">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">ปีการศึกษา</label>
                    <input type="text" class="form-control" name="academic_year" id="editYear" placeholder="2568">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">สถานะแก้ไข</label>
                    <select class="form-select" name="repair_status_code" id="editStatus" required>
                        <option value="">-- เลือกสถานะ --</option>
                        <?php 
                        $repairStmt = $conn->query('SELECT * FROM repair_status ORDER BY code');
                        while ($row = $repairStmt->fetch_assoc()): 
                        ?>
                        <option value="<?= $row['code'] ?>"><?= htmlspecialchars($row['name']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">สาเหตุ</label>
                <textarea class="form-control" name="reason" id="editReason" rows="2"></textarea>
            </div>

            <div class="mb-3">
                <label class="form-label">หมายเหตุ</label>
                <textarea class="form-control" name="note" id="editNote" rows="2"></textarea>
            </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary" onclick="submitEditForm()">บันทึก</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function setupSearch(inputId, resultsId, hiddenId, selectedId, endpoint, render, selectValue) {
    const input = document.getElementById(inputId);
    const results = document.getElementById(resultsId);
    let timer;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        document.getElementById(hiddenId).value = '';
        document.getElementById(selectedId).textContent = 'ยังไม่ได้เลือก';
        const query = input.value.trim();
        if (query.length < 2) {
            results.innerHTML = '';
            return;
        }
        timer = setTimeout(async () => {
            const response = await fetch(`${endpoint}&q=${encodeURIComponent(query)}`);
            const payload = await response.json();
            results.innerHTML = (payload.data || []).map(render).join('') || '<div class="search-result text-muted">ไม่พบข้อมูล</div>';
            results.querySelectorAll('[data-search-index]').forEach(item => {
                item.addEventListener('click', () => {
                    const value = payload.data[Number(item.dataset.searchIndex)];
                    selectValue(value);
                    results.innerHTML = '';
                });
            });
        }, 300);
    });
}

const studentResult = (student, index) => `<div class="search-result" data-search-index="${index}"><strong>${student.student_name}</strong><br><small>รหัส: ${student.student_id} | ห้อง: ${student.classroom_name || 'ยังไม่มีข้อมูลห้อง'}</small></div>`;
const subjectResult = (subject, index) => `<div class="search-result" data-search-index="${index}"><strong>${subject.subject_code} - ${subject.subject_name}</strong><br><small>ห้องที่รับผิดชอบ: ${subject.classroom_name || 'ไม่ระบุห้อง'}</small></div>`;

setupSearch('addStudentSearch', 'addStudentResults', 'addStudentId', 'addSelectedStudent', '?action=search_students', studentResult, student => {
    document.getElementById('addStudentId').value = student.student_id;
    document.getElementById('addStudentSearch').value = student.student_name;
    document.getElementById('addSelectedStudent').textContent = `${student.student_name} | รหัส ${student.student_id} | ห้อง ${student.classroom_name || 'ยังไม่มีข้อมูลห้อง'}`;
});
setupSearch('addSubjectSearch', 'addSubjectResults', 'addTeacherSubjectId', 'addSelectedSubject', '?action=search_subjects', subjectResult, subject => {
    document.getElementById('addTeacherSubjectId').value = subject.teacher_subject_id;
    document.getElementById('addSubjectSearch').value = `${subject.subject_code} - ${subject.subject_name}`;
    document.getElementById('addSelectedSubject').textContent = `${subject.subject_code} - ${subject.subject_name} | ห้อง ${subject.classroom_name || 'ไม่ระบุห้อง'}`;
});
setupSearch('editStudentSearch', 'editStudentResults', 'editStudentId', 'editSelectedStudent', '?action=search_students', studentResult, student => {
    document.getElementById('editStudentId').value = student.student_id;
    document.getElementById('editStudentSearch').value = student.student_name;
    document.getElementById('editSelectedStudent').textContent = `${student.student_name} | รหัส ${student.student_id} | ห้อง ${student.classroom_name || 'ยังไม่มีข้อมูลห้อง'}`;
});
setupSearch('editSubjectSearch', 'editSubjectResults', 'editSubject', 'editSelectedSubject', '?action=search_subjects', subjectResult, subject => {
    document.getElementById('editSubject').value = subject.teacher_subject_id;
    document.getElementById('editSubjectSearch').value = `${subject.subject_code} - ${subject.subject_name}`;
    document.getElementById('editSelectedSubject').textContent = `${subject.subject_code} - ${subject.subject_name} | ห้อง ${subject.classroom_name || 'ไม่ระบุห้อง'}`;
    document.getElementById('editClassroom').value = subject.classroom_name || 'ไม่ระบุห้อง';
});

async function submitAddForm() {
    const form = document.getElementById('addForm');
    const formData = new FormData(form);
    const data = Object.fromEntries(formData);
    data.action = 'add';
    data.student_name = document.getElementById('addSelectedStudent').textContent;
    if (!data.student_id) {
        alert('กรุณาค้นหาและเลือกนักเรียนจากฐานข้อมูล');
        return;
    }
    if (!data.teacher_subject_id) {
        alert('กรุณาค้นหาและเลือกวิชาที่ได้รับมอบหมาย');
        return;
    }

    const response = await fetch(window.location.href, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });

    const result = await response.json();
    if (result.success) {
        alert('บันทึกสำเร็จ');
        location.reload();
    } else {
        alert('เกิดข้อผิดพลาด: ' + result.error);
    }
}

async function editRecord(id) {
    // โหลดข้อมูลระเบียน
    const response = await fetch('?action=list');
    const records = await response.json();
    const record = records.find(r => r.id == id);

    if (record) {
        document.getElementById('editId').value = record.id;
        document.getElementById('editStudentId').value = record.student_id;
        document.getElementById('editStudentSearch').value = record.student_name;
        document.getElementById('editSelectedStudent').textContent = `${record.student_name} | รหัส ${record.student_id} | ห้อง ${record.assigned_classroom || record.classroom_name || 'ยังไม่มีข้อมูลห้อง'}`;
        document.getElementById('editClassroom').value = record.assigned_classroom || record.classroom_name || 'กำหนดตามรายวิชา';
        document.getElementById('editSubject').value = record.teacher_subject_id;
        document.getElementById('editSubjectSearch').value = `${record.subject_code || ''} - ${record.subject_name}`;
        document.getElementById('editSelectedSubject').textContent = `${record.subject_code || ''} - ${record.subject_name} | ห้อง ${record.assigned_classroom || 'ไม่ระบุห้อง'}`;
        document.getElementById('editType').value = record.academic_type_code;
        document.getElementById('editSemester').value = record.semester;
        document.getElementById('editYear').value = record.academic_year;
        document.getElementById('editStatus').value = record.repair_status_code;
        document.getElementById('editReason').value = record.reason;
        document.getElementById('editNote').value = record.note;

        new bootstrap.Modal(document.getElementById('editModal')).show();
    }
}

async function submitEditForm() {
    const form = document.getElementById('editForm');
    const formData = new FormData(form);
    const data = Object.fromEntries(formData);
    data.action = 'update';
    data.id = parseInt(data.id);
    data.student_name = document.getElementById('editSelectedStudent').textContent;
    if (!data.student_id) {
        alert('กรุณาค้นหาและเลือกนักเรียนจากฐานข้อมูล');
        return;
    }
    if (!data.teacher_subject_id) {
        alert('กรุณาค้นหาและเลือกวิชาที่ได้รับมอบหมาย');
        return;
    }

    const response = await fetch(window.location.href, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });

    const result = await response.json();
    if (result.success) {
        alert('อัปเดตสำเร็จ');
        location.reload();
    } else {
        alert('เกิดข้อผิดพลาด: ' + result.error);
    }
}

async function deleteRecord(id) {
    if (confirm('คุณแน่ใจหรือ? ต้องการลบระเบียนนี้?')) {
        const response = await fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id: id })
        });

        const result = await response.json();
        if (result.success) {
            alert('ลบสำเร็จ');
            location.reload();
        } else {
            alert('เกิดข้อผิดพลาด: ' + result.error);
        }
    }
}
</script>
</body>
</html>
