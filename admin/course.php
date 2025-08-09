<?php
require_once 'filter_admin_authentication.php';
include '../db.php';
$db = new Database();
$conn = $db->conn;

// Initialize variables
$errors = [];
$success = '';
$editMode = false;
$editData = [];

// Check if returning from enrollment page
$enrollment_success = isset($_GET['enrollment_success']) ? $_GET['enrollment_success'] : null;
if ($enrollment_success) {
    $success = "Enrollment completed successfully!";
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'update') {
        // Validation
        $course_title = trim($_POST['course_title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $credit_hours = $_POST['credit_hours'] ?? '';
        $instructor_id = $_POST['instructor_id'] ?? '';
        $course_id = $_POST['course_id'] ?? '';
        
        // Course title validation
        if (empty($course_title)) {
            $errors['course_title'] = 'Course title is required';
        } elseif (strlen($course_title) < 3) {
            $errors['course_title'] = 'Course title must be at least 3 characters';
        } elseif (strlen($course_title) > 100) {
            $errors['course_title'] = 'Course title must not exceed 100 characters';
        } elseif (!preg_match('/^[a-zA-Z0-9\s\-&:()]+$/', $course_title)) {
            $errors['course_title'] = 'Course title contains invalid characters';
        }
        
        // Description validation
        if (empty($description)) {
            $errors['description'] = 'Course description is required';
        } elseif (strlen($description) < 10) {
            $errors['description'] = 'Course description must be at least 10 characters';
        } elseif (strlen($description) > 500) {
            $errors['description'] = 'Course description must not exceed 500 characters';
        }
        
        // Credit hours validation
        if (empty($credit_hours)) {
            $errors['credit_hours'] = 'Credit hours is required';
        } elseif (!is_numeric($credit_hours)) {
            $errors['credit_hours'] = 'Credit hours must be a number';
        } elseif ($credit_hours < 1 || $credit_hours > 10) {
            $errors['credit_hours'] = 'Credit hours must be between 1 and 10';
        }
        
        // Instructor validation (required)
        if (empty($instructor_id)) {
            $errors['instructor_id'] = 'Please select an instructor';
        } elseif (!empty($instructor_id)) {
            $stmt = $conn->prepare("SELECT instructor_id FROM instructors WHERE instructor_id = ?");
            $stmt->bind_param("i", $instructor_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 0) {
                $errors['instructor_id'] = 'Selected instructor does not exist';
            }
        }
        
        // Check for duplicate course title
        if (empty($errors['course_title'])) {
            $checkQuery = "SELECT course_id FROM courses WHERE course_title = ?";
            if ($action === 'update') {
                $checkQuery .= " AND course_id != ?";
            }
            $stmt = $conn->prepare($checkQuery);
            if ($action === 'update') {
                $stmt->bind_param("si", $course_title, $course_id);
            } else {
                $stmt->bind_param("s", $course_title);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $errors['course_title'] = 'Course title already exists';
            }
        }
        
        // If no errors, proceed with database operation
        if (empty($errors)) {
            if ($action === 'add') {
                $stmt = $conn->prepare("INSERT INTO courses (instructor_id, course_title, description, credit_hours) VALUES (?, ?, ?, ?)");
                $instructor_id_param = !empty($instructor_id) ? $instructor_id : null;
                $stmt->bind_param("issi", $instructor_id_param, $course_title, $description, $credit_hours);
                
                if ($stmt->execute()) {
                    $success = "Course added successfully!";
                    // Clear form data after successful submission
                    $_POST = [];
                } else {
                    $errors['general'] = "Error adding course: " . $conn->error;
                }
            } elseif ($action === 'update') {
                $stmt = $conn->prepare("UPDATE courses SET instructor_id=?, course_title=?, description=?, credit_hours=? WHERE course_id=?");
                $instructor_id_param = !empty($instructor_id) ? $instructor_id : null;
                $stmt->bind_param("issii", $instructor_id_param, $course_title, $description, $credit_hours, $course_id);
                
                if ($stmt->execute()) {
                    $success = "Course updated successfully!";
                    // Clear form data after successful submission
                    $_POST = [];
                } else {
                    $errors['general'] = "Error updating course: " . $conn->error;
                }
            }
        } else {
            // If there are errors and it's an update, set edit mode
            if ($action === 'update') {
                $editMode = true;
                $editData = [
                    'course_id' => $course_id,
                    'course_title' => $course_title,
                    'description' => $description,
                    'credit_hours' => $credit_hours,
                    'instructor_id' => $instructor_id
                ];
            }
        }
    } elseif ($action === 'delete') {
        $course_id = $_POST['course_id'] ?? '';
        if (!empty($course_id)) {
            $stmt = $conn->prepare("DELETE FROM courses WHERE course_id=?");
            $stmt->bind_param("i", $course_id);
            
            if ($stmt->execute()) {
                $success = "Course deleted successfully!";
            } else {
                $errors['general'] = "Error deleting course: " . $conn->error;
            }
        }
    }
}

// Handle edit mode
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $editMode = true;
    $course_id = intval($_GET['edit']);
    
    $stmt = $conn->prepare("SELECT * FROM courses WHERE course_id = ?");
    $stmt->bind_param("i", $course_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $editData = $result->fetch_assoc();
    } else {
        $errors['general'] = 'Course not found';
        $editMode = false;
    }
}

// Fetch all courses with instructor information
$courses_query = "SELECT c.*, i.instructor_name as instructor_name, i.instructor_email as instructor_email, i.instructor_profile as instructor_image, i.instructor_designation as designation 
                  FROM courses c 
                  LEFT JOIN instructors i ON c.instructor_id = i.instructor_id 
                  ORDER BY c.course_id DESC";
$courses_result = $conn->query($courses_query);

// Fetch all instructors for dropdown
$instructors_query = "SELECT instructor_id, instructor_name as name, instructor_email as email, instructor_designation as designation FROM instructors ORDER BY instructor_name";
$instructors_result = $conn->query($instructors_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Course Management</title>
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

        /* Courses Section */
        .courses-section {
            margin-top: 40px;
        }

        .section-title {
            font-size: 2rem;
            margin-bottom: 25px;
            color: #2c3e50;
            text-align: center;
        }

        .courses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }

        .course-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .course-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 20px rgba(0, 0, 0, 0.15);
        }

        .card-header {
            position: relative;
            padding: 20px;
            padding-top: 50px; /* Add more top padding for buttons */
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .card-actions {
            position: absolute;
            top: 10px;
            right: 15px;
            display: flex;
            gap: 8px;
            z-index: 10;
        }

        .card-actions .btn {
            padding: 6px 8px;
            font-size: 14px;
            border-radius: 4px;
            transition: all 0.3s ease;
            border: none;
            min-width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .card-actions .btn-success {
            background: #27ae60;
            color: white;
        }

        .card-actions .btn-success:hover {
            background: #2ecc71;
            transform: translateY(-1px);
        }

        .card-actions .btn-warning {
            background: #f39c12;
            color: white;
        }

        .card-actions .btn-warning:hover {
            background: #e67e22;
            transform: translateY(-1px);
        }

        .card-actions .btn-danger {
            background: #e74c3c;
            color: white;
        }

        .card-actions .btn-danger:hover {
            background: #c0392b;
            transform: translateY(-1px);
        }

        .course-title {
            font-size: 1.3rem;
            margin-bottom: 10px;
            font-weight: 600;
            line-height: 1.4;
            word-wrap: break-word;
            padding-right: 0; /* Remove right padding since buttons are now above */
        }

        .course-credit {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.8rem;
            display: inline-block;
        }

        .card-body {
            padding: 20px;
        }

        .course-description {
            color: #666;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .instructor-info {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
            margin-bottom: 15px;
        }

        .instructor-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #667eea;
        }

        .instructor-avatar.default {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 18px;
            font-weight: 700;
        }

        .instructor-details h4 {
            margin: 0 0 5px 0;
            color: #2c3e50;
            font-size: 14px;
        }

        .instructor-details p {
            margin: 0;
            color: #666;
            font-size: 12px;
        }

        .no-courses {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }

        .no-courses i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 20px;
        }

        .no-courses h3 {
            margin-bottom: 10px;
            color: #999;
        }

        /* Statistics */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
            text-align: center;
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
            color: #3498db;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }

        /* Toggle Section */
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
            max-height: 1500px;
            transform: translateY(0);
        }

        .form-section.edit-mode {
            opacity: 1;
            max-height: 1500px;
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

        /* Responsive Design */
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2rem;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .courses-grid {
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
            <h1 class="hero-title"><i class="fas fa-book"></i> Course Management</h1>
            <p class="hero-subtitle">Manage and organize your educational courses efficiently</p>
        </div>

        <!-- Statistics Section -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-book"></i>
                </div>
                <div class="stat-number"><?php echo $courses_result->num_rows; ?></div>
                <div class="stat-label">Total Courses</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <div class="stat-number">
                    <?php 
                    $active_instructors = $conn->query("SELECT COUNT(DISTINCT instructor_id) as count FROM courses WHERE instructor_id IS NOT NULL");
                    echo $active_instructors->fetch_assoc()['count'];
                    ?>
                </div>
                <div class="stat-label">Active Instructors</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-number">
                    <?php 
                    $total_credits = $conn->query("SELECT SUM(credit_hours) as total FROM courses");
                    echo $total_credits->fetch_assoc()['total'] ?? 0;
                    ?>
                </div>
                <div class="stat-label">Total Credit Hours</div>
            </div>
        </div>

        <!-- Form Toggle Section -->
        <div class="form-toggle-section">
            <button class="form-toggle-btn" id="toggleFormBtn" onclick="toggleCourseForm()">
                <i class="fas fa-plus-circle"></i>
                <span id="toggleBtnText">Add New Course</span>
            </button>
        </div>

        <!-- Form Section (Hidden by default) -->
        <div class="form-section <?php echo $editMode ? 'edit-mode' : ''; ?>" id="courseFormSection">
            <div class="form-header">
                <h2 class="form-title">
                    <i class="fas fa-<?php echo $editMode ? 'edit' : 'plus'; ?>"></i>
                    <?php echo $editMode ? 'Edit Course' : 'Add New Course'; ?>
                </h2>
                <?php if (!$editMode): ?>
                    <button class="close-form-btn" onclick="hideCourseForm()">
                        <i class="fas fa-times"></i> Close
                    </button>
                <?php endif; ?>
            </div>

            <!-- Success/Error Messages -->
            <?php if (!empty($success)): ?>
                <div class="success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $success; ?>
                </div>
            <?php endif; ?>

            <?php if (isset($errors['general'])): ?>
                <div class="error-general">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $errors['general']; ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="courseForm">
                <input type="hidden" name="action" value="<?php echo $editMode ? 'update' : 'add'; ?>" id="formAction">
                <?php if ($editMode): ?>
                    <input type="hidden" name="course_id" value="<?php echo htmlspecialchars($editData['course_id']); ?>" id="courseId">
                <?php endif; ?>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label for="course_title">Course Title *</label>
                        <input type="text" 
                               id="course_title" 
                               name="course_title" 
                               value="<?php echo htmlspecialchars($editMode ? $editData['course_title'] : ($_POST['course_title'] ?? '')); ?>" 
                        >
                        <?php if (isset($errors['course_title'])): ?>
                            <span class="error"><?php echo $errors['course_title']; ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="credit_hours">Credit Hours *</label>
                        <input type="number" 
                               id="credit_hours" 
                               name="credit_hours" 
                               value="<?php echo htmlspecialchars($editMode ? $editData['credit_hours'] : ($_POST['credit_hours'] ?? '')); ?>" 
                        >
                        <?php if (isset($errors['credit_hours'])): ?>
                            <span class="error"><?php echo $errors['credit_hours']; ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="instructor_id">Instructor *</label>
                    <select id="instructor_id" name="instructor_id">
                        <option value="">---Select Instructor---</option>
                        <?php 
                        $instructors_result->data_seek(0);
                        $selected_instructor = $editMode ? $editData['instructor_id'] : ($_POST['instructor_id'] ?? '');
                        while ($instructor = $instructors_result->fetch_assoc()): 
                        ?>
                            <option value="<?php echo $instructor['instructor_id']; ?>" 
                                    <?php echo ($selected_instructor == $instructor['instructor_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($instructor['name']) . ' - ' . htmlspecialchars($instructor['designation'] ?? 'N/A'); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                    <?php if (isset($errors['instructor_id'])): ?>
                        <span class="error"><?php echo $errors['instructor_id']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="description">Course Description *</label>
                    <textarea id="description" 
                              name="description" 
                              placeholder="Enter detailed course description..."><?php echo htmlspecialchars($editMode ? $editData['description'] : ($_POST['description'] ?? '')); ?></textarea>
                    <?php if (isset($errors['description'])): ?>
                        <span class="error"><?php echo $errors['description']; ?></span>
                    <?php endif; ?>
                </div>

                <div style="text-align: right; margin-top: 20px;">
                    <?php if ($editMode): ?>
                        <button type="button" class="btn btn-secondary" onclick="window.location.reload()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary" onclick="resetForm()" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset
                        </button>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <i class="fas fa-<?php echo $editMode ? 'save' : 'plus'; ?>"></i> 
                        <?php echo $editMode ? 'Update Course' : 'Add Course'; ?>
                    </button>
                </div>
            </form>
        </div>

        <!-- Courses Section -->
        <div class="courses-section">
            <h2 class="section-title">
                <i class="fas fa-list"></i> All Courses
            </h2>
            
            <div class="courses-grid">
                <?php if ($courses_result->num_rows > 0): ?>
                    <?php while ($course = $courses_result->fetch_assoc()): ?>
                        <div class="course-card">
                            <div class="card-header">
                                <div class="card-actions">
                                    <a href="dashboard.php?page=enrollment&course_id=<?php echo $course['course_id']; ?>" class="btn btn-success btn-sm" title="Manage Enrollment">
                                        <i class="fas fa-user-plus"></i>
                                    </a>
                                    <button class="btn btn-warning btn-sm" onclick="editCourse(<?php echo $course['course_id']; ?>)" title="Edit Course">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-danger btn-sm" onclick="deleteCourse(<?php echo $course['course_id']; ?>)" title="Delete Course">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                                <h3 class="course-title"><?php echo htmlspecialchars($course['course_title']); ?></h3>
                                <span class="course-credit"><?php echo $course['credit_hours']; ?> Credit Hours</span>
                            </div>
                            <div class="card-body">
                                <p class="course-description"><?php echo htmlspecialchars($course['description']); ?></p>
                                
                                <!-- Instructor Information -->
                                <div class="instructor-info">
                                    <?php if (!empty($course['instructor_image']) && file_exists("../uploads/instructors/" . $course['instructor_image'])): ?>
                                        <img src="../uploads/instructors/<?php echo $course['instructor_image']; ?>" 
                                             alt="<?php echo htmlspecialchars($course['instructor_name']); ?>" 
                                             class="instructor-avatar">
                                    <?php else: ?>
                                        <div class="instructor-avatar default">
                                            <?php echo $course['instructor_name'] ? strtoupper(substr($course['instructor_name'], 0, 1)) : 'N/A'; ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="instructor-details">
                                        <h4><?php echo $course['instructor_name'] ? htmlspecialchars($course['instructor_name']) : 'No Instructor Assigned'; ?></h4>
                                        <p><?php echo $course['designation'] ? htmlspecialchars($course['designation']) : 'N/A'; ?></p>
                                        <p><?php echo $course['instructor_email'] ? htmlspecialchars($course['instructor_email']) : ''; ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="no-courses">
                        <i class="fas fa-book"></i>
                        <h3>No Courses Found</h3>
                        <p>Start by adding your first course to the system.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Form management functions
        function resetForm() {
            document.getElementById('courseForm').reset();
        }

        // Edit course function - now redirects to page with edit mode
        function editCourse(courseId) {
            // Create a form to submit the edit request with proper page context
            const form = document.createElement('form');
            form.method = 'GET';
            form.innerHTML = `
                <input type="hidden" name="page" value="courses">
                <input type="hidden" name="edit" value="${courseId}">
            `;
            document.body.appendChild(form);
            form.submit();
        }

        // Delete course function
        function deleteCourse(courseId) {
            if (confirm('Are you sure you want to delete this course? This action cannot be undone.')) {
                // Create a form and submit it
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="course_id" value="${courseId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Enhancement for enrollment button clicks
        document.addEventListener('DOMContentLoaded', function() {
            const enrollmentButtons = document.querySelectorAll('a[title="Manage Enrollment"]');
            enrollmentButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    // Add a subtle loading state
                    const icon = this.querySelector('i');
                    if (icon) {
                        icon.className = 'fas fa-spinner fa-spin';
                    }
                    this.style.opacity = '0.7';
                });
            });
        });

        // Auto-hide success messages
        setTimeout(() => {
            const successAlert = document.querySelector('.success');
            
            if (successAlert) {
                successAlert.style.transition = 'opacity 0.5s ease';
                successAlert.style.opacity = '0';
                setTimeout(() => successAlert.remove(), 500);
            }
        }, 5000);

        // Character counter for course title and description
        const titleInput = document.getElementById('course_title');
        const descriptionTextarea = document.getElementById('description');

        if (titleInput) {
            titleInput.addEventListener('input', function() {
                if (this.value.length > 100) {
                    this.value = this.value.substring(0, 100);
                }
            });
        }

        if (descriptionTextarea) {
            descriptionTextarea.addEventListener('input', function() {
                if (this.value.length > 500) {
                    this.value = this.value.substring(0, 500);
                }
            });
        }

        let formVisible = <?php echo $editMode ? 'true' : 'false'; ?>;

        function toggleCourseForm() {
            if (formVisible) {
                hideCourseForm();
            } else {
                showCourseForm();
            }
        }

        function showCourseForm() {
            const form = document.getElementById('courseFormSection');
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

        function hideCourseForm() {
            const form = document.getElementById('courseFormSection');
            const btn = document.getElementById('toggleFormBtn');
            const btnText = document.getElementById('toggleBtnText');
            const btnIcon = btn.querySelector('i');
            
            form.classList.remove('show');
            btnText.textContent = 'Add New Course';
            btnIcon.className = 'fas fa-plus-circle';
            btn.classList.remove('active');
            formVisible = false;
        }

        // Auto-show form if there are validation errors
        <?php if (!empty($errors) && !$editMode): ?>
            document.addEventListener('DOMContentLoaded', function() {
                showCourseForm();
            });
        <?php endif; ?>

        // Auto-hide form after successful submission
        <?php if ($success && !$editMode): ?>
            document.addEventListener('DOMContentLoaded', function() {
                setTimeout(() => {
                    hideCourseForm();
                }, 3000);
            });
        <?php endif; ?>
    </script>
</body>
</html>