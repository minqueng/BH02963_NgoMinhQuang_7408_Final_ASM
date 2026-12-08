# University Learning Management System (LMS)

Web-based Learning Management System built with PHP 8 (PDO), MySQL (8-table 3NF schema), Bootstrap 5, and Chart.js.

## Core Modules
1. **Authentication & RBAC:** Secure registration, bcrypt password verification, CSRF protection, session timeout, and Admin user/role management (`login.php`, `register.php`, `admin/users.php`).
2. **Course Management & Interaction:** Course CRUD, dynamic search by keyword/department/instructor, enrollment management, validated material uploads, and course discussion forums (`student/courses.php`, `instructor/courses.php`, `course_detail.php`).
3. **Assessments, Grading & Analytics:** Timed quizzes with 30-second draft auto-save and automatic submission/grading, assignment file uploads, instructor grading queue, CSV export, automated notifications, and Chart.js KPI dashboards (`instructor/quiz_create.php`, `student/assessment.php`, `instructor/analytics.php`).

## Installation (XAMPP)
1. Copy the `lms` folder into `C:\xampp\htdocs\lms`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, click **Import**, select `sql/lms_university.sql`, and click **Go**.
   *(If the database does not exist yet, opening the application automatically initializes the 8-table schema and default accounts.)*
4. Visit `http://localhost/lms/` in your browser.

## Default Accounts
| Role | Email | Password |
| :--- | :--- | :--- |
| Administrator | `admin@university.edu.vn` | `Admin@123` |
| Instructor | `loan.ntm@university.edu.vn` | `Instructor@123` |
| Student | `quang.nm@university.edu.vn` | `Student@123` |
