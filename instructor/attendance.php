<?php

require_once 'filter_instructor_authentication.php';
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Get instructor email from session
$instructor_email = $_SESSION['user_email'];
$instructor_name = $_SESSION['user_name'];

// Get instructor details from instructors table
$instructor_stmt = $conn->prepare("SELECT * FROM instructors WHERE instructor_email = ?");
$instructor_stmt->bind_param("s", $instructor_email);
$instructor_stmt->execute();
$instructor_result = $instructor_stmt->get_result();
$instructor_data = $instructor_result->fetch_assoc();

$message = '';
$messageType = '';

if (!$instructor_data) {
    $instructor_found = false;
    $instructor_courses = [];
} else {
    $instructor_found = true;
    $instructor_id = $instructor_data['instructor_id'];
    
    // Get courses assigned to this instructor with student counts (optimized)
    $courses_stmt = $conn->prepare("
        SELECT c.*, 
               COUNT(e.enrollment_id) as student_count
        FROM courses c 
        LEFT JOIN enrollment e ON c.course_id = e.course_id 
        WHERE c.instructor_id = ? 
        GROUP BY c.course_id 
        ORDER BY c.course_title
    ");
    $courses_stmt->bind_param("i", $instructor_id);
    $courses_stmt->execute();
    $courses_result = $courses_stmt->get_result();
    
    $instructor_courses = [];
    while ($course = $courses_result->fetch_assoc()) {
        $instructor_courses[] = $course;
    }
}

// Handle attendance submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_attendance') {
    $course_id = $_POST['course_id'];
    $attendance_date = $_POST['attendance_date'];
    $attendance_data = $_POST['attendance'] ?? [];
    
    try {
        // Insert attendance records (table should already exist)
        
        // Delete existing attendance for this date and course
        $delete_stmt = $conn->prepare("DELETE FROM attendance WHERE course_id = ? AND attendance_date = ?");
        $delete_stmt->bind_param("is", $course_id, $attendance_date);
        $delete_stmt->execute();
        
        // Insert new attendance records
        $insert_stmt = $conn->prepare("INSERT INTO attendance (student_id, course_id, attendance_date, status, marked_by) VALUES (?, ?, ?, ?, ?)");
        
        $success_count = 0;
        foreach ($attendance_data as $student_id => $status) {
            $insert_stmt->bind_param("iissi", $student_id, $course_id, $attendance_date, $status, $instructor_id);
            if ($insert_stmt->execute()) {
                $success_count++;
            }
        }
        
        $message = "Attendance marked successfully for {$success_count} students on " . date('F j, Y', strtotime($attendance_date));
        $messageType = 'success';
        
    } catch (Exception $e) {
        $message = "Error marking attendance: " . $e->getMessage();
        $messageType = 'error';
    }
}

// Get enrolled students for selected course
$selected_course_students = [];
$selected_course = null;
$attendance_records = [];

if (isset($_GET['course_id']) && $instructor_found) {
    $course_id = intval($_GET['course_id']);
    
    // Verify this course belongs to the instructor
    $course_check = $conn->prepare("SELECT * FROM courses WHERE course_id = ? AND instructor_id = ?");
    $course_check->bind_param("ii", $course_id, $instructor_id);
    $course_check->execute();
    $selected_course = $course_check->get_result()->fetch_assoc();
    
    if ($selected_course) {
        // Pagination for large student lists
        $students_per_page = 50; // Limit to 50 students per page
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $offset = ($page - 1) * $students_per_page;
        
        // Get total student count for pagination
        $total_students_stmt = $conn->prepare("
            SELECT COUNT(*) as total 
            FROM students s 
            INNER JOIN enrollment e ON s.student_id = e.student_id 
            WHERE e.course_id = ?
        ");
        $total_students_stmt->bind_param("i", $course_id);
        $total_students_stmt->execute();
        $total_students = $total_students_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = ceil($total_students / $students_per_page);
        
        // Get enrolled students with pagination
        $students_stmt = $conn->prepare("
            SELECT s.*, e.enrollment_id 
            FROM students s 
            INNER JOIN enrollment e ON s.student_id = e.student_id 
            WHERE e.course_id = ? 
            ORDER BY s.student_name
            LIMIT ? OFFSET ?
        ");
        $students_stmt->bind_param("iii", $course_id, $students_per_page, $offset);
        $students_stmt->execute();
        $students_result = $students_stmt->get_result();
        
        while ($student = $students_result->fetch_assoc()) {
            $selected_course_students[] = $student;
        }
        
        // Get existing attendance for selected date (optimized)
        $selected_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
        $attendance_stmt = $conn->prepare("
            SELECT student_id, status 
            FROM attendance 
            WHERE course_id = ? AND attendance_date = ?
        ");
        $attendance_stmt->bind_param("is", $course_id, $selected_date);
        $attendance_stmt->execute();
        $attendance_result = $attendance_stmt->get_result();
        
        while ($record = $attendance_result->fetch_assoc()) {
            $attendance_records[$record['student_id']] = $record['status'];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Management - Instructor Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f6f8;
            color: #333;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Navigation */
        .nav-section {
            margin-bottom: 20px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 20px;
            background: white;
            color: #667eea;
            text-decoration: none;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            font-weight: 600;
            border: 2px solid #667eea;
        }

        .back-btn:hover {
            background: #667eea;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.3);
        }

        /* Hero Section */
        .hero-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { transform: rotate(0deg); }
            50% { transform: rotate(180deg); }
        }

        .hero-title {
            font-size: 2.8rem;
            margin-bottom: 10px;
            font-weight: 700;
            position: relative;
            z-index: 2;
        }

        .hero-subtitle {
            font-size: 1.3rem;
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }

        .hero-date {
            font-size: 1rem;
            margin-top: 10px;
            opacity: 0.8;
            position: relative;
            z-index: 2;
        }

        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideIn 0.3s ease-out;
        }

        .alert.success {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert.error {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Course Selection */
        .course-selection {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }

        .section-title {
            font-size: 1.8rem;
            margin-bottom: 25px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .course-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }

        .course-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 25px;
            transition: all 0.3s ease;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            position: relative;
            overflow: hidden;
        }

        .course-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .course-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
            border-color: #667eea;
        }

        .course-card:hover::before {
            transform: scaleX(1);
        }

        .course-card.selected {
            border-color: #667eea;
            background: linear-gradient(135deg, #e8f0fe, #f3f4ff);
        }

        .course-card.selected::before {
            transform: scaleX(1);
        }

        .course-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 10px;
        }

        .course-details {
            color: #666;
            font-size: 0.95rem;
            margin-bottom: 15px;
        }

        .course-stats {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.9rem;
        }

        .enrolled-count {
            background: #667eea;
            color: white;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        /* Attendance Section */
        .attendance-section {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }

        .attendance-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 20px;
        }

        .attendance-date {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .attendance-date input[type="date"] {
            padding: 10px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            background: #f8f9fa;
            transition: all 0.3s ease;
        }

        .attendance-date input[type="date"]:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .quick-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .quick-btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .quick-btn.all-present {
            background: #28a745;
            color: white;
        }

        .quick-btn.all-absent {
            background: #dc3545;
            color: white;
        }

        .quick-btn.reset {
            background: #6c757d;
            color: white;
        }

        .quick-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        /* Student List */
        .students-list {
            display: grid;
            gap: 15px;
        }

        .student-card {
            background: #f8f9fa;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 20px;
            transition: all 0.3s ease;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .student-card:hover {
            border-color: #667eea;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .student-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .student-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: white;
            font-weight: 600;
        }

        .student-details h4 {
            font-size: 1.1rem;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .student-details p {
            color: #666;
            font-size: 0.9rem;
            margin: 0;
        }

        .attendance-controls {
            display: flex;
            gap: 10px;
        }

        .attendance-btn {
            padding: 8px 16px;
            border: 2px solid;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: transparent;
        }

        .attendance-btn.present {
            border-color: #28a745;
            color: #28a745;
        }

        .attendance-btn.present.active,
        .attendance-btn.present:hover {
            background: #28a745;
            color: white;
        }

        .attendance-btn.absent {
            border-color: #dc3545;
            color: #dc3545;
        }

        .attendance-btn.absent.active,
        .attendance-btn.absent:hover {
            background: #dc3545;
            color: white;
        }

        .attendance-btn.late {
            border-color: #ffc107;
            color: #ffc107;
        }

        .attendance-btn.late.active,
        .attendance-btn.late:hover {
            background: #ffc107;
            color: #212529;
        }

        .submit-section {
            margin-top: 30px;
            text-align: center;
            padding-top: 20px;
            border-top: 2px solid #e9ecef;
        }

        /* Pagination Styles */
        .pagination-section {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .pagination-info {
            color: #666;
            font-size: 0.9rem;
        }

        .pagination-controls {
            display: flex;
            gap: 5px;
            align-items: center;
        }

        .page-btn {
            padding: 8px 12px;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            color: #667eea;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            background: white;
        }

        .page-btn:hover {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .page-btn.active {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .submit-btn {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            border: none;
            padding: 15px 40px;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(40, 167, 69, 0.3);
        }

        .submit-btn:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .no-students {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }

        .no-students i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 20px;
            display: block;
        }

        .instructor-not-found {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            border: 1px solid #ffeaa7;
            border-radius: 15px;
            padding: 40px;
            margin-bottom: 40px;
            text-align: center;
        }

        .instructor-not-found i {
            font-size: 3rem;
            color: #f39c12;
            margin-bottom: 20px;
            display: block;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 15px;
            }

            .hero-title {
                font-size: 2.2rem;
            }

            .hero-subtitle {
                font-size: 1.1rem;
            }

            .course-grid {
                grid-template-columns: 1fr;
            }

            .attendance-header {
                flex-direction: column;
                align-items: stretch;
            }

            .student-card {
                flex-direction: column;
                align-items: stretch;
                gap: 15px;
            }

            .student-info {
                justify-content: center;
            }

            .attendance-controls {
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .hero-section {
                padding: 25px 20px;
            }

            .hero-title {
                font-size: 1.8rem;
            }

            .course-selection,
            .attendance-section {
                padding: 20px;
            }

            .attendance-controls {
                flex-direction: column;
            }

            .attendance-btn {
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="nav-section">
            <a href="dashboard.php" class="back-btn">
                <i class="fas fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div>

        <div class="hero-section">
            <h1 class="hero-title"><i class="fas fa-clipboard-check"></i> Attendance Management</h1>
            <p class="hero-subtitle">Mark and manage student attendance for your courses</p>
            <p class="hero-date"><i class="fas fa-calendar-alt"></i> <?php echo date('l, F j, Y'); ?></p>
        </div>

        <?php if ($message): ?>
            <div class="alert <?php echo $messageType; ?>">
                <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if (!$instructor_found): ?>
            <div class="instructor-not-found">
                <i class="fas fa-exclamation-triangle"></i>
                <h3>Instructor Profile Not Found</h3>
                <p>Your email is not yet linked to an instructor profile in the system. Please contact the administrator.</p>
            </div>
        <?php elseif (empty($instructor_courses)): ?>
            <div class="course-selection">
                <h2 class="section-title">
                    <i class="fas fa-info-circle"></i>
                    No Courses Assigned
                </h2>
                <div class="no-students">
                    <i class="fas fa-book-open"></i>
                    <h3>No Courses Available</h3>
                    <p>You don't have any courses assigned to you yet. Please contact your administrator for course assignments.</p>
                </div>
            </div>
        <?php else: ?>
            <!-- Course Selection -->
            <div class="course-selection">
                <h2 class="section-title">
                    <i class="fas fa-book"></i>
                    Select Course for Attendance
                </h2>
                
                <div class="course-grid">
                    <?php foreach ($instructor_courses as $course): ?>
                        <a href="attendance.php?course_id=<?php echo $course['course_id']; ?>" 
                           class="course-card <?php echo ($selected_course && $selected_course['course_id'] == $course['course_id']) ? 'selected' : ''; ?>">
                            <div class="course-title"><?php echo htmlspecialchars($course['course_title']); ?></div>
                            <div class="course-details">
                                ID: <?php echo $course['course_id']; ?> | 
                                Credit Hours: <?php echo $course['credit_hours']; ?>
                            </div>
                            <div class="course-stats">
                                <span>Click to mark attendance</span>
                                <span class="enrolled-count"><?php echo $course['student_count']; ?> students</span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if ($selected_course): ?>
                <!-- Attendance Marking Section -->
                <div class="attendance-section">
                    <div class="attendance-header">
                        <h2 class="section-title">
                            <i class="fas fa-users"></i>
                            Mark Attendance - <?php echo htmlspecialchars($selected_course['course_title']); ?>
                        </h2>
                        
                        <div class="attendance-date">
                            <label for="attendanceDate"><i class="fas fa-calendar"></i> Date:</label>
                            <input type="date" id="attendanceDate" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div class="quick-actions">
                            <button type="button" class="quick-btn all-present" onclick="markAllAs('present')">
                                <i class="fas fa-check"></i> All Present
                            </button>
                            <button type="button" class="quick-btn all-absent" onclick="markAllAs('absent')">
                                <i class="fas fa-times"></i> All Absent
                            </button>
                            <button type="button" class="quick-btn reset" onclick="resetAttendance()">
                                <i class="fas fa-undo"></i> Reset
                            </button>
                        </div>
                    </div>

                    <?php if (empty($selected_course_students)): ?>
                        <div class="no-students">
                            <i class="fas fa-user-slash"></i>
                            <h3>No Enrolled Students</h3>
                            <p>There are no students enrolled in this course yet.</p>
                        </div>
                    <?php else: ?>
                        <form method="POST" id="attendanceForm">
                            <input type="hidden" name="action" value="mark_attendance">
                            <input type="hidden" name="course_id" value="<?php echo $selected_course['course_id']; ?>">
                            <input type="hidden" name="attendance_date" id="hiddenDate" value="<?php echo date('Y-m-d'); ?>">
                            
                            <div class="students-list">
                                <?php foreach ($selected_course_students as $student): ?>
                                    <?php
                                    $current_status = $attendance_records[$student['student_id']] ?? '';
                                    $initials = strtoupper(substr($student['student_name'], 0, 2));
                                    ?>
                                    <div class="student-card">
                                        <div class="student-info">
                                            <div class="student-avatar"><?php echo $initials; ?></div>
                                            <div class="student-details">
                                                <h4><?php echo htmlspecialchars($student['student_name']); ?></h4>
                                                <p>Roll No: <?php echo htmlspecialchars($student['student_roll_no']); ?> | 
                                                   Session: <?php echo htmlspecialchars($student['student_session']); ?> | 
                                                   Semester: <?php echo htmlspecialchars($student['student_semester']); ?></p>
                                            </div>
                                        </div>
                                        
                                        <div class="attendance-controls">
                                            <button type="button" 
                                                    class="attendance-btn present <?php echo $current_status === 'present' ? 'active' : ''; ?>"
                                                    onclick="markAttendance(<?php echo $student['student_id']; ?>, 'present', this)">
                                                <i class="fas fa-check"></i> Present
                                            </button>
                                            <button type="button" 
                                                    class="attendance-btn absent <?php echo $current_status === 'absent' ? 'active' : ''; ?>"
                                                    onclick="markAttendance(<?php echo $student['student_id']; ?>, 'absent', this)">
                                                <i class="fas fa-times"></i> Absent
                                            </button>
                                            <button type="button" 
                                                    class="attendance-btn late <?php echo $current_status === 'late' ? 'active' : ''; ?>"
                                                    onclick="markAttendance(<?php echo $student['student_id']; ?>, 'late', this)">
                                                <i class="fas fa-clock"></i> Late
                                            </button>
                                        </div>
                                        
                                        <input type="hidden" name="attendance[<?php echo $student['student_id']; ?>]" 
                                               value="<?php echo $current_status; ?>" 
                                               id="attendance_<?php echo $student['student_id']; ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <!-- Pagination Controls -->
                            <?php if (isset($total_pages) && $total_pages > 1): ?>
                                <div class="pagination-section">
                                    <div class="pagination-info">
                                        Showing <?php echo min($offset + 1, $total_students); ?>-<?php echo min($offset + $students_per_page, $total_students); ?> of <?php echo $total_students; ?> students
                                    </div>
                                    <div class="pagination-controls">
                                        <?php if ($page > 1): ?>
                                            <a href="attendance.php?course_id=<?php echo $course_id; ?>&page=<?php echo $page - 1; ?>" class="page-btn">
                                                <i class="fas fa-chevron-left"></i> Previous
                                            </a>
                                        <?php endif; ?>
                                        
                                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                            <a href="attendance.php?course_id=<?php echo $course_id; ?>&page=<?php echo $i; ?>" 
                                               class="page-btn <?php echo $i == $page ? 'active' : ''; ?>">
                                                <?php echo $i; ?>
                                            </a>
                                        <?php endfor; ?>
                                        
                                        <?php if ($page < $total_pages): ?>
                                            <a href="attendance.php?course_id=<?php echo $course_id; ?>&page=<?php echo $page + 1; ?>" class="page-btn">
                                                Next <i class="fas fa-chevron-right"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <div class="submit-section">
                                <button type="submit" class="submit-btn" id="submitBtn">
                                    <i class="fas fa-save"></i>
                                    Save Attendance
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script>
        function markAttendance(studentId, status, button) {
            // Remove active class from all buttons in this row
            const row = button.closest('.student-card');
            const buttons = row.querySelectorAll('.attendance-btn');
            buttons.forEach(btn => btn.classList.remove('active'));
            
            // Add active class to clicked button
            button.classList.add('active');
            
            // Update hidden input
            const hiddenInput = document.getElementById('attendance_' + studentId);
            hiddenInput.value = status;
            
            updateSubmitButton();
        }

        function markAllAs(status) {
            const students = document.querySelectorAll('.student-card');
            students.forEach(studentCard => {
                const buttons = studentCard.querySelectorAll('.attendance-btn');
                buttons.forEach(btn => btn.classList.remove('active'));
                
                const targetButton = studentCard.querySelector('.attendance-btn.' + status);
                if (targetButton) {
                    targetButton.classList.add('active');
                }
                
                const hiddenInput = studentCard.querySelector('input[type="hidden"][name^="attendance"]');
                if (hiddenInput) {
                    hiddenInput.value = status;
                }
            });
            
            updateSubmitButton();
        }

        function resetAttendance() {
            const students = document.querySelectorAll('.student-card');
            students.forEach(studentCard => {
                const buttons = studentCard.querySelectorAll('.attendance-btn');
                buttons.forEach(btn => btn.classList.remove('active'));
                
                const hiddenInput = studentCard.querySelector('input[type="hidden"][name^="attendance"]');
                if (hiddenInput) {
                    hiddenInput.value = '';
                }
            });
            
            updateSubmitButton();
        }

        function updateSubmitButton() {
            const hiddenInputs = document.querySelectorAll('input[type="hidden"][name^="attendance"]');
            let markedCount = 0;
            
            hiddenInputs.forEach(input => {
                // Only count inputs with valid attendance status values
                if (input.value && (input.value === 'present' || input.value === 'absent' || input.value === 'late')) {
                    markedCount++;
                }
            });
            
            const submitBtn = document.getElementById('submitBtn');
            if (markedCount > 0) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = `<i class="fas fa-save"></i> Save Attendance (${markedCount} students)`;
            } else {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-save"></i> Save Attendance';
            }
        }

        // Update hidden date when date input changes
        document.getElementById('attendanceDate').addEventListener('change', function() {
            document.getElementById('hiddenDate').value = this.value;
        });

        // Initialize submit button state
        document.addEventListener('DOMContentLoaded', function() {
            updateSubmitButton();
        });

        // Form submission confirmation
        document.getElementById('attendanceForm')?.addEventListener('submit', function(e) {
            const hiddenInputs = document.querySelectorAll('input[type="hidden"][name^="attendance"]');
            let markedCount = 0;
            
            hiddenInputs.forEach(input => {
                // Only count inputs with valid attendance status values
                if (input.value && (input.value === 'present' || input.value === 'absent' || input.value === 'late')) {
                    markedCount++;
                }
            });
            
            if (markedCount === 0) {
                e.preventDefault();
                alert('Please mark attendance for at least one student.');
                return false;
            }
            
            const date = document.getElementById('attendanceDate').value;
            const formattedDate = new Date(date).toLocaleDateString();
            
            if (!confirm(`Are you sure you want to save attendance for ${markedCount} students on ${formattedDate}?`)) {
                e.preventDefault();
                return false;
            }
        });
    </script>
</body>
</html>
