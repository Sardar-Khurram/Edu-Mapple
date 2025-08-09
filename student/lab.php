<?php
require_once 'filter_student_authentication.php';
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Get student details
$student_email = $_SESSION['user_email'];
$student_stmt = $conn->prepare("SELECT * FROM students WHERE student_email = ?");
$student_stmt->bind_param("s", $student_email);
$student_stmt->execute();
$student_result = $student_stmt->get_result();
$student_data = $student_result->fetch_assoc();

if (!$student_data) {
    echo '<div class="alert alert-danger">Student profile not found.</div>';
    return;
}

$student_id = $student_data['student_id'];

// Get enrolled courses
$courses_stmt = $conn->prepare("
    SELECT DISTINCT c.course_id, c.course_title, c.credit_hours, 
           i.instructor_name, COUNT(l.lab_id) as total_labs
    FROM enrollment e
    JOIN courses c ON e.course_id = c.course_id
    JOIN instructors i ON c.instructor_id = i.instructor_id
    LEFT JOIN labs l ON c.course_id = l.course_id
    WHERE e.student_id = ?
    GROUP BY c.course_id
    ORDER BY c.course_title
");
$courses_stmt->bind_param("i", $student_id);
$courses_stmt->execute();
$enrolled_courses = $courses_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get selected course and lab
$selected_course_id = isset($_GET['course_id']) ? (int)$_GET['course_id'] : null;
$selected_lab_id = isset($_GET['lab_id']) ? (int)$_GET['lab_id'] : null;
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'info';

// Get course stats if course is selected
$course_stats = null;
$course_labs = [];
$selected_lab = null;

if ($selected_course_id) {
    // Get course stats
    $stats_stmt = $conn->prepare("
        SELECT 
            COUNT(DISTINCT l.lab_id) as total_labs,
            COUNT(DISTINCT CASE WHEN sls.is_submitted = 1 THEN sls.lab_id END) as submitted_labs,
            COALESCE(SUM(CASE WHEN sls.is_graded = 1 THEN sls.total_marks ELSE 0 END), 0) as total_marks_obtained,
            COALESCE(SUM(CASE WHEN sls.is_graded = 1 THEN l.max_marks ELSE 0 END), 0) as total_max_marks
        FROM labs l
        LEFT JOIN student_lab_submissions sls ON l.lab_id = sls.lab_id AND sls.student_id = ?
        WHERE l.course_id = ?
    ");
    $stats_stmt->bind_param("ii", $student_id, $selected_course_id);
    $stats_stmt->execute();
    $course_stats = $stats_stmt->get_result()->fetch_assoc();

    // Get labs for the selected course
    $labs_stmt = $conn->prepare("
        SELECT l.*, sls.is_submitted, sls.is_graded, sls.total_marks, sls.submission_date
        FROM labs l
        LEFT JOIN student_lab_submissions sls ON l.lab_id = sls.lab_id AND sls.student_id = ?
        WHERE l.course_id = ?
        ORDER BY l.lab_number
    ");
    $labs_stmt->bind_param("ii", $student_id, $selected_course_id);
    $labs_stmt->execute();
    $course_labs = $labs_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Get selected lab details if lab is selected
if ($selected_lab_id) {
    $lab_stmt = $conn->prepare("
        SELECT l.*, c.course_title, i.instructor_name,
               sls.submission_id, sls.is_submitted, sls.is_graded, sls.total_marks, 
               sls.submission_date, sls.feedback, sls.submission_files, sls.submission_text, sls.submission_notes
        FROM labs l
        JOIN courses c ON l.course_id = c.course_id
        JOIN instructors i ON c.instructor_id = i.instructor_id
        LEFT JOIN student_lab_submissions sls ON l.lab_id = sls.lab_id AND sls.student_id = ?
        WHERE l.lab_id = ?
    ");
    $lab_stmt->bind_param("ii", $student_id, $selected_lab_id);
    $lab_stmt->execute();
    $selected_lab = $lab_stmt->get_result()->fetch_assoc();

    // Get CLO mappings for the lab
    $clo_stmt = $conn->prepare("
        SELECT lm.*, clo.clo_description, clo.clo_level, clo.clo_number
        FROM lab_clo_mapping lm
        JOIN course_learning_outcomes clo ON lm.clo_id = clo.clo_id
        WHERE lm.lab_id = ?
        ORDER BY clo.clo_number
    ");
    $clo_stmt->bind_param("i", $selected_lab_id);
    $clo_stmt->execute();
    $lab_clos = $clo_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Get rubric criteria
    $rubric_stmt = $conn->prepare("
        SELECT rc.*, GROUP_CONCAT(rpl.level_name, ':', rpl.points ORDER BY rpl.level_order SEPARATOR '|') as performance_levels
        FROM rubric_criteria rc
        LEFT JOIN rubric_performance_levels rpl ON rc.criteria_id = rpl.criteria_id
        WHERE rc.lab_id = ?
        GROUP BY rc.criteria_id
        ORDER BY rc.criteria_order
    ");
    $rubric_stmt->bind_param("i", $selected_lab_id);
    $rubric_stmt->execute();
    $rubric_criteria = $rubric_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Get lab resources (URLs, attachments, rich text)
    $resources_stmt = $conn->prepare("
        SELECT resource_id, resource_title, resource_type, resource_url, resource_file_path, resource_description
        FROM lab_resources 
        WHERE lab_id = ? 
        ORDER BY created_at
    ");
    $resources_stmt->bind_param("i", $selected_lab_id);
    $resources_stmt->execute();
    $lab_resources = $resources_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Get detailed grades if graded
    $grades = [];
    if ($selected_lab['is_graded']) {
        $grades_stmt = $conn->prepare("
            SELECT slg.*, rc.criteria_name, rpl.level_name, rpl.points as max_points
            FROM student_lab_grades slg
            JOIN rubric_criteria rc ON slg.criteria_id = rc.criteria_id
            JOIN rubric_performance_levels rpl ON slg.level_id = rpl.level_id
            WHERE slg.submission_id = ?
            ORDER BY rc.criteria_order
        ");
        $grades_stmt->bind_param("i", $selected_lab['submission_id']);
        $grades_stmt->execute();
        $grades = $grades_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

/* Header Section */
.lab-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 20px;
}

.lab-header h1 {
    font-size: 1.8rem;
    margin-bottom: 8px;
    font-weight: 700;
}

.lab-header p {
    font-size: 1rem;
    opacity: 0.9;
}

/* Selection Section */
.selection-section {
    background: white;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
}

.selection-row {
    display: flex;
    gap: 15px;
    align-items: end;
}

.selection-group {
    flex: 1;
}

.selection-label {
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 6px;
    display: block;
    font-size: 0.9rem;
}

.selection-dropdown {
    width: 100%;
    padding: 10px 12px;
    border: 2px solid #e9ecef;
    border-radius: 8px;
    font-size: 0.9rem;
    background: white;
    transition: border-color 0.3s ease;
}

.selection-dropdown:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

/* Stats Section */
.stats-section {
    background: white;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
}

.stat-card {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    padding: 20px;
    border-radius: 10px;
    text-align: center;
    transition: all 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(102, 126, 234, 0.15);
}

.stat-number {
    font-size: 1.8rem;
    font-weight: 700;
    color: #2c3e50;
    display: block;
    margin-bottom: 8px;
}

.stat-label {
    color: #7f8c8d;
    font-weight: 600;
    font-size: 0.9rem;
}

/* Modern Tabs Design */
.tabs-container {
    background: white;
    border-radius: 15px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
    overflow: hidden;
}

.tabs-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px 25px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.tabs-title {
    font-size: 1.3rem;
    font-weight: 700;
    margin: 0;
    flex: 1;
}

.tabs-nav {
    display: flex;
    gap: 5px;
}

.tab-button {
    padding: 8px 16px;
    background: rgba(255, 255, 255, 0.2);
    border: none;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
    color: white;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 6px;
}

.tab-button.active {
    background: white;
    color: #667eea;
}

.tab-button:hover:not(.active) {
    background: rgba(255, 255, 255, 0.3);
}

.tab-content {
    padding: 30px;
    min-height: 400px;
}

/* Clean Card Design - NO UGLY BORDERS */
.info-card {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 20px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.info-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(135deg, #667eea, #764ba2);
}

.info-card:hover {
    border-color: #667eea;
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.15);
    transform: translateY(-2px);
}

.card-title {
    font-size: 1.2rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 15px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.card-title i {
    color: #667eea;
    font-size: 1.1rem;
}

.card-content {
    color: #495057;
    line-height: 1.6;
    font-size: 0.95rem;
}

/* Lab Details Grid */
.lab-details-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.detail-card {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 10px;
    padding: 15px;
    text-align: center;
    transition: all 0.3s ease;
}

.detail-card:hover {
    border-color: #667eea;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.1);
    transform: translateY(-2px);
}

.detail-icon {
    font-size: 1.5rem;
    color: #667eea;
    margin-bottom: 8px;
}

.detail-value {
    font-size: 1.1rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 4px;
}

.detail-label {
    font-size: 0.85rem;
    color: #6c757d;
    font-weight: 600;
}

/* CLO and Rubric Lists */
.info-list {
    display: grid;
    gap: 15px;
}

.info-item {
    background: #f8f9fa;
    border: 2px solid #e9ecef;
    border-radius: 10px;
    padding: 20px;
    transition: all 0.3s ease;
}

.info-item:hover {
    border-color: #667eea;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.1);
    transform: translateY(-2px);
}

.info-item h5 {
    color: #2c3e50;
    margin-bottom: 8px;
    font-size: 1rem;
    font-weight: 700;
}

.info-item p {
    color: #6c757d;
    margin-bottom: 10px;
    font-size: 0.9rem;
    line-height: 1.5;
}

.info-meta {
    font-size: 0.8rem;
    color: #667eea;
    font-weight: 600;
    background: rgba(102, 126, 234, 0.1);
    padding: 4px 8px;
    border-radius: 12px;
    display: inline-block;
}

/* Resources Section */
.resources-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
}

.resource-card {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 20px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.resource-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(135deg, #17a2b8, #20c997);
}

.resource-card:hover {
    border-color: #17a2b8;
    box-shadow: 0 8px 25px rgba(23, 162, 184, 0.15);
    transform: translateY(-2px);
}

.resource-header {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    margin-bottom: 15px;
}

.resource-icon {
    font-size: 2.5rem;
    color: #17a2b8;
    min-width: 50px;
}

.resource-info {
    flex: 1;
}

.resource-title {
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 6px;
    font-size: 1.1rem;
}

.resource-type {
    background: rgba(23, 162, 184, 0.1);
    color: #17a2b8;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
}

.resource-description {
    color: #6c757d;
    font-size: 0.9rem;
    line-height: 1.5;
    margin: 10px 0;
}

.resource-actions {
    display: flex;
    gap: 8px;
    justify-content: flex-end;
}

.resource-link {
    color: #667eea;
    text-decoration: none;
    font-size: 0.85rem;
    font-weight: 600;
    padding: 6px 12px;
    border-radius: 15px;
    background: rgba(102, 126, 234, 0.1);
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.resource-link:hover {
    background: #667eea;
    color: white;
    transform: translateY(-1px);
}

/* Submission Card */
.submission-card {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 25px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.submission-card.submitted::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(135deg, #28a745, #20c997);
}

.submission-card.pending::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(135deg, #ffc107, #fd7e14);
}

.submission-card.overdue::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(135deg, #dc3545, #e83e8c);
}

.submission-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 20px;
}

.submission-info h4 {
    color: #2c3e50;
    margin-bottom: 8px;
    font-size: 1.2rem;
    font-weight: 700;
}

.submission-status {
    padding: 6px 12px;
    border-radius: 15px;
    font-size: 0.8rem;
    font-weight: 600;
    display: inline-block;
}

.status-submitted {
    background: #d4edda;
    color: #155724;
}

.status-pending {
    background: #fff3cd;
    color: #856404;
}

.status-overdue {
    background: #f8d7da;
    color: #721c24;
}

.submission-meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: 15px;
    margin-bottom: 20px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 10px;
}

.meta-item {
    text-align: center;
}

.meta-label {
    font-size: 0.75rem;
    color: #6c757d;
    text-transform: uppercase;
    font-weight: 600;
    margin-bottom: 4px;
}

.meta-value {
    font-size: 0.9rem;
    color: #2c3e50;
    font-weight: 700;
}

.submission-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}

/* Buttons */
.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
    color: white;
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-secondary:hover {
    background: #5a6268;
    transform: translateY(-2px);
    color: white;
}

/* Grade Display */
.grade-summary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    text-align: center;
}

.grade-summary h3 {
    font-size: 2.5rem;
    margin-bottom: 10px;
    font-weight: 700;
}

.grade-summary p {
    font-size: 1.1rem;
    opacity: 0.9;
}

.grade-breakdown {
    display: grid;
    gap: 15px;
}

.grade-item {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 10px;
    padding: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: all 0.3s ease;
}

.grade-item:hover {
    border-color: #667eea;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.1);
    transform: translateY(-2px);
}

.grade-criteria {
    font-weight: 700;
    color: #2c3e50;
    font-size: 1rem;
}

.grade-score {
    font-weight: 700;
    color: #667eea;
    font-size: 1.2rem;
}

.feedback-section {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 25px;
    margin-top: 20px;
    position: relative;
    overflow: hidden;
}

.feedback-section::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(135deg, #17a2b8, #20c997);
}

.feedback-title {
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 15px;
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Empty States */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.empty-state i {
    font-size: 4rem;
    margin-bottom: 20px;
    color: #dee2e6;
}

.empty-state h3 {
    margin-bottom: 10px;
    color: #495057;
    font-size: 1.3rem;
}

/* Responsive */
@media (max-width: 768px) {
    .selection-row {
        flex-direction: column;
        gap: 12px;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .tabs-header {
        flex-direction: column;
        gap: 15px;
    }
    
    .tabs-nav {
        width: 100%;
        justify-content: center;
        flex-wrap: wrap;
    }
}

@media (max-width: 480px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<!-- Header -->
<div class="lab-header">
    <h1><i class="fas fa-flask"></i> Lab Management</h1>
    <p>Manage your lab assignments, submissions, and view your grades</p>
</div>

<!-- Course and Lab Selection -->
<div class="selection-section">
    <div class="selection-row">
        <div class="selection-group">
            <label class="selection-label">Choose Course:</label>
            <select class="selection-dropdown" id="courseSelect" onchange="selectCourse()">
                <option value="">Select a course...</option>
                <?php foreach ($enrolled_courses as $course): ?>
                    <option value="<?php echo $course['course_id']; ?>" 
                            <?php echo ($selected_course_id == $course['course_id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($course['course_title']); ?> 
                        (<?php echo $course['total_labs']; ?> labs)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <?php if ($selected_course_id && !empty($course_labs)): ?>
        <div class="selection-group">
            <label class="selection-label">Choose Lab No:</label>
            <select class="selection-dropdown" id="labSelect" onchange="selectLab()">
                <option value="">Select a lab...</option>
                <?php foreach ($course_labs as $lab): ?>
                    <option value="<?php echo $lab['lab_id']; ?>" 
                            <?php echo ($selected_lab_id == $lab['lab_id']) ? 'selected' : ''; ?>>
                        Lab <?php echo $lab['lab_number']; ?>: <?php echo htmlspecialchars($lab['lab_title']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Course Stats -->
<?php if ($selected_course_id && $course_stats): ?>
<div class="stats-section">
    <div class="stats-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $course_stats['total_labs']; ?></span>
            <div class="stat-label">Total Labs</div>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $course_stats['submitted_labs']; ?></span>
            <div class="stat-label">Labs Submitted</div>
        </div>
        <div class="stat-card">
            <span class="stat-number">
                <?php 
                    if ($course_stats['total_max_marks'] > 0) {
                        echo $course_stats['total_marks_obtained'] . '/' . $course_stats['total_max_marks'];
                    } else {
                        echo '0/0';
                    }
                ?>
            </span>
            <div class="stat-label">Marks Obtained</div>
        </div>
        <div class="stat-card">
            <span class="stat-number">
                <?php 
                    if ($course_stats['total_max_marks'] > 0) {
                        echo number_format(($course_stats['total_marks_obtained'] / $course_stats['total_max_marks']) * 100, 1) . '%';
                    } else {
                        echo '0%';
                    }
                ?>
            </span>
            <div class="stat-label">Average Score</div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Tabs Section -->
<?php if ($selected_lab_id && $selected_lab): ?>
<div class="tabs-container">
    <div class="tabs-header">
        <h3 class="tabs-title">Lab <?php echo $selected_lab['lab_number']; ?>: <?php echo htmlspecialchars($selected_lab['lab_title']); ?></h3>
        <div class="tabs-nav">
            <button class="tab-button <?php echo ($active_tab == 'info') ? 'active' : ''; ?>" 
                    onclick="switchTab('info')">
                <i class="fas fa-info-circle"></i> Information
            </button>
            <button class="tab-button <?php echo ($active_tab == 'resources') ? 'active' : ''; ?>" 
                    onclick="switchTab('resources')">
                <i class="fas fa-folder-open"></i> Resources
            </button>
            <button class="tab-button <?php echo ($active_tab == 'submission') ? 'active' : ''; ?>" 
                    onclick="switchTab('submission')">
                <i class="fas fa-upload"></i> Submission
            </button>
            <button class="tab-button <?php echo ($active_tab == 'grades') ? 'active' : ''; ?>" 
                    onclick="switchTab('grades')">
                <i class="fas fa-star"></i> Grades
            </button>
        </div>
    </div>
    
    <div class="tab-content">
        <!-- Tab 1: Lab Information -->
        <div id="tab-info" class="tab-panel <?php echo ($active_tab == 'info') ? 'active' : 'hidden'; ?>">
            <!-- Lab Details Grid -->
            <div class="lab-details-grid">
                <div class="detail-card">
                    <div class="detail-icon"><i class="fas fa-clock"></i></div>
                    <div class="detail-value"><?php echo $selected_lab['lab_duration_minutes']; ?> min</div>
                    <div class="detail-label">Duration</div>
                </div>
                <div class="detail-card">
                    <div class="detail-icon"><i class="fas fa-trophy"></i></div>
                    <div class="detail-value"><?php echo $selected_lab['max_marks']; ?></div>
                    <div class="detail-label">Max Marks</div>
                </div>
                <div class="detail-card">
                    <div class="detail-icon"><i class="fas fa-calendar"></i></div>
                    <div class="detail-value">
                        <?php echo $selected_lab['due_date'] ? date('M j', strtotime($selected_lab['due_date'])) : 'No Due Date'; ?>
                    </div>
                    <div class="detail-label">Due Date</div>
                </div>
                <div class="detail-card">
                    <div class="detail-icon"><i class="fas fa-user-tie"></i></div>
                    <div class="detail-value"><?php echo htmlspecialchars($selected_lab['instructor_name']); ?></div>
                    <div class="detail-label">Instructor</div>
                </div>
            </div>

            <div class="info-card">
                <h3 class="card-title"><i class="fas fa-align-left"></i> Description</h3>
                <div class="card-content">
                    <?php echo nl2br(htmlspecialchars($selected_lab['lab_description'])); ?>
                </div>
            </div>
            
            <div class="info-card">
                <h3 class="card-title"><i class="fas fa-bullseye"></i> Learning Objectives</h3>
                <div class="card-content">
                    <?php echo nl2br(htmlspecialchars($selected_lab['lab_objectives'])); ?>
                </div>
            </div>
            
            <div class="info-card">
                <h3 class="card-title"><i class="fas fa-list-ol"></i> Instructions</h3>
                <div class="card-content">
                    <?php echo nl2br(htmlspecialchars($selected_lab['lab_instructions'])); ?>
                </div>
            </div>
            
            <?php if (!empty($lab_clos)): ?>
            <div class="info-card">
                <h3 class="card-title"><i class="fas fa-graduation-cap"></i> Course Learning Outcomes</h3>
                <div class="info-list">
                    <?php foreach ($lab_clos as $clo): ?>
                    <div class="info-item">
                        <h5>CLO <?php echo $clo['clo_number']; ?></h5>
                        <p><?php echo htmlspecialchars($clo['clo_description']); ?></p>
                        <span class="info-meta">Weightage: <?php echo $clo['weightage']; ?>%</span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($rubric_criteria)): ?>
            <div class="info-card">
                <h3 class="card-title"><i class="fas fa-clipboard-check"></i> Grading Rubric</h3>
                <div class="info-list">
                    <?php foreach ($rubric_criteria as $criteria): ?>
                    <div class="info-item">
                        <h5><?php echo htmlspecialchars($criteria['criteria_name']); ?></h5>
                        <p><?php echo htmlspecialchars($criteria['criteria_description']); ?></p>
                        <span class="info-meta">Max Points: <?php echo $criteria['max_points']; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Tab 2: Resources -->
        <div id="tab-resources" class="tab-panel <?php echo ($active_tab == 'resources') ? 'active' : 'hidden'; ?>">
            <?php if (!empty($lab_resources)): ?>
                <div class="resources-grid">
                    <?php foreach ($lab_resources as $resource): ?>
                    <div class="resource-card">
                        <div class="resource-header">
                            <div class="resource-icon">
                                <?php 
                                switch($resource['resource_type']) {
                                    case 'url':
                                        echo '<i class="fas fa-link"></i>';
                                        break;
                                    case 'file':
                                        echo '<i class="fas fa-file-download"></i>';
                                        break;
                                    case 'text':
                                        echo '<i class="fas fa-file-text"></i>';
                                        break;
                                    default:
                                        echo '<i class="fas fa-folder"></i>';
                                }
                                ?>
                            </div>
                            <div class="resource-info">
                                <div class="resource-title"><?php echo htmlspecialchars($resource['resource_title']); ?></div>
                                <span class="resource-type"><?php echo ucfirst($resource['resource_type']); ?></span>
                            </div>
                        </div>
                        
                        <?php if ($resource['resource_description']): ?>
                        <div class="resource-description">
                            <?php echo nl2br(htmlspecialchars($resource['resource_description'])); ?>
                        </div>
                        <?php endif; ?>
                        
                        <div class="resource-actions">
                            <?php if ($resource['resource_type'] == 'url' && $resource['resource_url']): ?>
                                <a href="<?php echo htmlspecialchars($resource['resource_url']); ?>" target="_blank" class="resource-link">
                                    <i class="fas fa-external-link-alt"></i>Open Link
                                </a>
                            <?php elseif ($resource['resource_type'] == 'file' && $resource['resource_file_path']): ?>
                                <a href="<?php echo htmlspecialchars($resource['resource_file_path']); ?>" target="_blank" class="resource-link">
                                    <i class="fas fa-download"></i>Download
                                </a>
                            <?php elseif ($resource['resource_type'] == 'text'): ?>
                                <span class="resource-link">
                                    <i class="fas fa-file-text"></i>Text Resource
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <h3>No Resources Available</h3>
                    <p>No resources have been added for this lab yet.</p>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Tab 3: Submission -->
        <div id="tab-submission" class="tab-panel <?php echo ($active_tab == 'submission') ? 'active' : 'hidden'; ?>">
            <div class="submission-card <?php echo $selected_lab['is_submitted'] ? 'submitted' : 
                (($selected_lab['due_date'] && strtotime($selected_lab['due_date']) < time()) ? 'overdue' : 'pending'); ?>">
                
                <div class="submission-header">
                    <div class="submission-info">
                        <h4>Lab <?php echo $selected_lab['lab_number']; ?>: <?php echo htmlspecialchars($selected_lab['lab_title']); ?></h4>
                        <div class="submission-status <?php echo $selected_lab['is_submitted'] ? 'status-submitted' : 
                            (($selected_lab['due_date'] && strtotime($selected_lab['due_date']) < time()) ? 'status-overdue' : 'status-pending'); ?>">
                            <?php 
                                if ($selected_lab['is_submitted']) {
                                    echo 'Submitted on ' . date('M j, Y g:i A', strtotime($selected_lab['submission_date']));
                                } elseif ($selected_lab['due_date'] && strtotime($selected_lab['due_date']) < time()) {
                                    echo 'Overdue';
                                } else {
                                    echo 'Not Submitted';
                                }
                            ?>
                        </div>
                    </div>
                </div>

                <div class="submission-meta">
                    <div class="meta-item">
                        <div class="meta-label">Due Date</div>
                        <div class="meta-value">
                            <?php echo $selected_lab['due_date'] ? date('M j, Y', strtotime($selected_lab['due_date'])) : 'No due date'; ?>
                        </div>
                    </div>
                    <div class="meta-item">
                        <div class="meta-label">Max Marks</div>
                        <div class="meta-value"><?php echo $selected_lab['max_marks']; ?></div>
                    </div>
                    <?php if ($selected_lab['is_submitted']): ?>
                    <div class="meta-item">
                        <div class="meta-label">Submitted On</div>
                        <div class="meta-value"><?php echo date('M j, Y', strtotime($selected_lab['submission_date'])); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($selected_lab['is_graded']): ?>
                    <div class="meta-item">
                        <div class="meta-label">Grade</div>
                        <div class="meta-value"><?php echo $selected_lab['total_marks']; ?>/<?php echo $selected_lab['max_marks']; ?></div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="submission-actions">
                    <?php if ($selected_lab['is_submitted']): ?>
                        <a href="#" class="btn btn-secondary">
                            <i class="fas fa-eye"></i>View Submission
                        </a>
                        <?php if (!$selected_lab['is_graded']): ?>
                        <a href="dashboard.php?page=submission&lab_id=<?php echo $selected_lab_id; ?>" class="btn btn-primary">
                            <i class="fas fa-edit"></i>Edit Submission
                        </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="dashboard.php?page=submission&lab_id=<?php echo $selected_lab_id; ?>" class="btn btn-primary">
                            <i class="fas fa-upload"></i>Submit Lab
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Tab 4: Grades -->
        <div id="tab-grades" class="tab-panel <?php echo ($active_tab == 'grades') ? 'active' : 'hidden'; ?>">
            <?php if ($selected_lab['is_graded']): ?>
                <div class="grade-summary">
                    <h3><?php echo $selected_lab['total_marks']; ?>/<?php echo $selected_lab['max_marks']; ?></h3>
                    <p><?php echo number_format(($selected_lab['total_marks'] / $selected_lab['max_marks']) * 100, 1); ?>% Score</p>
                </div>
                
                <?php if (!empty($grades)): ?>
                <div class="info-card">
                    <h3 class="card-title"><i class="fas fa-chart-bar"></i> Grade Breakdown</h3>
                    <div class="grade-breakdown">
                        <?php foreach ($grades as $grade): ?>
                        <div class="grade-item">
                            <div class="grade-criteria"><?php echo htmlspecialchars($grade['criteria_name']); ?></div>
                            <div class="grade-score"><?php echo $grade['points_awarded']; ?>/<?php echo $grade['max_points']; ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($selected_lab['feedback']): ?>
                <div class="feedback-section">
                    <h4 class="feedback-title"><i class="fas fa-comment"></i> Instructor Feedback</h4>
                    <p><?php echo nl2br(htmlspecialchars($selected_lab['feedback'])); ?></p>
                </div>
                <?php endif; ?>
                
            <?php elseif ($selected_lab['is_submitted']): ?>
                <div class="empty-state">
                    <i class="fas fa-clock"></i>
                    <h3>Grading in Progress</h3>
                    <p>Your submission is being graded. Please check back later.</p>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-upload"></i>
                    <h3>No Submission Yet</h3>
                    <p>You need to submit your lab work before grades can be assigned.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php elseif ($selected_course_id): ?>
    <div class="empty-state">
        <i class="fas fa-flask"></i>
        <h3>Select a Lab</h3>
        <p>Choose a lab number from the dropdown above to view lab details.</p>
    </div>
<?php else: ?>
    <div class="empty-state">
        <i class="fas fa-graduation-cap"></i>
        <h3>Select a Course</h3>
        <p>Choose a course from the dropdown above to view your labs.</p>
    </div>
<?php endif; ?>

<script>
function selectCourse() {
    const courseId = document.getElementById('courseSelect').value;
    if (courseId) {
        window.location.href = `dashboard.php?page=lab&course_id=${courseId}`;
    }
}

function selectLab() {
    const courseId = document.getElementById('courseSelect').value;
    const labId = document.getElementById('labSelect').value;
    if (courseId && labId) {
        window.location.href = `dashboard.php?page=lab&course_id=${courseId}&lab_id=${labId}&tab=info`;
    }
}

function switchTab(tabName) {
    const courseId = document.getElementById('courseSelect').value;
    const labId = document.getElementById('labSelect').value;
    if (courseId && labId) {
        window.location.href = `dashboard.php?page=lab&course_id=${courseId}&lab_id=${labId}&tab=${tabName}`;
    }
}
</script>

<style>
.tab-panel.hidden {
    display: none;
}
.tab-panel.active {
    display: block;
}
</style>