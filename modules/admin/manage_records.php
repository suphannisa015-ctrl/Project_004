<?php
require_once '../../includes/functions.php';
require_once '../../config/database.php';

// ตรวจสอบว่า user เป็น admin
requireLogin('admin');

function resolveSubject(mysqli $conn, string $subjectName): int
{
    $check = $conn->prepare('SELECT id FROM subjects WHERE subject_name = ? LIMIT 1');
    $check->bind_param('s', $subjectName);
    $check->execute();
    $existing = $check->get_result()->fetch_assoc();
    if ($existing) {
        return (int)$existing['id'];
    }

    $subjectCode = 'LEGACY-' . strtoupper(substr(hash('sha256', $subjectName), 0, 10));
    $insert = $conn->prepare('INSERT INTO subjects (subject_code, subject_name) VALUES (?, ?)');
    $insert->bind_param('ss', $subjectCode, $subjectName);
    $insert->execute();
    return (int)$insert->insert_id;
}

// ดำเนินการเพิ่ม/แก้ไข/ลบระเบียน
$action = $_GET['action'] ?? '';

if ($action === 'list') {
    // ดึงรายการทั้งหมด
    $result = $conn->query('
        SELECT sas.*, s.subject_code
        FROM student_academic_status sas
        LEFT JOIN subjects s ON s.id = sas.subject_id
        ORDER BY sas.created_at DESC
    ');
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
        $subjectName = trim($data['subject_name'] ?? '');
        $subjectId = resolveSubject($conn, $subjectName);

        // เพิ่มระเบียนใหม่
        $stmt = $conn->prepare('
            INSERT INTO student_academic_status 
            (student_id, student_name, subject_id, classroom_name, subject_name, semester, academic_year, academic_type_code, reason, note, repair_status_code)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        
        $stmt->bind_param(
            'ssissssssss',
            $data['student_id'],
            $data['student_name'],
            $subjectId,
            $data['classroom_name'],
            $subjectName,
            $data['semester'],
            $data['academic_year'],
            $data['academic_type_code'],
            $data['reason'],
            $data['note'],
            $data['repair_status_code']
        );
        
        if ($stmt->execute()) {
            // บันทึก activity log
            $user_id = $_SESSION['user_id'];
            $conn->query("INSERT INTO activity_log (user_id, action, details) VALUES ($user_id, 'add_academic_status', 'เพิ่มระเบียนสำหรับ {$data['student_name']}')");
            
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'id' => $stmt->insert_id]);
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $stmt->error]);
        }
        exit;
    }
    
    if ($action === 'update') {
        $subjectName = trim($data['subject_name'] ?? '');
        $subjectId = resolveSubject($conn, $subjectName);

        // อัปเดตระเบียน
        $stmt = $conn->prepare('
            UPDATE student_academic_status SET
            student_id = ?, student_name = ?, subject_id = ?, classroom_name = ?, subject_name = ?,
            semester = ?, academic_year = ?, academic_type_code = ?, reason = ?,
            note = ?, repair_status_code = ?
            WHERE id = ?
        ');
        
        $stmt->bind_param(
            'ssisssssssi',
            $data['student_id'],
            $data['student_name'],
            $subjectId,
            $data['classroom_name'],
            $subjectName,
            $data['semester'],
            $data['academic_year'],
            $data['academic_type_code'],
            $data['reason'],
            $data['note'],
            $data['repair_status_code'],
            $data['id']
        );
        
        if ($stmt->execute()) {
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
        $stmt = $conn->prepare('DELETE FROM student_academic_status WHERE id = ?');
        $stmt->bind_param('i', $id);
        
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
$subjects = $conn->query('SELECT * FROM subjects ORDER BY subject_name');
$classrooms = $conn->query('SELECT * FROM classrooms ORDER BY classroom_name');
$statusTypes = $conn->query('SELECT * FROM academic_status_types ORDER BY code');
$repairStatuses = $conn->query('SELECT * FROM repair_status ORDER BY code');
$records = $conn->query('SELECT sas.*, s.subject_code FROM student_academic_status sas LEFT JOIN subjects s ON s.id = sas.subject_id ORDER BY sas.created_at DESC');
$totalRecords = $conn->query('SELECT COUNT(*) as total FROM student_academic_status')->fetch_assoc()['total'];
$summaryCounts = [];
$summaryResult = $conn->query('SELECT repair_status_code, COUNT(*) as total FROM student_academic_status GROUP BY repair_status_code');
while ($row = $summaryResult->fetch_assoc()) {
    $summaryCounts[$row['repair_status_code']] = (int)$row['total'];
}
$pendingCount = $summaryCounts['pending'] ?? 0;
$workingCount = $summaryCounts['working'] ?? 0;
$reviewCount = $summaryCounts['review'] ?? 0;
$passedCount = $summaryCounts['passed'] ?? 0;
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการระเบียนสถานะผลการเรียน - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/css/app.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #f7f9fc 0%, #edf2f7 100%); }
        .page-shell { max-width: 1400px; margin: 0 auto; }
        .summary-card { border-radius: 16px; border: 1px solid #e3e8ef; background: white; box-shadow: 0 8px 24px rgba(34,49,66,0.06); }
        .summary-card .value { font-size: 1.6rem; font-weight: 700; color: #244c72; }
        .table-responsive { max-height: 72vh; overflow-y: auto; border-radius: 16px; }
        .table thead th { position: sticky; top: 0; z-index: 2; }
        .badge { padding: 6px 10px; border-radius: 999px; font-weight: 600; }
        .btn-action { min-width: 88px; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="dashboard.php">👨‍💼 ผู้ดูแลระบบ</a>
    <div class="ms-auto d-flex align-items-center">
      <span class="text-light me-3">👤 <?= getUserName() ?></span>
      <a class="btn btn-outline-light btn-sm" href="../../logout.php">🚪 Logout</a>
    </div>
  </div>
</nav>

<div class="container-fluid py-4 page-shell">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title mb-1">📋 จัดการระเบียนสถานะผลการเรียน</h2>
            <p class="text-muted mb-0">เพิ่มและดูสถานะการติดของนักเรียนในรูปแบบที่เรียบง่ายและใช้งานสะดวก</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">
            ➕ เพิ่มบันทึกใหม่
        </button>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="summary-card p-3">
                <div class="text-muted small">รวมรายการทั้งหมด</div>
                <div class="value"><?= $totalRecords ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card p-3">
                <div class="text-muted small">รอรับใบงาน</div>
                <div class="value"><?= $pendingCount ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card p-3">
                <div class="text-muted small">กำลังดำเนินการ</div>
                <div class="value"><?= $workingCount ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card p-3">
                <div class="text-muted small">ผ่านแล้ว</div>
                <div class="value"><?= $passedCount ?></div>
            </div>
        </div>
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
                            <th>จัดการ</th>
                        </tr>
                    </thead>
                    <tbody id="recordsTable">
                        <?php if ($records->num_rows === 0): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">ยังไม่มีข้อมูลบันทึกรายวิชาที่ติด</td>
                        </tr>
                        <?php else: ?>
                        <?php while ($row = $records->fetch_assoc()): ?>
                        <tr>
                            <td><?= $row['id'] ?></td>
                            <td><?= htmlspecialchars($row['student_name']) ?></td>
                            <td><?= htmlspecialchars($row['classroom_name'] ?? '-') ?></td>
                            <td><strong><?= htmlspecialchars($row['subject_code'] ?? '-') ?></strong> - <?= htmlspecialchars($row['subject_name']) ?></td>
                            <td>
                                <span class="badge bg-info-subtle text-info-emphasis"><?= getStatusLabel($row['academic_type_code']) ?></span>
                            </td>
                            <td>
                                <span class="badge bg-warning-subtle text-warning-emphasis"><?= getRepairStatusLabel($row['repair_status_code']) ?></span>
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
                    <label class="form-label">รหัสนักเรียน</label>
                    <input type="text" class="form-control" name="student_id" placeholder="เช่น S001" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">ชื่อนักเรียน</label>
                    <input type="text" class="form-control" name="student_name" placeholder="เช่น สมชาย ใจดี" required>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">ห้องเรียน</label>
                    <input type="text" class="form-control" name="classroom_name" placeholder="เช่น ม.1/1">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">รายวิชา</label>
                    <input type="text" class="form-control" name="subject_name" placeholder="เช่น ภาษาอังกฤษ" required>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">ประเภท</label>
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
                <div class="col-md-6 mb-3">
                    <label class="form-label">สถานะ</label>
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

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">ภาคเรียน</label>
                    <input type="text" class="form-control" name="semester" placeholder="1">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">ปีการศึกษา</label>
                    <input type="text" class="form-control" name="academic_year" placeholder="2568">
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
                    <label class="form-label">รหัสนักเรียน</label>
                    <input type="text" class="form-control" name="student_id" id="editStudentId" placeholder="เช่น S001" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">ชื่อนักเรียน</label>
                    <input type="text" class="form-control" name="student_name" id="editStudentName" placeholder="เช่น สมชาย ใจดี" required>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">ห้องเรียน</label>
                    <input type="text" class="form-control" name="classroom_name" id="editClassroom" placeholder="เช่น ม.1/1">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">รายวิชา</label>
                    <input type="text" class="form-control" name="subject_name" id="editSubject" placeholder="เช่น ภาษาอังกฤษ" required>
                </div>
            </div>

            <div class="row">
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
                    <label class="form-label">สถานะ</label>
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
async function submitAddForm() {
    const form = document.getElementById('addForm');
    const formData = new FormData(form);
    const data = Object.fromEntries(formData);
    data.action = 'add';
    data.student_name = form.querySelector('input[name="student_name"]').value.trim();
    if (!data.student_id || !data.student_name) {
        alert('กรุณากรอกทั้งรหัสและชื่อนักเรียน');
        return;
    }
    if (!data.subject_name) {
        alert('กรุณากรอกชื่อรายวิชา');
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
        document.getElementById('editStudentName').value = record.student_name;
        document.getElementById('editClassroom').value = record.classroom_name;
        document.getElementById('editSubject').value = record.subject_name;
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
    data.student_name = form.querySelector('input[name="student_name"]').value.trim();
    if (!data.student_id || !data.student_name) {
        alert('กรุณากรอกทั้งรหัสและชื่อนักเรียน');
        return;
    }
    if (!data.subject_name) {
        alert('กรุณากรอกชื่อรายวิชา');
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
