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

// Get enrolled courses and their labs
$enrolled_courses_stmt = $conn->prepare("
    SELECT DISTINCT c.course_id, c.course_title, c.credit_hours, c.description,
           i.instructor_name, COUNT(l.lab_id) as total_labs
    FROM enrollment e
    JOIN courses c ON e.course_id = c.course_id
    JOIN instructors i ON c.instructor_id = i.instructor_id
    LEFT JOIN labs l ON c.course_id = l.course_id
    WHERE e.student_id = ?
    GROUP BY c.course_id
    ORDER BY c.course_title
");
$enrolled_courses_stmt->bind_param("i", $student_id);
$enrolled_courses_stmt->execute();
$enrolled_courses = $enrolled_courses_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get pending labs
$pending_labs_stmt = $conn->prepare("
    SELECT l.*, c.course_title,
           sls.submission_id, sls.is_submitted, sls.submission_date
    FROM labs l
    JOIN courses c ON l.course_id = c.course_id
    JOIN enrollment e ON c.course_id = e.course_id
    LEFT JOIN student_lab_submissions sls ON l.lab_id = sls.lab_id AND sls.student_id = ?
    WHERE e.student_id = ? AND (sls.is_submitted IS NULL OR sls.is_submitted = 0)
    ORDER BY l.due_date ASC, l.created_at DESC
");
$pending_labs_stmt->bind_param("ii", $student_id, $student_id);
$pending_labs_stmt->execute();
$pending_labs = $pending_labs_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get statistics
$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(DISTINCT e.course_id) as total_courses,
        COUNT(DISTINCT l.lab_id) as total_labs,
        COUNT(DISTINCT CASE WHEN sls.is_submitted = 1 THEN sls.lab_id END) as submitted_labs,
        COUNT(DISTINCT CASE WHEN sls.is_graded = 1 THEN sls.lab_id END) as graded_labs,
        COALESCE(AVG(CASE WHEN sls.is_graded = 1 THEN sls.total_marks END), 0) as avg_marks
    FROM enrollment e
    JOIN courses c ON e.course_id = c.course_id
    LEFT JOIN labs l ON c.course_id = l.course_id
    LEFT JOIN student_lab_submissions sls ON l.lab_id = sls.lab_id AND sls.student_id = ?
    WHERE e.student_id = ?
");
$stats_stmt->bind_param("ii", $student_id, $student_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

/* Welcome Section */
.welcome-section {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 40px;
    border-radius: 15px;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
}

.welcome-section::before {
    content: '';
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    animation: shimmer 4s ease-in-out infinite;
}

@keyframes shimmer {
    0%, 100% { transform: rotate(0deg); }
    50% { transform: rotate(180deg); }
}

.welcome-content {
    position: relative;
    z-index: 2;
}

.welcome-title {
    font-size: 2.5rem;
    margin-bottom: 10px;
    font-weight: 700;
}

.welcome-subtitle {
    font-size: 1.2rem;
    opacity: 0.9;
    margin-bottom: 20px;
}

.welcome-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 20px;
    margin-top: 25px;
}

.welcome-stat {
    background: rgba(255, 255, 255, 0.15);
    padding: 20px;
    border-radius: 12px;
    text-align: center;
    backdrop-filter: blur(10px);
}

.welcome-stat-number {
    font-size: 2rem;
    font-weight: 700;
    display: block;
    margin-bottom: 5px;
}

.welcome-stat-label {
    font-size: 0.9rem;
    opacity: 0.8;
}

/* Statistics Grid - ALL IN ONE ROW */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);  /* Force 4 columns */
    gap: 15px;  /* Reduced gap */
    margin-bottom: 30px;  /* Reduced margin */
}

.stat-card {
    background: white;
    padding: 15px;  /* Reduced padding */
    border-radius: 12px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
    text-align: center;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.stat-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(135deg, #667eea, #764ba2);
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(102, 126, 234, 0.15);
}

.stat-icon {
    font-size: 2rem;  /* Reduced from 3rem */
    margin-bottom: 8px;  /* Reduced from 15px */
    display: block;
}

.stat-number {
    font-size: 1.8rem;  /* Reduced from 2.5rem */
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 5px;  /* Reduced from 8px */
    display: block;
}

.stat-label {
    color: #7f8c8d;
    font-size: 0.9rem;  /* Reduced from 1rem */
    font-weight: 600;
}

/* Section Cards */
.section-card {
    background: white;
    border-radius: 15px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
    overflow: hidden;
    margin-bottom: 25px;
}

.section-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px 25px;
    display: flex;
    align-items: center;
    justify-content: between;
    gap: 12px;
}

.section-title {
    font-size: 1.3rem;
    font-weight: 700;
    margin: 0;
    flex: 1;
}

.section-badge {
    background: rgba(255, 255, 255, 0.2);
    color: white;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 0.9rem;
    font-weight: 600;
}

.section-body {
    padding: 25px;
}

/* Course Cards */
.course-card {
    background: #f8f9fa;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 20px;
    transition: all 0.3s ease;
    margin-bottom: 15px;
}

.course-card:hover {
    border-color: #667eea;
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.1);
    transform: translateY(-2px);
}

.course-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 15px;
}

.course-title {
    color: #2c3e50;
    font-weight: 700;
    margin-bottom: 5px;
    font-size: 1.2rem;
}

.course-instructor {
    color: #667eea;
    font-size: 0.9rem;
    font-weight: 600;
}

.course-labs-count {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    padding: 6px 12px;
    border-radius: 15px;
    font-size: 0.8rem;
    font-weight: 600;
}

.course-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid #e9ecef;
    font-size: 0.9rem;
    color: #6c757d;
}

.course-actions {
    display: flex;
    gap: 10px;
}

.course-btn {
    padding: 8px 16px;
    border-radius: 20px;
    text-decoration: none;
    font-size: 0.85rem;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.course-btn-primary {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
}

.course-btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
    color: white;
}

/* Pending Labs */
.pending-lab-card {
    background: #fff;
    border: 2px solid #e9ecef;
    border-left: 4px solid #f39c12;
    border-radius: 10px;
    padding: 20px;
    transition: all 0.3s ease;
    margin-bottom: 15px;
}

.pending-lab-card:hover {
    border-color: #f39c12;
    box-shadow: 0 8px 25px rgba(243, 156, 18, 0.1);
    transform: translateY(-2px);
}

.pending-lab-card.overdue {
    border-left-color: #e74c3c;
}

.lab-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 15px;
}

.lab-title {
    color: #2c3e50;
    font-weight: 700;
    margin-bottom: 5px;
    font-size: 1.1rem;
}

.lab-course {
    color: #667eea;
    font-size: 0.9rem;
    font-weight: 600;
}

.lab-status {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    text-align: center;
}

.status-pending {
    background: #fff3cd;
    color: #856404;
}

.status-overdue {
    background: #f8d7da;
    color: #721c24;
}

.lab-meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: 15px;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid #e9ecef;
}

.lab-meta-item {
    text-align: center;
}

.lab-meta-label {
    font-size: 0.8rem;
    color: #6c757d;
    margin-bottom: 4px;
    display: block;
}

.lab-meta-value {
    font-weight: 600;
    color: #2c3e50;
    font-size: 0.9rem;
}

.lab-actions {
    display: flex;
    gap: 10px;
}

.lab-btn {
    padding: 8px 16px;
    border-radius: 20px;
    text-decoration: none;
    font-size: 0.85rem;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.lab-btn-primary {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
}

.lab-btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
    color: white;
}

.lab-btn-secondary {
    background: #6c757d;
    color: white;
}

.lab-btn-secondary:hover {
    background: #5a6268;
    color: white;
}

/* Empty States */
.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #6c757d;
}

.empty-state i {
    font-size: 3rem;
    margin-bottom: 15px;
    color: #dee2e6;
}

.empty-state h4 {
    margin-bottom: 8px;
    color: #495057;
}

/* Responsive Design */
@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .welcome-title {
        font-size: 2rem;
    }
}

@media (max-width: 480px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<!-- 1. Welcome Hero Section -->
<div class="welcome-section">
    <div class="welcome-content">
        <h1 class="welcome-title">Welcome back, <?php echo htmlspecialchars($student_data['student_name']); ?>!</h1>
        <p class="welcome-subtitle">Roll: <?php echo htmlspecialchars($student_data['student_roll_no']); ?> • Ready to continue your lab work?</p>
        
        <div class="welcome-stats">
            <div class="welcome-stat">
                <span class="welcome-stat-number"><?php echo $stats['total_courses']; ?></span>
                <span class="welcome-stat-label">Enrolled Courses</span>
            </div>
            <div class="welcome-stat">
                <span class="welcome-stat-number"><?php echo $stats['total_labs']; ?></span>
                <span class="welcome-stat-label">Total Labs</span>
            </div>
            <div class="welcome-stat">
                <span class="welcome-stat-number"><?php echo $stats['submitted_labs']; ?></span>
                <span class="welcome-stat-label">Submitted</span>
            </div>
            <div class="welcome-stat">
                <span class="welcome-stat-number"><?php echo number_format($stats['avg_marks'], 1); ?>%</span>
                <span class="welcome-stat-label">Average Score</span>
            </div>
        </div>
    </div>
</div>

<!-- 2. Statistics Grid - ALL IN SAME ROW -->
<div class="stats-grid">
    <div class="stat-card">
        <i class="fas fa-book-open stat-icon" style="color: #3498db;"></i>
        <span class="stat-number"><?php echo $stats['total_courses']; ?></span>
        <div class="stat-label">Enrolled Courses</div>
    </div>
    <div class="stat-card">
        <i class="fas fa-flask stat-icon" style="color: #9b59b6;"></i>
        <span class="stat-number"><?php echo $stats['total_labs']; ?></span>
        <div class="stat-label">Total Labs</div>
    </div>
    <div class="stat-card">
        <i class="fas fa-check-circle stat-icon" style="color: #27ae60;"></i>
        <span class="stat-number"><?php echo $stats['submitted_labs']; ?></span>
        <div class="stat-label">Labs Submitted</div>
    </div>
    <div class="stat-card">
        <i class="fas fa-star stat-icon" style="color: #f39c12;"></i>
        <span class="stat-number"><?php echo $stats['graded_labs']; ?></span>
        <div class="stat-label">Labs Graded</div>
    </div>
</div>

<!-- 3. Enrolled Courses Section -->
<div class="section-card">
    <div class="section-header">
        <i class="fas fa-graduation-cap"></i>
        <h3 class="section-title">My Enrolled Courses</h3>
        <span class="section-badge"><?php echo count($enrolled_courses); ?></span>
    </div>
    <div class="section-body">
        <?php if (empty($enrolled_courses)): ?>
            <div class="empty-state">
                <i class="fas fa-book"></i>
                <h4>No Enrollments</h4>
                <p>You are not enrolled in any courses yet.</p>
            </div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 20px;">
                <?php foreach ($enrolled_courses as $course): ?>
                    <div class="course-card">
                        <div class="course-header">
                            <div>
                                <div class="course-title"><?php echo htmlspecialchars($course['course_title']); ?></div>
                                <div class="course-instructor">Instructor: <?php echo htmlspecialchars($course['instructor_name']); ?></div>
                            </div>
                            <span class="course-labs-count"><?php echo $course['total_labs']; ?> Labs</span>
                        </div>
                        <div class="course-info">
                            <span><?php echo $course['credit_hours']; ?> Credit Hours</span>
                            <span>Course ID: <?php echo $course['course_id']; ?></span>
                        </div>
                        <div class="course-actions">
                            <a href="dashboard.php?page=lab&course_id=<?php echo $course['course_id']; ?>" class="course-btn course-btn-primary">
                                <i class="fas fa-eye"></i>View Details
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- 4. Pending Labs Section -->
<div class="section-card">
    <div class="section-header">
        <i class="fas fa-hourglass-half"></i>
        <h3 class="section-title">Pending Lab Work</h3>
        <span class="section-badge"><?php echo count($pending_labs); ?></span>
    </div>
    <div class="section-body">
        <?php if (empty($pending_labs)): ?>
            <div class="empty-state">
                <i class="fas fa-check-circle"></i>
                <h4>All Caught Up!</h4>
                <p>You have no pending lab submissions. Great work!</p>
            </div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 20px;">
                <?php foreach ($pending_labs as $lab): ?>
                    <div class="pending-lab-card <?php echo ($lab['due_date'] && strtotime($lab['due_date']) < time()) ? 'overdue' : ''; ?>">
                        <div class="lab-header">
                            <div>
                                <div class="lab-title">Lab <?php echo $lab['lab_number']; ?>: <?php echo htmlspecialchars($lab['lab_title']); ?></div>
                                <div class="lab-course"><?php echo htmlspecialchars($lab['course_title']); ?></div>
                            </div>
                            <div class="lab-status <?php echo ($lab['due_date'] && strtotime($lab['due_date']) < time()) ? 'status-overdue' : 'status-pending'; ?>">
                                <?php echo ($lab['due_date'] && strtotime($lab['due_date']) < time()) ? 'Overdue' : 'Pending'; ?>
                            </div>
                        </div>
                        
                        <div class="lab-meta">
                            <div class="lab-meta-item">
                                <span class="lab-meta-label">Max Marks</span>
                                <span class="lab-meta-value"><?php echo $lab['max_marks']; ?></span>
                            </div>
                            <div class="lab-meta-item">
                                <span class="lab-meta-label">Duration</span>
                                <span class="lab-meta-value"><?php echo $lab['lab_duration_minutes']; ?>m</span>
                            </div>
                            <div class="lab-meta-item">
                                <span class="lab-meta-label">Due Date</span>
                                <span class="lab-meta-value">
                                    <?php echo $lab['due_date'] ? date('M j, Y', strtotime($lab['due_date'])) : 'No Due Date'; ?>
                                </span>
                            </div>
                        </div>

                        <div class="lab-actions">
                            <a href="dashboard.php?page=lab&lab_id=<?php echo $lab['lab_id']; ?>" class="lab-btn lab-btn-primary">
                                <i class="fas fa-eye"></i>View Details
                            </a>
                            <a href="dashboard.php?page=submission&lab_id=<?php echo $lab['lab_id']; ?>" class="lab-btn lab-btn-secondary">
                                <i class="fas fa-upload"></i>Submit Lab
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>