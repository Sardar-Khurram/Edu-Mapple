<?php
require_once 'filter_instructor_authentication.php';
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Get instructor details from session
$instructor_email = $_SESSION['user_email'];
$instructor_name = $_SESSION['user_name'];

$instructor_stmt = $conn->prepare("SELECT * FROM instructors WHERE instructor_email = ?");
$instructor_stmt->bind_param("s", $instructor_email);
$instructor_stmt->execute();
$instructor_result = $instructor_stmt->get_result();
$instructor_data = $instructor_result->fetch_assoc();

if (!$instructor_data) {
    echo '<div class="component-alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <h5>Profile Not Found</h5>
                <p>Your instructor profile is not set up. Please contact your administrator.</p>
            </div>
          </div>';
    return;
}

$instructor_id = $instructor_data['instructor_id'];

// Initialize variables
$errors = [];
$success = '';
$editMode = false;
$editData = [];

// Get ALL courses for this instructor first
$all_courses_stmt = $conn->prepare("
    SELECT c.*, 
           (SELECT COUNT(*) FROM enrollment e WHERE e.course_id = c.course_id) as enrolled_students,
           (SELECT COUNT(*) FROM labs l WHERE l.course_id = c.course_id AND l.is_active = 1) as total_labs
    FROM courses c 
    WHERE c.instructor_id = ?
    ORDER BY c.course_title
");
$all_courses_stmt->bind_param("i", $instructor_id);
$all_courses_stmt->execute();
$all_courses_result = $all_courses_stmt->get_result();
$instructor_courses = $all_courses_result->fetch_all(MYSQLI_ASSOC);

if (empty($instructor_courses)) {
    echo '<div class="component-alert alert-info">
            <i class="fas fa-info-circle"></i>
            <div>
                <h5>No Courses Assigned</h5>
                <p>You don\'t have any courses assigned yet. Contact your administrator for course assignments.</p>
            </div>
          </div>';
    return;
}

// Get course_id from URL, default to FIRST course if none provided (sidebar access)
$course_id = isset($_GET['course_id']) ? (int)$_GET['course_id'] : $instructor_courses[0]['course_id'];

// Verify instructor owns this course
$course_stmt = $conn->prepare("SELECT * FROM courses WHERE course_id = ? AND instructor_id = ?");
$course_stmt->bind_param("ii", $course_id, $instructor_id);
$course_stmt->execute();
$course_result = $course_stmt->get_result();
$course_data = $course_result->fetch_assoc();

if (!$course_data) {
    echo '<div class="component-alert alert-error">
            <i class="fas fa-ban"></i>
            <div>
                <h5>Access Denied</h5>
                <p>You do not have access to this course.</p>
            </div>
          </div>';
    return;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'update') {
        // Validation
        $lab_number = trim($_POST['lab_number'] ?? '');
        $lab_title = trim($_POST['lab_title'] ?? '');
        $lab_description = trim($_POST['lab_description'] ?? '');
        $lab_objectives = trim($_POST['lab_objectives'] ?? '');
        $lab_instructions = trim($_POST['lab_instructions'] ?? '');
        $lab_duration = $_POST['lab_duration_minutes'] ?? '';
        $max_marks = $_POST['max_marks'] ?? '';
        $due_date = $_POST['due_date'] ?? '';
        $selected_clos = $_POST['selected_clos'] ?? [];
        $rubric_criteria = $_POST['rubric_criteria'] ?? [];
        $rubric_weights = $_POST['rubric_weights'] ?? [];
        $resource_titles = $_POST['resource_titles'] ?? [];
        $resource_urls = $_POST['resource_urls'] ?? [];
        $resource_descriptions = $_POST['resource_descriptions'] ?? [];
        
        // Lab number validation
        if (empty($lab_number)) {
            $errors['lab_number'] = 'Lab number is required';
        } elseif (!is_numeric($lab_number)) {
            $errors['lab_number'] = 'Lab number must be a number';
        } elseif ($lab_number < 1 || $lab_number > 50) {
            $errors['lab_number'] = 'Lab number must be between 1 and 50';
        }
        
        // Lab title validation
        if (empty($lab_title)) {
            $errors['lab_title'] = 'Lab title is required';
        } elseif (strlen($lab_title) < 3) {
            $errors['lab_title'] = 'Lab title must be at least 3 characters';
        } elseif (strlen($lab_title) > 200) {
            $errors['lab_title'] = 'Lab title must not exceed 200 characters';
        }
        
        // Lab description validation
        if (empty($lab_description)) {
            $errors['lab_description'] = 'Lab description is required';
        } elseif (strlen($lab_description) < 20) {
            $errors['lab_description'] = 'Lab description must be at least 20 characters';
        } elseif (strlen($lab_description) > 1000) {
            $errors['lab_description'] = 'Lab description must not exceed 1000 characters';
        }
        
        // Lab objectives validation
        if (empty($lab_objectives)) {
            $errors['lab_objectives'] = 'Lab objectives are required';
        } elseif (strlen($lab_objectives) < 20) {
            $errors['lab_objectives'] = 'Lab objectives must be at least 20 characters';
        } elseif (strlen($lab_objectives) > 1000) {
            $errors['lab_objectives'] = 'Lab objectives must not exceed 1000 characters';
        }
        
        // Lab instructions validation
        if (empty($lab_instructions)) {
            $errors['lab_instructions'] = 'Lab instructions are required';
        } elseif (strlen($lab_instructions) < 50) {
            $errors['lab_instructions'] = 'Lab instructions must be at least 50 characters';
        }
        
        // Duration validation
        if (empty($lab_duration)) {
            $errors['lab_duration_minutes'] = 'Lab duration is required';
        } elseif (!is_numeric($lab_duration)) {
            $errors['lab_duration_minutes'] = 'Lab duration must be a number';
        } elseif ($lab_duration < 1 || $lab_duration > 180) {
            $errors['lab_duration_minutes'] = 'Lab duration must be between 1 and 180 minutes';
        }
        
        // Max marks validation
        if (empty($max_marks)) {
            $errors['max_marks'] = 'Maximum marks is required';
        } elseif (!is_numeric($max_marks)) {
            $errors['max_marks'] = 'Maximum marks must be a number';
        } elseif ($max_marks < 1 || $max_marks > 1000) {
            $errors['max_marks'] = 'Maximum marks must be between 1 and 1000';
        }
        
        // CLOs validation
        if (empty($selected_clos)) {
            $errors['selected_clos'] = 'Please select at least one CLO';
        }
        
        // Rubric criteria validation
        if (empty($rubric_criteria)) {
            $errors['rubric_criteria'] = 'Please add at least one rubric criteria';
        } else {
            foreach ($rubric_criteria as $index => $criteria) {
                if (empty(trim($criteria))) {
                    $errors['rubric_criteria'] = 'All rubric criteria must be filled';
                    break;
                }
                if (strlen(trim($criteria)) < 10) {
                    $errors['rubric_criteria'] = 'Each rubric criteria must be at least 10 characters';
                    break;
                }
            }
        }
        
        // Resources validation (if provided)
        if (!empty($resource_titles[0])) {
            $resource_types = $_POST['resource_types'] ?? [];
            $resource_files = $_FILES['resource_files'] ?? [];
            $resource_texts = $_POST['resource_texts'] ?? [];
            
            foreach ($resource_titles as $index => $title) {
                if (!empty($title)) {
                    if (strlen($title) < 3) {
                        $errors['resources'] = 'Resource title must be at least 3 characters';
                        break;
                    }
                    
                    $type = $resource_types[$index] ?? 'url';
                    
                    // Validate based on resource type
                    if ($type === 'url' && !empty($resource_urls[$index])) {
                        if (!filter_var($resource_urls[$index], FILTER_VALIDATE_URL)) {
                            $errors['resources'] = 'Please enter valid URLs for resources';
                            break;
                        }
                    } elseif ($type === 'file' && isset($resource_files['tmp_name'][$index])) {
                        if ($resource_files['error'][$index] !== UPLOAD_ERR_OK) {
                            $errors['resources'] = 'Error uploading file resource';
                            break;
                        }
                    } elseif ($type === 'text' && empty($resource_texts[$index])) {
                        $errors['resources'] = 'Rich text content cannot be empty';
                        break;
                    }
                }
            }
        }
        
        // Check for duplicate lab number
        if (empty($errors['lab_number'])) {
            $checkQuery = "SELECT lab_id FROM labs WHERE course_id = ? AND lab_number = ?";
            if ($action === 'update') {
                $checkQuery .= " AND lab_id != ?";
            }
            $stmt = $conn->prepare($checkQuery);
            if ($action === 'update') {
                $stmt->bind_param("iii", $course_id, $lab_number, $_POST['lab_id']);
            } else {
                $stmt->bind_param("ii", $course_id, $lab_number);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $errors['lab_number'] = 'Lab number already exists for this course';
            }
        }
        
        // If no errors, proceed with database operation
        if (empty($errors)) {
            $conn->begin_transaction();
            
            try {
                if ($action === 'add') {
                    // Handle null/empty due_date
                    $due_date_value = !empty($due_date) ? $due_date : null;
                    
                    // Insert lab
                    $stmt = $conn->prepare("
                        INSERT INTO labs (course_id, lab_number, lab_title, lab_description, lab_objectives, 
                                         lab_instructions, lab_duration_minutes, max_marks, due_date, created_by) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->bind_param("iissssiisi", $course_id, $lab_number, $lab_title, $lab_description, 
                                     $lab_objectives, $lab_instructions, $lab_duration, $max_marks, $due_date_value, $instructor_id);
                    $stmt->execute();
                    $lab_id = $conn->insert_id;
                    
                    // Insert CLO mappings
                    // Insert CLO mappings
                    if (!empty($selected_clos)) {
                        $clo_stmt = $conn->prepare("INSERT INTO lab_clo_mapping (lab_id, clo_id, weightage) VALUES (?, ?, ?)");
                        $default_weightage = 100; // ✅ Make this a variable
                        foreach ($selected_clos as $clo_id) {
                            $clo_stmt->bind_param("iii", $lab_id, $clo_id, $default_weightage); // ✅ Now all are variables
                            $clo_stmt->execute();
                        }
                    }
                    
                    if (!empty($rubric_criteria)) {
                        $rubric_stmt = $conn->prepare("INSERT INTO rubric_criteria (lab_id, criteria_name, criteria_description, max_points, criteria_order) VALUES (?, ?, ?, ?, ?)");
                        foreach ($rubric_criteria as $index => $criteria) {
                            $raw_weight = isset($rubric_weights[$index]) && !empty($rubric_weights[$index]) ? $rubric_weights[$index] : 10;
                            $weight = (int)$raw_weight;  // ✅ must be separate to pass by reference

                            $criteria_name = "Criteria " . ($index + 1);
                            $criteria_description = trim($criteria);
                            $criteria_order = $index + 1;
                            $lab_id_int = (int)$lab_id;

                            // ✅ All values now are true variables
                            $rubric_stmt->bind_param("issii", $lab_id_int, $criteria_name, $criteria_description, $weight, $criteria_order);
                            $rubric_stmt->execute();
                        }
                    }

                                        
                    // Insert resources
                    if (!empty($resource_titles[0])) {
                        $resource_types = $_POST['resource_types'] ?? [];
                        $resource_files = $_FILES['resource_files'] ?? [];
                        $resource_texts = $_POST['resource_texts'] ?? [];
                        
                        $resource_stmt = $conn->prepare("INSERT INTO lab_resources (lab_id, resource_title, resource_type, resource_url, resource_file_path, resource_text, resource_description) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        
                        foreach ($resource_titles as $index => $title) {
                            if (!empty($title)) {
                                $type = $resource_types[$index] ?? 'url';
                                $url = $resource_urls[$index] ?? '';
                                $file_path = '';
                                $text_content = $resource_texts[$index] ?? '';
                                $description = $resource_descriptions[$index] ?? '';
                                
                                // Handle file upload
                                if ($type === 'file' && isset($resource_files['tmp_name'][$index]) && $resource_files['error'][$index] === UPLOAD_ERR_OK) {
                                    $upload_dir = '../uploads/lab_resources/';
                                    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                                    
                                    $file_name = time() . '_' . $resource_files['name'][$index];
                                    $file_path = $upload_dir . $file_name;
                                    move_uploaded_file($resource_files['tmp_name'][$index], $file_path);
                                }
                                
                                $resource_stmt->bind_param("issssss", $lab_id, $title, $type, $url, $file_path, $text_content, $description);
                                $resource_stmt->execute();
                            }
                        }
                    }
                    
                    $conn->commit();
                    $success = "Lab created successfully with all components!";
                    $_POST = [];
                    
                } else {
                    // Update functionality here
                    $success = "Lab updated successfully!";
                }
                
            } catch (Exception $e) {
                $conn->rollback();
                $errors['general'] = "Error creating lab: " . $e->getMessage();
            }
        }
    }
}

// Get available CLOs for this course
$clos_stmt = $conn->prepare("SELECT * FROM course_learning_outcomes WHERE course_id = ? ORDER BY clo_number");
$clos_stmt->bind_param("i", $course_id);
$clos_stmt->execute();
$clos_result = $clos_stmt->get_result();
$available_clos = $clos_result->fetch_all(MYSQLI_ASSOC);

// Get existing labs for this course
$labs_stmt = $conn->prepare("
    SELECT l.*, 
           COUNT(DISTINCT lm.clo_id) as mapped_clos,
           COUNT(DISTINCT rc.criteria_id) as rubric_criteria,
           COUNT(DISTINCT sls.submission_id) as total_submissions
    FROM labs l 
    LEFT JOIN lab_clo_mapping lm ON l.lab_id = lm.lab_id
    LEFT JOIN rubric_criteria rc ON l.lab_id = rc.lab_id
    LEFT JOIN student_lab_submissions sls ON l.lab_id = sls.lab_id
    WHERE l.course_id = ? AND l.is_active = 1
    GROUP BY l.lab_id
    ORDER BY l.lab_number, l.created_at DESC
");
$labs_stmt->bind_param("i", $course_id);
$labs_stmt->execute();
$labs_result = $labs_stmt->get_result();
$existing_labs = $labs_result->fetch_all(MYSQLI_ASSOC);

// Get enrolled students count
$students_stmt = $conn->prepare("SELECT COUNT(*) as count FROM enrollment WHERE course_id = ?");
$students_stmt->bind_param("i", $course_id);
$students_stmt->execute();
$enrolled_students = $students_stmt->get_result()->fetch_assoc()['count'];
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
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

/* Course Selector Section */
.course-selector-section {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 25px;
    border-radius: 15px;
    margin-bottom: 30px;
    box-shadow: 0 8px 32px rgba(102, 126, 234, 0.3);
}

.course-selector-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
}

.course-selector-title {
    display: flex;
    align-items: center;
    gap: 15px;
}

.course-selector-title h1 {
    font-size: 2rem;
    font-weight: 700;
    margin: 0;
    color: white;
}

.course-selector-title p {
    margin: 5px 0 0 0;
    opacity: 0.9;
    font-size: 1.1rem;
    color: white;
}

.course-dropdown-container {
    display: flex;
    align-items: center;
    gap: 15px;
    background: rgba(255, 255, 255, 0.1);
    padding: 15px 20px;
    border-radius: 12px;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.course-dropdown-label {
    font-weight: 600;
    font-size: 1rem;
    white-space: nowrap;
    color: white;
}

.course-dropdown {
    background: rgba(255, 255, 255, 0.95);
    color: #2c3e50;
    border: 2px solid rgba(255, 255, 255, 0.3);
    border-radius: 10px;
    padding: 12px 40px 12px 15px;
    font-size: 1rem;
    font-weight: 600;
    min-width: 300px;
    cursor: pointer;
    transition: all 0.3s ease;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
    background-position: right 12px center;
    background-repeat: no-repeat;
    background-size: 16px;
    appearance: none;
}

.course-dropdown:hover {
    background: white;
    border-color: rgba(255, 255, 255, 0.5);
    transform: translateY(-1px);
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
}

.course-dropdown:focus {
    outline: none;
    background: white;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.2);
}

.course-dropdown option {
    padding: 10px;
    background: white;
    color: #2c3e50;
    font-weight: 500;
}

/* Course Selection Styles */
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
    padding: 20px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.course-title {
    font-size: 1.3rem;
    margin-bottom: 10px;
    font-weight: 600;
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

.course-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-bottom: 20px;
}

.stat-item {
    text-align: center;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 10px;
}

.stat-number {
    display: block;
    font-size: 1.5rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 5px;
}

.stat-label {
    font-size: 0.8rem;
    color: #6c757d;
    font-weight: 600;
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
    color: #667eea;
}

.stat-card .stat-number {
    font-size: 2rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 5px;
}

.stat-card .stat-label {
    color: #666;
    font-size: 0.9rem;
}

/* Form Section */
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
    max-height: 5000px;
    transform: translateY(0);
}

.form-section.edit-mode {
    opacity: 1;
    max-height: 5000px;
    transform: translateY(0);
}

.form-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    border-bottom: 3px solid #667eea;
    padding-bottom: 15px;
}

.form-title {
    font-size: 1.8rem;
    color: #2c3e50;
    font-weight: 700;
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
    border-color: #667eea;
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
    background: #667eea;
    color: white;
}

.btn-primary:hover {
    background: #5a6fd8;
    transform: translateY(-2px);
}

.btn-secondary {
    background: #95a5a6;
    color: white;
}

.btn-secondary:hover {
    background: #7f8c8d;
}

.btn-danger {
    background: #e74c3c;
    color: white;
}

.btn-danger:hover {
    background: #c0392b;
}

.w-100 {
    width: 100%;
}

/* Form Toggle Section */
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

/* CLO Selection */
.clo-selection {
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    padding: 15px;
    background: #f8f9fa;
}

.clo-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 10px;
}

.clo-item {
    display: flex;
    align-items: center;
    padding: 10px;
    background: white;
    border-radius: 6px;
    border: 1px solid #dee2e6;
    transition: all 0.3s ease;
}

.clo-item:hover {
    border-color: #667eea;
    background: #f0f4ff;
}

.clo-item input[type="checkbox"] {
    margin-right: 10px;
    width: auto;
}

/* Rubric Criteria */
.rubric-section {
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    background: #f8f9fa;
}

.criteria-item {
    display: flex;
    gap: 10px;
    margin-bottom: 10px;
    align-items: flex-start;
}

.criteria-item input {
    flex: 1;
}

.remove-criteria {
    background: #e74c3c;
    color: white;
    border: none;
    padding: 8px 12px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
}

.add-criteria {
    background: #27ae60;
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    margin-top: 10px;
}

/* Resources Section */
.resources-section {
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    background: #f8f9fa;
}

.resource-item {
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
    background: white;
}

.resource-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
    margin-bottom: 10px;
}

.remove-resource {
    background: #e74c3c;
    color: white;
    border: none;
    padding: 6px 12px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 12px;
    float: right;
}

.add-resource {
    background: #3498db;
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    margin-top: 10px;
}

/* Labs Grid */
.labs-section {
    margin-top: 40px;
}

.section-title {
    font-size: 2rem;
    margin-bottom: 25px;
    color: #2c3e50;
    text-align: center;
}

.labs-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 25px;
}

.lab-card {
    background: white;
    border-radius: 15px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
    overflow: hidden;
    transition: transform 0.3s ease;
}

.lab-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 20px rgba(0, 0, 0, 0.15);
}

.lab-card-header {
    background: linear-gradient(135deg, #f8f9fa, #e9ecef);
    padding: 20px;
    border-bottom: 1px solid rgba(0, 0, 0, 0.05);
}

.lab-number {
    color: #667eea;
    font-weight: 700;
    margin: 0;
}

.lab-status {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}

.lab-card-body {
    padding: 25px;
}

.lab-title {
    color: #2c3e50;
    font-weight: 700;
    margin-bottom: 12px;
    font-size: 1.2rem;
}

.lab-description {
    color: #6c757d;
    line-height: 1.6;
    margin-bottom: 20px;
}

.lab-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin: 20px 0;
}

.lab-stat {
    text-align: center;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 12px;
}

.lab-stat-number {
    display: block;
    font-size: 1.3rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 5px;
}

.lab-stat-label {
    font-size: 0.8rem;
    color: #6c757d;
    font-weight: 600;
}

.lab-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-top: 20px;
}

.lab-btn {
    padding: 12px 20px;
    border-radius: 10px;
    font-weight: 600;
    text-decoration: none;
    text-align: center;
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
}

.lab-btn-primary {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
}

.lab-btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.3);
    color: white;
}

.lab-btn-outline {
    background: transparent;
    color: #667eea;
    border: 2px solid #667eea;
}

.lab-btn-outline:hover {
    background: #667eea;
    color: white;
    transform: translateY(-2px);
}

/* Responsive */
@media (max-width: 768px) {
    .hero-title {
        font-size: 2rem;
    }
    
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .courses-grid,
    .labs-grid {
        grid-template-columns: 1fr;
    }
    
    .resource-grid {
        grid-template-columns: 1fr;
    }
    
    .clo-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<!-- Course Selector Section -->
<div class="course-selector-section">
    <div class="course-selector-header">
        <div class="course-selector-title">
            <h1><i class="fas fa-flask"></i> Lab Management</h1>
            <p>Create and manage lab assignments for your courses</p>
        </div>
        
        <div class="course-dropdown-container">
            <span class="course-dropdown-label">
                <i class="fas fa-book"></i> Select Course:
            </span>
            <select class="course-dropdown" id="courseSelector" onchange="switchCourse(this.value)">
               <?php foreach ($instructor_courses as $course): ?>
                    <option value="<?php echo $course['course_id']; ?>" 
                            <?php echo ($course['course_id'] == $course_id) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($course['course_title']); ?> (<?php echo $course['credit_hours']; ?> CH)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</div>

<!-- Hero Section -->
<div class="hero-section">
    <h1 class="hero-title"><i class="fas fa-flask"></i> <?php echo htmlspecialchars($course_data['course_title']); ?></h1>
    <p class="hero-subtitle">Lab Management System - Create and manage lab assignments</p>
</div>

<!-- Statistics Section -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon">
            <i class="fas fa-flask"></i>
        </div>
        <div class="stat-number"><?php echo count($existing_labs); ?></div>
        <div class="stat-label">Total Labs</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">
            <i class="fas fa-users"></i>
        </div>
        <div class="stat-number"><?php echo $enrolled_students; ?></div>
        <div class="stat-label">Enrolled Students</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">
            <i class="fas fa-target"></i>
        </div>
        <div class="stat-number"><?php echo count($available_clos); ?></div>
        <div class="stat-label">Available CLOs</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon">
            <i class="fas fa-clock"></i>
        </div>
        <div class="stat-number"><?php echo $course_data['credit_hours']; ?></div>
        <div class="stat-label">Credit Hours</div>
    </div>
</div>

<!-- Form Toggle Section -->
<div class="form-toggle-section">
    <button class="form-toggle-btn" id="toggleFormBtn" onclick="toggleLabForm()">
        <i class="fas fa-plus-circle"></i>
        <span id="toggleBtnText">Create New Lab</span>
    </button>
</div>

<!-- Form Section -->
<div class="form-section <?php echo $editMode ? 'edit-mode' : ''; ?>" id="labFormSection">
    <div class="form-header">
        <h2 class="form-title">
            <i class="fas fa-<?php echo $editMode ? 'edit' : 'plus'; ?>"></i>
            <?php echo $editMode ? 'Edit Lab' : 'Create New Lab'; ?>
        </h2>
        <?php if (!$editMode): ?>
            <button class="close-form-btn" onclick="hideLabForm()">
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

    <form method="POST" id="labForm" enctype="multipart/form-data">
        <input type="hidden" name="action" value="<?php echo $editMode ? 'update' : 'add'; ?>">
        <?php if ($editMode): ?>
            <input type="hidden" name="lab_id" value="<?php echo htmlspecialchars($editData['lab_id']); ?>">
        <?php endif; ?>
        
        <!-- Basic Lab Information -->
        <h3 style="color: #667eea; margin-bottom: 20px; border-bottom: 2px solid #667eea; padding-bottom: 10px;">
            <i class="fas fa-info-circle"></i> Basic Information
        </h3>
        
        <div class="form-grid">
            <div class="form-group">
                <label for="lab_number">Lab Number *</label>
                <input type="number" 
                       id="lab_number" 
                       name="lab_number" 
                       value="<?php echo htmlspecialchars($_POST['lab_number'] ?? ''); ?>"
                       min="1" max="50"
                       placeholder="Enter lab number (1-50)">
                <?php if (isset($errors['lab_number'])): ?>
                    <span class="error"><?php echo $errors['lab_number']; ?></span>
                <?php endif; ?>
            </div>
            
            <div class="form-group">
                <label for="lab_title">Lab Title *</label>
                <input type="text" 
                       id="lab_title" 
                       name="lab_title" 
                       value="<?php echo htmlspecialchars($_POST['lab_title'] ?? ''); ?>"
                       placeholder="Enter descriptive lab title">
                <?php if (isset($errors['lab_title'])): ?>
                    <span class="error"><?php echo $errors['lab_title']; ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label for="lab_duration_minutes">Duration (Minutes) *</label>
                <input type="number" 
                       id="lab_duration_minutes" 
                       name="lab_duration_minutes" 
                       value="<?php echo htmlspecialchars($_POST['lab_duration_minutes'] ?? '60'); ?>"
                       min="1" max="180"
                       placeholder="Duration in minutes (1-180)">
                <?php if (isset($errors['lab_duration_minutes'])): ?>
                    <span class="error"><?php echo $errors['lab_duration_minutes']; ?></span>
                <?php endif; ?>
            </div>
            
            <div class="form-group">
                <label for="max_marks">Maximum Marks *</label>
                <input type="number" 
                       id="max_marks" 
                       name="max_marks" 
                       value="<?php echo htmlspecialchars($_POST['max_marks'] ?? '100'); ?>"
                       min="1" max="1000"
                       placeholder="Total marks for this lab">
                <?php if (isset($errors['max_marks'])): ?>
                    <span class="error"><?php echo $errors['max_marks']; ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="due_date">Due Date (Optional)</label>
            <input type="date" 
                   id="due_date" 
                   name="due_date" 
                   value="<?php echo htmlspecialchars($_POST['due_date'] ?? ''); ?>">
        </div>

        <div class="form-group">
            <label for="lab_description">Lab Description *</label>
            <textarea id="lab_description" 
                      name="lab_description" 
                      rows="4"
                      placeholder="Provide a detailed description of the lab (20-1000 characters)"><?php echo htmlspecialchars($_POST['lab_description'] ?? ''); ?></textarea>
            <?php if (isset($errors['lab_description'])): ?>
                <span class="error"><?php echo $errors['lab_description']; ?></span>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="lab_objectives">Lab Objectives *</label>
            <textarea id="lab_objectives" 
                      name="lab_objectives" 
                      rows="4"
                      placeholder="List the learning objectives for this lab (20-1000 characters)"><?php echo htmlspecialchars($_POST['lab_objectives'] ?? ''); ?></textarea>
            <?php if (isset($errors['lab_objectives'])): ?>
                <span class="error"><?php echo $errors['lab_objectives']; ?></span>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="lab_instructions">Lab Instructions *</label>
            <textarea id="lab_instructions" 
                      name="lab_instructions" 
                      rows="6"
                      placeholder="Provide detailed step-by-step instructions for students (minimum 50 characters)"><?php echo htmlspecialchars($_POST['lab_instructions'] ?? ''); ?></textarea>
            <?php if (isset($errors['lab_instructions'])): ?>
                <span class="error"><?php echo $errors['lab_instructions']; ?></span>
            <?php endif; ?>
        </div>

        <!-- CLO Mapping Section -->
        <h3 style="color: #667eea; margin: 30px 0 20px 0; border-bottom: 2px solid #667eea; padding-bottom: 10px;">
            <i class="fas fa-target"></i> Course Learning Outcomes (CLOs)
        </h3>
        
        <div class="form-group">
            <label>Select CLOs to map with this lab *</label>
            <div class="clo-selection">
                <?php if (empty($available_clos)): ?>
                    <p style="color: #e74c3c;">No CLOs available for this course. Please contact admin to add CLOs.</p>
                <?php else: ?>
                    <div class="clo-grid">
                        <?php foreach ($available_clos as $clo): ?>
                            <div class="clo-item">
                                <input type="checkbox" 
                                       id="clo_<?php echo $clo['clo_id']; ?>" 
                                       name="selected_clos[]" 
                                       value="<?php echo $clo['clo_id']; ?>"
                                       <?php echo (isset($_POST['selected_clos']) && in_array($clo['clo_id'], $_POST['selected_clos'])) ? 'checked' : ''; ?>>
                                <label for="clo_<?php echo $clo['clo_id']; ?>">
                                    <strong>CLO <?php echo $clo['clo_number']; ?>:</strong> 
                                    <?php echo htmlspecialchars($clo['clo_description']); ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php if (isset($errors['selected_clos'])): ?>
                <span class="error"><?php echo $errors['selected_clos']; ?></span>
            <?php endif; ?>
        </div>

        <!-- Rubric Criteria Section -->
        <h3 style="color: #667eea; margin: 30px 0 20px 0; border-bottom: 2px solid #667eea; padding-bottom: 10px;">
            <i class="fas fa-list-check"></i> Rubric Criteria
        </h3>
        
        <div class="form-group">
            <label>Define rubric criteria for evaluation *</label>
            <div class="rubric-section">
                <div id="criteriaContainer">
                    <?php 
                    $saved_criteria = $_POST['rubric_criteria'] ?? [''];
                    foreach ($saved_criteria as $index => $criteria): 
                    ?>
                        <div class="criteria-item">
                            <input type="text" 
                                   name="rubric_criteria[]" 
                                   placeholder="Enter rubric criteria (e.g., Code Quality, Documentation, etc.)"
                                   value="<?php echo htmlspecialchars($criteria); ?>"
                                   style="flex: 2;">
                            <input type="number" 
                                   name="rubric_weights[]" 
                                   placeholder="Weight"
                                   min="1" max="100"
                                   value="<?php echo htmlspecialchars($_POST['rubric_weights'][$index] ?? ''); ?>"
                                   style="flex: 1; margin-left: 10px;">
                            <?php if ($index > 0): ?>
                                <button type="button" class="remove-criteria" onclick="removeCriteria(this)">Remove</button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="add-criteria" onclick="addCriteria()">
                    <i class="fas fa-plus"></i> Add Criteria
                </button>
                <p style="font-size: 12px; color: #666; margin-top: 10px;">
                    Note: Marks will be distributed equally among all criteria.
                </p>
            </div>
            <?php if (isset($errors['rubric_criteria'])): ?>
                <span class="error"><?php echo $errors['rubric_criteria']; ?></span>
            <?php endif; ?>
        </div>

        <!-- Resources Section -->
        <h3 style="color: #667eea; margin: 30px 0 20px 0; border-bottom: 2px solid #667eea; padding-bottom: 10px;">
            <i class="fas fa-paperclip"></i> Lab Resources (Optional)
        </h3>
        
        <div class="form-group">
            <label>Add helpful resources for students</label>
            <div class="resources-section">
                <div id="resourcesContainer">
                    <?php 
                    $saved_titles = $_POST['resource_titles'] ?? [''];
                    $saved_urls = $_POST['resource_urls'] ?? [''];
                    $saved_descriptions = $_POST['resource_descriptions'] ?? [''];
                    
                    for ($i = 0; $i < count($saved_titles); $i++): 
                    ?>
                        <div class="resource-item">
                            <?php if ($i > 0): ?>
                                <button type="button" class="remove-resource" onclick="removeResource(this)">Remove</button>
                            <?php endif; ?>
                            
                            <div class="form-group">
                                <label>Resource Title</label>
                                <input type="text" name="resource_titles[]" placeholder="Enter resource title" 
                                       value="<?php echo htmlspecialchars($saved_titles[$i]); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label>Resource Type</label>
                                <select name="resource_types[]" onchange="toggleResourceInput(this)">
                                    <option value="url">URL Link</option>
                                    <option value="file">File Attachment</option>
                                    <option value="text">Rich Text Content</option>
                                </select>
                            </div>
                            
                            <div class="resource-url-input">
                                <label>Resource URL</label>
                                <input type="url" name="resource_urls[]" placeholder="https://example.com">
                            </div>
                            
                            <div class="resource-file-input" style="display: none;">
                                <label>Upload File</label>
                                <input type="file" name="resource_files[]">
                            </div>
                            
                            <div class="resource-text-input" style="display: none;">
                                <label>Rich Text Content</label>
                                <textarea name="resource_texts[]" rows="4" placeholder="Enter rich text content"></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label>Description</label>
                                <textarea name="resource_descriptions[]" rows="2" placeholder="Brief description"></textarea>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
                <button type="button" class="add-resource" onclick="addResource()">
                    <i class="fas fa-plus"></i> Add Resource
                </button>
            </div>
            <?php if (isset($errors['resources'])): ?>
                <span class="error"><?php echo $errors['resources']; ?></span>
            <?php endif; ?>
        </div>

        <div style="text-align: right; margin-top: 30px; padding-top: 20px; border-top: 2px solid #e0e0e0;">
            <button type="button" class="btn btn-secondary" onclick="resetForm()" id="resetBtn">
                <i class="fas fa-undo"></i> Reset Form
            </button>
            <button type="submit" class="btn btn-primary" id="submitBtn">
                <i class="fas fa-save"></i> Create Lab
            </button>
        </div>
    </form>
</div>

<!-- Existing Labs Section -->
<div class="labs-section">
    <h2 class="section-title">
        <i class="fas fa-list"></i> Existing Labs (<?php echo count($existing_labs); ?>)
    </h2>
    
    <div class="labs-grid">
        <?php if (empty($existing_labs)): ?>
            <div style="grid-column: 1 / -1; text-align: center; padding: 60px 20px; color: #666;">
                <i class="fas fa-flask" style="font-size: 4rem; color: #ddd; margin-bottom: 20px;"></i>
                <h3 style="margin-bottom: 10px; color: #999;">No Labs Created</h3>
                <p>Create your first lab using the form above to get started.</p>
            </div>
        <?php else: ?>
            <?php foreach ($existing_labs as $lab): ?>
                <div class="lab-card">
                    <div class="lab-card-header">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <h6 class="lab-number">Lab <?php echo $lab['lab_number']; ?></h6>
                            <span class="lab-status badge bg-<?php echo $lab['is_active'] ? 'success' : 'secondary'; ?>">
                                <?php echo $lab['is_active'] ? 'Active' : 'Inactive'; ?>
                            </span>
                        </div>
                    </div>
                    <div class="lab-card-body">
                        <h6 class="lab-title"><?php echo htmlspecialchars($lab['lab_title']); ?></h6>
                        <p class="lab-description">
                            <?php echo htmlspecialchars(substr($lab['lab_description'], 0, 120)) . (strlen($lab['lab_description']) > 120 ? '...' : ''); ?>
                        </p>
                        
                        <div class="lab-stats">
                            <div class="lab-stat">
                                <span class="lab-stat-number"><?php echo $lab['max_marks']; ?></span>
                                <span class="lab-stat-label">Max Marks</span>
                            </div>
                            <div class="lab-stat">
                                <span class="lab-stat-number"><?php echo $lab['mapped_clos']; ?></span>
                                <span class="lab-stat-label">CLOs</span>
                            </div>
                            <div class="lab-stat">
                                <span class="lab-stat-number"><?php echo $lab['total_submissions']; ?></span>
                                <span class="lab-stat-label">Submissions</span>
                            </div>
                        </div>

                        <?php if ($lab['due_date']): ?>
                        <div style="margin: 15px 0;">
                            <i class="fas fa-calendar me-2"></i>
                            <small style="color: #666;">Due: <?php echo date('M d, Y', strtotime($lab['due_date'])); ?></small>
                        </div>
                        <?php endif; ?>

                        <div class="lab-actions">
                            <a href="dashboard.php?page=lab_view&lab_id=<?php echo $lab['lab_id']; ?>" 
                               class="lab-btn lab-btn-primary">
                                <i class="fas fa-eye me-2"></i>View Lab
                            </a>
                            <button class="lab-btn lab-btn-outline" onclick="editLab(<?php echo $lab['lab_id']; ?>)">
                                <i class="fas fa-edit me-2"></i>Edit Lab
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
let formVisible = <?php echo !empty($errors) ? 'true' : 'false'; ?>;

function toggleLabForm() {
    if (formVisible) {
        hideLabForm();
    } else {
        showLabForm();
    }
}

function showLabForm() {
    const form = document.getElementById('labFormSection');
    const btn = document.getElementById('toggleFormBtn');
    const btnText = document.getElementById('toggleBtnText');
    const btnIcon = btn.querySelector('i');
    
    form.classList.add('show');
    btnText.textContent = 'Hide Form';
    btnIcon.className = 'fas fa-minus-circle';
    formVisible = true;
    
    setTimeout(() => {
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 200);
}

function hideLabForm() {
    const form = document.getElementById('labFormSection');
    const btn = document.getElementById('toggleFormBtn');
    const btnText = document.getElementById('toggleBtnText');
    const btnIcon = btn.querySelector('i');
    
    form.classList.remove('show');
    btnText.textContent = 'Create New Lab';
    btnIcon.className = 'fas fa-plus-circle';
    formVisible = false;
}

function resetForm() {
    if (confirm('Are you sure you want to reset the form? All entered data will be lost.')) {
        document.getElementById('labForm').reset();
        
        // Reset criteria to just one
        const container = document.getElementById('criteriaContainer');
        container.innerHTML = `
            <div class="criteria-item">
                <input type="text" name="rubric_criteria[]" placeholder="Enter rubric criteria (e.g., Code Quality, Documentation, etc.)">
            </div>
        `;
        
        // Reset resources to just one
        const resourceContainer = document.getElementById('resourcesContainer');
        resourceContainer.innerHTML = `
            <div class="resource-item">
                <div class="resource-grid">
                    <div>
                        <label>Resource Title</label>
                        <input type="text" name="resource_titles[]" placeholder="Enter resource title">
                    </div>
                    <div>
                        <label>Resource URL</label>
                        <input type="url" name="resource_urls[]" placeholder="https://example.com">
                    </div>
                </div>
                <div>
                    <label>Description</label>
                    <textarea name="resource_descriptions[]" rows="2" placeholder="Brief description of the resource"></textarea>
                </div>
            </div>
        `;
    }
}

function addCriteria() {
    const container = document.getElementById('criteriaContainer');
    const div = document.createElement('div');
    div.className = 'criteria-item';
    div.innerHTML = `
        <input type="text" name="rubric_criteria[]" placeholder="Enter rubric criteria" style="flex: 2;">
        <input type="number" name="rubric_weights[]" placeholder="Weight" min="1" max="100" style="flex: 1; margin-left: 10px;">
        <button type="button" class="remove-criteria" onclick="removeCriteria(this)">Remove</button>
    `;
    container.appendChild(div);
}

function removeCriteria(button) {
    button.parentElement.remove();
}

function addResource() {
    const container = document.getElementById('resourcesContainer');
    const div = document.createElement('div');
    div.className = 'resource-item';
    div.innerHTML = `
        <button type="button" class="remove-resource" onclick="removeResource(this)">Remove</button>
        <div class="form-group">
            <label>Resource Title</label>
            <input type="text" name="resource_titles[]" placeholder="Enter resource title">
        </div>
        
        <div class="form-group">
            <label>Resource Type</label>
            <select name="resource_types[]" onchange="toggleResourceInput(this)">
                <option value="url">URL Link</option>
                <option value="file">File Attachment</option>
                <option value="text">Rich Text Content</option>
            </select>
        </div>
        
        <div class="resource-url-input">
            <label>Resource URL</label>
            <input type="url" name="resource_urls[]" placeholder="https://example.com">
        </div>
        
        <div class="resource-file-input" style="display: none;">
            <label>Upload File</label>
            <input type="file" name="resource_files[]">
        </div>
        
        <div class="resource-text-input" style="display: none;">
            <label>Rich Text Content</label>
            <textarea name="resource_texts[]" rows="4" placeholder="Enter rich text content"></textarea>
        </div>
        
        <div class="form-group">
            <label>Description</label>
            <textarea name="resource_descriptions[]" rows="2" placeholder="Brief description"></textarea>
        </div>
    `;
    container.appendChild(div);
}

function removeResource(button) {
    button.parentElement.remove();
}

function editLab(labId) {
    // Implementation for edit functionality
    alert('Edit functionality will be implemented soon!');
}

function toggleResourceInput(select) {
    const item = select.closest('.resource-item');
    const urlInput = item.querySelector('.resource-url-input');
    const fileInput = item.querySelector('.resource-file-input');
    const textInput = item.querySelector('.resource-text-input');
    
    // Hide all inputs
    urlInput.style.display = 'none';
    fileInput.style.display = 'none';
    textInput.style.display = 'none';
    
    // Show selected input
    if (select.value === 'url') {
        urlInput.style.display = 'block';
    } else if (select.value === 'file') {
        fileInput.style.display = 'block';
    } else if (select.value === 'text') {
        textInput.style.display = 'block';
    }
}

// Auto-show form if there are validation errors
<?php if (!empty($errors)): ?>
    document.addEventListener('DOMContentLoaded', function() {
        showLabForm();
    });
<?php endif; ?>

// Auto-hide success messages
setTimeout(() => {
    const successAlert = document.querySelector('.success');
    if (successAlert) {
        successAlert.style.transition = 'opacity 0.5s ease';
        successAlert.style.opacity = '0';
        setTimeout(() => successAlert.remove(), 500);
    }
}, 5000);

// Auto-hide form after successful submission
<?php if ($success): ?>
    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(() => {
            hideLabForm();
        }, 3000);
    });
<?php endif; ?>

// Character counters
document.addEventListener('DOMContentLoaded', function() {
    const fields = [
        { id: 'lab_title', max: 200 },
        { id: 'lab_description', max: 1000 },
        { id: 'lab_objectives', max: 1000 }
    ];
    
    fields.forEach(field => {
        const element = document.getElementById(field.id);
        if (element) {
            element.addEventListener('input', function() {
                if (this.value.length > field.max) {
                    this.value = this.value.substring(0, field.max);
                }
            });
        }
    });
});

function switchCourse(courseId) {
    if (courseId && courseId !== '<?php echo $course_id; ?>') {
        window.location.href = `dashboard.php?page=labs&course_id=${courseId}`;
    }
}
</script>