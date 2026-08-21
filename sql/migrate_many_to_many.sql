USE academic_deficiency_db;

DELETE FROM users WHERE role = 'parent';

-- Extend subjects without deleting existing subject rows.
ALTER TABLE subjects
    ADD COLUMN subject_code VARCHAR(50) NULL AFTER id,
    ADD COLUMN description TEXT NULL AFTER subject_name,
    ADD COLUMN grade_level VARCHAR(100) NULL AFTER description,
    ADD COLUMN status ENUM('active', 'inactive') NOT NULL DEFAULT 'active' AFTER grade_level;

UPDATE subjects
SET subject_code = CONCAT('SUB', LPAD(id, 4, '0'))
WHERE subject_code IS NULL OR subject_code = '';

ALTER TABLE subjects
    MODIFY subject_code VARCHAR(50) NOT NULL,
    ADD UNIQUE KEY uq_subject_code (subject_code);

-- Use classrooms as the existing class catalogue.
CREATE TABLE IF NOT EXISTS teacher_subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    subject_id INT NOT NULL,
    class_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_teacher_subject_class (teacher_id, subject_id, class_id),
    CONSTRAINT fk_teacher_subject_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    CONSTRAINT fk_teacher_subject_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    CONSTRAINT fk_teacher_subject_class FOREIGN KEY (class_id) REFERENCES classrooms(id) ON DELETE SET NULL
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

INSERT IGNORE INTO teachers (user_id)
SELECT id FROM users
WHERE role = 'teacher';

ALTER TABLE student_academic_status
    ADD COLUMN subject_id INT NULL AFTER student_name,
    ADD COLUMN teacher_subject_id INT NULL AFTER subject_id;

UPDATE student_academic_status sas
JOIN subjects s ON s.subject_name = sas.subject_name
SET sas.subject_id = s.id
WHERE sas.subject_id IS NULL;

ALTER TABLE student_academic_status
    ADD CONSTRAINT fk_status_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_status_teacher_subject FOREIGN KEY (teacher_subject_id) REFERENCES teacher_subjects(id) ON DELETE SET NULL,
    ADD UNIQUE KEY uq_status_student_teacher_subject (student_id, teacher_subject_id);

INSERT IGNORE INTO student_subjects (student_id, teacher_subject_id, enrollment_status)
SELECT student_id, teacher_subject_id,
       IF(repair_status_code = 'passed', 'passed', 'deficient')
FROM student_academic_status
WHERE teacher_subject_id IS NOT NULL;

ALTER TABLE users DROP COLUMN IF EXISTS relation_type;
ALTER TABLE teachers DROP COLUMN IF EXISTS subject_name, DROP COLUMN IF EXISTS classroom_name;
DROP TABLE IF EXISTS parents;

ALTER TABLE attachments
    ADD COLUMN IF NOT EXISTS document_type ENUM('contact_repair', 'submission') NOT NULL DEFAULT 'submission' AFTER record_id;
