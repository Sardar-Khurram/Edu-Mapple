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

// If instructor not found in instructors table, show appropriate message
if (!$instructor_data) {
    $instructor_found = false;
    $allocated_courses = [];
    $total_courses = 0;
    $total_credit_hours = 0;
    $total_labs = 0;
    $total_enrolled_students = 0;
} else {
    $instructor_found = true;
    $instructor_id = $instructor_data['instructor_id'];
    
    // Get courses allocated to this instructor with comprehensive stats
    $courses_stmt = $conn->prepare("
        SELECT c.*, 
               (SELECT COUNT(*) FROM enrollment e WHERE e.course_id = c.course_id) as enrolled_students,
               (SELECT COUNT(*) FROM labs l WHERE l.course_id = c.course_id AND l.is_active = 1) as total_labs,
               (SELECT COUNT(*) FROM student_lab_submissions sls 
                JOIN labs l ON sls.lab_id = l.lab_id 
                WHERE l.course_id = c.course_id AND sls.is_submitted = 1) as total_submissions,
               (SELECT COUNT(*) FROM student_lab_submissions sls 
                JOIN labs l ON sls.lab_id = l.lab_id 
                WHERE l.course_id = c.course_id AND sls.is_graded = 1) as graded_submissions
        FROM courses c 
        WHERE c.instructor_id = ?
        ORDER BY c.course_title
    ");
    $courses_stmt->bind_param("i", $instructor_id);
    $courses_stmt->execute();
    $courses_result = $courses_stmt->get_result();
    $allocated_courses = $courses_result->fetch_all(MYSQLI_ASSOC);
    $total_courses = count($allocated_courses);
    
    // Calculate aggregated statistics
    $total_credit_hours = array_sum(array_column($allocated_courses, 'credit_hours'));
    $total_labs = array_sum(array_column($allocated_courses, 'total_labs'));
    $total_enrolled_students = array_sum(array_column($allocated_courses, 'enrolled_students'));
    $total_submissions = array_sum(array_column($allocated_courses, 'total_submissions'));
    $graded_submissions = array_sum(array_column($allocated_courses, 'graded_submissions'));
}
?>

<!-- Overview Component Styles -->
<style>
    /* Overview-specific styles */
    .overview-container {
        padding: 0;
        background: transparent;
    }

    /* Hero Profile Section */
    .hero-profile {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(20px);
        border-radius: 20px;
        padding: 30px;
        margin: 20px 0;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1);
    }

    .profile-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 25px;
        margin-bottom: 20px;
    }

    .profile-info {
        flex: 1;
    }

    .profile-image-container {
        position: relative;
        flex-shrink: 0;
    }

    .profile-image {
        width: 150px;
        height: 150px;
        border-radius: 50%;
        object-fit: cover;
        border: 5px solid #667eea;
        box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
    }

    .profile-fallback {
        width: 150px;
        height: 150px;
        border-radius: 50%;
        background: linear-gradient(135deg, #667eea, #764ba2);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 3.5rem;
        color: white;
        font-weight: 700;
        border: 5px solid #667eea;
        box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
    }

    .profile-info h1 {
        color: #2c3e50;
        font-weight: 700;
        margin-bottom: 8px;
        font-size: 2.2rem;
    }

    .profile-info .designation {
        color: #667eea;
        font-size: 1.2rem;
        font-weight: 600;
        margin-bottom: 4px;
    }

    .profile-info .department {
        color: #6c757d;
        font-size: 1rem;
        margin-bottom: 12px;
    }

    .profile-badges {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .profile-badge {
        background: linear-gradient(135deg, #667eea, #764ba2);
        color: white;
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 0.85rem;
        font-weight: 600;
    }

    .profile-about {
        margin-top: 15px;
    }

    .profile-about h5 {
        margin-bottom: 10px;
    }

    /* Stats Cards */
    .stats-section {
        margin: 25px 0;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
    }

    .stat-card {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(20px);
        padding: 20px;
        border-radius: 15px;
        text-align: center;
        transition: all 0.3s ease;
        border: 1px solid rgba(255, 255, 255, 0.3);
    }

    .stat-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 35px rgba(0, 0, 0, 0.1);
    }

    .stat-icon {
        font-size: 2.2rem;
        margin-bottom: 12px;
        color: #667eea;
    }

    .stat-number {
        font-size: 2.2rem;
        font-weight: 700;
        color: #2c3e50;
        margin-bottom: 4px;
    }

    .stat-label {
        color: #6c757d;
        font-weight: 600;
        font-size: 0.9rem;
    }

    /* Course Cards */
    .courses-section {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(20px);
        border-radius: 20px;
        padding: 30px;
        margin: 25px 0;
    }

    .section-title {
        color: #2c3e50;
        font-weight: 700;
        margin-bottom: 25px;
        font-size: 1.8rem;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .course-card {
        background: white;
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        transition: all 0.3s ease;
        overflow: hidden;
        border-left: 4px solid #667eea;
        margin-bottom: 20px;
    }

    .course-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
    }

    .course-header {
        background: linear-gradient(135deg, #667eea, #764ba2);
        color: white;
        padding: 18px;
    }

    .course-title {
        font-size: 1.3rem;
        font-weight: 700;
        margin-bottom: 4px;
    }

    .course-code {
        opacity: 0.9;
        font-weight: 500;
        font-size: 0.9rem;
    }

    .course-body {
        padding: 20px;
    }

    .course-description {
        color: #6c757d;
        margin-bottom: 15px;
        line-height: 1.5;
        font-size: 0.95rem;
    }

    .course-stats {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 12px;
        margin-bottom: 20px;
    }

    .course-stat {
        text-align: center;
        padding: 12px 8px;
        background: #f8f9fa;
        border-radius: 8px;
    }

    .course-stat-number {
        font-size: 1.3rem;
        font-weight: 700;
        color: #2c3e50;
        margin-bottom: 4px;
    }

    .course-stat-label {
        font-size: 0.75rem;
        color: #6c757d;
        font-weight: 600;
    }

    .course-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .btn-action {
        padding: 10px 18px;
        border-radius: 8px;
        font-weight: 600;
        text-decoration: none;
        text-align: center;
        transition: all 0.3s ease;
        font-size: 0.9rem;
    }

    .btn-primary-custom {
        background: linear-gradient(135deg, #667eea, #764ba2);
        color: white;
        border: none;
    }

    .btn-primary-custom:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
        color: white;
    }

    .btn-outline-custom {
        background: transparent;
        color: #667eea;
        border: 2px solid #667eea;
    }

    .btn-outline-custom:hover {
        background: #667eea;
        color: white;
        transform: translateY(-2px);
    }

    /* No courses state */
    .no-courses {
        text-align: center;
        padding: 40px 20px;
        color: #6c757d;
    }

    .no-courses i {
        font-size: 3.5rem;
        color: #dee2e6;
        margin-bottom: 15px;
    }

    .no-courses h3 {
        color: #2c3e50;
        margin-bottom: 10px;
    }

    /* Not found state */
    .not-found {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(20px);
        border-radius: 20px;
        padding: 40px 30px;
        text-align: center;
        margin: 20px 0;
    }

    .not-found i {
        font-size: 3.5rem;
        color: #ffc107;
        margin-bottom: 15px;
    }

    .not-found h2 {
        color: #2c3e50;
        margin-bottom: 12px;
    }

    .not-found p {
        color: #6c757d;
        font-size: 1rem;
        line-height: 1.5;
    }

    /* Responsive */
    @media (max-width: 768px) {
        .profile-header {
            flex-direction: column;
            text-align: center;
            gap: 15px;
            justify-content: center;
        }

        .profile-info {
            order: 2;
        }

        .profile-image-container {
            order: 1;
        }

        .profile-info h1 {
            font-size: 1.8rem;
        }

        .profile-image,
        .profile-fallback {
            width: 120px;
            height: 120px;
        }

        .profile-fallback {
            font-size: 3rem;
        }

        .stats-grid {
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }

        .course-stats {
            grid-template-columns: repeat(2, 1fr);
        }

        .course-actions {
            grid-template-columns: 1fr;
        }

        .hero-profile, .courses-section {
            padding: 20px;
            margin: 15px 0;
        }
    }
</style>

<!-- Overview Component Content -->
<div class="overview-container">
    <?php if (!$instructor_found): ?>
        <!-- Not Found State -->
        <div class="not-found">
            <i class="fas fa-exclamation-triangle"></i>
            <h2>Profile Not Found</h2>
            <p>Your email <strong><?php echo htmlspecialchars($instructor_email); ?></strong> is not linked to an instructor profile. Please contact your administrator to set up your profile.</p>
        </div>
    <?php else: ?>
        <!-- Hero Profile Section -->
        <div class="hero-profile">
            <div class="profile-header">
                <!-- Profile Info - Now on the left -->
                <div class="profile-info">
                    <h1><?php echo htmlspecialchars($instructor_data['instructor_name']); ?></h1>
                    <div class="designation"><?php echo htmlspecialchars($instructor_data['instructor_designation']); ?></div>
                    <div class="department"><?php echo htmlspecialchars($instructor_data['instructor_department']); ?></div>
                    <div class="profile-badges">
                        <span class="profile-badge">
                            <i class="fas fa-graduation-cap me-1"></i>
                            <?php echo htmlspecialchars($instructor_data['instructor_qualification']); ?>
                        </span>
                        <span class="profile-badge">
                            <i class="fas fa-envelope me-1"></i>
                            Active Instructor
                        </span>
                    </div>
                </div>
                
                <!-- Profile Image - Now on the right -->
                <div class="profile-image-container">
                    <?php if ($instructor_data['instructor_profile']): ?>
                        <img src="../uploads/instructors/<?php echo htmlspecialchars($instructor_data['instructor_profile']); ?>" 
                             alt="Profile Picture" 
                             class="profile-image"
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <div class="profile-fallback" style="display: none;">
                            <?php echo strtoupper(substr($instructor_data['instructor_name'], 0, 2)); ?>
                        </div>
                    <?php else: ?>
                        <div class="profile-fallback">
                            <?php echo strtoupper(substr($instructor_data['instructor_name'], 0, 2)); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if ($instructor_data['instructor_about']): ?>
            <div class="profile-about">
                <h5 class="text-primary mb-3">About</h5>
                <p class="text-muted"><?php echo htmlspecialchars($instructor_data['instructor_about']); ?></p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Statistics Section -->
        <div class="stats-section">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                    <div class="stat-number"><?php echo $total_courses; ?></div>
                    <div class="stat-label">My Courses</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-number"><?php echo $total_enrolled_students; ?></div>
                    <div class="stat-label">Total Students</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-flask"></i>
                    </div>
                    <div class="stat-number"><?php echo $total_labs; ?></div>
                    <div class="stat-label">Total Labs</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <div class="stat-number"><?php echo $graded_submissions; ?>/<?php echo $total_submissions; ?></div>
                    <div class="stat-label">Graded Work</div>
                </div>
            </div>
        </div>

        <!-- Courses Section -->
        <div class="courses-section">
            <h2 class="section-title">
                <i class="fas fa-book"></i>
                My Courses
            </h2>

            <?php if (empty($allocated_courses)): ?>
                <div class="no-courses">
                    <i class="fas fa-book-open"></i>
                    <h3>No Courses Assigned</h3>
                    <p>You don't have any courses assigned yet. Contact your administrator for course assignments.</p>
                </div>
            <?php else: ?>
                <div class="row">
                    <?php foreach ($allocated_courses as $course): ?>
                        <div class="col-lg-6 mb-4">
                            <div class="course-card">
                                <div class="course-header">
                                    <div class="course-title"><?php echo htmlspecialchars($course['course_title']); ?></div>
                                    <div class="course-code">Course ID: <?php echo $course['course_id']; ?></div>
                                </div>
                                
                                <div class="course-body">
                                    <p class="course-description"><?php echo htmlspecialchars($course['description']); ?></p>
                                    
                                    <div class="course-stats">
                                        <div class="course-stat">
                                            <div class="course-stat-number"><?php echo $course['credit_hours']; ?></div>
                                            <div class="course-stat-label">Credits</div>
                                        </div>
                                        <div class="course-stat">
                                            <div class="course-stat-number"><?php echo $course['enrolled_students']; ?></div>
                                            <div class="course-stat-label">Students</div>
                                        </div>
                                        <div class="course-stat">
                                            <div class="course-stat-number"><?php echo $course['total_labs']; ?></div>
                                            <div class="course-stat-label">Labs</div>
                                        </div>
                                        <div class="course-stat">
                                            <div class="course-stat-number"><?php echo $course['graded_submissions']; ?></div>
                                            <div class="course-stat-label">Graded</div>
                                        </div>
                                    </div>
                                    
                                    <div class="course-actions">
                                        <a href="dashboard.php?page=labs&course_id=<?php echo $course['course_id']; ?>" 
                                           class="btn-action btn-primary-custom">
                                            <i class="fas fa-flask me-2"></i>Lab Management
                                        </a>
                                        <a href="dashboard.php?page=attendance&course_id=<?php echo $course['course_id']; ?>" 
                                           class="btn-action btn-outline-custom">
                                            <i class="fas fa-users me-2"></i>Attendance
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
