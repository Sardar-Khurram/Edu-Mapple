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
$alertType = ''; // Track what type of action was performed

// Handle delete first
if (isset($_GET['delete'])) {
    $deleteId = intval($_GET['delete']);
    
    // Get instructor name for better error message
    $stmt = $conn->prepare("SELECT instructor_name FROM instructors WHERE instructor_id = ?");
    $stmt->bind_param("i", $deleteId);
    $stmt->execute();
    $result = $stmt->get_result();
    $instructorName = 'Unknown Instructor';
    if ($row = $result->fetch_assoc()) {
        $instructorName = $row['instructor_name'];
    }
    
    // Check if instructor is assigned to any courses
    $stmt = $conn->prepare("SELECT course_id, course_title FROM courses WHERE instructor_id = ?");
    $stmt->bind_param("i", $deleteId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Instructor is assigned to courses, collect course names
        $assignedCourses = [];
        while ($row = $result->fetch_assoc()) {
            $assignedCourses[] = $row['course_title'];
        }
        
        $courseList = implode(', ', $assignedCourses);
        $errors['delete_blocked'] = 'Cannot delete instructor "' . $instructorName . '". This instructor is currently assigned to the following course(s): ' . $courseList . '. Please reassign or remove the courses first.';
        $alertType = 'delete_blocked';
    } else {
        // No courses assigned, safe to delete
        $stmt = $conn->prepare("DELETE FROM instructors WHERE instructor_id = ?");
        $stmt->bind_param("i", $deleteId);
        
        if ($stmt->execute()) {
            $success = 'Instructor deleted successfully!';
            $alertType = 'delete_success';
        } else {
            $errors['general'] = 'Failed to delete instructor';
            $alertType = 'delete_error';
        }
    }
}

// Handle edit mode
if (isset($_GET['edit'])) {
    $editId = intval($_GET['edit']);
    $stmt = $conn->prepare("SELECT * FROM instructors WHERE instructor_id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $editMode = true;
        $editData = $row;
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Clear any previous alerts when processing form submission
    $errors = [];
    $success = '';
    $alertType = '';
    
    if ($action === 'add' || $action === 'edit') {
        // Validation
        $instructor_name = trim($_POST['instructor_name'] ?? '');
        $instructor_qualification = trim($_POST['instructor_qualification'] ?? '');
        $instructor_department = trim($_POST['instructor_department'] ?? '');
        $instructor_designation = trim($_POST['instructor_designation'] ?? '');
        $instructor_email = trim($_POST['instructor_email'] ?? '');
        $instructor_about = trim($_POST['instructor_about'] ?? '');
        $instructor_id = $_POST['instructor_id'] ?? '';
        
        // Name validation
        if (empty($instructor_name)) {
            $errors['instructor_name'] = 'Instructor name is required';
        } elseif (strlen($instructor_name) < 3) {
            $errors['instructor_name'] = 'Instructor name must be at least 3 characters';
        } elseif (!preg_match('/^[a-zA-Z\s\.]+$/', $instructor_name)) {
            $errors['instructor_name'] = 'Instructor name must contain only letters, spaces, and dots';
        }
        
        // Qualification validation
        if (empty($instructor_qualification)) {
            $errors['instructor_qualification'] = 'Qualification is required';
        } elseif (strlen($instructor_qualification) < 3) {
            $errors['instructor_qualification'] = 'Qualification must be at least 3 characters';
        }
        
        // Department validation
        if (empty($instructor_department)) {
            $errors['instructor_department'] = 'Department is required';
        } elseif (strlen($instructor_department) < 3) {
            $errors['instructor_department'] = 'Department must be at least 3 characters';
        }
        
        // Designation validation
        if (empty($instructor_designation)) {
            $errors['instructor_designation'] = 'Designation is required';
        } elseif (strlen($instructor_designation) < 3) {
            $errors['instructor_designation'] = 'Designation must be at least 3 characters';
        }
        
        // Email validation
        if (empty($instructor_email)) {
            $errors['instructor_email'] = 'Email is required';
        } elseif (!filter_var($instructor_email, FILTER_VALIDATE_EMAIL)) {
            $errors['instructor_email'] = 'Please enter a valid email address';
        }
        
        // About validation
        if (empty($instructor_about)) {
            $errors['instructor_about'] = 'About section is required';
        } elseif (strlen($instructor_about) < 10) {
            $errors['instructor_about'] = 'About section must be at least 10 characters';
        } elseif (strlen($instructor_about) > 255) {
            $errors['instructor_about'] = 'About section must not exceed 255 characters';
        }
        
        // File upload validation
        $uploadedFile = '';
        if ($action === 'add' || (!empty($_FILES['instructor_profile']['name']))) {
            if (empty($_FILES['instructor_profile']['name']) && $action === 'add') {
                $errors['instructor_profile'] = 'Profile image is required';
            } elseif (!empty($_FILES['instructor_profile']['name'])) {
                $allowedTypes = ['jpg', 'jpeg', 'png', 'gif'];
                $fileInfo = pathinfo($_FILES['instructor_profile']['name']);
                $extension = strtolower($fileInfo['extension']);
                
                if (!in_array($extension, $allowedTypes)) {
                    $errors['instructor_profile'] = 'Only JPG, JPEG, PNG, and GIF files are allowed';
                } elseif ($_FILES['instructor_profile']['size'] > 2 * 1024 * 1024) {
                    $errors['instructor_profile'] = 'File size must be less than 2MB';
                } else {
                    $uploadDir = '../uploads/instructors/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $uploadedFile = 'instructor_' . time() . '_' . uniqid() . '.' . $extension;
                    $uploadPath = $uploadDir . $uploadedFile;
                    
                    if (!move_uploaded_file($_FILES['instructor_profile']['tmp_name'], $uploadPath)) {
                        $errors['instructor_profile'] = 'Failed to upload file';
                    }
                }
            }
        }
        
        // If no errors, proceed with database operation
        if (empty($errors)) {
            if ($action === 'add') {
                $stmt = $conn->prepare("INSERT INTO instructors (instructor_name, instructor_qualification, instructor_department, instructor_designation, instructor_email, instructor_about, instructor_profile) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssssss", $instructor_name, $instructor_qualification, $instructor_department, $instructor_designation, $instructor_email, $instructor_about, $uploadedFile);
                
                if ($stmt->execute()) {
                    $success = 'Instructor added successfully!';
                    $alertType = 'add_success';
                    // Reset form
                    $_POST = [];
                } else {
                    $errors['general'] = 'Failed to add instructor';
                    $alertType = 'add_error';
                }
            } elseif ($action === 'edit') {
                if (!empty($uploadedFile)) {
                    $stmt = $conn->prepare("UPDATE instructors SET instructor_name=?, instructor_qualification=?, instructor_department=?, instructor_designation=?, instructor_email=?, instructor_about=?, instructor_profile=? WHERE instructor_id=?");
                    $stmt->bind_param("sssssssi", $instructor_name, $instructor_qualification, $instructor_department, $instructor_designation, $instructor_email, $instructor_about, $uploadedFile, $instructor_id);
                } else {
                    $stmt = $conn->prepare("UPDATE instructors SET instructor_name=?, instructor_qualification=?, instructor_department=?, instructor_designation=?, instructor_email=?, instructor_about=? WHERE instructor_id=?");
                    $stmt->bind_param("ssssssi", $instructor_name, $instructor_qualification, $instructor_department, $instructor_designation, $instructor_email, $instructor_about, $instructor_id);
                }
                
                if ($stmt->execute()) {
                    $success = 'Instructor updated successfully!';
                    $alertType = 'edit_success';
                    $editMode = false;
                } else {
                    $errors['general'] = 'Failed to update instructor';
                    $alertType = 'edit_error';
                }
            }
        }
    }
}

// Fetch all instructors
$instructors = [];
$result = $conn->query("SELECT * FROM instructors ORDER BY instructor_id DESC");
if ($result) {
    $instructors = $result->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instructor Management</title>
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
            position: relative;
            animation: slideIn 0.3s ease-out;
        }

        .error-general {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
            position: relative;
            animation: slideIn 0.3s ease-out;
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
            border-radius: 0 0 8px 8px;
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

        /* Instructors Grid */
        .instructors-section {
            margin-top: 40px;
        }

        .section-title {
            font-size: 2rem;
            margin-bottom: 25px;
            color: #2c3e50;
            text-align: center;
        }

        .instructors-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }

        .instructor-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .instructor-card:hover {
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

        .instructor-image {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid rgba(255, 255, 255, 0.3);
            margin: 0 auto 15px;
            display: block;
        }

        .card-body {
            padding: 20px;
        }

        .instructor-name {
            font-size: 1.4rem;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 10px;
            text-align: center;
        }

        .instructor-details {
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

        .instructor-about {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            font-style: italic;
            color: #666;
            border-left: 4px solid #3498db;
        }

        .no-instructors {
            text-align: center;
            padding: 60px 20px;
            color: #7f8c8d;
            font-size: 1.2rem;
        }

        /* Toggle Button Section */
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

        .form-toggle-btn.active i {
            transform: rotate(180deg);
        }

        .form-section {
            opacity: 0;
            max-height: 0;
            overflow: hidden;
            transform: translateY(-20px);
            transition: all 0.4s ease;
        }

        .form-section.show {
            opacity: 1;
            max-height: 2000px;
            transform: translateY(0);
        }

        .form-section.edit-mode {
            opacity: 1;
            max-height: 2000px;
            transform: translateY(0);
        }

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

        .form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 3px solid #3498db;
            padding-bottom: 15px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2rem;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .instructors-grid {
                grid-template-columns: 1fr;
            }
            
            .container {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Hero Section -->
        <div class="hero-section">
            <h1 class="hero-title"><i class="fas fa-chalkboard-teacher"></i> Instructor Management</h1>
            <p class="hero-subtitle">Manage and organize your educational instructors efficiently</p>
        </div>

        <!-- Form Toggle Section -->
        <div class="form-toggle-section">
            <button class="form-toggle-btn" id="toggleFormBtn" onclick="toggleInstructorForm()">
                <i class="fas fa-plus-circle"></i>
                <span id="toggleBtnText">Add New Instructor</span>
            </button>
        </div>

        <!-- Form Section (Hidden by default) -->
        <div class="form-section <?php echo $editMode ? 'edit-mode' : ''; ?>" id="instructorForm">
            <div class="form-header">
                <h2 class="form-title">
                    <i class="fas fa-<?php echo $editMode ? 'edit' : 'plus'; ?>"></i>
                    <?php echo $editMode ? 'Edit Instructor' : 'Add New Instructor'; ?>
                </h2>
                <?php if (!$editMode): ?>
                    <button class="close-form-btn" onclick="hideInstructorForm()">
                        <i class="fas fa-times"></i> Close
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($success && $alertType === 'add_success'): ?>
                <div class="success" id="addSuccessAlert">
                    <button class="alert-close" onclick="closeAlert('addSuccessAlert')">&times;</button>
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <?php if ($success && $alertType === 'edit_success'): ?>
                <div class="success" id="editSuccessAlert">
                    <button class="alert-close" onclick="closeAlert('editSuccessAlert')">&times;</button>
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <?php if ($success && $alertType === 'delete_success'): ?>
                <div class="success" id="deleteSuccessAlert">
                    <button class="alert-close" onclick="closeAlert('deleteSuccessAlert')">&times;</button>
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <?php if (isset($errors['delete_blocked']) && $alertType === 'delete_blocked'): ?>
                <div class="error-general" id="deleteBlockedAlert">
                    <button class="alert-close" onclick="closeAlert('deleteBlockedAlert')">&times;</button>
                    <i class="fas fa-ban"></i> <strong>Deletion Blocked:</strong><br>
                    <?php echo $errors['delete_blocked']; ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <?php if (isset($errors['general']) && in_array($alertType, ['add_error', 'edit_error', 'delete_error'])): ?>
                <div class="error-general" id="generalErrorAlert">
                    <button class="alert-close" onclick="closeAlert('generalErrorAlert')">&times;</button>
                    <i class="fas fa-exclamation-triangle"></i> 
                    <?php 
                    if ($alertType === 'add_error') {
                        echo 'Failed to add instructor: ' . $errors['general'];
                    } elseif ($alertType === 'edit_error') {
                        echo 'Failed to update instructor: ' . $errors['general'];
                    } elseif ($alertType === 'delete_error') {
                        echo 'Failed to delete instructor: ' . $errors['general'];
                    } else {
                        echo $errors['general'];
                    }
                    ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="<?php echo $editMode ? 'edit' : 'add'; ?>">
                <?php if ($editMode): ?>
                    <input type="hidden" name="instructor_id" value="<?php echo $editData['instructor_id']; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="instructor_name"><i class="fas fa-user"></i> Instructor Name *</label>
                        <input type="text" id="instructor_name" name="instructor_name" 
                               value="<?php echo $editMode ? htmlspecialchars($editData['instructor_name']) : ($_POST['instructor_name'] ?? ''); ?>">
                        <?php if (isset($errors['instructor_name'])): ?>
                            <span class="error"><?php echo $errors['instructor_name']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="instructor_email"><i class="fas fa-envelope"></i> Email *</label>
                        <input type="email" id="instructor_email" name="instructor_email" 
                               value="<?php echo $editMode ? htmlspecialchars($editData['instructor_email']) : ($_POST['instructor_email'] ?? ''); ?>">
                        <?php if (isset($errors['instructor_email'])): ?>
                            <span class="error"><?php echo $errors['instructor_email']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="instructor_qualification"><i class="fas fa-graduation-cap"></i> Qualification *</label>
                        <input type="text" id="instructor_qualification" name="instructor_qualification" 
                               value="<?php echo $editMode ? htmlspecialchars($editData['instructor_qualification']) : ($_POST['instructor_qualification'] ?? ''); ?>">
                        <?php if (isset($errors['instructor_qualification'])): ?>
                            <span class="error"><?php echo $errors['instructor_qualification']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="instructor_department"><i class="fas fa-building"></i> Department *</label>
                        <input type="text" id="instructor_department" name="instructor_department" 
                               value="<?php echo $editMode ? htmlspecialchars($editData['instructor_department']) : ($_POST['instructor_department'] ?? ''); ?>">
                        <?php if (isset($errors['instructor_department'])): ?>
                            <span class="error"><?php echo $errors['instructor_department']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="instructor_designation"><i class="fas fa-id-badge"></i> Designation *</label>
                        <input type="text" id="instructor_designation" name="instructor_designation" 
                               list="designation_options"
                               placeholder="Select or type designation"
                               value="<?php echo $editMode ? htmlspecialchars($editData['instructor_designation']) : ($_POST['instructor_designation'] ?? ''); ?>">
                        <datalist id="designation_options">
                            <option value="Professor">Professor</option>
                            <option value="Associate Professor">Associate Professor</option>
                            <option value="Assistant Professor">Assistant Professor</option>
                            <option value="Lecturer">Lecturer</option>
                            <option value="Lab Engineer">Lab Engineer</option>
                        </datalist>
                        <?php if (isset($errors['instructor_designation'])): ?>
                            <span class="error"><?php echo $errors['instructor_designation']; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="instructor_profile"><i class="fas fa-camera"></i> Profile Image <?php echo $editMode ? '' : '*'; ?></label>
                        <input type="file" id="instructor_profile" name="instructor_profile" accept="image/*">
                        <?php if (isset($errors['instructor_profile'])): ?>
                            <span class="error"><?php echo $errors['instructor_profile']; ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="instructor_about"><i class="fas fa-info-circle"></i> About Instructor *</label>
                    <textarea id="instructor_about" name="instructor_about" placeholder="Write about the instructor (10-255 characters)"><?php echo $editMode ? htmlspecialchars($editData['instructor_about']) : ($_POST['instructor_about'] ?? ''); ?></textarea>
                    <?php if (isset($errors['instructor_about'])): ?>
                        <span class="error"><?php echo $errors['instructor_about']; ?></span>
                    <?php endif; ?>
                </div>

                <div style="text-align: center; margin-top: 25px;">
                    <?php if (!$editMode): ?>
                        <button type="button" class="btn btn-secondary" onclick="clearForm()" style="margin-right: 10px;">
                            <i class="fas fa-eraser"></i> Clear
                        </button>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-<?php echo $editMode ? 'save' : 'plus'; ?>"></i>
                        <?php echo $editMode ? 'Update Instructor' : 'Add Instructor'; ?>
                    </button>
                    <?php if ($editMode): ?>
                        <a href="?page=instructors" class="btn btn-secondary" style="margin-left: 10px;">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Instructors List Section -->
        <div class="instructors-section">
            <h2 class="section-title"><i class="fas fa-users"></i> All Instructors</h2>
            
            <?php if (empty($instructors)): ?>
                <div class="no-instructors">
                    <i class="fas fa-user-slash" style="font-size: 3rem; margin-bottom: 20px; display: block;"></i>
                    <p>No instructors found. Add your first instructor above!</p>
                </div>
            <?php else: ?>
                <div class="instructors-grid">
                    <?php foreach ($instructors as $instructor): ?>
                        <div class="instructor-card">
                            <div class="card-header">
                                <div class="card-actions">
                                    <a href="?page=instructors&edit=<?php echo $instructor['instructor_id']; ?>" class="btn btn-warning">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="?page=instructors&delete=<?php echo $instructor['instructor_id']; ?>" 
                                       class="btn btn-danger" 
                                       onclick="return confirm('Are you sure you want to delete this instructor?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                                
                                <?php if (!empty($instructor['instructor_profile'])): ?>
                                    <img src="../uploads/instructors/<?php echo htmlspecialchars($instructor['instructor_profile']); ?>" 
                                         alt="<?php echo htmlspecialchars($instructor['instructor_name']); ?>" 
                                         class="instructor-image">
                                <?php else: ?>
                                    <div class="instructor-image" style="background: rgba(255,255,255,0.2); display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-user" style="font-size: 2rem;"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="card-body">
                                <h3 class="instructor-name"><?php echo htmlspecialchars($instructor['instructor_name']); ?></h3>
                                
                                <div class="instructor-details">
                                    <div class="detail-item">
                                        <i class="fas fa-envelope"></i>
                                        <span><?php echo htmlspecialchars($instructor['instructor_email']); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <i class="fas fa-graduation-cap"></i>
                                        <span><?php echo htmlspecialchars($instructor['instructor_qualification']); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <i class="fas fa-building"></i>
                                        <span><?php echo htmlspecialchars($instructor['instructor_department']); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <i class="fas fa-id-badge"></i>
                                        <span><?php echo htmlspecialchars($instructor['instructor_designation']); ?></span>
                                    </div>
                                </div>
                                
                                <div class="instructor-about">
                                    <strong>About:</strong><br>
                                    <?php echo htmlspecialchars($instructor['instructor_about']); ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        let formVisible = <?php echo $editMode ? 'true' : 'false'; ?>;

        function toggleInstructorForm() {
            if (formVisible) {
                hideInstructorForm();
            } else {
                showInstructorForm();
            }
        }

        function showInstructorForm() {
            const form = document.getElementById('instructorForm');
            const btn = document.getElementById('toggleFormBtn');
            const btnText = document.getElementById('toggleBtnText');
            const btnIcon = btn.querySelector('i');
            
            form.classList.add('show');
            btnText.textContent = 'Hide Form';
            btnIcon.className = 'fas fa-minus-circle';
            btn.classList.add('active');
            formVisible = true;
            
            setTimeout(() => {
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 200);
        }

        function hideInstructorForm() {
            const form = document.getElementById('instructorForm');
            const btn = document.getElementById('toggleFormBtn');
            const btnText = document.getElementById('toggleBtnText');
            const btnIcon = btn.querySelector('i');
            
            form.classList.remove('show');
            btnText.textContent = 'Add New Instructor';
            btnIcon.className = 'fas fa-plus-circle';
            btn.classList.remove('active');
            formVisible = false;
        }

        function clearForm() {
            // Clear all form inputs
            document.getElementById('instructor_name').value = '';
            document.getElementById('instructor_email').value = '';
            document.getElementById('instructor_qualification').value = '';
            document.getElementById('instructor_department').value = '';
            document.getElementById('instructor_designation').value = '';
            document.getElementById('instructor_profile').value = '';
            document.getElementById('instructor_about').value = '';
            
            // Remove any error messages
            const errorSpans = document.querySelectorAll('.error');
            errorSpans.forEach(span => span.remove());
            
            // Remove error styling from form groups
            const formGroups = document.querySelectorAll('.form-group');
            formGroups.forEach(group => group.classList.remove('has-error'));
            
            // Focus on the first input
            document.getElementById('instructor_name').focus();
        }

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
            const alerts = document.querySelectorAll('.success, .error-general');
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

        // Auto-show form if there are validation errors
        <?php if (!empty($errors) && !$editMode): ?>
            document.addEventListener('DOMContentLoaded', function() {
                showInstructorForm();
            });
        <?php endif; ?>

        // Auto-hide form after successful submission
        <?php if ($success && !$editMode): ?>
            document.addEventListener('DOMContentLoaded', function() {
                setTimeout(() => {
                    hideInstructorForm();
                }, 3000);
            });
        <?php endif; ?>
    </script>
</body>
</html>
