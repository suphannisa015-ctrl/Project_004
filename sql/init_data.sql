-- ข้อมูลประเภทผลการเรียน
INSERT INTO academic_status_types (code, name) VALUES
('0', 'ติด 0'),
('ร', 'ติด ร'),
('มส', 'ติด มส'),
('มผ', 'ติด มผ');

-- ข้อมูลสถานะการแก้ไข
INSERT INTO repair_status (code, name) VALUES
('pending', 'รอรับใบงาน'),
('received', 'รับใบงานแล้ว'),
('working', 'กำลังทำใบงาน'),
('submitted', 'ส่งใบงานแล้ว'),
('review', 'รอตรวจ'),
('exam', 'สอบแก้ตัว'),
('passed', 'ผ่าน'),
('failed', 'ไม่ผ่าน'),
('cancelled', 'ยกเลิก');

-- ข้อมูลรายวิชา
INSERT INTO subjects (subject_code, subject_name, grade_level) VALUES
('ว21101', 'คณิตศาสตร์', 'ม.1'),
('ท21101', 'ภาษาไทย', 'ม.1'),
('ว22101', 'วิทยาศาสตร์', 'ม.2'),
('ว21102', 'คอมพิวเตอร์', 'ม.1'),
('พ21101', 'สุขศึกษา', 'ม.1'),
('ส21101', 'สังคมศึกษา', 'ม.1'),
('พ21102', 'พลศึกษา', 'ม.1'),
('ศ21101', 'ศิลปะ', 'ม.1'),
('ศ21102', 'ดนตรี', 'ม.1'),
('ภ21101', 'ภาษาต่างประเทศ', 'ม.1');

-- ข้อมูลห้องเรียน
INSERT INTO classrooms (classroom_name) VALUES
('ม.1/1'),
('ม.1/2'),
('ม.2/1'),
('ม.2/2'),
('ม.3/1'),
('ม.3/2'),
('ม.4/1'),
('ม.4/2'),
('ม.5/1'),
('ม.5/2'),
('ม.6/1'),
('ม.6/2');  

-- ข้อมูลผู้ใช้งานตัวอย่าง (รหัสผ่านทั้งหมด: admin)
INSERT INTO users (username, password, full_name, role, student_id, email, phone) VALUES
('admin', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'ผู้ดูแลระบบ', 'admin', NULL, 'admin@example.com', '0800000000', NULL),
('teacher1', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'ครูสมศรี', 'teacher', NULL, 'teacher@example.com', '0811111111', NULL),
('student1', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'นักเรียนหนึ่ง', 'student', 'S001', 'student@example.com', '0822222222');

-- ข้อมูลครูตัวอย่าง
INSERT INTO teachers (user_id) VALUES (2);

-- ข้อมูลสถานะผลการเรียนตัวอย่าง
INSERT INTO student_academic_status (student_id, student_name, classroom_name, subject_name, semester, academic_year, academic_type_code, reason, note, repair_status_code, progress_percent) VALUES
('S001', 'นักเรียนหนึ่ง', 'ม.1/1', 'คณิตศาสตร์', '1', '2568', '0', 'ไม่ส่งงาน', 'นัดส่งงานในสัปดาห์หน้า', 'working', 40),
('S001', 'นักเรียนหนึ่ง', 'ม.1/1', 'ภาษาไทย', '1', '2568', 'มส', 'ขาดสอบ', 'รอตรวจจากครู', 'review', 80),
('S001', 'นักเรียนหนึ่ง', 'ม.1/1', 'วิทยาศาสตร์', '1', '2568', 'ร', 'ขาดเรียน', 'ผ่านแล้ว', 'passed', 100);

-- ข้อมูลประวัติการอัปเดตตัวอย่าง
INSERT INTO repair_history (record_id, action_date, action_time, updated_by, detail) VALUES
(1, '2026-06-01', '09:00:00', 'ครูสมศรี', 'รับใบงาน'),
(1, '2026-06-05', '10:00:00', 'ครูสมศรี', 'ส่งใบงาน'),
(1, '2026-06-08', '13:00:00', 'ครูสมศรี', 'สอบแก้ตัว'),
(2, '2026-06-10', '14:00:00', 'ครูสมศรี', 'รอตรวจงาน');

-- ข้อมูลการแจ้งเตือนตัวอย่าง
INSERT INTO notifications (user_id, message, is_read) VALUES
(3, 'ครูอัปเดตสถานะการแก้ไขแล้ว', 0),
(4, 'มีใบงานใหม่สำหรับคุณ', 0);
