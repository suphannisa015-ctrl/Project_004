<?php
require_once '../../includes/functions.php';
require_once '../../config/database.php';
requireLogin('teacher');

$teacherStmt = $conn->prepare('SELECT id FROM teachers WHERE user_id = ? LIMIT 1');
$teacherStmt->bind_param('i', $_SESSION['user_id']);
$teacherStmt->execute();
$teacherId = (int)($teacherStmt->get_result()->fetch_assoc()['id'] ?? 0);

$summaryStmt = $conn->prepare('SELECT sas.academic_type_code, COUNT(*) AS total
  FROM student_academic_status sas
  JOIN teacher_subjects ts ON ts.id = sas.teacher_subject_id
  WHERE ts.teacher_id = ?
  GROUP BY sas.academic_type_code');
$summaryStmt->bind_param('i', $teacherId);
$summaryStmt->execute();
$summary = $summaryStmt->get_result();
$counts = [];
while ($row = $summary->fetch_assoc()) {
    $counts[$row['academic_type_code']] = (int)$row['total'];
}

$recordsStmt = $conn->prepare('SELECT sas.*, s.subject_code, s.subject_name,
  c.classroom_name AS assigned_classroom,
  (SELECT GROUP_CONCAT(CONCAT(a.document_type, "|", a.file_name, "|", a.file_path) SEPARATOR "||")
   FROM attachments a WHERE a.record_id = sas.id) AS attachment_list
  FROM student_academic_status sas
  JOIN teacher_subjects ts ON ts.id = sas.teacher_subject_id
  JOIN subjects s ON s.id = ts.subject_id
  LEFT JOIN classrooms c ON c.id = ts.class_id
  WHERE ts.teacher_id = ?
  ORDER BY sas.created_at DESC LIMIT 10');
$recordsStmt->bind_param('i', $teacherId);
$recordsStmt->execute();
$records = $recordsStmt->get_result();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แดชบอร์ดครู</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="#">ระบบครู</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item">
          <a class="nav-link active" href="dashboard.php">แดชบอร์ด</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="manage_records.php">จัดการระเบียน</a>
        </li>
        <li class="nav-item">
          <span class="nav-text text-light"><?= getUserName() ?></span>
        </li>
        <li class="nav-item">
          <a class="btn btn-outline-light btn-sm ms-2" href="../../logout.php">Logout</a>
        </li>
      </ul>
    </div>
  </div>
</nav>
<div class="container-fluid py-4">
    <h2 class="mb-4">แดชบอร์ดครู</h2>
    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="card"><div class="card-body"><h5>ติด 0</h5><p class="display-6"><?= $counts['0'] ?? 0 ?></p></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><h5>ติด ร</h5><p class="display-6"><?= $counts['ร'] ?? 0 ?></p></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><h5>ติด มส</h5><p class="display-6"><?= $counts['มส'] ?? 0 ?></p></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><h5>ติด มผ</h5><p class="display-6"><?= $counts['มผ'] ?? 0 ?></p></div></div></div>
    </div>
    <div class="card">
        <div class="card-body">
            <h4 class="card-title">นักเรียนที่ต้องติดตาม</h4>
            <table class="table">
                <thead><tr><th>นักเรียน</th><th>รหัสวิชา</th><th>รายวิชา</th><th>ห้อง</th><th>ประเภท</th><th>สถานะ</th><th>เอกสาร</th></tr></thead>
                <tbody>
                    <?php while ($row = $records->fetch_assoc()) : ?>
                        <tr>
                            <td><?= htmlspecialchars($row['student_name']) ?></td>
                            <td><?= htmlspecialchars($row['subject_code']) ?></td>
                            <td><?= htmlspecialchars($row['subject_name']) ?></td>
                            <td><?= htmlspecialchars($row['assigned_classroom'] ?? $row['classroom_name'] ?? '-') ?></td>
                            <td><?= getStatusLabel($row['academic_type_code']) ?></td>
                            <td><?= getRepairStatusLabel($row['repair_status_code']) ?></td>
                            <td>
                              <?php if (!empty($row['attachment_list'])): foreach (explode('||', $row['attachment_list']) as $attachment): $parts = explode('|', $attachment, 3); ?>
                                <a class="d-block small" href="<?= htmlspecialchars($parts[2]) ?>" target="_blank" rel="noopener"><?= $parts[0] === 'contact_repair' ? 'เอกสารติดต่อแก้' : 'เอกสารส่งงาน' ?></a>
                              <?php endforeach; else: ?>
                                <span class="text-muted small">ยังไม่มี</span>
                              <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
