CREATE DATABASE IF NOT EXISTS academic_deficiency_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE academic_deficiency_db;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL,
    student_id VARCHAR(50) NULL,
    email VARCHAR(255) NULL,
    phone VARCHAR(50) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS teachers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject_code VARCHAR(50) NOT NULL UNIQUE,
    subject_name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    grade_level VARCHAR(100) NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS classrooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    classroom_name VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS teacher_subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    subject_id INT NOT NULL,
    class_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_teacher_subject_class (teacher_id, subject_id, class_id),
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classrooms(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS student_subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    teacher_subject_id INT NOT NULL,
    enrollment_status ENUM('enrolled', 'deficient', 'passed', 'withdrawn') NOT NULL DEFAULT 'enrolled',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_teacher_subject (student_id, teacher_subject_id),
    FOREIGN KEY (teacher_subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS academic_status_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(10) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS repair_status (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS student_academic_status (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(50) NOT NULL,
    student_name VARCHAR(255) NOT NULL,
    subject_id INT NULL,
    teacher_subject_id INT NULL,
    classroom_name VARCHAR(255) NULL,
    subject_name VARCHAR(255) NOT NULL,
    semester VARCHAR(50) NULL,
    academic_year VARCHAR(50) NULL,
    academic_type_code VARCHAR(10) NOT NULL,
    reason TEXT NULL,
    note TEXT NULL,
    repair_status_code VARCHAR(50) NOT NULL DEFAULT 'pending',
    progress_percent INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_status_student_teacher_subject (student_id, teacher_subject_id),
    FOREIGN KEY (academic_type_code) REFERENCES academic_status_types(code),
    FOREIGN KEY (repair_status_code) REFERENCES repair_status(code),
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE RESTRICT,
    FOREIGN KEY (teacher_subject_id) REFERENCES teacher_subjects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS repair_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    record_id INT NOT NULL,
    action_date DATE NOT NULL,
    action_time TIME NOT NULL,
    updated_by VARCHAR(255) NOT NULL,
    detail TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (record_id) REFERENCES student_academic_status(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attachments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    record_id INT NOT NULL,
    document_type ENUM('contact_repair', 'submission') NOT NULL DEFAULT 'submission',
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (record_id) REFERENCES student_academic_status(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(255) NOT NULL,
    details TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO academic_status_types (code, name) VALUES
('0', 'ติด 0'),
('ร', 'ติด ร'),
('มส', 'ติด มส'),
('มผ', 'ติด มผ');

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

INSERT INTO subjects (subject_code, subject_name, grade_level) VALUES
('ว21101', 'คณิตศาสตร์', 'ม.1'),
('ท21101', 'ภาษาไทย', 'ม.1'),
('ว22101', 'วิทยาศาสตร์', 'ม.2');

INSERT INTO classrooms (classroom_name) VALUES
('ม.1/1'),
('ม.1/2'),
('ม.2/1');

INSERT INTO users (username, password, full_name, role, student_id, email, phone) VALUES
('admin', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'ผู้ดูแลระบบ', 'admin', NULL, 'admin@example.com', '0800000000'),
('teacher1', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'ครูสมศรี', 'teacher', NULL, 'teacher@example.com', '0811111111'),
('student1', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'นักเรียนหนึ่ง', 'student', 'S001', 'student@example.com', '0822222222');

INSERT INTO teachers (user_id) VALUES
(2);

INSERT INTO teacher_subjects (teacher_id, subject_id, class_id) VALUES
(1, 1, 1),
(1, 2, 1),
(1, 3, 3);

INSERT INTO student_academic_status (student_id, student_name, subject_id, teacher_subject_id, classroom_name, subject_name, semester, academic_year, academic_type_code, reason, note, repair_status_code, progress_percent) VALUES
('S001', 'นักเรียนหนึ่ง', 1, 1, 'ม.1/1', 'คณิตศาสตร์', '1', '2568', '0', 'ไม่ส่งงาน', 'นัดส่งงานในสัปดาห์หน้า', 'working', 40),
('S001', 'นักเรียนหนึ่ง', 2, 2, 'ม.1/1', 'ภาษาไทย', '1', '2568', 'มส', 'ขาดสอบ', 'รอตรวจจากครู', 'review', 80),
('S001', 'นักเรียนหนึ่ง', 3, 3, 'ม.2/1', 'วิทยาศาสตร์', '1', '2568', 'ร', 'ขาดเรียน', 'ผ่านแล้ว', 'passed', 100);

INSERT INTO repair_history (record_id, action_date, action_time, updated_by, detail) VALUES
(1, '2026-06-01', '09:00:00', 'ครูสมศรี', 'รับใบงาน'),
(1, '2026-06-05', '10:00:00', 'ครูสมศรี', 'ส่งใบงาน'),
(1, '2026-06-08', '13:00:00', 'ครูสมศรี', 'สอบแก้ตัว'),
(2, '2026-06-10', '14:00:00', 'ครูสมศรี', 'รอตรวจงาน');

INSERT INTO notifications (user_id, message, is_read) VALUES
(3, 'ครูอัปเดตสถานะการแก้ไขแล้ว', 0);
