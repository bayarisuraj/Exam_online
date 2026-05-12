CREATE DATABASE IF NOT EXISTS exam_system;
USE exam_system;

-- Core Users Table (Central Auth)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('student', 'lecturer', 'admin') DEFAULT 'student',
    profile_image VARCHAR(255) NULL,
    reset_token VARCHAR(64) DEFAULT NULL,
    reset_expires DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);


-- Admin Specific Details
CREATE TABLE IF NOT EXISTS admins (
    id INT PRIMARY KEY,
    admin_id VARCHAR(50) NOT NULL UNIQUE,
    FOREIGN KEY (id) REFERENCES users(id) ON DELETE CASCADE
);

-- Lecturer Specific Details
CREATE TABLE IF NOT EXISTS lecturers (
    id INT PRIMARY KEY,
    lecturer_id VARCHAR(50) NOT NULL UNIQUE,
    department VARCHAR(100),
    FOREIGN KEY (id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS faculties (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    faculty_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    FOREIGN KEY (faculty_id) REFERENCES faculties(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS programs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    department_id INT NOT NULL,
    name VARCHAR(150) NOT NULL UNIQUE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
);

-- Student Details (Linked to Program)
CREATE TABLE IF NOT EXISTS students (
    id INT PRIMARY KEY,
    student_number VARCHAR(50) NOT NULL UNIQUE,
    program_id INT DEFAULT NULL,
    FOREIGN KEY (id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS courses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_name VARCHAR(150) NOT NULL,
    course_code VARCHAR(30) UNIQUE,
    lecturer_id INT NOT NULL,
    program_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (program_id) REFERENCES programs(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS exams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    course_id INT NOT NULL,
    created_by INT NOT NULL,
    duration INT DEFAULT 60, -- minutes
    pass_mark INT DEFAULT 50,
    start_time DATETIME,
    end_time DATETIME,
    status ENUM('draft', 'active', 'closed') DEFAULT 'draft',
    result_published TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    question_text TEXT NOT NULL,
    question_type ENUM('mcq', 'truefalse', 'short') DEFAULT 'mcq',
    difficulty ENUM('easy', 'medium', 'hard') DEFAULT 'medium',
    option_a VARCHAR(255),
    option_b VARCHAR(255),
    option_c VARCHAR(255),
    option_d VARCHAR(255),
    correct_answer VARCHAR(255), -- Stores A, B, C, D or Text
    marks INT DEFAULT 1,
    image_path VARCHAR(300) DEFAULT NULL,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

-- Junction Table to link Questions to Exams
CREATE TABLE IF NOT EXISTS exam_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    question_id INT NOT NULL,
    UNIQUE KEY unique_exam_question (exam_id, question_id),
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS enrollments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_enrollment (student_id, course_id),
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS exam_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    exam_id INT NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    submitted_at TIMESTAMP NULL,
    score INT DEFAULT NULL,
    final_score INT DEFAULT NULL,
    grade VARCHAR(5) DEFAULT NULL,
    remarks TEXT DEFAULT NULL,
    status ENUM('in_progress', 'submitted', 'graded', 'published') DEFAULT 'in_progress',
    UNIQUE KEY unique_attempt (student_id, exam_id),
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS student_answers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    attempt_id INT NOT NULL,
    question_id INT NOT NULL,
    answer_given VARCHAR(255),
    is_correct TINYINT(1) DEFAULT NULL,
    marks_awarded INT DEFAULT 0,
    FOREIGN KEY (attempt_id) REFERENCES exam_attempts(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('exam', 'submission', 'result', 'system') DEFAULT 'system',
    user_role ENUM('admin', 'lecturer', 'student') DEFAULT 'admin',
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS support_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    subject VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('open', 'in_progress', 'closed') DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS support_replies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    sender_id INT NOT NULL, -- user_id
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
);
UPDATE courses SET program = 'IT' WHERE id = 3;
UPDATE courses SET program = 'IT' WHERE id = 21;
UPDATE courses SET program = 'IT' WHERE id = 22;
UPDATE courses SET program = 'BSc Accounting Education' WHERE id = 17;

UPDATE courses SET program = 'IT' WHERE course_code = 'ICT-356' LIMIT 1;
UPDATE courses SET program = 'IT' WHERE course_code = 'ICT-345' LIMIT 1;
UPDATE courses SET program = 'IT' WHERE course_code = 'ICT-352-R' LIMIT 1;
UPDATE courses SET program = 'BSc Accounting Education' WHERE course_code = 'CMA-211' LIMIT 1;

-- Check if students have program set
SELECT id, name, program FROM students WHERE program IS NOT NULL AND program != '' LIMIT 10;

-- Check if courses have program set
SELECT id, course_name, course_code, program FROM courses WHERE lecturer_id = YOUR_LECTURER_ID;

SELECT id, course_name, course_code, program FROM courses WHERE lecturer_id = 4;

SELECT id, name, email FROM lecturers;
SELECT id, course_name, course_code, program FROM courses WHERE lecturer_id = YOUR_ACTUAL_ID;
SELECT id, course_name, course_code, program FROM courses LIMIT 10;
SELECT id, course_name, course_code, program FROM courses WHERE lecturer_id = 3;


DESCRIBE exam_attempts;
DESCRIBE users;

-- Check attempts exist
SELECT a.id, a.student_id, a.exam_id, a.status, a.score 
FROM exam_attempts a LIMIT 10;

-- Check who created the exams
SELECT e.id, e.title, e.created_by, c.course_name 
FROM exams e 
JOIN courses c ON c.id = e.course_id 
LIMIT 10;

SELECT id, name, email, role FROM users WHERE role = 'lecturer';
SELECT id, title, created_by FROM exams WHERE created_by = 5;

SELECT a.id, a.exam_id, a.status, e.created_by 
FROM exam_attempts a
JOIN exams e ON e.id = a.exam_id
WHERE e.created_by = 5;


-- 1. ACADEMIC YEARS & SEMESTERS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS academic_years (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    year_label   VARCHAR(20) NOT NULL,
    semester     TINYINT NOT NULL,             -- 1 or 2
    is_current   TINYINT(1) DEFAULT 0,
    start_date   DATE,
    end_date     DATE,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Seed the current academic year immediately
INSERT INTO academic_years (year_label, semester, is_current, start_date, end_date)
VALUES ('2024/2025', 1, 1, '2024-09-01', '2025-01-31');

-- ─────────────────────────────────────────
-- 2. EXTEND COURSES TABLE
-- ─────────────────────────────────────────
ALTER TABLE courses
    ADD COLUMN IF NOT EXISTS credit_hours      TINYINT NOT NULL DEFAULT 3,
    ADD COLUMN IF NOT EXISTS academic_year_id  INT DEFAULT NULL;

ALTER TABLE courses
    ADD CONSTRAINT fk_courses_academic_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL;

-- ─────────────────────────────────────────
-- 3. TIMETABLE
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS timetable (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    course_id        INT NOT NULL,
    lecturer_id      INT NOT NULL,             -- references users(id)
    day_of_week      ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') NOT NULL,
    start_time       TIME NOT NULL,
    end_time         TIME NOT NULL,
    venue            VARCHAR(100),
    academic_year_id INT,
    FOREIGN KEY (course_id)        REFERENCES courses(id)        ON DELETE CASCADE,
    FOREIGN KEY (lecturer_id)      REFERENCES users(id)          ON DELETE CASCADE,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
);

-- ─────────────────────────────────────────
-- 4. ASSIGNMENTS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS assignments (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    course_id        INT NOT NULL,
    lecturer_id      INT NOT NULL,             -- references users(id)
    academic_year_id INT,
    title            VARCHAR(255) NOT NULL,
    description      TEXT,
    total_marks      DECIMAL(5,2) NOT NULL DEFAULT 100,
    weight_in_ca     DECIMAL(5,2) NOT NULL DEFAULT 50.00,  -- % of CA this assignment contributes
    due_date         DATETIME NOT NULL,
    allow_late       TINYINT(1) DEFAULT 0,
    status           ENUM('draft','published','closed') DEFAULT 'draft',
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id)        REFERENCES courses(id)        ON DELETE CASCADE,
    FOREIGN KEY (lecturer_id)      REFERENCES users(id)          ON DELETE CASCADE,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
);

-- ─────────────────────────────────────────
-- 5. ASSIGNMENT SUBMISSIONS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS assignment_submissions (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    assignment_id    INT NOT NULL,
    student_id       INT NOT NULL,             -- references users(id) to match enrollments pattern
    submission_text  TEXT,
    file_path        VARCHAR(500),
    submitted_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_late          TINYINT(1) DEFAULT 0,
    marks_obtained   DECIMAL(5,2) DEFAULT NULL,
    feedback         TEXT,
    marked_by        INT DEFAULT NULL,         -- references users(id)
    marked_at        DATETIME DEFAULT NULL,
    FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id)    REFERENCES users(id)       ON DELETE CASCADE,
    FOREIGN KEY (marked_by)     REFERENCES users(id)       ON DELETE SET NULL
);

-- ─────────────────────────────────────────
-- 6. QUIZZES
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS quizzes (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    course_id        INT NOT NULL,
    lecturer_id      INT NOT NULL,             -- references users(id)
    academic_year_id INT,
    title            VARCHAR(255) NOT NULL,
    instructions     TEXT,
    total_marks      DECIMAL(5,2) NOT NULL DEFAULT 100,
    weight_in_ca     DECIMAL(5,2) NOT NULL DEFAULT 50.00,  -- % of CA this quiz contributes
    duration_minutes INT DEFAULT 30,
    available_from   DATETIME,
    available_until  DATETIME,
    status           ENUM('draft','published','closed') DEFAULT 'draft',
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id)        REFERENCES courses(id)        ON DELETE CASCADE,
    FOREIGN KEY (lecturer_id)      REFERENCES users(id)          ON DELETE CASCADE,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
);

ALTER TABLE quizzes ADD duration INT;
ALTER TABLE quizzes ADD description TEXT;
-- Quiz ↔ Question bank link
CREATE TABLE IF NOT EXISTS quiz_questions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id     INT NOT NULL,
    question_id INT NOT NULL,
    marks       DECIMAL(5,2) DEFAULT 1,
    UNIQUE KEY unique_quiz_question (quiz_id, question_id),
    FOREIGN KEY (quiz_id)     REFERENCES quizzes(id)   ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
);

-- ─────────────────────────────────────────
-- 7. QUIZ ATTEMPTS & ANSWERS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS quiz_attempts (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    quiz_id        INT NOT NULL,
    student_id     INT NOT NULL,               -- references users(id)
    started_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    submitted_at   DATETIME DEFAULT NULL,
    score          DECIMAL(5,2) DEFAULT 0,
    total_marks    DECIMAL(5,2) DEFAULT 0,
    percentage     DECIMAL(5,2) GENERATED ALWAYS AS (
                       CASE WHEN total_marks > 0
                       THEN ROUND((score / total_marks) * 100, 2)
                       ELSE 0 END
                   ) STORED,
    status         ENUM('in_progress','submitted','abandoned') DEFAULT 'in_progress',
    UNIQUE KEY unique_quiz_attempt (quiz_id, student_id),
    FOREIGN KEY (quiz_id)    REFERENCES quizzes(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id)   ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS quiz_answers (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    attempt_id      INT NOT NULL,
    question_id     INT NOT NULL,
    selected_option CHAR(1) DEFAULT NULL,      -- A, B, C, D
    is_correct      TINYINT(1) DEFAULT 0,
    marks_awarded   DECIMAL(5,2) DEFAULT 0,
    FOREIGN KEY (attempt_id)  REFERENCES quiz_attempts(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id)     ON DELETE CASCADE
);

-- ─────────────────────────────────────────
-- 8. ATTENDANCE
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS attendance (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    course_id    INT NOT NULL,
    student_id   INT NOT NULL,                 -- references users(id)
    lecturer_id  INT NOT NULL,                 -- references users(id)
    session_date DATE NOT NULL,
    status       ENUM('present','absent','excused') DEFAULT 'absent',
    remarks      VARCHAR(255) DEFAULT NULL,
    marked_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_attendance (course_id, student_id, session_date),
    FOREIGN KEY (course_id)   REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id)  REFERENCES users(id)   ON DELETE CASCADE,
    FOREIGN KEY (lecturer_id) REFERENCES users(id)   ON DELETE CASCADE
);

-- ─────────────────────────────────────────
-- 9. CA SCORES (auto-calculated)
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS ca_scores (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    student_id       INT NOT NULL,             -- references users(id)
    course_id        INT NOT NULL,
    academic_year_id INT,
    quiz_avg         DECIMAL(5,2) DEFAULT 0,   -- weighted quiz contribution
    assignment_avg   DECIMAL(5,2) DEFAULT 0,   -- weighted assignment contribution
    ca_total         DECIMAL(5,2) DEFAULT 0,   -- final CA out of 100
    last_calculated  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_ca (student_id, course_id, academic_year_id),
    FOREIGN KEY (student_id)       REFERENCES users(id)          ON DELETE CASCADE,
    FOREIGN KEY (course_id)        REFERENCES courses(id)        ON DELETE CASCADE,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
);

-- ─────────────────────────────────────────
-- 10. COURSE RESULTS (CA + Exam → Final)
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS course_results (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    student_id       INT NOT NULL,             -- references users(id)
    course_id        INT NOT NULL,
    academic_year_id INT,
    ca_score         DECIMAL(5,2) DEFAULT 0,   -- out of 100
    exam_score       DECIMAL(5,2) DEFAULT 0,   -- out of 100 (from exam_attempts)
    final_mark       DECIMAL(5,2) DEFAULT 0,   -- (ca_score×0.4) + (exam_score×0.6)
    grade            VARCHAR(5)   DEFAULT NULL, -- A, B+, B, C+, C, D+, D, F
    grade_point      DECIMAL(3,1) DEFAULT NULL, -- 4.0, 3.5, 3.0, 2.5, 2.0, 1.5, 1.0, 0.0
    is_published     TINYINT(1) DEFAULT 0,
    published_at     DATETIME DEFAULT NULL,
    UNIQUE KEY unique_result (student_id, course_id, academic_year_id),
    FOREIGN KEY (student_id)       REFERENCES users(id)          ON DELETE CASCADE,
    FOREIGN KEY (course_id)        REFERENCES courses(id)        ON DELETE CASCADE,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
);

-- ─────────────────────────────────────────
-- 11. GPA / CLASS OF DEGREE RECORDS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gpa_records (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    student_id       INT NOT NULL,             -- references users(id)
    academic_year_id INT NOT NULL,
    total_credits    INT DEFAULT 0,            -- Σ credit_hours for this semester
    total_points     DECIMAL(8,2) DEFAULT 0,   -- Σ(grade_point × credit_hours)
    weighted_avg     DECIMAL(5,2) DEFAULT 0,   -- Σ(final_mark × credit_hours) / Σcredits
    gpa              DECIMAL(4,2) DEFAULT 0,   -- total_points / total_credits
    class_of_degree  ENUM(
                         'First Class',
                         'Second Class Upper',
                         'Second Class Lower',
                         'Third Class',
                         'Pass',
                         'Fail'
                     ) DEFAULT NULL,
    calculated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_gpa (student_id, academic_year_id),
    FOREIGN KEY (student_id)       REFERENCES users(id)          ON DELETE CASCADE,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE
);

-- ─────────────────────────────────────────
-- 12. PORTAL ANNOUNCEMENTS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS portal_announcements (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    posted_by        INT NOT NULL,             -- references users(id)
    posted_by_role   ENUM('admin','lecturer') DEFAULT 'admin',
    course_id        INT DEFAULT NULL,         -- NULL = broadcast to all students
    academic_year_id INT DEFAULT NULL,
    title            VARCHAR(255) NOT NULL,
    body             TEXT NOT NULL,
    is_pinned        TINYINT(1) DEFAULT 0,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (posted_by)        REFERENCES users(id)          ON DELETE CASCADE,
    FOREIGN KEY (course_id)        REFERENCES courses(id)        ON DELETE SET NULL,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL
);
ALTER TABLE assignments ADD file_path VARCHAR(255) NULL;

ALTER TABLE quizzes ADD description TEXT NULL;

show tables;

-- SELECT 
--   TABLE_NAME, COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_KEY
-- FROM INFORMATION_SCHEMA.COLUMNS
-- WHERE TABLE_SCHEMA = 'exam_system'
--   AND TABLE_NAME IN (
--     'attendance','assignments','assignment_submissions',
--     'ca_scores','quizzes','quiz_questions','quiz_attempts',
--     'quiz_answers','courses','course_enrollments','students','users'
--   )
-- ORDER BY TABLE_NAME, ORDINAL_POSITION;

CREATE TABLE login_otp (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    role VARCHAR(20),
    email VARCHAR(255),
    code VARCHAR(10),
    expires_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
ALTER TABLE login_otp ADD table_name VARCHAR(20);

ALTER TABLE students ADD status VARCHAR(20) DEFAULT 'pending';
ALTER TABLE lecturers ADD status VARCHAR(20) DEFAULT 'pending';
 
ALTER TABLE login_otp ADD COLUMN role VARCHAR(20);
ALTER TABLE results ADD course_id INT;



-- Run this once in your exam_system database
-- Adds profile_image to legacy students and lecturers tables
ALTER TABLE students  ADD COLUMN profile_image VARCHAR(255) DEFAULT NULL;
ALTER TABLE lecturers ADD COLUMN profile_image VARCHAR(255) DEFAULT NULL;

DESCRIBE quizzes;
select * from students;


show variables like '%ini%';