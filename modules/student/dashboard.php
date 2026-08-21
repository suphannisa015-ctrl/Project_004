<?php
require_once '../../includes/functions.php';
require_once '../../config/database.php';

requireLogin('student');

// ดึงข้อมูลนักเรียน
$student_id = $_SESSION['student_id'] ?? '';
$student_name = $_SESSION['full_name'] ?? '';

// ตรวจสอบการอัปโหลดเอกสาร
$upload_message = '';
$upload_success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['document'])) {
    $file = $_FILES['document'];
    $record_id = (int)($_POST['record_id'] ?? 0);
    $document_type = $_POST['document_type'] ?? '';
    $validTypes = ['contact_repair' => 'เอกสารติดต่อแก้', 'submission' => 'เอกสารส่งงาน'];
    $recordCheck = $conn->prepare('SELECT id FROM student_academic_status WHERE id = ? AND student_id = ? LIMIT 1');
    $recordCheck->bind_param('is', $record_id, $student_id);
    $recordCheck->execute();
    
    if ($file['error'] === UPLOAD_ERR_OK && $record_id > 0 && isset($validTypes[$document_type]) && $recordCheck->get_result()->num_rows > 0) {
        // ตรวจสอบประเภทไฟล์
        $allowed = ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (array_key_exists($ext, $allowed)) {
            $filename = 'doc_' . bin2hex(random_bytes(12)) . '.' . $ext;
            $absolutePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $filename;
            $filepath = '../../uploads/' . $filename;
            
            if (move_uploaded_file($file['tmp_name'], $absolutePath)) {
                $stmt = $conn->prepare('INSERT INTO attachments (record_id, document_type, file_name, file_path) VALUES (?, ?, ?, ?)');
                $stmt->bind_param('isss', $record_id, $document_type, $file['name'], $filepath);
                if ($stmt->execute()) {
                    $upload_message = 'อัปโหลดเอกสารสำเร็จ';
                    $upload_success = true;
                } else {
                    $upload_message = 'บันทึกข้อมูลไฟล์ไม่สำเร็จ';
                }
            }
        } else {
            $upload_message = 'ประเภทไฟล์ไม่รองรับ (PDF, DOC, DOCX, JPG, PNG เท่านั้น)';
        }
    } elseif ($record_id <= 0 || !isset($validTypes[$document_type])) {
        $upload_message = 'กรุณาเลือกประเภทเอกสารและระเบียนวิชาให้ถูกต้อง';
    } else {
        $upload_message = 'ไม่สามารถตรวจสอบระเบียนของนักเรียนได้';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['document'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => $upload_success, 'message' => $upload_message, 'error' => $upload_success ? null : $upload_message], JSON_UNESCAPED_UNICODE);
    exit;
}

// ดึงข้อมูลสรุป
$stmt = $conn->prepare('SELECT sas.*, s.subject_code, s.subject_name AS normalized_subject_name,
    u.full_name AS teacher_name, c.classroom_name AS assigned_classroom
    FROM student_academic_status sas
    LEFT JOIN subjects s ON s.id = sas.subject_id
    LEFT JOIN teacher_subjects ts ON ts.id = sas.teacher_subject_id
    LEFT JOIN teachers t ON t.id = ts.teacher_id
    LEFT JOIN users u ON u.id = t.user_id
    LEFT JOIN classrooms c ON c.id = ts.class_id
    WHERE sas.student_id = ? ORDER BY sas.created_at DESC');
$stmt->bind_param('s', $student_id);
$stmt->execute();
$records = $stmt->get_result();

$counts = ['0' => 0, 'ร' => 0, 'มส' => 0, 'มผ' => 0];
$records->data_seek(0);
while ($row = $records->fetch_assoc()) {
    if (isset($counts[$row['academic_type_code']])) {
        $counts[$row['academic_type_code']]++;
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แดชบอร์ดนักเรียน</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
            --success: #48bb78;
            --danger: #f56565;
            --warning: #ed8936;
            --info: #4299e1;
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
        
        .container-main {
            max-width: 1200px;
            margin: 0 auto;
        }
        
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
        
        .stat-card.deficiency-0 {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }
        
        .stat-card.deficiency-r {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }
        
        .stat-card.deficiency-ms {
            background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
        }
        
        .stat-card.deficiency-mp {
            background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
        }
        
        .stat-card h5 { font-weight: 600; margin-bottom: 10px; }
        .stat-card .display-4 { font-weight: 700; margin: 0; }
        
        .badge-status {
            display: inline-block;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        .badge-type-0 { background: #ffebee; color: #c62828; }
        .badge-type-r { background: #e1f5fe; color: #01579b; }
        .badge-type-ms { background: #f3e5f5; color: #4a148c; }
        .badge-type-mp { background: #fff3e0; color: #e65100; }
        
        .badge-status-pending { background: #fce4ec; color: #880e4f; }
        .badge-status-working { background: #e3f2fd; color: #1a237e; }
        .badge-status-review { background: #fff3e0; color: #e65100; }
        .badge-status-passed { background: #e8f5e9; color: #1b5e20; }
        
        .table-custom { margin-top: 20px; }
        .table-custom thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .table-custom tbody tr {
            border-bottom: 1px solid #e0e0e0;
            transition: background 0.3s ease;
        }
        
        .table-custom tbody tr:hover {
            background: #f8f9fa;
        }
        
        .btn-upload {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 8px 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn-upload:hover {
            background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
            color: white;
            transform: scale(1.05);
        }
        
        .alert-info { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: none;
            border-radius: 10px;
        }
        
        .modal-content { border-radius: 15px; }
        .modal-header { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px 15px 0 0;
        }
        
        .page-title {
            color: white;
            font-weight: 700;
            margin: 20px 0;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }
        
    </style>
    <link href="../../assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="#">📚 ระบบนักเรียน</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item">
          <span class="nav-link text-white me-3">👤 <?= htmlspecialchars($student_name) ?></span>
        </li>
        <li class="nav-item">
          <a class="nav-link btn btn-outline-light btn-sm" href="../../logout.php">🚪 ออกจากระบบ</a>
        </li>
      </ul>
    </div>
  </div>
</nav>

<div class="container-main py-4">
    <h1 class="page-title">📋 แดชบอร์ดนักเรียน</h1>
    
    <?php if (!empty($upload_message)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($upload_message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <!-- ข้อมูลส่วนตัว -->
    <div class="card mb-4">
        <div class="card-body" style="background: linear-gradient(135deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);">
            <h5 class="card-title">👤 ข้อมูลส่วนตัว</h5>
            <div class="row">
                <div class="col-md-6">
                    <p><strong>ชื่อ-นามสกุล:</strong> <?= htmlspecialchars($student_name) ?></p>
                    <p><strong>รหัสนักเรียน:</strong> <?= htmlspecialchars($student_id) ?></p>
                </div>
                <div class="col-md-6">
                    <p><strong>ภาคเรียน:</strong> 1</p>
                    <p><strong>ปีการศึกษา:</strong> 2568</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- สรุปสถานะ -->
    <h5 class="mb-3" style="color: white; font-weight: 700;">📊 สรุปจำนวนวิชาที่ติด</h5>
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card deficiency-0">
                <h5>ติด 0️⃣</h5>
                <div class="display-4"><?= $counts['0'] ?></div>
                <small>วิชา</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card deficiency-r">
                <h5>ติด ร</h5>
                <div class="display-4"><?= $counts['ร'] ?></div>
                <small>วิชา</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card deficiency-ms">
                <h5>ติด มส</h5>
                <div class="display-4"><?= $counts['มส'] ?></div>
                <small>วิชา</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card deficiency-mp">
                <h5>ติด มผ</h5>
                <div class="display-4"><?= $counts['มผ'] ?></div>
                <small>วิชา</small>
            </div>
        </div>
    </div>
    
    <!-- รายการวิชาที่ติด -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">📚 รายการวิชาที่ต้องแก้ไข</h5>
        </div>
        <div class="card-body">
            <?php if ($records->num_rows == 0): ?>
            <div class="alert alert-info" role="alert">
                ✅ ยินดีด้วย! ไม่มีวิชาที่ติด
            </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-custom mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>รหัสวิชา</th>
                            <th>รายวิชา</th>
                            <th>ครูผู้สอน</th>
                            <th>ห้อง</th>
                            <th>ประเภท</th>
                            <th>สถานะแก้ไข</th>
                            <th>อัปโหลดเอกสาร</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; $records->data_seek(0); while ($row = $records->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong><?= htmlspecialchars($row['subject_code'] ?? '-') ?></strong></td>
                            <td><?= htmlspecialchars($row['normalized_subject_name'] ?? $row['subject_name']) ?></td>
                            <td><?= htmlspecialchars($row['teacher_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($row['assigned_classroom'] ?? $row['classroom_name'] ?? '-') ?></td>
                            <td>
                                <span class="badge-status badge-type-<?= $row['academic_type_code'] === '0' ? '0' : ($row['academic_type_code'] === 'ร' ? 'r' : ($row['academic_type_code'] === 'มส' ? 'ms' : 'mp')) ?>">
                                    <?= getStatusLabel($row['academic_type_code']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge-status badge-status-<?= $row['repair_status_code'] === 'passed' ? 'passed' : ($row['repair_status_code'] === 'review' ? 'review' : ($row['repair_status_code'] === 'working' ? 'working' : 'pending')) ?>">
                                    <?= getRepairStatusLabel($row['repair_status_code']) ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn-upload btn-sm" data-bs-toggle="modal" data-bs-target="#uploadModal" data-record-id="<?= $row['id'] ?>" data-subject-label="<?= htmlspecialchars(($row['subject_code'] ? $row['subject_code'] . ' - ' : '') . ($row['normalized_subject_name'] ?? $row['subject_name']), ENT_QUOTES, 'UTF-8') ?>">
                                    📤 อัปโหลด
                                </button>
                            </td>
                        </tr>
                        
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

        <div class="modal fade" id="uploadModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="uploadTitle">📤 อัปโหลดเอกสาร</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="uploadForm" enctype="multipart/form-data">
                        <div class="modal-body">
                            <input type="hidden" name="record_id" id="uploadRecordId">
                            <div class="mb-3">
                                <label class="form-label" for="documentType">ประเภทเอกสาร</label>
                                <select class="form-select" name="document_type" id="documentType" required>
                                    <option value="">-- เลือกประเภทเอกสาร --</option>
                                    <option value="contact_repair">เอกสารติดต่อแก้</option>
                                    <option value="submission">เอกสารส่งงาน</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="documentFile">เลือกไฟล์</label>
                                <input type="file" class="form-control" id="documentFile" name="document" accept=".pdf,.doc,.docx,.jpg,.png" required>
                                <small class="text-muted">รองรับ PDF, DOC, DOCX, JPG และ PNG</small>
                            </div>
                            <div class="text-danger" id="uploadError"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                            <button type="submit" class="btn btn-primary" id="uploadSubmit">อัปโหลด</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    
    <!-- ข้อมูลสาเหตุ -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0">📝 รายละเอียดการแก้ไข</h5>
        </div>
        <div class="card-body">
            <?php 
            $records->data_seek(0);
            if ($records->num_rows > 0):
                while ($row = $records->fetch_assoc()):
            ?>
            <div class="border-bottom pb-3 mb-3">
                <h6>📘 <?= htmlspecialchars(($row['subject_code'] ? $row['subject_code'] . ' - ' : '') . ($row['normalized_subject_name'] ?? $row['subject_name'])) ?></h6>
                <p><strong>สาเหตุ:</strong> <?= htmlspecialchars($row['reason'] ?? '-') ?></p>
                <p><strong>หมายเหตุ:</strong> <?= htmlspecialchars($row['note'] ?? '-') ?></p>
            </div>
            <?php endwhile; endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const uploadModal = document.getElementById('uploadModal');
const uploadForm = document.getElementById('uploadForm');
document.querySelectorAll('[data-bs-target="#uploadModal"]').forEach(button => {
    button.addEventListener('click', () => {
        document.getElementById('uploadRecordId').value = button.dataset.recordId;
        document.getElementById('uploadTitle').textContent = `📤 อัปโหลดเอกสาร - ${button.dataset.subjectLabel}`;
        document.getElementById('uploadError').textContent = '';
        uploadForm.reset();
        document.getElementById('uploadRecordId').value = button.dataset.recordId;
    });
});
uploadForm.addEventListener('submit', async event => {
    event.preventDefault();
    const submit = document.getElementById('uploadSubmit');
    const error = document.getElementById('uploadError');
    submit.disabled = true;
    error.textContent = '';
    try {
        const response = await fetch(window.location.href, { method: 'POST', body: new FormData(uploadForm) });
        const result = await response.json();
        if (!result.success) {
            error.textContent = result.error || 'อัปโหลดไม่สำเร็จ';
            return;
        }
        bootstrap.Modal.getInstance(uploadModal).hide();
        window.location.reload();
    } catch (uploadError) {
        error.textContent = 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ กรุณาลองใหม่';
    } finally {
        submit.disabled = false;
    }
});
</script>
</body>
</html>
