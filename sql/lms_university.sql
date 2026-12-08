-- ============================================================================
-- University Learning Management System (LMS) — 8-Table MySQL Schema (3NF)
-- Unit 7: Software Development Life Cycles (Final Production Release)
-- Author: Ngo Minh Quang (BH02963) | Class: SE08301
-- ============================================================================

CREATE DATABASE IF NOT EXISTS lms_university
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE lms_university;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS submissions;
DROP TABLE IF EXISTS assignments;
DROP TABLE IF EXISTS materials;
DROP TABLE IF EXISTS enrollments;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. ROLES TABLE
CREATE TABLE roles (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(30) NOT NULL UNIQUE,
    description VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB;

-- 2. USERS TABLE
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    role_id INT NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    department VARCHAR(100) DEFAULT NULL,
    status ENUM('active', 'locked') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(role_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_users_role (role_id),
    INDEX idx_users_dept (department)
) ENGINE=InnoDB;

-- 3. COURSES TABLE
CREATE TABLE courses (
    course_id INT AUTO_INCREMENT PRIMARY KEY,
    course_code VARCHAR(20) NOT NULL UNIQUE,
    course_title VARCHAR(150) NOT NULL,
    department VARCHAR(100) NOT NULL,
    instructor_id INT NOT NULL,
    description TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_courses_instructor FOREIGN KEY (instructor_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_courses_dept (department),
    INDEX idx_courses_instructor (instructor_id)
) ENGINE=InnoDB;

-- 4. ENROLLMENTS TABLE
CREATE TABLE enrollments (
    enrollment_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('enrolled', 'completed', 'dropped') NOT NULL DEFAULT 'enrolled',
    CONSTRAINT uq_student_course UNIQUE (student_id, course_id),
    CONSTRAINT fk_enroll_student FOREIGN KEY (student_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_enroll_course FOREIGN KEY (course_id) REFERENCES courses(course_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    INDEX idx_enroll_course (course_id)
) ENGINE=InnoDB;

-- 5. MATERIALS TABLE
CREATE TABLE materials (
    material_id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    uploaded_by INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    file_type VARCHAR(20) NOT NULL,
    file_size_kb INT UNSIGNED NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_materials_course FOREIGN KEY (course_id) REFERENCES courses(course_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_materials_uploader FOREIGN KEY (uploaded_by) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_materials_course (course_id)
) ENGINE=InnoDB;

-- 6. ASSIGNMENTS TABLE
CREATE TABLE assignments (
    assignment_id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    assignment_type ENUM('assignment', 'quiz') NOT NULL DEFAULT 'assignment',
    description TEXT DEFAULT NULL,
    max_score DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    time_limit_minutes INT UNSIGNED DEFAULT NULL,
    due_date DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_assignments_course FOREIGN KEY (course_id) REFERENCES courses(course_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    INDEX idx_assignments_course_due (course_id, due_date)
) ENGINE=InnoDB;

-- 7. SUBMISSIONS TABLE
CREATE TABLE submissions (
    submission_id INT AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT NOT NULL,
    student_id INT NOT NULL,
    file_path VARCHAR(255) DEFAULT NULL,
    submission_text TEXT DEFAULT NULL,
    score DECIMAL(5,2) DEFAULT NULL,
    feedback TEXT DEFAULT NULL,
    status ENUM('submitted', 'graded', 'late') NOT NULL DEFAULT 'submitted',
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    graded_at DATETIME DEFAULT NULL,
    CONSTRAINT uq_assignment_student UNIQUE (assignment_id, student_id),
    CONSTRAINT fk_sub_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(assignment_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_sub_student FOREIGN KEY (student_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    INDEX idx_sub_assignment (assignment_id),
    INDEX idx_sub_student (student_id)
) ENGINE=InnoDB;

-- 8. NOTIFICATIONS TABLE
CREATE TABLE notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    channel ENUM('in_app', 'email', 'sms') NOT NULL DEFAULT 'in_app',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    INDEX idx_notif_user_read (user_id, is_read)
) ENGINE=InnoDB;

-- SEED DATA
INSERT INTO roles (role_id, role_name, description) VALUES
(1, 'Admin', 'Full system administration, user lifecycle, and department governance'),
(2, 'Instructor', 'Course management, material uploads, assessments, grading, and analytics'),
(3, 'Student', 'Course search, enrollment, learning materials, submissions, and grade viewing');

INSERT INTO users (user_id, role_id, full_name, email, password_hash, department, status) VALUES
(1, 1, 'Dr. Nguyen Hoang Minh', 'admin@university.edu.vn', '$2y$10$LmsUnit7AdminSalt2026uU18nOVeYkRPO4Jf1.6gi9sOPn0wkoqy', 'Administration', 'active'),
(2, 2, 'Ms. Ngo Thi Mai Loan', 'loan.ntm@university.edu.vn', '$2y$10$LmsUnit7LectrSalt2026e4Zv6IT1YhFw7Zs/DPT05vm1G.7tLXuS', 'Computing', 'active'),
(3, 2, 'Mr. Pham Duc Tuan', 'tuan.pd@university.edu.vn', '$2y$10$LmsUnit7LectrSalt2026e4Zv6IT1YhFw7Zs/DPT05vm1G.7tLXuS', 'Computing', 'active'),
(4, 2, 'Dr. Tran Quoc Hung', 'hung.tq@university.edu.vn', '$2y$10$LmsUnit7LectrSalt2026e4Zv6IT1YhFw7Zs/DPT05vm1G.7tLXuS', 'Information Technology', 'active'),
(5, 3, 'Ngo Minh Quang', 'quang.nm@university.edu.vn', '$2y$10$LmsUnit7StudtSalt2026O5GGEjPrWvTmy3p3QRAungt4AYoeNdOS', 'Computing', 'active'),
(6, 3, 'Hoang Van Bao', 'bao.hv@university.edu.vn', '$2y$10$LmsUnit7StudtSalt2026O5GGEjPrWvTmy3p3QRAungt4AYoeNdOS', 'Computing', 'active'),
(7, 3, 'Le Bac', 'bac.l@university.edu.vn', '$2y$10$LmsUnit7StudtSalt2026O5GGEjPrWvTmy3p3QRAungt4AYoeNdOS', 'Computing', 'active'),
(8, 3, 'Nguyen Ngoc Anh', 'anh.nn@university.edu.vn', '$2y$10$LmsUnit7StudtSalt2026O5GGEjPrWvTmy3p3QRAungt4AYoeNdOS', 'Information Technology', 'active'),
(9, 3, 'Tran Van Minh', 'minh.tv@university.edu.vn', '$2y$10$LmsUnit7StudtSalt2026O5GGEjPrWvTmy3p3QRAungt4AYoeNdOS', 'Business IT', 'active'),
(10, 3, 'Pham Van Kien', 'kien.pv@university.edu.vn', '$2y$10$LmsUnit7StudtSalt2026O5GGEjPrWvTmy3p3QRAungt4AYoeNdOS', 'Computing', 'locked');

INSERT INTO courses (course_id, course_code, course_title, department, instructor_id, description) VALUES
(1, 'SE7408', 'Software Development Life Cycles', 'Computing', 2, 'Comprehensive study of sequential & iterative SDLC models, feasibility studies, UML/DFD/ERD modeling, testing, and data-driven software.'),
(2, 'DB1622', 'Database Design & Development', 'Computing', 4, 'Relational modeling, 1NF-3NF normalization, SQL queries, indexing, and MySQL InnoDB optimization.'),
(3, 'WD1633', 'Website Design & Development', 'Computing', 3, 'Full-stack responsive web development using HTML5, CSS3, Bootstrap 5, JavaScript, and PHP PDO.'),
(4, 'PR1618', 'Data Structures & Algorithms', 'Computing', 3, 'Abstract data types, linked lists, trees, sorting, searching, and asymptotic complexity analysis.'),
(5, 'CL1644', 'Cloud Computing & Security', 'Information Technology', 4, 'Cloud service models, Apache/Nginx server hardening, SSL/TLS, and OWASP Top 10 defenses.'),
(6, 'BI1651', 'Business Intelligence & Analytics', 'Business IT', 2, 'Data-driven KPI dashboards, Chart.js visualization, and institutional decision support systems.');

INSERT INTO enrollments (student_id, course_id, status) VALUES
(5, 1, 'enrolled'),
(5, 3, 'enrolled'),
(6, 1, 'enrolled'),
(6, 2, 'enrolled'),
(7, 1, 'enrolled'),
(8, 1, 'enrolled'),
(9, 1, 'enrolled');

INSERT INTO materials (course_id, uploaded_by, title, file_path, file_type, file_size_kb) VALUES
(1, 2, 'Week 1: SDLC Models & Agile Scrum Guide', 'sample_week1_sdlc.pdf', 'pdf', 245),
(1, 2, 'Week 2: Feasibility Study, BEP & NPV Calculations', 'sample_week2_feasibility.pdf', 'pdf', 310),
(1, 2, 'Week 3: UML Use Cases, DFD & 3NF ERD Lab Sheet', 'sample_week3_erd_lab.docx', 'docx', 180),
(3, 3, 'PHP PDO & Bootstrap 5 Security Starter Pack', 'sample_php_pdo.pdf', 'pdf', 220);

INSERT INTO assignments (assignment_id, course_id, title, assignment_type, description, max_score, time_limit_minutes, due_date) VALUES
(1, 1, 'Midterm Online Quiz — SE7408', 'quiz', '{"instructions": "Answer all 5 multiple-choice questions before the countdown ends. Auto-save runs every 30 seconds and a 1-minute alert triggers at 00:59.", "questions": [{"id": 1, "question": "Which SDLC model mandates formal risk assessment and prototyping in Quadrant 2 of every iteration?", "options": {"A": "Classical Waterfall Model", "B": "Barry Boehm''s Spiral Model", "C": "Standalone Prototyping", "D": "Big-Bang Model"}, "answer": "B"}, {"id": 2, "question": "In the V-Model, which validation phase maps directly to Requirement Analysis?", "options": {"A": "Unit Testing", "B": "Integration Testing", "C": "User Acceptance Testing (UAT)", "D": "Stress Testing"}, "answer": "C"}, {"id": 3, "question": "Which PDO practice effectively neutralizes SQL Injection vulnerabilities in PHP?", "options": {"A": "String concatenation with $_POST", "B": "Parameterized prepared statements", "C": "Client-side JavaScript regex only", "D": "Disabling HTTPS"}, "answer": "B"}, {"id": 4, "question": "What distinguishes an Extended Finite State Machine (EFSM) from a classical FSM?", "options": {"A": "EFSM has no states", "B": "EFSM maintains internal context variables, guard conditions, and update actions", "C": "EFSM cannot model timers", "D": "EFSM only works in Waterfall"}, "answer": "B"}, {"id": 5, "question": "What is the primary purpose of a Bidirectional Requirements Traceability Matrix (RTM)?", "options": {"A": "Replace database normalization", "B": "Link stakeholder requirements to designs, code, and test cases for coverage and impact analysis", "C": "Eliminate all software testing", "D": "Encrypt passwords in MySQL"}, "answer": "B"}]}', 100.00, 15, '2027-06-30 23:59:00'),
(2, 1, 'Assignment 2: Prototype Report & Source Package', 'assignment', 'Upload your final System Implementation & Evaluation Report or zipped source bundle (.pdf, .docx, or .zip up to 20MB).', 100.00, NULL, '2027-06-30 23:59:00'),
(3, 3, 'Lab 1: Responsive Bootstrap 5 Course Catalog', 'assignment', 'Submit a responsive multi-criteria search page supporting desktop and 375px mobile viewports.', 100.00, NULL, '2027-06-30 23:59:00');

INSERT INTO submissions (assignment_id, student_id, file_path, submission_text, score, feedback, status, graded_at) VALUES
(1, 6, NULL, '{"1":"B","2":"C","3":"B","4":"B","5":"B"}', 100.00, 'Auto-graded objective quiz: 5/5 correct (High Distinction).', 'graded', NOW()),
(1, 7, NULL, '{"1":"B","2":"C","3":"B","4":"B","5":"A"}', 80.00, 'Auto-graded objective quiz: 4/5 correct (Distinction).', 'graded', NOW()),
(1, 8, NULL, '{"1":"B","2":"C","3":"A","4":"B","5":"A"}', 60.00, 'Auto-graded objective quiz: 3/5 correct (Pass).', 'graded', NOW()),
(1, 9, NULL, '{"1":"A","2":"C","3":"A","4":"B","5":"A"}', 40.00, 'Auto-graded objective quiz: 2/5 correct (Fail — review Spiral & PDO).', 'graded', NOW()),
(2, 6, 'bao_asm2_report.pdf', 'Submitted final prototype documentation.', 88.00, 'Strong ERD normalization and clean PDO security.', 'graded', NOW()),
(2, 7, 'bac_asm2_report.pdf', 'Submitted prototype report on time.', NULL, NULL, 'submitted', NULL),
(2, 8, 'anh_asm2_report.pdf', 'Submitted slightly past internal checkpoint.', NULL, NULL, 'late', NULL);

INSERT INTO notifications (user_id, title, message, channel, is_read) VALUES
(5, 'Welcome to University LMS', 'You are enrolled in SE7408 (Software Development Life Cycles) and WD1633. Check upcoming timed quizzes.', 'in_app', 0),
(5, 'Upcoming Midterm Quiz', 'Midterm Online Quiz — SE7408 is open. Remember auto-save runs every 30s and a 1-min alert triggers before timeout.', 'email', 0),
(6, 'Quiz Graded: 100/100', 'Your Midterm Online Quiz — SE7408 was auto-graded with 100.00/100.', 'in_app', 1);
