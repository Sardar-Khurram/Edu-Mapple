<?php
require_once 'filter_admin_authentication.php';
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Initialize variables
$success_message = '';
$error_message = '';
$field_errors = [];

// Get pre-selected course ID from URL if provided
$preselected_course_id = isset($_GET['course_id']) ? intval($_GET['course_id']) : null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'enroll_individual':
                // Individual enrollment
                $student_id = trim($_POST['student_id']);
                $course_id = trim($_POST['course_id']);
                
                // Validation
                if (empty($student_id)) {
                    $field_errors['student_id'] = 'Please select a student';
                }
                if (empty($course_id)) {
                    $field_errors['course_id'] = 'Please select a course';
                }
                
                if (empty($field_errors)) {
                    // Check if student and course exist
                    $student_check = $conn->prepare("SELECT student_id FROM students WHERE student_id = ?");
                    $student_check->bind_param("i", $student_id);
                    $student_check->execute();
                    if ($student_check->get_result()->num_rows === 0) {
                        $field_errors['student_id'] = 'Selected student does not exist';
                    }
                    
                    $course_check = $conn->prepare("SELECT course_id FROM courses WHERE course_id = ?");
                    $course_check->bind_param("i", $course_id);
                    $course_check->execute();
                    if ($course_check->get_result()->num_rows === 0) {
                        $field_errors['course_id'] = 'Selected course does not exist';
                    }
                    
                    if (empty($field_errors)) {
                        // Check if already enrolled
                        $duplicate_check = $conn->prepare("SELECT enrollment_id FROM enrollment WHERE student_id = ? AND course_id = ?");
                        $duplicate_check->bind_param("ii", $student_id, $course_id);
                        $duplicate_check->execute();
                        
                        if ($duplicate_check->get_result()->num_rows > 0) {
                            $error_message = 'Student is already enrolled in this course!';
                        } else {
                            // Insert enrollment
                            $stmt = $conn->prepare("INSERT INTO enrollment (student_id, course_id) VALUES (?, ?)");
                            $stmt->bind_param("ii", $student_id, $course_id);
                            
                            if ($stmt->execute()) {
                                $success_message = 'Student enrolled successfully!';
                            } else {
                                $error_message = 'Error enrolling student: ' . $conn->error;
                            }
                        }
                    }
                }
                break;
                
            case 'enroll_batch':
                // Batch enrollment
                $session = trim($_POST['batch_session']);
                $semester = trim($_POST['batch_semester']);
                $course_id = trim($_POST['batch_course_id']);
                
                // Validation
                if (empty($session)) {
                    $field_errors['batch_session'] = 'Please enter session';
                }
                if (empty($semester)) {
                    $field_errors['batch_semester'] = 'Please enter semester';
                }
                if (empty($course_id)) {
                    $field_errors['batch_course_id'] = 'Please select a course';
                }
                
                if (empty($field_errors)) {
                    // Get students from the batch
                    $students_query = $conn->prepare("SELECT student_id, student_name FROM students WHERE student_session = ? AND student_semester = ?");
                    $students_query->bind_param("ss", $session, $semester);
                    $students_query->execute();
                    $students_result = $students_query->get_result();
                    
                    if ($students_result->num_rows === 0) {
                        $error_message = 'No students found for the specified session and semester';
                    } else {
                        $enrolled_count = 0;
                        $already_enrolled = 0;
                        $errors = 0;
                        
                        while ($student = $students_result->fetch_assoc()) {
                            // Check if already enrolled
                            $duplicate_check = $conn->prepare("SELECT enrollment_id FROM enrollment WHERE student_id = ? AND course_id = ?");
                            $duplicate_check->bind_param("ii", $student['student_id'], $course_id);
                            $duplicate_check->execute();
                            
                            if ($duplicate_check->get_result()->num_rows === 0) {
                                // Not enrolled, so enroll
                                $stmt = $conn->prepare("INSERT INTO enrollment (student_id, course_id) VALUES (?, ?)");
                                $stmt->bind_param("ii", $student['student_id'], $course_id);
                                
                                if ($stmt->execute()) {
                                    $enrolled_count++;
                                } else {
                                    $errors++;
                                }
                            } else {
                                $already_enrolled++;
                            }
                        }
                        
                        $success_message = "Batch enrollment completed! Enrolled: $enrolled_count students";
                        if ($already_enrolled > 0) {
                            $success_message .= ", Already enrolled: $already_enrolled students";
                        }
                        if ($errors > 0) {
                            $success_message .= ", Errors: $errors students";
                        }
                    }
                }
                break;
                
            case 'unenroll':
                // Unenroll student
                $enrollment_id = intval($_POST['enrollment_id']);
                
                $stmt = $conn->prepare("DELETE FROM enrollment WHERE enrollment_id = ?");
                $stmt->bind_param("i", $enrollment_id);
                
                if ($stmt->execute()) {
                    $success_message = 'Student unenrolled successfully!';
                } else {
                    $error_message = 'Error unenrolling student: ' . $conn->error;
                }
                break;
        }
    }
}

// Fetch data for dropdowns and display
try {
    // Get all students for dropdown
    $students = $conn->query("SELECT student_id, student_name, student_roll_no, student_session, student_semester FROM students ORDER BY student_name");
    
    // Get all courses for dropdown
    $courses = $conn->query("SELECT c.course_id, c.course_title, c.credit_hours, i.instructor_name 
                            FROM courses c 
                            LEFT JOIN instructors i ON c.instructor_id = i.instructor_id 
                            ORDER BY c.course_title");
    
    // Get all courses with enrollment count for mini cards
    $courses_with_count = $conn->query("
        SELECT 
            c.course_id, 
            c.course_title, 
            c.credit_hours,
            i.instructor_name,
            COUNT(e.enrollment_id) as enrolled_count
        FROM courses c 
        LEFT JOIN instructors i ON c.instructor_id = i.instructor_id 
        LEFT JOIN enrollment e ON c.course_id = e.course_id 
        GROUP BY c.course_id, c.course_title, c.credit_hours, i.instructor_name
        ORDER BY c.course_title
    ");
    
    // Get unique sessions and semesters for batch enrollment
    $sessions = $conn->query("SELECT DISTINCT student_session FROM students ORDER BY student_session DESC");
    $semesters = $conn->query("SELECT DISTINCT student_semester FROM students ORDER BY student_semester");
    
} catch (Exception $e) {
    $error_message = "Error fetching data: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Enrollment Management</title>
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
            line-height: 1.6;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
            min-height: 100vh;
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

        /* Header */
        .page-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);;
            color:rgb(255, 255, 255);
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .page-header h1 {
            font-size: 2.2rem;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            /* color: #2c3e50; */
        }

        .page-header p {
            font-size: 1.1rem;
            /* color: #666; */
        }

        /* Messages */
        .message {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 500;
            position: relative;
            animation: slideIn 0.3s ease-out;
        }

        .success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert-close {
            position: absolute;
            top: 10px;
            right: 15px;
            background: none;
            border: none;
            font-size: 18px;
            cursor: pointer;
            color: inherit;
            opacity: 0.7;
            transition: opacity 0.3s ease;
        }

        .alert-close:hover {
            opacity: 1;
        }

        .alert-progress {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 3px;
            background: rgba(0, 0, 0, 0.2);
            border-radius: 0 0 10px 10px;
            animation: progressBar 5s linear forwards;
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

        @keyframes slideOut {
            from {
                opacity: 1;
                transform: translateY(0);
            }
            to {
                opacity: 0;
                transform: translateY(-20px);
            }
        }

        @keyframes progressBar {
            from {
                width: 100%;
            }
            to {
                width: 0%;
            }
        }

        /* Form Sections */
        .form-section {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }

        .form-title {
            font-size: 1.5rem;
            margin-bottom: 20px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 15px;
            border-bottom: 2px solid #eee;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
        }

        .form-group select,
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-group select:focus,
        .form-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .error-text {
            color: #dc3545;
            font-size: 0.9rem;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: 500;
            background: #f8d7da;
            padding: 8px 12px;
            border-radius: 6px;
            border: 1px solid #f5c6cb;
        }

        .form-group.error select,
        .form-group.error input {
            border-color: #dc3545;
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1);
        }

        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-danger {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            color: white;
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(231, 76, 60, 0.3);
        }

        /* Course Cards */
        .courses-section {
            margin-top: 40px;
        }

        .section-title {
            font-size: 1.8rem;
            margin-bottom: 25px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .courses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .course-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            cursor: pointer;
            overflow: hidden;
        }

        .course-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .course-card-header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px;
            position: relative;
        }

        .course-card-header h3 {
            margin-bottom: 5px;
            font-size: 1.2rem;
        }

        .course-card-header .instructor {
            opacity: 0.9;
            font-size: 0.9rem;
        }

        .enrollment-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: rgba(255, 255, 255, 0.2);
            padding: 5px 12px;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .course-card-body {
            padding: 20px;
        }

        .course-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .credit-hours {
            background: #e8f2ff;
            color: #667eea;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .enrollment-count {
            color: #666;
            font-size: 0.9rem;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            animation: fadeIn 0.3s ease;
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 15px;
            width: 90%;
            max-width: 800px;
            max-height: 80vh;
            overflow-y: auto;
            animation: slideIn 0.3s ease;
        }

        .modal-header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px 30px;
            border-radius: 15px 15px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h2 {
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .close {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 5px;
            border-radius: 50%;
            transition: all 0.3s ease;
        }

        .close:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .modal-body {
            padding: 30px;
        }

        .enrolled-students {
            max-height: 400px;
            overflow-y: auto;
        }

        .student-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }

        .student-item:hover {
            background: #e9ecef;
        }

        .student-info h4 {
            margin: 0 0 5px 0;
            color: #2c3e50;
        }

        .student-info p {
            margin: 0;
            color: #666;
            font-size: 0.9rem;
        }

        .no-students {
            text-align: center;
            padding: 40px;
            color: #999;
        }

        .no-students i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: #ddd;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideIn {
            from { 
                opacity: 0;
                transform: translateY(-50px);
            }
            to { 
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .courses-grid {
                grid-template-columns: 1fr;
            }
            
            .page-header h1 {
                font-size: 1.8rem;
            }
            
            .modal-content {
                width: 95%;
                margin: 10% auto;
            }
        }
    </style>
</head>
<body>
    <div class="container">

        <!-- Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-user-plus"></i>
                Student Enrollment Management
            </h1>
            <p>Enroll students individually or by batch into courses</p>
        </div>

        <!-- Messages -->
        <?php if ($success_message): ?>
            <div class="message success" id="successAlert">
                <button class="alert-close" onclick="closeAlert('successAlert')">&times;</button>
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success_message); ?>
                <div class="alert-progress"></div>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="message error" id="errorAlert">
                <button class="alert-close" onclick="closeAlert('errorAlert')">&times;</button>
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error_message); ?>
                <div class="alert-progress"></div>
            </div>
        <?php endif; ?>

        <!-- Enrollment Forms -->
        <div class="form-grid">
            <!-- Individual Enrollment -->
            <div class="form-section">
                <h2 class="form-title">
                    <i class="fas fa-user"></i>
                    Individual Enrollment
                </h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="enroll_individual">
                    
                    <div class="form-group <?php echo isset($field_errors['student_id']) ? 'error' : ''; ?>">
                        <label for="student_id">Select Student:</label>
                        <select name="student_id" id="student_id">
                            <option value="">Choose a student...</option>
                            <?php if (isset($students)): ?>
                                <?php while ($student = $students->fetch_assoc()): ?>
                                    <option value="<?php echo $student['student_id']; ?>" 
                                            <?php echo (isset($_POST['student_id']) && $_POST['student_id'] == $student['student_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($student['student_name']); ?> 
                                        (<?php echo htmlspecialchars($student['student_roll_no']); ?>) - 
                                        Session: <?php echo htmlspecialchars($student['student_session']); ?>, 
                                        Semester: <?php echo htmlspecialchars($student['student_semester']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                        <?php if (isset($field_errors['student_id'])): ?>
                            <div class="error-text">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo $field_errors['student_id']; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group <?php echo isset($field_errors['course_id']) ? 'error' : ''; ?>">
                        <label for="course_id">Select Course:</label>
                        <select name="course_id" id="course_id">
                            <option value="">Choose a course...</option>
                            <?php if (isset($courses)): ?>
                                <?php 
                                $courses->data_seek(0);
                                while ($course = $courses->fetch_assoc()): 
                                ?>
                                    <option value="<?php echo $course['course_id']; ?>" 
                                            <?php 
                                            $selected = false;
                                            if (isset($_POST['course_id']) && $_POST['course_id'] == $course['course_id']) {
                                                $selected = true;
                                            } elseif (!isset($_POST['course_id']) && $preselected_course_id == $course['course_id']) {
                                                $selected = true;
                                            }
                                            echo $selected ? 'selected' : ''; 
                                            ?>>
                                        <?php echo htmlspecialchars($course['course_title']); ?> 
                                        (<?php echo $course['credit_hours']; ?> Credits) - 
                                        Instructor: <?php echo htmlspecialchars($course['instructor_name'] ?? 'Not Assigned'); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                        <?php if (isset($field_errors['course_id'])): ?>
                            <div class="error-text">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo $field_errors['course_id']; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-plus"></i>
                        Enroll Student
                    </button>
                </form>
            </div>

            <!-- Batch Enrollment -->
            <div class="form-section">
                <h2 class="form-title">
                    <i class="fas fa-users"></i>
                    Batch Enrollment
                </h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="enroll_batch">
                    
                    <div class="form-group <?php echo isset($field_errors['batch_session']) ? 'error' : ''; ?>">
                        <label for="batch_session">Session:</label>
                        <select name="batch_session" id="batch_session">
                            <option value="">Choose session...</option>
                            <?php if (isset($sessions)): ?>
                                <?php while ($session = $sessions->fetch_assoc()): ?>
                                    <option value="<?php echo $session['student_session']; ?>" 
                                            <?php echo (isset($_POST['batch_session']) && $_POST['batch_session'] == $session['student_session']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($session['student_session']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                        <?php if (isset($field_errors['batch_session'])): ?>
                            <div class="error-text">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo $field_errors['batch_session']; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group <?php echo isset($field_errors['batch_semester']) ? 'error' : ''; ?>">
                        <label for="batch_semester">Semester:</label>
                        <select name="batch_semester" id="batch_semester">
                            <option value="">Choose semester...</option>
                            <?php if (isset($semesters)): ?>
                                <?php while ($semester = $semesters->fetch_assoc()): ?>
                                    <option value="<?php echo $semester['student_semester']; ?>" 
                                            <?php echo (isset($_POST['batch_semester']) && $_POST['batch_semester'] == $semester['student_semester']) ? 'selected' : ''; ?>>
                                        Semester <?php echo htmlspecialchars($semester['student_semester']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                        <?php if (isset($field_errors['batch_semester'])): ?>
                            <div class="error-text">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo $field_errors['batch_semester']; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group <?php echo isset($field_errors['batch_course_id']) ? 'error' : ''; ?>">
                        <label for="batch_course_id">Select Course:</label>
                        <select name="batch_course_id" id="batch_course_id">
                            <option value="">Choose a course...</option>
                            <?php if (isset($courses)): ?>
                                <?php 
                                $courses->data_seek(0);
                                while ($course = $courses->fetch_assoc()): 
                                ?>
                                    <option value="<?php echo $course['course_id']; ?>" 
                                            <?php 
                                            $selected = false;
                                            if (isset($_POST['batch_course_id']) && $_POST['batch_course_id'] == $course['course_id']) {
                                                $selected = true;
                                            } elseif (!isset($_POST['batch_course_id']) && $preselected_course_id == $course['course_id']) {
                                                $selected = true;
                                            }
                                            echo $selected ? 'selected' : ''; 
                                            ?>>
                                        <?php echo htmlspecialchars($course['course_title']); ?> 
                                        (<?php echo $course['credit_hours']; ?> Credits)
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                        <?php if (isset($field_errors['batch_course_id'])): ?>
                            <div class="error-text">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo $field_errors['batch_course_id']; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-users"></i>
                        Enroll Batch
                    </button>
                </form>
            </div>
        </div>

        <!-- Courses Section -->
        <div class="courses-section">
            <h2 class="section-title">
                <i class="fas fa-book"></i>
                Courses & Enrollments
            </h2>
            <div class="courses-grid">
                <?php if (isset($courses_with_count) && $courses_with_count->num_rows > 0): ?>
                    <?php while ($course = $courses_with_count->fetch_assoc()): ?>
                        <div class="course-card" onclick="showEnrolledStudents(<?php echo $course['course_id']; ?>, '<?php echo addslashes($course['course_title']); ?>')">
                            <div class="course-card-header">
                                <h3><?php echo htmlspecialchars($course['course_title']); ?></h3>
                                <p class="instructor">
                                    <i class="fas fa-user-tie"></i>
                                    <?php echo htmlspecialchars($course['instructor_name'] ?? 'No Instructor Assigned'); ?>
                                </p>
                                <!-- <div class="enrollment-badge">
                                    <?php echo $course['enrolled_count']; ?> enrolled
                                </div> -->
                            </div>
                            <div class="course-card-body">
                                <div class="course-info">
                                    <span class="credit-hours">
                                        <i class="fas fa-clock"></i>
                                        <?php echo $course['credit_hours']; ?> Credits
                                    </span>
                                    <span class="enrollment-count">
                                        <i class="fas fa-users"></i>
                                        <?php echo $course['enrolled_count']; ?> students
                                    </span>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="no-students">
                        <i class="fas fa-book"></i>
                        <p>No courses found</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal for showing enrolled students -->
    <div id="enrollmentModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">
                    <i class="fas fa-users"></i>
                    Enrolled Students
                </h2>
                <button class="close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="enrolledStudentsList" class="enrolled-students">
                    <!-- Students will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script>
        // Show enrolled students modal
        function showEnrolledStudents(courseId, courseTitle) {
            console.log('Showing enrolled students for course ID:', courseId, 'Title:', courseTitle);
            document.getElementById('modalTitle').innerHTML = `<i class="fas fa-users"></i> Students Enrolled in: ${courseTitle}`;
            document.getElementById('enrollmentModal').style.display = 'block';
            
            // Show loading
            document.getElementById('enrolledStudentsList').innerHTML = '<div style="text-align: center; padding: 40px;"><i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: #667eea;"></i><p>Loading students...</p></div>';
            
            // Fetch enrolled students
            console.log('Fetching students from:', `get_enrolled_students.php?course_id=${courseId}`);
            fetch(`get_enrolled_students.php?course_id=${courseId}`)
                .then(response => {
                    console.log('Response status:', response.status);
                    if (!response.ok) {
                        return response.text().then(text => {
                            throw new Error(`HTTP ${response.status}: ${text}`);
                        });
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Received data:', data);
                    let html = '';
                    if (data.length > 0) {
                        data.forEach(student => {
                            html += `
                                <div class="student-item">
                                    <div class="student-info">
                                        <h4>${student.student_name}</h4>
                                        <p>Roll: ${student.student_roll_no} | Session: ${student.student_session} | Semester: ${student.student_semester}</p>
                                    </div>
                                    <button class="btn btn-danger" onclick="unenrollStudent(${student.enrollment_id}, '${student.student_name}')">
                                        <i class="fas fa-user-minus"></i>
                                        Unenroll
                                    </button>
                                </div>
                            `;
                        });
                    } else {
                        html = `
                            <div class="no-students">
                                <i class="fas fa-user-graduate"></i>
                                <p>No students enrolled in this course</p>
                            </div>
                        `;
                    }
                    document.getElementById('enrolledStudentsList').innerHTML = html;
                })
                .catch(error => {
                    console.error('Error fetching students:', error);
                    document.getElementById('enrolledStudentsList').innerHTML = `
                        <div class="no-students">
                            <i class="fas fa-exclamation-triangle"></i>
                            <p>Error loading students. Check console for details.</p>
                        </div>
                    `;
                });
        }

        // Close modal
        function closeModal() {
            document.getElementById('enrollmentModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('enrollmentModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }

        // Unenroll student
        function unenrollStudent(enrollmentId, studentName) {
            if (confirm(`Are you sure you want to unenroll ${studentName} from this course?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="unenroll">
                    <input type="hidden" name="enrollment_id" value="${enrollmentId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Close modal with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeModal();
            }
        });

        // Alert management functions
        function closeAlert(alertId) {
            const alert = document.getElementById(alertId);
            if (alert) {
                alert.style.animation = 'slideOut 0.3s ease-out forwards';
                setTimeout(() => {
                    alert.remove();
                }, 300);
            }
        }

        // Auto-dismiss alerts after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.message.success, .message.error');
            alerts.forEach(alert => {
                setTimeout(() => {
                    if (alert && alert.parentNode) {
                        alert.style.animation = 'slideOut 0.3s ease-out forwards';
                        setTimeout(() => {
                            if (alert.parentNode) {
                                alert.remove();
                            }
                        }, 300);
                    }
                }, 5000); // 5 seconds
            });
        });
    </script>
</body>
</html>