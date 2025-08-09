<?php
require_once 'filter_admin_authentication.php';
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Initialize variables
$errors = [];
$success = '';
$editMode = false;
$editData = [];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        // Validation
        $student_name = trim($_POST['student_name'] ?? '');
        $student_roll_no = trim($_POST['student_roll_no'] ?? '');
        $student_reg_no = trim($_POST['student_reg_no'] ?? '');
        $student_session = trim($_POST['student_session'] ?? '');
        $student_semester = trim($_POST['student_semester'] ?? '');
        $student_email = trim($_POST['student_email'] ?? '');
        $student_id = $_POST['student_id'] ?? '';
        
        // Name validation
        if (empty($student_name)) {
            $errors['student_name'] = 'Student name is required';
        } elseif (strlen($student_name) < 3) {
            $errors['student_name'] = 'Student name must be at least 3 characters';
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $student_name)) {
            $errors['student_name'] = 'Student name must contain only letters and spaces';
        }
        
        // Roll number validation
        if (empty($student_roll_no)) {
            $errors['student_roll_no'] = 'Roll number is required';
        } elseif (strlen($student_roll_no) < 3) {
            $errors['student_roll_no'] = 'Roll number must be at least 3 characters';
        }
        
        // Registration number validation
        if (empty($student_reg_no)) {
            $errors['student_reg_no'] = 'Registration number is required';
        } elseif (strlen($student_reg_no) < 3) {
            $errors['student_reg_no'] = 'Registration number must be at least 3 characters';
        }
        
        // Session validation
        if (empty($student_session)) {
            $errors['student_session'] = 'Session is required';
        } elseif (strlen($student_session) < 3) {
            $errors['student_session'] = 'Session must be at least 3 characters';
        }
        
        // Semester validation
        if (empty($student_semester)) {
            $errors['student_semester'] = 'Semester is required';
        }
        
        // Email validation
        if (empty($student_email)) {
            $errors['student_email'] = 'Email is required';
        } elseif (!filter_var($student_email, FILTER_VALIDATE_EMAIL)) {
            $errors['student_email'] = 'Please enter a valid email address';
        }
        
        // Check for duplicate roll number and registration number
        if (empty($errors['student_roll_no'])) {
            $checkQuery = "SELECT student_id FROM students WHERE student_roll_no = ?";
            if ($action === 'edit') {
                $checkQuery .= " AND student_id != ?";
            }
            $stmt = $conn->prepare($checkQuery);
            if ($action === 'edit') {
                $stmt->bind_param("si", $student_roll_no, $student_id);
            } else {
                $stmt->bind_param("s", $student_roll_no);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $errors['student_roll_no'] = 'Roll number already exists';
            }
        }
        
        if (empty($errors['student_reg_no'])) {
            $checkQuery = "SELECT student_id FROM students WHERE student_reg_no = ?";
            if ($action === 'edit') {
                $checkQuery .= " AND student_id != ?";
            }
            $stmt = $conn->prepare($checkQuery);
            if ($action === 'edit') {
                $stmt->bind_param("si", $student_reg_no, $student_id);
            } else {
                $stmt->bind_param("s", $student_reg_no);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $errors['student_reg_no'] = 'Registration number already exists';
            }
        }
        
        // If no errors, proceed with database operation
        if (empty($errors)) {
            if ($action === 'add') {
                $stmt = $conn->prepare("INSERT INTO students (student_name, student_roll_no, student_reg_no, student_session, student_semester, student_email) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssss", $student_name, $student_roll_no, $student_reg_no, $student_session, $student_semester, $student_email);
                
                if ($stmt->execute()) {
                    $success = 'Student added successfully!';
                    // Reset form
                    $_POST = [];
                } else {
                    $errors['general'] = 'Failed to add student';
                }
            } elseif ($action === 'edit') {
                $stmt = $conn->prepare("UPDATE students SET student_name=?, student_roll_no=?, student_reg_no=?, student_session=?, student_semester=?, student_email=? WHERE student_id=?");
                $stmt->bind_param("ssssssi", $student_name, $student_roll_no, $student_reg_no, $student_session, $student_semester, $student_email, $student_id);
                
                if ($stmt->execute()) {
                    $success = 'Student updated successfully!';
                    $editMode = false;
                } else {
                    $errors['general'] = 'Failed to update student';
                }
            }
        }
    }
}

// Handle delete
if (isset($_GET['delete'])) {
    $deleteId = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM students WHERE student_id = ?");
    $stmt->bind_param("i", $deleteId);
    
    if ($stmt->execute()) {
        $success = 'Student deleted successfully!';
    } else {
        $errors['general'] = 'Failed to delete student';
    }
}

// Handle edit mode
if (isset($_GET['edit'])) {
    $editId = intval($_GET['edit']);
    $stmt = $conn->prepare("SELECT * FROM students WHERE student_id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $editMode = true;
        $editData = $row;
    }
}

// Fetch all students
$students = [];
$result = $conn->query("SELECT * FROM students ORDER BY student_id DESC");
if ($result) {
    $students = $result->fetch_all(MYSQLI_ASSOC);
}

// Get unique sessions for filtering
$sessions = [];
$sessionResult = $conn->query("SELECT DISTINCT student_session FROM students ORDER BY student_session");
if ($sessionResult) {
    $sessions = $sessionResult->fetch_all(MYSQLI_ASSOC);
}

// Filter students by session if requested
$selectedSession = $_GET['session'] ?? 'all';
$viewMode = $_GET['view'] ?? 'cards'; // Default to cards view
$filteredStudents = $students;
if ($selectedSession !== 'all') {
    $filteredStudents = array_filter($students, function($student) use ($selectedSession) {
        return $student['student_session'] === $selectedSession;
    });
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Management</title>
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
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Hero Section */
        .hero-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
        }

        .hero-title {
            font-size: 2.5rem;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .hero-subtitle {
            font-size: 1.2rem;
            opacity: 0.9;
        }

        /* Form Section */
        .form-section {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
            margin-bottom: 30px;
        }

        .form-title {
            font-size: 1.8rem;
            margin-bottom: 20px;
            color: #2c3e50;
            border-bottom: 3px solid #3498db;
            padding-bottom: 10px;
            display: inline-block;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s ease;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #3498db;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .error {
            color: #e74c3c;
            font-size: 12px;
            margin-top: 5px;
            display: block;
        }

        .success {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
        }

        .error-general {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
        }

        /* Buttons */
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-primary {
            background: #3498db;
            color: white;
        }

        .btn-primary:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }

        .btn-success {
            background: #27ae60;
            color: white;
        }

        .btn-success:hover {
            background: #229954;
        }

        .btn-danger {
            background: #e74c3c;
            color: white;
        }

        .btn-danger:hover {
            background: #c0392b;
        }

        .btn-warning {
            background: #f39c12;
            color: white;
        }

        .btn-warning:hover {
            background: #e67e22;
        }

        .btn-secondary {
            background: #95a5a6;
            color: white;
        }

        .btn-secondary:hover {
            background: #7f8c8d;
        }

        /* Students Grid */
        .students-section {
            margin-top: 40px;
        }

        .section-title {
            font-size: 2rem;
            margin-bottom: 25px;
            color: #2c3e50;
            text-align: center;
        }

        .students-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }

        .student-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .student-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 20px rgba(0, 0, 0, 0.15);
        }

        .card-header {
            position: relative;
            padding: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .card-actions {
            position: absolute;
            top: 15px;
            right: 15px;
            display: flex;
            gap: 10px;
        }

        .card-actions .btn {
            padding: 8px 12px;
            font-size: 12px;
        }

        .student-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 4px solid rgba(255, 255, 255, 0.3);
        }

        .student-avatar i {
            font-size: 2.5rem;
            color: white;
        }

        .card-body {
            padding: 20px;
        }

        .student-name {
            font-size: 1.4rem;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 10px;
            text-align: center;
        }

        .student-details {
            margin-bottom: 15px;
        }

        .detail-item {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .detail-item i {
            width: 20px;
            color: #3498db;
            margin-right: 10px;
        }

        .student-info {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            color: #666;
            border-left: 4px solid #3498db;
        }

        .no-students {
            text-align: center;
            padding: 60px 20px;
            color: #7f8c8d;
            font-size: 1.2rem;
        }

        /* Session Filter Section */
        .session-filter {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
            margin-bottom: 30px;
        }

        .filter-title {
            font-size: 1.5rem;
            color: #2c3e50;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .session-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
        }

        .session-btn {
            padding: 8px 16px;
            border: 2px solid #3498db;
            border-radius: 20px;
            background: white;
            color: #3498db;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .session-btn:hover {
            background: #3498db;
            color: white;
            transform: translateY(-2px);
        }

        .session-btn.active {
            background: #3498db;
            color: white;
        }

        .session-info {
            margin-left: auto;
            color: #7f8c8d;
            font-size: 14px;
        }

        /* View Toggle Buttons */
        .view-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .view-buttons {
            display: flex;
            gap: 10px;
        }

        .view-btn {
            padding: 8px 16px;
            border: 2px solid #3498db;
            border-radius: 8px;
            background: white;
            color: #3498db;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .view-btn:hover {
            background: #3498db;
            color: white;
            transform: translateY(-2px);
        }

        .view-btn.active {
            background: #3498db;
            color: white;
        }

        /* Table View Styles */
        .students-table {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
            overflow: hidden;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .students-table table {
            width: 100%;
            border-collapse: collapse;
        }

        .students-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 12px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
        }

        .students-table td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
            font-size: 14px;
        }

        .students-table tr:hover {
            background: #f8f9fa;
        }

        .students-table tr:last-child td {
            border-bottom: none;
        }

        .table-actions {
            display: flex;
            gap: 5px;
        }

        .table-actions .btn {
            padding: 6px 10px;
            font-size: 12px;
        }

        .student-avatar-small {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 16px;
        }

        /* Form Toggle Button */
        .form-toggle-section {
            text-align: center;
            margin-bottom: 30px;
        }

        .form-toggle-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .form-toggle-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }

        .form-toggle-btn:active {
            transform: translateY(-1px);
        }

        .form-toggle-btn i {
            font-size: 18px;
            transition: transform 0.3s ease;
        }

        .form-toggle-btn.active i {
            transform: rotate(180deg);
        }

        /* Form Section Animation */
        .form-section {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
            margin-bottom: 30px;
            opacity: 0;
            max-height: 0;
            overflow: hidden;
            transform: translateY(-20px);
            transition: all 0.4s ease;
        }

        .form-section.show {
            opacity: 1;
            max-height: 1000px;
            transform: translateY(0);
        }

        .form-section.edit-mode {
            opacity: 1;
            max-height: 1000px;
            transform: translateY(0);
            display: block;
        }

        /* Close Form Button */
        .close-form-btn {
            background: #95a5a6;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            float: right;
            margin-bottom: 15px;
        }

        .close-form-btn:hover {
            background: #7f8c8d;
            transform: translateY(-1px);
        }

        /* Form Header with Close Button */
        .form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 3px solid #3498db;
            padding-bottom: 15px;
        }

        .form-title {
            font-size: 1.8rem;
            color: #2c3e50;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Quick Stats Section */
        .quick-stats {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 12px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: shimmer 3s ease-in-out infinite;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
            position: relative;
            z-index: 2;
        }

        .stat-label {
            font-size: 14px;
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }

        .stat-icon {
            position: absolute;
            top: 15px;
            right: 15px;
            font-size: 2rem;
            opacity: 0.3;
            z-index: 1;
        }

        @keyframes shimmer {
            0%, 100% { transform: rotate(0deg); }
            50% { transform: rotate(180deg); }
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .form-toggle-btn {
                padding: 12px 25px;
                font-size: 14px;
            }

            .form-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .close-form-btn {
                float: none;
                align-self: flex-end;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Hero Section -->
        <div class="hero-section">
            <h1 class="hero-title"><i class="fas fa-graduation-cap"></i> Student Management</h1>
            <p class="hero-subtitle">Manage and organize your students efficiently</p>
        </div>

        <!-- Quick Stats Section -->
        <div class="quick-stats">
            <h3 style="margin-bottom: 20px; color: #2c3e50; display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-chart-bar"></i> Quick Overview
            </h3>
            <div class="stats-grid">
                <div class="stat-card">
                    <i class="fas fa-users stat-icon"></i>
                    <div class="stat-number"><?php echo count($students); ?></div>
                    <div class="stat-label">Total Students</div>
                </div>
                <div class="stat-card">
                    <i class="fas fa-calendar-alt stat-icon"></i>
                    <div class="stat-number"><?php echo count($sessions); ?></div>
                    <div class="stat-label">Active Sessions</div>
                </div>
                <div class="stat-card">
                    <i class="fas fa-user-graduate stat-icon"></i>
                    <div class="stat-number"><?php echo count($filteredStudents); ?></div>
                    <div class="stat-label">
                        <?php echo $selectedSession === 'all' ? 'All Students' : 'Filtered Students'; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Form Toggle Section -->
        <div class="form-toggle-section">
            <button class="form-toggle-btn" id="toggleFormBtn" onclick="toggleStudentForm()">
                <i class="fas fa-plus-circle"></i>
                <span id="toggleBtnText">Add New Student</span>
            </button>
        </div>

        <!-- Form Section (Hidden by default) -->
        <div class="form-section <?php echo $editMode ? 'edit-mode' : ''; ?>" id="studentForm">
            <div class="form-header">
                <h2 class="form-title">
                    <i class="fas fa-<?php echo $editMode ? 'edit' : 'plus'; ?>"></i>
                    <?php echo $editMode ? 'Edit Student' : 'Add New Student'; ?>
                </h2>
                <?php if (!$editMode): ?>
                    <button class="close-form-btn" onclick="hideStudentForm()">
                        <i class="fas fa-times"></i> Close
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($success): ?>
                <div class="success">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                </div>
            <?php endif; ?>

            <?php if (isset($errors['general'])): ?>
                <div class="error-general">
                    <i class="fas fa-exclamation-triangle"></i> <?php echo $errors['general']; ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="action" value="<?php echo $editMode ? 'edit' : 'add'; ?>">
                <?php if ($editMode): ?>
                    <input type="hidden" name="student_id" value="<?php echo $editData['student_id']; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="student_name"><i class="fas fa-user"></i> Student Name *</label>
                        <input type="text" id="student_name" name="student_name" 
                               value="<?php echo $editMode ? htmlspecialchars($editData['student_name']) : ($_POST['student_name'] ?? ''); ?>">
                        <?php if (isset($errors['student_name'])): ?>
                            <span class="error"><?php echo $errors['student_name']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="student_email"><i class="fas fa-envelope"></i> Email *</label>
                        <input type="email" id="student_email" name="student_email" 
                               value="<?php echo $editMode ? htmlspecialchars($editData['student_email']) : ($_POST['student_email'] ?? ''); ?>">
                        <?php if (isset($errors['student_email'])): ?>
                            <span class="error"><?php echo $errors['student_email']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="student_roll_no"><i class="fas fa-id-card"></i> Roll Number *</label>
                        <input type="text" id="student_roll_no" name="student_roll_no" 
                               value="<?php echo $editMode ? htmlspecialchars($editData['student_roll_no']) : ($_POST['student_roll_no'] ?? ''); ?>">
                        <?php if (isset($errors['student_roll_no'])): ?>
                            <span class="error"><?php echo $errors['student_roll_no']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="student_reg_no"><i class="fas fa-certificate"></i> Registration Number *</label>
                        <input type="text" id="student_reg_no" name="student_reg_no" 
                               value="<?php echo $editMode ? htmlspecialchars($editData['student_reg_no']) : ($_POST['student_reg_no'] ?? ''); ?>">
                        <?php if (isset($errors['student_reg_no'])): ?>
                            <span class="error"><?php echo $errors['student_reg_no']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="student_session"><i class="fas fa-calendar-alt"></i> Session *</label>
                        <input type="text" id="student_session" name="student_session" 
                               list="session_options"
                               placeholder="Select or type session (e.g., SE-2024-28)"
                               value="<?php echo $editMode ? htmlspecialchars($editData['student_session']) : ($_POST['student_session'] ?? ''); ?>">
                        <datalist id="session_options">
                            <option value="SE-2021-25">SE-2021-25</option>
                            <option value="SE-2022-26">SE-2022-26</option>
                            <option value="SE-2023-27">SE-2023-27</option>
                            <option value="SE-2024-28">SE-2024-28</option>
                            <option value="SET-2024-28">SET-2024-28</option>
                            <option value="CET-2024-28">CET-2024-28</option>
                        </datalist>
                        <?php if (isset($errors['student_session'])): ?>
                            <span class="error"><?php echo $errors['student_session']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="student_semester"><i class="fas fa-layer-group"></i> Semester *</label>
                        <select id="student_semester" name="student_semester">
                            <option value="">Select Semester</option>
                            <?php for($i = 1; $i <= 8; $i++): ?>
                                <option value="<?php echo $i; ?>" 
                                    <?php echo ($editMode && $editData['student_semester'] == $i) || ($_POST['student_semester'] ?? '') == $i ? 'selected' : ''; ?>>
                                    Semester <?php echo $i; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                        <?php if (isset($errors['student_semester'])): ?>
                            <span class="error"><?php echo $errors['student_semester']; ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div style="text-align: center; margin-top: 25px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-<?php echo $editMode ? 'save' : 'plus'; ?>"></i>
                        <?php echo $editMode ? 'Update Student' : 'Add Student'; ?>
                    </button>
                    <?php if ($editMode): ?>
                        <a href="?page=students" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Session Filter Section -->
        <div class="session-filter">
            <h3 class="filter-title">
                <i class="fas fa-filter"></i>
                View Students by Session
            </h3>
            <div class="session-buttons">
                <a href="?page=students&session=all" 
                   class="session-btn <?php echo $selectedSession === 'all' ? 'active' : ''; ?>">
                    <i class="fas fa-users"></i> All Students
                </a>
                
                <?php foreach ($sessions as $session): ?>
                    <?php 
                    $sessionCount = count(array_filter($students, function($student) use ($session) {
                        return $student['student_session'] === $session['student_session'];
                    }));
                    ?>
                    <a href="?page=students&session=<?php echo urlencode($session['student_session']); ?>" 
                       class="session-btn <?php echo $selectedSession === $session['student_session'] ? 'active' : ''; ?>">
                        <i class="fas fa-graduation-cap"></i>
                        <?php echo htmlspecialchars($session['student_session']); ?>
                        <span style="background: rgba(255,255,255,0.3); padding: 2px 6px; border-radius: 10px; margin-left: 5px; font-size: 12px;">
                            <?php echo $sessionCount; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
                
                <div class="session-info">
                    Showing: <strong><?php echo count($filteredStudents); ?></strong> student(s)
                    <?php if ($selectedSession !== 'all'): ?>
                        from session <strong><?php echo htmlspecialchars($selectedSession); ?></strong>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Students List Section -->
        <div class="students-section">
            <div class="view-controls">
                <h2 class="section-title"><i class="fas fa-users"></i> All Students</h2>
                <div class="view-buttons">
                    <?php
                    $baseUrl = "?page=students";
                    if ($selectedSession !== 'all') {
                        $baseUrl .= "&session=" . urlencode($selectedSession);
                    }
                    ?>
                    <a href="<?php echo $baseUrl; ?>&view=cards" 
                       class="view-btn <?php echo $viewMode === 'cards' ? 'active' : ''; ?>">
                        <i class="fas fa-th"></i> View Cards
                    </a>
                    <a href="<?php echo $baseUrl; ?>&view=table" 
                       class="view-btn <?php echo $viewMode === 'table' ? 'active' : ''; ?>">
                        <i class="fas fa-table"></i> View Table
                    </a>
                </div>
            </div>
            
            <?php if (empty($filteredStudents)): ?>
                <div class="no-students">
                    <i class="fas fa-user-graduate" style="font-size: 3rem; margin-bottom: 20px; display: block;"></i>
                    <?php if ($selectedSession === 'all'): ?>
                        <p>No students found. Add your first student above!</p>
                    <?php else: ?>
                        <p>No students found for session <strong><?php echo htmlspecialchars($selectedSession); ?></strong></p>
                        <a href="?page=students&session=all" class="btn btn-primary" style="margin-top: 15px;">
                            <i class="fas fa-users"></i> View All Students
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php if ($viewMode === 'cards'): ?>
                    <!-- Cards View -->
                    <div class="students-grid">
                        <?php foreach ($filteredStudents as $student): ?>
                            <div class="student-card">
                                <div class="card-header">
                                    <div class="card-actions">
                                        <a href="?page=students&edit=<?php echo $student['student_id']; ?>" class="btn btn-warning">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="?page=students&delete=<?php echo $student['student_id']; ?>" 
                                           class="btn btn-danger" 
                                           onclick="return confirm('Are you sure you want to delete this student?')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                    
                                    <div class="student-avatar">
                                        <i class="fas fa-user-graduate"></i>
                                    </div>
                                </div>
                                
                                <div class="card-body">
                                    <h3 class="student-name"><?php echo htmlspecialchars($student['student_name']); ?></h3>
                                    
                                    <div class="student-details">
                                        <div class="detail-item">
                                            <i class="fas fa-envelope"></i>
                                            <span><?php echo htmlspecialchars($student['student_email']); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-id-card"></i>
                                            <span>Roll: <?php echo htmlspecialchars($student['student_roll_no']); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-certificate"></i>
                                            <span>Reg: <?php echo htmlspecialchars($student['student_reg_no']); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-calendar-alt"></i>
                                            <span>Session: <?php echo htmlspecialchars($student['student_session']); ?></span>
                                        </div>
                                    </div>
                                    
                                    <div class="student-info">
                                        <strong>Current Semester:</strong><br>
                                        Semester <?php echo htmlspecialchars($student['student_semester']); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <!-- Table View -->
                    <div class="students-table">
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th><i class="fas fa-user"></i> Student</th>
                                        <th><i class="fas fa-envelope"></i> Email</th>
                                        <th><i class="fas fa-id-card"></i> Roll No.</th>
                                        <th><i class="fas fa-certificate"></i> Reg No.</th>
                                        <th><i class="fas fa-calendar-alt"></i> Session</th>
                                        <th><i class="fas fa-layer-group"></i> Semester</th>
                                        <th><i class="fas fa-cogs"></i> Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($filteredStudents as $student): ?>
                                        <tr>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 10px;">
                                                    <div class="student-avatar-small">
                                                        <i class="fas fa-user-graduate"></i>
                                                    </div>
                                                    <strong><?php echo htmlspecialchars($student['student_name']); ?></strong>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($student['student_email']); ?></td>
                                            <td><strong><?php echo htmlspecialchars($student['student_roll_no']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($student['student_reg_no']); ?></td>
                                            <td>
                                                <span style="background: #3498db; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;">
                                                    <?php echo htmlspecialchars($student['student_session']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span style="background: #27ae60; color: white; padding: 4px 8px; border-radius: 4px; font-size: 12px;">
                                                    Sem <?php echo htmlspecialchars($student['student_semester']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="table-actions">
                                                    <a href="?page=students&edit=<?php echo $student['student_id']; ?>" 
                                                       class="btn btn-warning" title="Edit Student">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="?page=students&delete=<?php echo $student['student_id']; ?>" 
                                                       class="btn btn-danger" title="Delete Student"
                                                       onclick="return confirm('Are you sure you want to delete this student?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        let formVisible = <?php echo $editMode ? 'true' : 'false'; ?>;
        
        function toggleStudentForm() {
            const form = document.getElementById('studentForm');
            const btn = document.getElementById('toggleFormBtn');
            const btnText = document.getElementById('toggleBtnText');
            const btnIcon = btn.querySelector('i');
            
            if (formVisible) {
                hideStudentForm();
            } else {
                showStudentForm();
            }
        }
        
        function showStudentForm() {
            const form = document.getElementById('studentForm');
            const btn = document.getElementById('toggleFormBtn');
            const btnText = document.getElementById('toggleBtnText');
            const btnIcon = btn.querySelector('i');
            
            form.classList.add('show');
            btnText.textContent = 'Hide Form';
            btnIcon.className = 'fas fa-minus-circle';
            btn.classList.add('active');
            formVisible = true;
            
            // Smooth scroll to form
            setTimeout(() => {
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 200);
        }
        
        function hideStudentForm() {
            const form = document.getElementById('studentForm');
            const btn = document.getElementById('toggleFormBtn');
            const btnText = document.getElementById('toggleBtnText');
            const btnIcon = btn.querySelector('i');
            
            form.classList.remove('show');
            btnText.textContent = 'Add New Student';
            btnIcon.className = 'fas fa-plus-circle';
            btn.classList.remove('active');
            formVisible = false;
            
            // Clear form if not in edit mode
            if (!<?php echo $editMode ? 'true' : 'false'; ?>) {
                setTimeout(() => {
                    form.querySelector('form').reset();
                }, 400);
            }
        }
        
        // Auto-show form if there are validation errors
        <?php if (!empty($errors) && !$editMode): ?>
            document.addEventListener('DOMContentLoaded', function() {
                showStudentForm();
            });
        <?php endif; ?>
        
        // Auto-hide form after successful submission
        <?php if ($success && !$editMode): ?>
            document.addEventListener('DOMContentLoaded', function() {
                setTimeout(() => {
                    hideStudentForm();
                }, 3000); // Hide after 3 seconds
            });
        <?php endif; ?>
    </script>
</body>
</html>