-- ข้อมูลผู้ใช้งานตัวอย่าง (รหัสผ่านทั้งหมด: admin)
INSERT INTO users (username, password, full_name, role, student_id, email, phone) VALUES
('admin', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'ผู้ดูแลระบบ', 'admin', NULL, 'admin@example.com', '0800000000'),
('teacher1', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'ครูสมศรี', 'teacher', NULL, 'teacher@example.com', '0811111111'),
('student1', '$2y$10$2H0dNQfHf5I9WWBZDEGfVuY7uJ7H9U5Y5IWQpXvr0zj4Y9H0o5bQW', 'นักเรียนหนึ่ง', 'student', 'S001', 'student@example.com', '0822222222');

-- ข้อมูลครูตัวอย่าง
INSERT INTO teachers (user_id) VALUES (1);

-- ข้อมูลผู้ปกครองตัวอย่าง

-- ข้อมูลผู้ปกครองตัวอย่าง
