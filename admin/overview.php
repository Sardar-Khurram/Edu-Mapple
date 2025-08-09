<?php
require_once 'filter_admin_authentication.php';
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Fetch statistics from all tables
try {
    // Students Statistics
    $students_total = $conn->query("SELECT COUNT(*) as count FROM students")->fetch_assoc()['count'];
    $students_by_session = $conn->query("SELECT student_session, COUNT(*) as count FROM students GROUP BY student_session ORDER BY student_session DESC");
    $students_by_semester = $conn->query("SELECT student_semester, COUNT(*) as count FROM students GROUP BY student_semester ORDER BY student_semester");
    
    // Instructors Statistics
    $instructors_total = $conn->query("SELECT COUNT(*) as count FROM instructors")->fetch_assoc()['count'];
    $instructors_by_department = $conn->query("SELECT instructor_department, COUNT(*) as count FROM instructors GROUP BY instructor_department ORDER BY count DESC");
    $instructors_by_designation = $conn->query("SELECT instructor_designation, COUNT(*) as count FROM instructors GROUP BY instructor_designation ORDER BY count DESC");
    
    // Courses Statistics
    $courses_total = $conn->query("SELECT COUNT(*) as count FROM courses")->fetch_assoc()['count'];
    $total_credit_hours = $conn->query("SELECT SUM(credit_hours) as total FROM courses")->fetch_assoc()['total'] ?? 0;
    $courses_with_instructors = $conn->query("SELECT COUNT(*) as count FROM courses WHERE instructor_id IS NOT NULL")->fetch_assoc()['count'];
    $courses_without_instructors = $courses_total - $courses_with_instructors;
    $avg_credit_hours = $courses_total > 0 ? round($total_credit_hours / $courses_total, 1) : 0;
    
    // Additional Analytics
    $max_credit_course = $conn->query("SELECT course_title, credit_hours FROM courses ORDER BY credit_hours DESC LIMIT 1")->fetch_assoc();
    $courses_by_credit = $conn->query("SELECT credit_hours, COUNT(*) as count FROM courses GROUP BY credit_hours ORDER BY credit_hours");
    
    // Department wise instructor load
    $instructor_load = $conn->query("
        SELECT 
            i.instructor_department,
            COUNT(DISTINCT i.instructor_id) as instructor_count,
            COUNT(DISTINCT c.course_id) as course_count,
            ROUND(COUNT(DISTINCT c.course_id) / COUNT(DISTINCT i.instructor_id), 1) as avg_courses_per_instructor
        FROM instructors i 
        LEFT JOIN courses c ON i.instructor_id = c.instructor_id 
        WHERE i.instructor_department IS NOT NULL 
        GROUP BY i.instructor_department 
        ORDER BY avg_courses_per_instructor DESC
    ");
    
    // Session wise statistics
    $session_stats = $conn->query("
        SELECT 
            student_session,
            COUNT(*) as student_count,
            COUNT(DISTINCT student_semester) as semester_count
        FROM students 
        GROUP BY student_session 
        ORDER BY student_session DESC
    ");
    
    // System growth metrics (assuming timestamps exist)
    $growth_data = [
        'total_entities' => $students_total + $instructors_total + $courses_total,
        'completion_rate' => $courses_total > 0 ? round(($courses_with_instructors / $courses_total) * 100, 1) : 0
    ];
    
    // Recent Activities
    $recent_students = $conn->query("SELECT student_name, student_roll_no, student_session FROM students ORDER BY student_id DESC LIMIT 5");
    $recent_instructors = $conn->query("SELECT instructor_name, instructor_designation, instructor_department FROM instructors ORDER BY instructor_id DESC LIMIT 5");
    $recent_courses = $conn->query("SELECT c.course_title, c.credit_hours, i.instructor_name 
                                    FROM courses c 
                                    LEFT JOIN instructors i ON c.instructor_id = i.instructor_id 
                                    ORDER BY c.course_id DESC LIMIT 5");
    
    // Quick Stats for Charts
    $monthly_stats = [
        'students' => $students_total,
        'instructors' => $instructors_total,
        'courses' => $courses_total,
        'credit_hours' => $total_credit_hours
    ];
    
} catch (Exception $e) {
    $error_message = "Error fetching statistics: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Overview</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        /* Statistics Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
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
            width: 100%;
            height: 4px;
            background: linear-gradient(135deg, var(--card-color), var(--card-color-light));
        }

        .stat-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        }

        .stat-card.students {
            --card-color: #3498db;
            --card-color-light: #5dade2;
        }

        .stat-card.instructors {
            --card-color: #e74c3c;
            --card-color-light: #ec7063;
        }

        .stat-card.courses {
            --card-color: #f39c12;
            --card-color-light: #f7dc6f;
        }

        .stat-card.credits {
            --card-color: #27ae60;
            --card-color-light: #58d68d;
        }

        .stat-icon {
            font-size: 3.5rem;
            margin-bottom: 20px;
            color: var(--card-color);
            transition: all 0.3s ease;
        }

        .stat-card:hover .stat-icon {
            transform: scale(1.1);
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 10px;
            counter-reset: number var(--number);
        }

        .stat-label {
            color: #666;
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .stat-detail {
            color: #888;
            font-size: 0.9rem;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }

        .completion-indicator {
            margin-top: 10px;
        }

        .completion-bar {
            background: #e9ecef;
            border-radius: 10px;
            overflow: hidden;
            height: 6px;
            margin-bottom: 5px;
        }

        .completion-fill {
            height: 100%;
            background: linear-gradient(135deg, #27ae60, #58d68d);
            transition: width 1s ease;
            border-radius: 10px;
        }

        .completion-text {
            font-size: 0.8rem;
            color: #27ae60;
            font-weight: 600;
        }

        /* Quick Actions */
        .quick-actions {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 40px;
        }

        .section-title {
            font-size: 1.8rem;
            margin-bottom: 25px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .action-btn {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 12px;
            transition: all 0.3s ease;
            font-weight: 600;
        }

        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
        }

        .action-btn i {
            font-size: 1.5rem;
        }

        /* Analytics Section */
        .analytics-section {
            margin-bottom: 40px;
        }

        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 30px;
        }

        .analytics-card {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .analytics-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }

        .analytics-title {
            font-size: 1.3rem;
            margin-bottom: 20px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
        }

        .performance-list {
            space-y: 15px;
        }

        .performance-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
            margin-bottom: 12px;
            transition: all 0.3s ease;
        }

        .performance-item:hover {
            background: #e9ecef;
            transform: translateX(5px);
        }

        .dept-info strong {
            display: block;
            color: #2c3e50;
            font-size: 1rem;
            margin-bottom: 5px;
        }

        .dept-stats {
            color: #666;
            font-size: 0.9rem;
        }

        .workload-badge {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .health-metrics {
            space-y: 20px;
        }

        .health-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            border-radius: 10px;
            background: #f8f9fa;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }

        .health-item:hover {
            background: #e9ecef;
        }

        .health-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #3498db, #5dade2);
            color: white;
            font-size: 1.3rem;
        }

        .health-icon.completion {
            background: linear-gradient(135deg, #27ae60, #58d68d);
        }

        .health-icon.credit {
            background: linear-gradient(135deg, #f39c12, #f7dc6f);
        }

        .health-details h4 {
            margin: 0 0 5px 0;
            color: #2c3e50;
            font-size: 1rem;
        }

        .health-details p {
            margin: 0;
            color: #666;
            font-size: 0.9rem;
        }

        .session-list {
            space-y: 15px;
        }

        .session-item {
            margin-bottom: 20px;
        }

        .session-info {
            margin-bottom: 10px;
        }

        .session-info strong {
            display: block;
            color: #2c3e50;
            font-size: 1rem;
            margin-bottom: 5px;
        }

        .session-details {
            color: #666;
            font-size: 0.9rem;
        }

        .session-progress {
            background: #e9ecef;
            border-radius: 10px;
            overflow: hidden;
            height: 8px;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            transition: width 0.6s ease;
        }

        /* Charts Section */
        .charts-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 30px;
            margin-bottom: 40px;
        }

        .chart-card {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .chart-title {
            font-size: 1.4rem;
            margin-bottom: 20px;
            color: #2c3e50;
            text-align: center;
            font-weight: 600;
        }

        .chart-container {
            position: relative;
            height: 300px;
        }

        /* Recent Activity */
        .activity-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 30px;
        }

        .activity-card {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .activity-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #f0f0f0;
            transition: all 0.3s ease;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-item:hover {
            background: #f8f9fa;
            padding-left: 10px;
            border-radius: 8px;
        }

        .activity-icon {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }

        .activity-icon.student {
            background: linear-gradient(135deg, #3498db, #5dade2);
        }

        .activity-icon.instructor {
            background: linear-gradient(135deg, #e74c3c, #ec7063);
        }

        .activity-icon.course {
            background: linear-gradient(135deg, #f39c12, #f7dc6f);
        }

        .activity-details h4 {
            margin: 0 0 5px 0;
            color: #2c3e50;
            font-size: 1rem;
        }

        .activity-details p {
            margin: 0;
            color: #666;
            font-size: 0.9rem;
        }

        .no-data {
            text-align: center;
            padding: 40px;
            color: #999;
        }

        .no-data i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: #ddd;
        }

        /* Error Message */
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            border: 1px solid #f5c6cb;
            text-align: center;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2rem;
            }
            
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            }
            
            .charts-section {
                grid-template-columns: 1fr;
            }
            
            .activity-section {
                grid-template-columns: 1fr;
            }
            
            .container {
                padding: 15px;
            }
        }

        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #3498db;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Navigation -->
        <!-- <div class="nav-section">
            <a href="dashboard.php" class="back-btn">
                <i class="fas fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div> -->

        <!-- Hero Section -->
        <div class="hero-section">
            <h1 class="hero-title">
                <i class="fas fa-tachometer-alt"></i>
                Dashboard Overview
            </h1>
            <p class="hero-subtitle">Laboratory Management System Analytics</p>
            <p class="hero-date">
                <i class="fas fa-calendar-alt"></i>
                <?php echo date('l, F j, Y'); ?>
            </p>
        </div>

        <?php if (isset($error_message)): ?>
            <div class="error-message">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php else: ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card students" title="View all registered students in the system">
                <div class="stat-icon">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <div class="stat-number" style="--number: <?php echo $students_total; ?>"><?php echo $students_total; ?></div>
                <div class="stat-label">Total Students</div>
                <div class="stat-detail">
                    Active students enrolled in the system
                </div>
            </div>

            <div class="stat-card instructors" title="View all faculty members and their assignments">
                <div class="stat-icon">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <div class="stat-number" style="--number: <?php echo $instructors_total; ?>"><?php echo $instructors_total; ?></div>
                <div class="stat-label">Total Instructors</div>
                <div class="stat-detail">
                    Faculty members in the system
                </div>
            </div>

            <div class="stat-card courses" title="View all available courses and their details">
                <div class="stat-icon">
                    <i class="fas fa-book"></i>
                </div>
                <div class="stat-number" style="--number: <?php echo $courses_total; ?>"><?php echo $courses_total; ?></div>
                <div class="stat-label">Total Courses</div>
                <div class="stat-detail">
                    Available courses in the curriculum
                </div>
            </div>

            <div class="stat-card credits" title="Total credit hours across all courses with assignment status">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-number" style="--number: <?php echo $total_credit_hours; ?>"><?php echo $total_credit_hours; ?></div>
                <div class="stat-label">Total Credit Hours</div>
                <div class="stat-detail">
                    Average: <?php echo $avg_credit_hours; ?> credits per course
                    <div class="completion-indicator">
                        <div class="completion-bar">
                            <div class="completion-fill" style="width: <?php echo $growth_data['completion_rate']; ?>%"></div>
                        </div>
                        <span class="completion-text"><?php echo $growth_data['completion_rate']; ?>% courses assigned</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <h2 class="section-title">
                <i class="fas fa-bolt"></i>
                Quick Actions
            </h2>
            <div class="actions-grid">
                <a href="dashboard.php?page=students" class="action-btn">
                    <i class="fas fa-user-plus"></i>
                    <span>Add Student</span>
                </a>
                <a href="dashboard.php?page=instructors" class="action-btn">
                    <i class="fas fa-user-tie"></i>
                    <span>Add Instructor</span>
                </a>
                <a href="dashboard.php?page=courses" class="action-btn">
                    <i class="fas fa-book"></i>
                    <span>Add Course</span>
                </a>
                <a href="dashboard.php?page=enrollment" class="action-btn">
                    <i class="fas fa-users"></i>
                    <span>Manage Enrollment</span>
                </a>
            </div>
        </div>

        <!-- Advanced Analytics Section -->
        <div class="analytics-section">
            <h2 class="section-title">
                <i class="fas fa-chart-line"></i>
                Advanced Analytics
            </h2>
            
            <div class="analytics-grid">
                <!-- Department Performance -->
                <div class="analytics-card">
                    <h3 class="analytics-title">
                        <i class="fas fa-building"></i>
                        Department Performance
                    </h3>
                    <?php if ($instructor_load->num_rows > 0): ?>
                        <div class="performance-list">
                            <?php while ($dept = $instructor_load->fetch_assoc()): ?>
                                <div class="performance-item">
                                    <div class="dept-info">
                                        <strong><?php echo htmlspecialchars($dept['instructor_department']); ?></strong>
                                        <span class="dept-stats">
                                            <?php echo $dept['instructor_count']; ?> instructors, 
                                            <?php echo $dept['course_count']; ?> courses
                                        </span>
                                    </div>
                                    <div class="workload-badge">
                                        <?php echo $dept['avg_courses_per_instructor']; ?> avg
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-chart-bar"></i>
                            <p>No department data available</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- System Health -->
                <div class="analytics-card">
                    <h3 class="analytics-title">
                        <i class="fas fa-heartbeat"></i>
                        System Health
                    </h3>
                    <div class="health-metrics">
                        <div class="health-item">
                            <div class="health-icon">
                                <i class="fas fa-database"></i>
                            </div>
                            <div class="health-details">
                                <h4>Total Entities</h4>
                                <p><?php echo $growth_data['total_entities']; ?> records</p>
                            </div>
                        </div>
                        
                        <div class="health-item">
                            <div class="health-icon completion">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="health-details">
                                <h4>Course Assignment Rate</h4>
                                <p><?php echo $growth_data['completion_rate']; ?>% complete</p>
                            </div>
                        </div>
                        
                        <?php if ($max_credit_course): ?>
                        <div class="health-item">
                            <div class="health-icon credit">
                                <i class="fas fa-award"></i>
                            </div>
                            <div class="health-details">
                                <h4>Highest Credit Course</h4>
                                <p><?php echo htmlspecialchars($max_credit_course['course_title']); ?> 
                                   (<?php echo $max_credit_course['credit_hours']; ?> credits)</p>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Session Overview -->
                <div class="analytics-card">
                    <h3 class="analytics-title">
                        <i class="fas fa-calendar-check"></i>
                        Session Overview
                    </h3>
                    <?php if ($session_stats->num_rows > 0): ?>
                        <div class="session-list">
                            <?php while ($session = $session_stats->fetch_assoc()): ?>
                                <div class="session-item">
                                    <div class="session-info">
                                        <strong>Session <?php echo htmlspecialchars($session['student_session']); ?></strong>
                                        <span class="session-details">
                                            <?php echo $session['student_count']; ?> students across 
                                            <?php echo $session['semester_count']; ?> semester(s)
                                        </span>
                                    </div>
                                    <div class="session-progress">
                                        <div class="progress-bar" style="width: <?php echo min(100, ($session['student_count'] / max(1, $students_total)) * 100); ?>%"></div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-calendar-times"></i>
                            <p>No session data available</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="charts-section">
            <!-- Students by Session Chart -->
            <div class="chart-card">
                <h3 class="chart-title">Students by Session</h3>
                <div class="chart-container">
                    <canvas id="sessionChart"></canvas>
                </div>
            </div>

            <!-- Instructors by Department Chart -->
            <div class="chart-card">
                <h3 class="chart-title">Instructors by Department</h3>
                <div class="chart-container">
                    <canvas id="departmentChart"></canvas>
                </div>
            </div>

            <!-- Course Distribution Chart -->
            <div class="chart-card">
                <h3 class="chart-title">Course Assignment Status</h3>
                <div class="chart-container">
                    <canvas id="courseChart"></canvas>
                </div>
            </div>

            <!-- Students by Semester Chart -->
            <div class="chart-card">
                <h3 class="chart-title">Students by Semester</h3>
                <div class="chart-container">
                    <canvas id="semesterChart"></canvas>
                </div>
            </div>

            <!-- Credit Hours Distribution Chart -->
            <div class="chart-card">
                <h3 class="chart-title">Credit Hours Distribution</h3>
                <div class="chart-container">
                    <canvas id="creditChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="activity-section">
            <!-- Recent Students -->
            <div class="activity-card">
                <h3 class="section-title">
                    <i class="fas fa-user-graduate"></i>
                    Recent Students
                </h3>
                <?php if ($recent_students->num_rows > 0): ?>
                    <?php while ($student = $recent_students->fetch_assoc()): ?>
                        <div class="activity-item">
                            <div class="activity-icon student">
                                <i class="fas fa-user"></i>
                            </div>
                            <div class="activity-details">
                                <h4><?php echo htmlspecialchars($student['student_name']); ?></h4>
                                <p>Roll: <?php echo htmlspecialchars($student['student_roll_no']); ?> | Session: <?php echo htmlspecialchars($student['student_session']); ?></p>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-user-graduate"></i>
                        <p>No students found</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Instructors -->
            <div class="activity-card">
                <h3 class="section-title">
                    <i class="fas fa-chalkboard-teacher"></i>
                    Recent Instructors
                </h3>
                <?php if ($recent_instructors->num_rows > 0): ?>
                    <?php while ($instructor = $recent_instructors->fetch_assoc()): ?>
                        <div class="activity-item">
                            <div class="activity-icon instructor">
                                <i class="fas fa-user-tie"></i>
                            </div>
                            <div class="activity-details">
                                <h4><?php echo htmlspecialchars($instructor['instructor_name']); ?></h4>
                                <p><?php echo htmlspecialchars($instructor['instructor_designation'] ?? 'N/A'); ?> | <?php echo htmlspecialchars($instructor['instructor_department'] ?? 'N/A'); ?></p>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <p>No instructors found</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Courses -->
            <div class="activity-card">
                <h3 class="section-title">
                    <i class="fas fa-book"></i>
                    Recent Courses
                </h3>
                <?php if ($recent_courses->num_rows > 0): ?>
                    <?php while ($course = $recent_courses->fetch_assoc()): ?>
                        <div class="activity-item">
                            <div class="activity-icon course">
                                <i class="fas fa-book"></i>
                            </div>
                            <div class="activity-details">
                                <h4><?php echo htmlspecialchars($course['course_title']); ?></h4>
                                <p><?php echo $course['credit_hours']; ?> Credits | Instructor: <?php echo htmlspecialchars($course['instructor_name'] ?? 'Not Assigned'); ?></p>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-book"></i>
                        <p>No courses found</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php endif; ?>
    </div>

    <script>
        // Chart.js configuration
        Chart.defaults.color = '#666';
        Chart.defaults.font.family = "'Segoe UI', Tahoma, Geneva, Verdana, sans-serif";

        // Students by Session Chart
        <?php if (isset($students_by_session)): ?>
        const sessionLabels = [];
        const sessionData = [];
        <?php while ($row = $students_by_session->fetch_assoc()): ?>
            sessionLabels.push('<?php echo addslashes($row['student_session']); ?>');
            sessionData.push(<?php echo $row['count']; ?>);
        <?php endwhile; ?>

        new Chart(document.getElementById('sessionChart'), {
            type: 'bar',
            data: {
                labels: sessionLabels,
                datasets: [{
                    label: 'Students',
                    data: sessionData,
                    backgroundColor: 'rgba(52, 152, 219, 0.8)',
                    borderColor: 'rgba(52, 152, 219, 1)',
                    borderWidth: 2,
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0,0,0,0.1)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        // Instructors by Department Chart
        <?php if (isset($instructors_by_department)): ?>
        const deptLabels = [];
        const deptData = [];
        const deptColors = ['#e74c3c', '#3498db', '#f39c12', '#27ae60', '#9b59b6', '#1abc9c'];
        <?php 
        $instructors_by_department->data_seek(0);
        $colorIndex = 0;
        while ($row = $instructors_by_department->fetch_assoc()): 
        ?>
            deptLabels.push('<?php echo addslashes($row['instructor_department'] ?? 'N/A'); ?>');
            deptData.push(<?php echo $row['count']; ?>);
        <?php 
            $colorIndex++;
        endwhile; 
        ?>

        new Chart(document.getElementById('departmentChart'), {
            type: 'doughnut',
            data: {
                labels: deptLabels,
                datasets: [{
                    data: deptData,
                    backgroundColor: deptColors.slice(0, deptLabels.length),
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 15,
                            usePointStyle: true
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        // Course Assignment Chart
        new Chart(document.getElementById('courseChart'), {
            type: 'pie',
            data: {
                labels: ['With Instructor', 'Without Instructor'],
                datasets: [{
                    data: [<?php echo $courses_with_instructors; ?>, <?php echo $courses_without_instructors; ?>],
                    backgroundColor: ['#27ae60', '#e74c3c'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 15,
                            usePointStyle: true
                        }
                    }
                }
            }
        });

        // Students by Semester Chart
        <?php if (isset($students_by_semester)): ?>
        const semesterLabels = [];
        const semesterData = [];
        <?php 
        $students_by_semester->data_seek(0);
        while ($row = $students_by_semester->fetch_assoc()): 
        ?>
            semesterLabels.push('Semester <?php echo addslashes($row['student_semester']); ?>');
            semesterData.push(<?php echo $row['count']; ?>);
        <?php endwhile; ?>

        new Chart(document.getElementById('semesterChart'), {
            type: 'line',
            data: {
                labels: semesterLabels,
                datasets: [{
                    label: 'Students',
                    data: semesterData,
                    borderColor: '#f39c12',
                    backgroundColor: 'rgba(243, 156, 18, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#f39c12',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0,0,0,0.1)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        // Credit Hours Distribution Chart
        <?php if (isset($courses_by_credit)): ?>
        const creditLabels = [];
        const creditData = [];
        <?php 
        $courses_by_credit->data_seek(0);
        while ($row = $courses_by_credit->fetch_assoc()): 
        ?>
            creditLabels.push('<?php echo $row['credit_hours']; ?> Credit<?php echo $row['credit_hours'] != 1 ? 's' : ''; ?>');
            creditData.push(<?php echo $row['count']; ?>);
        <?php endwhile; ?>

        new Chart(document.getElementById('creditChart'), {
            type: 'bar',
            data: {
                labels: creditLabels,
                datasets: [{
                    label: 'Courses',
                    data: creditData,
                    backgroundColor: 'rgba(155, 89, 182, 0.8)',
                    borderColor: 'rgba(155, 89, 182, 1)',
                    borderWidth: 2,
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0,0,0,0.1)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        // Add number counting animation
        function animateNumbers() {
            const counters = document.querySelectorAll('.stat-number');
            
            counters.forEach(counter => {
                const target = parseInt(counter.textContent);
                const increment = target / 50;
                let current = 0;
                
                const updateCounter = () => {
                    if (current < target) {
                        current += increment;
                        counter.textContent = Math.ceil(current);
                        requestAnimationFrame(updateCounter);
                    } else {
                        counter.textContent = target;
                    }
                };
                
                updateCounter();
            });
        }

        // Start animation when page loads
        window.addEventListener('load', () => {
            setTimeout(animateNumbers, 500);
        });
    </script>
</body>
</html>