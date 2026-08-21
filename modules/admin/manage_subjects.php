<?php
require_once '../../includes/functions.php';
require_once '../../config/database.php';
requireLogin('admin');

function jsonResponse(array $payload): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function subjectAssignments(mysqli $conn, int $subjectId): array
{
    $stmt = $conn->prepare('
        SELECT ts.id, ts.teacher_id, ts.class_id, u.full_name AS teacher_name,
               c.classroom_name
        FROM teacher_subjects ts
        JOIN teachers t ON t.id = ts.teacher_id
        JOIN users u ON u.id = t.user_id
        LEFT JOIN classrooms c ON c.id = ts.class_id
        WHERE ts.subject_id = ?
        ORDER BY u.full_name, c.classroom_name
    ');
    $stmt->bind_param('i', $subjectId);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'list') {
    $result = $conn->query('
        SELECT s.id, s.subject_code, s.subject_name, s.description, s.grade_level, s.status
        FROM subjects s
        ORDER BY s.subject_code
    ');
    $subjects = [];
    while ($subject = $result->fetch_assoc()) {
        $subject['assignments'] = subjectAssignments($conn, (int)$subject['id']);
        $subjects[] = $subject;
    }
    jsonResponse(['success' => true, 'data' => $subjects]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $action = $input['action'] ?? '';

    if ($action === 'save') {
        $id = (int)($input['id'] ?? 0);
        $code = trim($input['subject_code'] ?? '');
        $name = trim($input['subject_name'] ?? '');
        $description = trim($input['description'] ?? '');
        $gradeLevel = trim($input['grade_level'] ?? '');
        $status = ($input['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $assignments = is_array($input['assignments'] ?? null) ? $input['assignments'] : [];

        if ($code === '' || $name === '') {
            jsonResponse(['success' => false, 'message' => 'กรุณากรอกรหัสวิชาและชื่อวิชา']);
        }

        $conn->begin_transaction();
        try {
            if ($id > 0) {
                $stmt = $conn->prepare('UPDATE subjects SET subject_code = ?, subject_name = ?, description = ?, grade_level = ?, status = ? WHERE id = ?');
                $stmt->bind_param('sssssi', $code, $name, $description, $gradeLevel, $status, $id);
                $stmt->execute();
                $subjectId = $id;
                $delete = $conn->prepare('DELETE FROM teacher_subjects WHERE subject_id = ?');
                $delete->bind_param('i', $subjectId);
                $delete->execute();
            } else {
                $stmt = $conn->prepare('INSERT INTO subjects (subject_code, subject_name, description, grade_level, status) VALUES (?, ?, ?, ?, ?)');
                $stmt->bind_param('sssss', $code, $name, $description, $gradeLevel, $status);
                $stmt->execute();
                $subjectId = $stmt->insert_id;
            }

            $assignmentStmt = $conn->prepare('INSERT INTO teacher_subjects (teacher_id, subject_id, class_id) VALUES (?, ?, ?)');
            foreach ($assignments as $assignment) {
                $teacherId = (int)($assignment['teacher_id'] ?? 0);
                $classId = (int)($assignment['class_id'] ?? 0);
                if ($teacherId <= 0) {
                    continue;
                }
                $classValue = $classId > 0 ? $classId : null;
                $assignmentStmt->bind_param('iii', $teacherId, $subjectId, $classValue);
                $assignmentStmt->execute();
            }
            $conn->commit();
            jsonResponse(['success' => true, 'message' => 'บันทึกรายวิชาเรียบร้อย']);
        } catch (Throwable $error) {
            $conn->rollback();
            jsonResponse(['success' => false, 'message' => 'บันทึกไม่สำเร็จ: ' . $error->getMessage()]);
        }
    }

    if ($action === 'delete') {
        $id = (int)($input['id'] ?? 0);
        $stmt = $conn->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            jsonResponse(['success' => true, 'message' => 'ลบรายวิชาเรียบร้อย']);
        }
        jsonResponse(['success' => false, 'message' => 'ลบไม่สำเร็จ อาจมีระเบียนนักเรียนอ้างอิงอยู่']);
    }

    jsonResponse(['success' => false, 'message' => 'คำสั่งไม่ถูกต้อง']);
}

$teachers = $conn->query('SELECT t.id, u.full_name FROM teachers t JOIN users u ON u.id = t.user_id ORDER BY u.full_name')->fetch_all(MYSQLI_ASSOC);
$classrooms = $conn->query('SELECT id, classroom_name FROM classrooms ORDER BY classroom_name')->fetch_all(MYSQLI_ASSOC);
function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการรายวิชา</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="dashboard.php">ผู้ดูแลระบบ</a>
    <div class="ms-auto d-flex align-items-center gap-3">
      <span class="text-light">👤 <?= h(getUserName()) ?></span>
      <a class="btn btn-outline-light btn-sm" href="../../logout.php">ออกจากระบบ</a>
    </div>
  </div>
</nav>
<div class="container-fluid py-4 page-shell">
    <div class="d-flex justify-content-between align-items-center mb-4 gap-3 flex-wrap">
        <div><h2 class="page-title mb-1">📘 จัดการรายวิชา</h2><p class="text-muted mb-0">กำหนดรหัสวิชา ครูผู้สอน และห้องเรียนได้หลายรายการ</p></div>
        <button class="btn btn-primary" onclick="openSubjectModal()">เพิ่มรายวิชา</button>
    </div>
    <div class="card"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>รหัสวิชา</th><th>ชื่อวิชา</th><th>ระดับชั้น</th><th>ครูและห้องเรียน</th><th>สถานะ</th><th>จัดการ</th></tr></thead>
        <tbody id="subjectsTable"><tr><td colspan="6" class="text-center py-4">กำลังโหลด...</td></tr></tbody>
    </table></div></div>
</div>
<div class="modal fade" id="subjectModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="modalTitle">เพิ่มรายวิชา</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <form id="subjectForm"><div class="modal-body">
        <input type="hidden" name="id" id="subjectId">
        <div class="row"><div class="col-md-4 mb-3"><label class="form-label">รหัสวิชา</label><input class="form-control" name="subject_code" id="subjectCode" required></div><div class="col-md-8 mb-3"><label class="form-label">ชื่อวิชา</label><input class="form-control" name="subject_name" id="subjectName" required></div></div>
        <div class="row"><div class="col-md-6 mb-3"><label class="form-label">ระดับชั้น</label><input class="form-control" name="grade_level" id="gradeLevel" placeholder="เช่น ม.1"></div><div class="col-md-6 mb-3"><label class="form-label">สถานะ</label><select class="form-select" name="status" id="subjectStatus"><option value="active">ใช้งาน</option><option value="inactive">ปิดใช้งาน</option></select></div></div>
        <div class="mb-3"><label class="form-label">รายละเอียด</label><textarea class="form-control" name="description" id="subjectDescription" rows="2"></textarea></div>
        <div class="d-flex justify-content-between align-items-center mb-2"><label class="form-label mb-0">ครูผู้สอนและห้องเรียน</label><button type="button" class="btn btn-sm btn-outline-primary" onclick="addAssignment()">เพิ่มครู/ห้อง</button></div>
        <div id="assignments"></div>
    </div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button><button class="btn btn-primary">บันทึก</button></div></form>
</div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const teachers = <?= json_encode($teachers, JSON_UNESCAPED_UNICODE) ?>;
const classrooms = <?= json_encode($classrooms, JSON_UNESCAPED_UNICODE) ?>;
let subjectRows = [];
let subjectModal;
const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[char]));
function teacherOptions(selected = '') { return '<option value="">-- เลือกครู --</option>' + teachers.map(item => `<option value="${item.id}" ${String(item.id) === String(selected) ? 'selected' : ''}>${esc(item.full_name)}</option>`).join(''); }
function classroomOptions(selected = '') { return '<option value="0">-- ไม่ระบุห้อง --</option>' + classrooms.map(item => `<option value="${item.id}" ${String(item.id) === String(selected) ? 'selected' : ''}>${esc(item.classroom_name)}</option>`).join(''); }
function addAssignment(assignment = {}) { document.getElementById('assignments').insertAdjacentHTML('beforeend', `<div class="row g-2 mb-2 assignment-row"><div class="col-md-6"><select class="form-select teacher-id">${teacherOptions(assignment.teacher_id)}</select></div><div class="col-md-5"><select class="form-select class-id">${classroomOptions(assignment.class_id)}</select></div><div class="col-md-1"><button type="button" class="btn btn-outline-danger" onclick="this.closest('.assignment-row').remove()">ลบ</button></div></div>`); }
function openSubjectModal(subject = null) { document.getElementById('subjectForm').reset(); document.getElementById('assignments').innerHTML = ''; document.getElementById('subjectId').value = subject?.id || ''; document.getElementById('modalTitle').textContent = subject ? 'แก้ไขรายวิชา' : 'เพิ่มรายวิชา'; document.getElementById('subjectCode').value = subject?.subject_code || ''; document.getElementById('subjectName').value = subject?.subject_name || ''; document.getElementById('gradeLevel').value = subject?.grade_level || ''; document.getElementById('subjectDescription').value = subject?.description || ''; document.getElementById('subjectStatus').value = subject?.status || 'active'; (subject?.assignments?.length ? subject.assignments : [{}]).forEach(addAssignment); subjectModal.show(); }
async function loadSubjects() { const response = await fetch('?action=list'); const result = await response.json(); subjectRows = result.data || []; document.getElementById('subjectsTable').innerHTML = subjectRows.length ? subjectRows.map((subject, index) => `<tr><td><strong>${esc(subject.subject_code)}</strong></td><td>${esc(subject.subject_name)}</td><td>${esc(subject.grade_level || '-')}</td><td>${subject.assignments.length ? subject.assignments.map(item => `${esc(item.teacher_name)}${item.classroom_name ? ` (${esc(item.classroom_name)})` : ''}`).join('<br>') : '<span class="text-muted">ยังไม่กำหนด</span>'}</td><td>${subject.status === 'active' ? 'ใช้งาน' : 'ปิดใช้งาน'}</td><td><button class="btn btn-sm btn-outline-primary" onclick="openSubjectModal(subjectRows[${index}])">แก้ไข</button> <button class="btn btn-sm btn-outline-danger" onclick="deleteSubject(${subject.id})">ลบ</button></td></tr>`).join('') : '<tr><td colspan="6" class="text-center py-4 text-muted">ยังไม่มีรายวิชา</td></tr>'; }
document.getElementById('subjectForm').addEventListener('submit', async event => { event.preventDefault(); const data = Object.fromEntries(new FormData(event.target)); data.action = 'save'; data.assignments = [...document.querySelectorAll('.assignment-row')].map(row => ({ teacher_id: row.querySelector('.teacher-id').value, class_id: row.querySelector('.class-id').value })).filter(item => item.teacher_id); const response = await fetch('', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(data) }); const result = await response.json(); alert(result.message); if (result.success) { subjectModal.hide(); loadSubjects(); } });
async function deleteSubject(id) { if (!confirm('ยืนยันการลบรายวิชานี้?')) return; const response = await fetch('', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({action:'delete', id}) }); const result = await response.json(); alert(result.message); if (result.success) loadSubjects(); }
subjectModal = new bootstrap.Modal(document.getElementById('subjectModal')); loadSubjects();
</script>
</body></html>
