-- ============================================================
-- FYP MONITORING SYSTEM — FULL FRESH DATABASE
-- Drop old, start clean
-- ============================================================

DROP DATABASE IF EXISTS fyp_system;
CREATE DATABASE fyp_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fyp_system;

-- ============================================================
-- 1. CAMPUSES
-- ============================================================
CREATE TABLE campuses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(20) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);



-- ============================================================
-- 2. FACULTIES
-- ============================================================
CREATE TABLE faculties (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    code VARCHAR(20) NOT NULL,
    campus_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (campus_id) REFERENCES campuses(id) ON DELETE CASCADE,
    UNIQUE KEY unique_faculty_campus (code, campus_id)
);

-- ============================================================
-- 3. DEPARTMENTS
-- ============================================================
CREATE TABLE departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    code VARCHAR(20) NOT NULL,
    faculty_id INT NOT NULL,
    campus_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (faculty_id) REFERENCES faculties(id) ON DELETE CASCADE,
    FOREIGN KEY (campus_id) REFERENCES campuses(id) ON DELETE CASCADE,
    UNIQUE KEY unique_dept_faculty (code, faculty_id)
);

-- ============================================================
-- 4. ACADEMIC SESSIONS
-- ============================================================
CREATE TABLE academic_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_active TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);



-- ============================================================
-- 5. USERS
-- (admin, hod, supervisor, student)
-- Students login with reg_number, others with email
-- ============================================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(200) NOT NULL,
    email VARCHAR(200) DEFAULT NULL,
    reg_number VARCHAR(50) DEFAULT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'hod', 'supervisor', 'student') NOT NULL,
    campus_id INT DEFAULT NULL,
    department_id INT DEFAULT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    profile_photo VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (campus_id) REFERENCES campuses(id) ON DELETE SET NULL,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    UNIQUE KEY unique_email (email),
    UNIQUE KEY unique_reg_number (reg_number)
);

-- Default system admin


-- password: admin123

-- ============================================================
-- 6. HOD DEPARTMENTS
-- One HoD can lead multiple departments
-- ============================================================
CREATE TABLE hod_departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hod_id INT NOT NULL,
    department_id INT NOT NULL,
    campus_id INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (hod_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    FOREIGN KEY (campus_id) REFERENCES campuses(id) ON DELETE CASCADE,
    UNIQUE KEY unique_hod_dept (hod_id, department_id)
);

-- ============================================================
-- 7. SUPERVISOR DEPARTMENTS
-- One supervisor can be in multiple departments
-- ============================================================
CREATE TABLE supervisor_departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supervisor_id INT NOT NULL,
    department_id INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supervisor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    UNIQUE KEY unique_sup_dept (supervisor_id, department_id)
);

-- ============================================================
-- 8. STUDENT ASSIGNMENTS
-- HoD assigns student to supervisor for a session
-- ============================================================
CREATE TABLE student_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    hod_id INT NOT NULL,
    session_id INT NOT NULL,
    campus_id INT NOT NULL,
    department_id INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (supervisor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (hod_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id),
    FOREIGN KEY (campus_id) REFERENCES campuses(id),
    FOREIGN KEY (department_id) REFERENCES departments(id),
    UNIQUE KEY unique_student_session (student_id, session_id)
);

-- ============================================================
-- 9. PROPOSALS
-- Student submits proposal, supervisor reviews
-- ============================================================
CREATE TABLE proposals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    session_id INT NOT NULL,
    department_id INT NOT NULL,
    title VARCHAR(500) NOT NULL,
    abstract TEXT NOT NULL,
    problem_statement TEXT DEFAULT NULL,
    objectives TEXT DEFAULT NULL,
    methodology TEXT DEFAULT NULL,
    proposal_file VARCHAR(255) DEFAULT NULL,
    status ENUM('pending', 'approved', 'rejected', 'changes_requested') DEFAULT 'pending',
    supervisor_comment TEXT DEFAULT NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id),
    FOREIGN KEY (supervisor_id) REFERENCES users(id),
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id),
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

-- ============================================================
-- 10. FEEDBACK / MESSAGES
-- Between student and supervisor (replaces progress)
-- Supports text feedback, can link to session for calls
-- ============================================================
CREATE TABLE feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    sender_id INT NOT NULL,
    message TEXT NOT NULL,
    attachment VARCHAR(255) DEFAULT NULL,
    is_read TINYINT(1) DEFAULT 0,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id),
    FOREIGN KEY (supervisor_id) REFERENCES users(id),
    FOREIGN KEY (sender_id) REFERENCES users(id)
);

-- ============================================================
-- 11. MEETING SESSIONS
-- Screen share / video call sessions between student & supervisor
-- ============================================================
CREATE TABLE meeting_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    room_code VARCHAR(100) NOT NULL UNIQUE,
    type ENUM('screen_share', 'video_call') DEFAULT 'video_call',
    status ENUM('waiting', 'active', 'ended') DEFAULT 'waiting',
    started_at TIMESTAMP NULL DEFAULT NULL,
    ended_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id),
    FOREIGN KEY (supervisor_id) REFERENCES users(id)
);

-- ============================================================
-- 12. INTERNSHIP REVIEWS
-- Student fills internship details, supervisor can see for visits
-- ============================================================
CREATE TABLE internship_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    session_id INT NOT NULL,
    institution_name VARCHAR(300) NOT NULL,
    district VARCHAR(100) NOT NULL,
    sector VARCHAR(100) NOT NULL,
    cell VARCHAR(100) DEFAULT NULL,
    village VARCHAR(100) DEFAULT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    host_supervisor_name VARCHAR(200) NOT NULL,
    host_supervisor_phone VARCHAR(30) NOT NULL,
    host_supervisor_email VARCHAR(200) DEFAULT NULL,
    status ENUM('submitted', 'visited', 'completed') DEFAULT 'submitted',
    supervisor_note TEXT DEFAULT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id),
    FOREIGN KEY (supervisor_id) REFERENCES users(id),
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id)
);

-- ============================================================
-- 13. BOOK SUBMISSIONS
-- Student requests hard copy submission, HoD confirms receipt
-- ============================================================
CREATE TABLE book_submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    hod_id INT DEFAULT NULL,
    session_id INT NOT NULL,
    department_id INT NOT NULL,
    student_note TEXT DEFAULT NULL,
    status ENUM('requested', 'received') DEFAULT 'requested',
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    received_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (student_id) REFERENCES users(id),
    FOREIGN KEY (supervisor_id) REFERENCES users(id),
    FOREIGN KEY (hod_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id),
    FOREIGN KEY (department_id) REFERENCES departments(id),
    UNIQUE KEY unique_student_session_book (student_id, session_id)
);

-- ============================================================
-- 14. PANEL PRESENTATIONS
-- Scheduled by HoD
-- ============================================================
CREATE TABLE panel_presentations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    department_id INT NOT NULL,
    campus_id INT NOT NULL,
    scheduled_by INT NOT NULL,
    presentation_date DATE NOT NULL,
    presentation_time TIME NOT NULL,
    venue VARCHAR(200) DEFAULT NULL,
    status ENUM('scheduled', 'completed', 'postponed') DEFAULT 'scheduled',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id),
    FOREIGN KEY (department_id) REFERENCES departments(id),
    FOREIGN KEY (campus_id) REFERENCES campuses(id),
    FOREIGN KEY (scheduled_by) REFERENCES users(id)
);

-- ============================================================
-- 15. PANEL MEMBERS
-- Exactly 2 panelists per presentation, both supervisors
-- Neither can be the student's own supervisor
-- ============================================================
CREATE TABLE panel_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    presentation_id INT NOT NULL,
    supervisor_id INT NOT NULL,
    FOREIGN KEY (presentation_id) REFERENCES panel_presentations(id) ON DELETE CASCADE,
    FOREIGN KEY (supervisor_id) REFERENCES users(id),
    UNIQUE KEY unique_panelist (presentation_id, supervisor_id)
);

-- ============================================================
-- 16. PANEL STUDENTS
-- Students assigned to a specific panel
-- ============================================================
CREATE TABLE panel_students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    presentation_id INT NOT NULL,
    student_id INT NOT NULL,
    FOREIGN KEY (presentation_id) REFERENCES panel_presentations(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id),
    UNIQUE KEY unique_panel_student (presentation_id, student_id)
);

-- ============================================================
-- 17. PANEL MARKS
-- 2 panelists agree on ONE mark out of 20
-- System stores it and calculates /100
-- ============================================================
CREATE TABLE panel_marks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    presentation_id INT NOT NULL,
    student_id INT NOT NULL,
    mark_out_of_20 DECIMAL(4,1) NOT NULL,
    mark_out_of_100 DECIMAL(5,2) GENERATED ALWAYS AS (mark_out_of_20 * 5) STORED,
    submitted_by INT NOT NULL,
    comments TEXT DEFAULT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (presentation_id) REFERENCES panel_presentations(id),
    FOREIGN KEY (student_id) REFERENCES users(id),
    FOREIGN KEY (submitted_by) REFERENCES users(id),
    UNIQUE KEY unique_student_panel_mark (presentation_id, student_id)
);

-- ============================================================
-- 18. NOTIFICATIONS
-- ============================================================
CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(300) NOT NULL,
    message TEXT NOT NULL,
    link VARCHAR(500) DEFAULT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================================
-- 19. ACTIVITY LOGS
-- ============================================================
CREATE TABLE activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    action VARCHAR(300) NOT NULL,
    description TEXT DEFAULT NULL,
    ip_address VARCHAR(50) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ============================================================
-- 20. SYSTEM SETTINGS
-- ============================================================
CREATE TABLE system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

