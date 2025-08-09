<?php
// Include authentication filter
require_once "../registration_filter.php";

// Check if user is admin
if ($_SESSION['user_role'] !== 'admin') {
    header('Location: ../authentication/login.php');
    exit();
}

// CLO Creation Management
require_once "../db.php";

$db = new Database();
$conn = $db->conn;

$message = '';
$messageType = '';

// Handle CLO creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_clo') {
    $course_id = intval($_POST['course_id']);
    $clo_number = trim($_POST['clo_number']);
    $clo_description = trim($_POST['clo_description']);
    $clo_level = $_POST['clo_level'];
    
    // BACKEND VALIDATION ONLY
    $errors = [];
    
    if (empty($course_id)) {
        $errors['course_id'] = "Please select a course";
    }
    
    if (empty($clo_number)) {
        $errors['clo_number'] = "CLO number is required";
    } elseif (!preg_match('/^CLO-\d+$/', $clo_number)) {
        $errors['clo_number'] = "CLO number must be in format 'CLO-1', 'CLO-2', etc.";
    }
    
    if (empty($clo_description)) {
        $errors['clo_description'] = "CLO description is required";
    } elseif (strlen($clo_description) < 10) {
        $errors['clo_description'] = "CLO description must be at least 10 characters";
    }
    
    if (empty($clo_level)) {
        $errors['clo_level'] = "Please select a Bloom's taxonomy level";
    }
    
    // Check for duplicate CLO number in same course
    if (empty($errors['clo_number']) && empty($errors['course_id'])) {
        $check_stmt = $conn->prepare("SELECT clo_id FROM course_learning_outcomes WHERE course_id = ? AND clo_number = ?");
        $check_stmt->bind_param("is", $course_id, $clo_number);
        $check_stmt->execute();
        if ($check_stmt->get_result()->num_rows > 0) {
            $errors['clo_number'] = "CLO number already exists for this course";
        }
    }
    
    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("INSERT INTO course_learning_outcomes (course_id, clo_number, clo_description, clo_level) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $course_id, $clo_number, $clo_description, $clo_level);
            
            if ($stmt->execute()) {
                $message = "CLO created successfully!";
                $messageType = 'success';
            } else {
                $message = "Error creating CLO: " . $conn->error;
                $messageType = 'error';
            }
        } catch (Exception $e) {
            $message = "Error creating CLO: " . $e->getMessage();
            $messageType = 'error';
        }
    } else {
        $message = "Please fix the errors below";
        $messageType = 'error';
    }
}

// Handle CLO deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_clo') {
    $clo_id = intval($_POST['clo_id']);
    
    try {
        $stmt = $conn->prepare("DELETE FROM course_learning_outcomes WHERE clo_id = ?");
        $stmt->bind_param("i", $clo_id);
        
        if ($stmt->execute()) {
            $message = "CLO deleted successfully!";
            $messageType = 'success';
        } else {
            $message = "Error deleting CLO";
            $messageType = 'error';
        }
    } catch (Exception $e) {
        $message = "Error deleting CLO: " . $e->getMessage();
        $messageType = 'error';
    }
}

// Get all courses
$courses_stmt = $conn->prepare("SELECT course_id, course_title FROM courses ORDER BY course_title");
$courses_stmt->execute();
$courses = $courses_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get CLOs for selected course - FIXED VERSION
$selected_course_id = null;

// Get course ID from GET or POST
if (isset($_GET['course_id'])) {
    $selected_course_id = intval($_GET['course_id']);
} elseif (isset($_POST['course_id'])) {
    $selected_course_id = intval($_POST['course_id']);
}

$clos = [];

if ($selected_course_id) {
    // Use simple query without JOIN to avoid issues
    $clos_stmt = $conn->prepare("SELECT * FROM course_learning_outcomes WHERE course_id = ? ORDER BY clo_number");
    $clos_stmt->bind_param("i", $selected_course_id);
    $clos_stmt->execute();
    $clos = $clos_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CLO Creation - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>
    <style>
        .page-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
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

        .page-header h1 {
            font-size: 28px;
            font-weight: 700;
            margin: 0;
            position: relative;
            z-index: 2;
        }

        .page-header p {
            margin: 10px 0 0 0;
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }

        .course-selection {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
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

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #fff;
            box-sizing: border-box;
        }

        .form-control:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        .btn-danger {
            background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
            color: white;
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.4);
        }

        .clo-creation-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #f8f9fa;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }

        .card-header h3 {
            margin: 0;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .clo-list {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .clo-item {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 4px solid #667eea;
            position: relative;
            transition: all 0.3s ease;
        }

        .clo-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }

        .clo-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 10px;
        }

        .clo-number {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 5px 12px;
            border-radius: 15px;
            font-weight: 600;
            font-size: 14px;
        }

        .clo-level {
            background: #e9ecef;
            color: #495057;
            padding: 5px 10px;
            border-radius: 10px;
            font-size: 12px;
            text-transform: capitalize;
            margin-left: 10px;
        }

        .clo-description {
            margin: 10px 0;
            color: #2c3e50;
            line-height: 1.6;
        }

        .clo-actions {
            position: absolute;
            top: 15px;
            right: 15px;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: none;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: space-between;
            animation: slideIn 0.3s ease-out;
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

        .alert.fade-out {
            animation: slideOut 0.3s ease-out forwards;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #dc3545;
        }

        .alert-content {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 1;
        }

        .alert-close {
            background: none;
            border: none;
            font-size: 18px;
            cursor: pointer;
            color: inherit;
            padding: 5px;
            border-radius: 50%;
            transition: all 0.2s ease;
            opacity: 0.7;
        }

        .alert-close:hover {
            opacity: 1;
            background: rgba(0,0,0,0.1);
        }

        .alert-progress {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 3px;
            background: rgba(0,0,0,0.2);
            border-radius: 0 0 10px 10px;
            transition: width 5s linear;
        }

        .alert-success .alert-progress {
            background: #28a745;
        }

        .alert-error .alert-progress {
            background: #dc3545;
        }

        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .clo-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            border-top: 4px solid #667eea;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #6c757d;
            font-size: 14px;
        }

        .grid-layout {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }

        @media (max-width: 768px) {
            .grid-layout {
                grid-template-columns: 1fr;
            }
        }

        .ck-editor__editable {
            min-height: 150px;
        }
        
        /* Fix for form validation */
        .ck-hidden {
            display: none !important;
        }

        .error {
    color: #dc3545;
    font-size: 14px;
    margin-top: 5px;
    display: block;
}

.form-control.error {
    border-color: #dc3545;
    box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1);
}

.course-cards-section {
    background: white;
    border-radius: 15px;
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
}

.section-header {
    text-align: center;
    margin-bottom: 30px;
}

.section-header h3 {
    color: #2c3e50;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}

.section-header p {
    color: #6c757d;
    margin: 0;
}

.course-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
}

.course-card {
    background: #f8f9fa;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 20px;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.course-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
    border-color: #667eea;
}

.course-card.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-color: #667eea;
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
}

.course-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 15px;
}

.course-card-header h4 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
    flex: 1;
    margin-right: 10px;
}

.clo-count-badge {
    background: rgba(102, 126, 234, 0.1);
    color: #667eea;
    padding: 5px 12px;
    border-radius: 15px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.course-card.active .clo-count-badge {
    background: rgba(255,255,255,0.2);
    color: white;
}

.course-card-footer {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #6c757d;
    font-size: 14px;
}

.course-card.active .course-card-footer {
    color: rgba(255,255,255,0.9);
}

.btn-edit, .btn-delete {
    border: none;
    padding: 8px 10px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    margin-left: 5px;
    transition: all 0.2s ease;
}

.btn-edit {
    background: #ffc107;
    color: #212529;
}

.btn-edit:hover {
    background: #e0a800;
    transform: translateY(-1px);
}

.btn-delete {
    background: #dc3545;
    color: white;
}

.btn-delete:hover {
    background: #c82333;
    transform: translateY(-1px);
}
    </style>
</head>
<body>
    <!-- Page Header -->
    <div class="page-header">
        <h1><i class="fas fa-bullseye"></i> Course Learning Outcomes (CLO) Management</h1>
        <p>Create and manage learning outcomes for your courses</p>
    </div>

    <!-- Alert Messages -->
    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?>" id="alertMessage">
            <div class="alert-content">
                <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
            <button type="button" class="alert-close" onclick="closeAlert()">
                <i class="fas fa-times"></i>
            </button>
            <div class="alert-progress" id="alertProgress"></div>
        </div>
    <?php endif; ?>

    <!-- Course Selection -->
    <div class="course-selection">
        <div class="card-header">
            <h3><i class="fas fa-book"></i> Select Course</h3>
        </div>
        <form method="GET" action="">
            <input type="hidden" name="page" value="create-clos">
            <div class="form-group">
                <label for="course_id">Choose a course to manage CLOs:</label>
                <select name="course_id" id="course_id" class="form-control" onchange="this.form.submit()">
                    <option value="">Select a course...</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?php echo $course['course_id']; ?>" 
                                <?php echo ($selected_course_id == $course['course_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($course['course_title']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <!-- Course Cards Section -->
    <div class="course-cards-section">
        <div class="section-header">
            <h3><i class="fas fa-book"></i> Select Course to Manage CLOs</h3>
            <p>Click on any course card to view and manage its CLOs</p>
        </div>
        
        <div class="course-cards-grid">
            <?php foreach ($courses as $course): ?>
                <?php
                // Get CLO count for this course
                $count_stmt = $conn->prepare("SELECT COUNT(*) as clo_count FROM course_learning_outcomes WHERE course_id = ?");
                $count_stmt->bind_param("i", $course['course_id']);
                $count_stmt->execute();
                $clo_count = $count_stmt->get_result()->fetch_assoc()['clo_count'];
                ?>
                <div class="course-card <?php echo ($selected_course_id == $course['course_id']) ? 'active' : ''; ?>" 
                     onclick="selectCourse(<?php echo $course['course_id']; ?>)">
                    <div class="course-card-header">
                        <h4><?php echo htmlspecialchars($course['course_title']); ?></h4>
                        <div class="clo-count-badge"><?php echo $clo_count; ?> CLOs</div>
                    </div>
                    <div class="course-card-footer">
                        <i class="fas fa-bullseye"></i>
                        <span>Manage Learning Outcomes</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($selected_course_id): ?>
        <!-- CLO Statistics -->
        <div class="clo-stats">
            <div class="stat-card">
                <div class="stat-value"><?php echo count($clos); ?></div>
                <div class="stat-label">Total CLOs</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo count(array_filter($clos, function($clo) { return $clo['clo_level'] === 'application'; })); ?></div>
                <div class="stat-label">Application Level</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo count(array_filter($clos, function($clo) { return $clo['clo_level'] === 'analysis'; })); ?></div>
                <div class="stat-label">Analysis Level</div>
            </div>
        </div>

        <div class="grid-layout">
            <!-- CLO Creation Form -->
            <div class="clo-creation-card">
                <div class="card-header">
                    <h3><i class="fas fa-plus-circle"></i> Create New CLO</h3>
                </div>
                <form method="POST" action="" id="cloForm">
                    <input type="hidden" name="action" value="create_clo">
                    <input type="hidden" name="course_id" value="<?php echo $selected_course_id; ?>">
                    
                    <div class="form-group">
                        <label for="clo_number">CLO Number:</label>
                        <input type="text" id="clo_number" name="clo_number" 
                               class="form-control <?php echo isset($errors['clo_number']) ? 'error' : ''; ?>" 
                               placeholder="e.g., CLO-1, CLO-2"
                               value="<?php echo htmlspecialchars($_POST['clo_number'] ?? ''); ?>">
                        <?php if (isset($errors['clo_number'])): ?>
                            <span class="error"><?php echo $errors['clo_number']; ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="clo_level">Bloom's Taxonomy Level:</label>
                        <select id="clo_level" name="clo_level" 
                                class="form-control <?php echo isset($errors['clo_level']) ? 'error' : ''; ?>">
                            <option value="">Select level...</option>
                            <option value="knowledge" <?php echo ($_POST['clo_level'] ?? '') === 'knowledge' ? 'selected' : ''; ?>>Knowledge</option>
                            <option value="comprehension" <?php echo ($_POST['clo_level'] ?? '') === 'comprehension' ? 'selected' : ''; ?>>Comprehension</option>
                            <option value="application" <?php echo ($_POST['clo_level'] ?? '') === 'application' ? 'selected' : ''; ?>>Application</option>
                            <option value="analysis" <?php echo ($_POST['clo_level'] ?? '') === 'analysis' ? 'selected' : ''; ?>>Analysis</option>
                            <option value="synthesis" <?php echo ($_POST['clo_level'] ?? '') === 'synthesis' ? 'selected' : ''; ?>>Synthesis</option>
                            <option value="evaluation" <?php echo ($_POST['clo_level'] ?? '') === 'evaluation' ? 'selected' : ''; ?>>Evaluation</option>
                        </select>
                        <?php if (isset($errors['clo_level'])): ?>
                            <span class="error"><?php echo $errors['clo_level']; ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="clo_description">CLO Description:</label>
                        <textarea id="clo_description" name="clo_description" 
                                  class="form-control <?php echo isset($errors['clo_description']) ? 'error' : ''; ?>" 
                                  rows="6" placeholder="Describe the learning outcome..." 
                                  style="display: none;"><?php echo htmlspecialchars($_POST['clo_description'] ?? ''); ?></textarea>
                        <?php if (isset($errors['clo_description'])): ?>
                            <span class="error"><?php echo $errors['clo_description']; ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Create CLO
                    </button>
                </form>
            </div>

            <!-- CLO List with Edit -->
            <div class="clo-list">
                <div class="card-header">
                    <h3><i class="fas fa-list"></i> Current CLOs</h3>
                    <button class="btn btn-primary" onclick="showCreateForm()">
                        <i class="fas fa-plus"></i> Add New CLO
                    </button>
                </div>
                
                <?php if (empty($clos)): ?>
                    <div class="empty-state">
                        <i class="fas fa-bullseye"></i>
                        <h4>No CLOs Found</h4>
                        <p>Create your first CLO for this course.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($clos as $clo): ?>
                        <div class="clo-item">
                            <div class="clo-actions">
                                <button class="btn-edit" onclick="editCLO(<?php echo $clo['clo_id']; ?>)" title="Edit CLO">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form method="POST" style="display: inline;" 
                                      onsubmit="return confirm('Are you sure you want to delete this CLO?')">
                                    <input type="hidden" name="action" value="delete_clo">
                                    <input type="hidden" name="clo_id" value="<?php echo $clo['clo_id']; ?>">
                                    <input type="hidden" name="course_id" value="<?php echo $selected_course_id; ?>">
                                    <button type="submit" class="btn-delete" title="Delete CLO">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                            
                            <div class="clo-header">
                                <div>
                                    <span class="clo-number"><?php echo htmlspecialchars($clo['clo_number']); ?></span>
                                    <span class="clo-level"><?php echo htmlspecialchars($clo['clo_level']); ?></span>
                                </div>
                            </div>
                            
                            <div class="clo-description">
                                <?php echo $clo['clo_description']; ?>
                            </div>
                            
                            <div style="font-size: 12px; color: #6c757d; margin-top: 10px;">
                                Created: <?php echo date('M j, Y', strtotime($clo['created_at'])); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <script>
        let editorInstance;
        let alertTimeout;
        
        // Auto-dismiss alert after 5 seconds
        function startAlertTimer() {
            const alert = document.getElementById('alertMessage');
            const progress = document.getElementById('alertProgress');
            
            if (alert) {
                // Start progress bar animation
                setTimeout(() => {
                    if (progress) {
                        progress.style.width = '0%';
                    }
                }, 100);
                
                // Auto dismiss after 5 seconds
                alertTimeout = setTimeout(() => {
                    closeAlert();
                }, 5000);
            }
        }
        
        // Close alert function
        function closeAlert() {
            const alert = document.getElementById('alertMessage');
            if (alert) {
                // Clear timeout if manually closed
                if (alertTimeout) {
                    clearTimeout(alertTimeout);
                }
                
                // Add fade out animation
                alert.classList.add('fade-out');
                
                // Remove element after animation
                setTimeout(() => {
                    alert.remove();
                }, 300);
            }
        }
        
        // Pause auto-dismiss on hover
        function pauseAlertTimer() {
            if (alertTimeout) {
                clearTimeout(alertTimeout);
            }
            const progress = document.getElementById('alertProgress');
            if (progress) {
                progress.style.animationPlayState = 'paused';
            }
        }
        
        // Resume auto-dismiss when not hovering
        function resumeAlertTimer() {
            const progress = document.getElementById('alertProgress');
            if (progress) {
                progress.style.animationPlayState = 'running';
            }
            
            // Restart timer
            alertTimeout = setTimeout(() => {
                closeAlert();
            }, 2000); // Shorter time when resumed
        }
        
        // Initialize alert functionality
        document.addEventListener('DOMContentLoaded', function() {
            const alert = document.getElementById('alertMessage');
            if (alert) {
                // Start auto-dismiss timer
                startAlertTimer();
                
                // Add hover listeners to pause/resume
                alert.addEventListener('mouseenter', pauseAlertTimer);
                alert.addEventListener('mouseleave', resumeAlertTimer);
            }
        });
        
        // Initialize CKEditor for CLO description
        ClassicEditor
            .create(document.querySelector('#clo_description'), {
                toolbar: ['heading', '|', 'bold', 'italic', 'underline', '|', 'link', 'bulletedList', 'numberedList', '|', 'outdent', 'indent', '|', 'blockQuote', 'insertTable', '|', 'undo', 'redo'],
                heading: {
                    options: [
                        { model: 'paragraph', title: 'Paragraph', class: 'ck-heading_paragraph' },
                        { model: 'heading1', view: 'h1', title: 'Heading 1', class: 'ck-heading_heading1' },
                        { model: 'heading2', view: 'h2', title: 'Heading 2', class: 'ck-heading_heading2' },
                        { model: 'heading3', view: 'h3', title: 'Heading 3', class: 'ck-heading_heading3' }
                    ]
                }
            })
            .then(editor => {
                editorInstance = editor;
                
                // Set initial content if there's POST data
                const initialContent = document.querySelector('#clo_description').value;
                if (initialContent) {
                    editor.setData(initialContent);
                }
                
                // Handle form submission
                document.getElementById('cloForm').addEventListener('submit', function(e) {
                    document.querySelector('#clo_description').value = editor.getData();
                });
            })
            .catch(error => {
                console.error('CKEditor initialization error:', error);
            });
        
        // Select course function for cards
        function selectCourse(courseId) {
            window.location.href = `?page=create-clos&course_id=${courseId}`;
        }

        function showCreateForm() {
            // Scroll to creation form and highlight it
            const form = document.querySelector('.clo-creation-card');
            if (form) {
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
                form.style.animation = 'highlight 2s ease-in-out';
            }
        }

        function editCLO(cloId) {
            // Implement edit functionality - you can expand this
            alert('Edit functionality - CLO ID: ' + cloId);
            // You can add modal or redirect to edit page
        }

        // Add highlight animation
        const style = document.createElement('style');
        style.textContent = `
        @keyframes highlight {
            0%, 100% { background-color: transparent; }
            50% { background-color: rgba(102, 126, 234, 0.1); }
        }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>