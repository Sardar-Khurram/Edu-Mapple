<?php
require_once 'filter_instructor_authentication.php';
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Get instructor details
$instructor_email = $_SESSION['user_email'];
$instructor_name = $_SESSION['user_name'];

$instructor_stmt = $conn->prepare("SELECT * FROM instructors WHERE instructor_email = ?");
$instructor_stmt->bind_param("s", $instructor_email);
$instructor_stmt->execute();
$instructor_result = $instructor_stmt->get_result();
$instructor_data = $instructor_result->fetch_assoc();

if (!$instructor_data) {
    echo '<div class="component-alert alert-error">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <h5>Profile Not Found</h5>
                <p>Your instructor profile is not set up. Please contact your administrator.</p>
            </div>
          </div>';
    return;
}

$instructor_id = $instructor_data['instructor_id'];

// Get lab_id from URL
$lab_id = isset($_GET['lab_id']) ? (int)$_GET['lab_id'] : 0;

if ($lab_id <= 0) {
    echo '<div class="component-alert alert-error">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <h5>Invalid Lab</h5>
                <p>Lab ID not provided or invalid.</p>
            </div>
          </div>';
    return;
}

// Get lab details and verify instructor owns this lab
$lab_stmt = $conn->prepare("
    SELECT l.*, c.course_title, c.course_id, c.instructor_id as course_instructor_id
    FROM labs l 
    JOIN courses c ON l.course_id = c.course_id 
    WHERE l.lab_id = ? AND c.instructor_id = ?
");
$lab_stmt->bind_param("ii", $lab_id, $instructor_id);
$lab_stmt->execute();
$lab_result = $lab_stmt->get_result();
$lab_data = $lab_result->fetch_assoc();

if (!$lab_data) {
    echo '<div class="component-alert alert-error">
            <i class="fas fa-ban"></i>
            <div>
                <h5>Access Denied</h5>
                <p>You do not have access to this lab or it does not exist.</p>
            </div>
          </div>';
    return;
}

// Get mapped CLOs for this lab
$clos_stmt = $conn->prepare("
    SELECT clo.*, lm.weightage 
    FROM course_learning_outcomes clo
    JOIN lab_clo_mapping lm ON clo.clo_id = lm.clo_id
    WHERE lm.lab_id = ?
    ORDER BY clo.clo_number
");
$clos_stmt->bind_param("i", $lab_id);
$clos_stmt->execute();
$mapped_clos = $clos_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get rubric criteria
$rubric_stmt = $conn->prepare("
    SELECT * FROM rubric_criteria 
    WHERE lab_id = ? 
    ORDER BY criteria_order
");
$rubric_stmt->bind_param("i", $lab_id);
$rubric_stmt->execute();
$rubric_criteria = $rubric_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get lab resources
$resources_stmt = $conn->prepare("
    SELECT * FROM lab_resources 
    WHERE lab_id = ? 
    ORDER BY resource_id
");
$resources_stmt->bind_param("i", $lab_id);
$resources_stmt->execute();
$lab_resources = $resources_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get student submissions stats
$submissions_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_submissions,
        COUNT(CASE WHEN is_submitted = 1 THEN 1 END) as submitted_count,
        COUNT(CASE WHEN is_graded = 1 THEN 1 END) as graded_count,
        COUNT(CASE WHEN is_submitted = 1 AND submission_date > ? THEN 1 END) as late_count
    FROM student_lab_submissions sls
    WHERE lab_id = ?
");
$submissions_stmt->bind_param("si", $lab_data['due_date'], $lab_id);
$submissions_stmt->execute();
$submission_stats = $submissions_stmt->get_result()->fetch_assoc();

// Get enrolled students count
$enrolled_stmt = $conn->prepare("SELECT COUNT(*) as count FROM enrollment WHERE course_id = ?");
$enrolled_stmt->bind_param("i", $lab_data['course_id']);
$enrolled_stmt->execute();
$enrolled_count = $enrolled_stmt->get_result()->fetch_assoc()['count'];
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
}

.hero-title {
    font-size: 2.2rem;
    margin-bottom: 10px;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 15px;
}

.hero-subtitle {
    font-size: 1.1rem;
    opacity: 0.9;
    margin-bottom: 20px;
}

.hero-meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.hero-meta-item {
    background: rgba(255, 255, 255, 0.1);
    padding: 15px;
    border-radius: 10px;
    text-align: center;
    backdrop-filter: blur(10px);
}

.hero-meta-number {
    font-size: 1.8rem;
    font-weight: 700;
    display: block;
    margin-bottom: 5px;
}

.hero-meta-label {
    font-size: 0.9rem;
    opacity: 0.8;
}

/* Navigation Section */
.nav-section {
    margin-bottom: 30px;
    text-align: center;
}

.back-btn {
    background: linear-gradient(135deg, #95a5a6, #7f8c8d);
    color: white;
    border: none;
    padding: 12px 25px;
    border-radius: 25px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 10px;
}

.back-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(149, 165, 166, 0.4);
    color: white;
}

/* Statistics Grid */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 40px;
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
}

.stat-number {
    font-size: 2rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 5px;
    display: block;
}

.stat-label {
    color: #666;
    font-size: 0.9rem;
    font-weight: 600;
}

/* Tab System */
.tab-nav {
    display: flex;
    background: white;
    border-radius: 15px;
    padding: 8px;
    margin-bottom: 30px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
    gap: 5px;
}

.tab-btn {
    flex: 1;
    background: transparent;
    border: none;
    padding: 15px 20px;
    border-radius: 10px;
    font-weight: 600;
    color: #666;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}

.tab-btn.active {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
}

.tab-btn:hover:not(.active) {
    background: #f8f9fa;
    color: #667eea;
}

/* Tab Content */
.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Content Cards */
.content-card {
    background: white;
    border-radius: 15px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.07);
    overflow: hidden;
    margin-bottom: 20px;
}

.content-card-header {
    background: linear-gradient(135deg, #f8f9fa, #e9ecef);
    padding: 20px;
    border-bottom: 1px solid rgba(0, 0, 0, 0.05);
}

.content-card-title {
    color: #667eea;
    font-weight: 700;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.content-card-body {
    padding: 25px;
}

/* CLO Cards */
.clo-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
}

.clo-card {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    padding: 20px;
    transition: all 0.3s ease;
}

.clo-card:hover {
    border-color: #667eea;
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.1);
}

.clo-header {
    display: flex;
    justify-content: between;
    align-items: center;
    margin-bottom: 10px;
}

.clo-number {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    padding: 6px 12px;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.9rem;
}

.clo-weight {
    background: #e3f2fd;
    color: #1976d2;
    padding: 4px 8px;
    border-radius: 15px;
    font-size: 0.8rem;
    font-weight: 600;
}

.clo-description {
    color: #555;
    line-height: 1.6;
    margin-top: 10px;
}

/* Rubric Section */
.rubric-grid {
    display: grid;
    gap: 20px;
}

.rubric-item {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    overflow: hidden;
    transition: all 0.3s ease;
}

.rubric-item:hover {
    border-color: #667eea;
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.1);
}

.rubric-header {
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    padding: 15px 20px;
}

.rubric-title {
    font-weight: 700;
    margin: 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.rubric-points {
    background: rgba(255, 255, 255, 0.2);
    padding: 4px 12px;
    border-radius: 15px;
    font-size: 0.9rem;
}

.rubric-body {
    padding: 20px;
}

.rubric-description {
    color: #555;
    line-height: 1.6;
}

/* Resources Section */
.resources-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 25px;
}

.resource-card {
    background: white;
    border: 2px solid #e9ecef;
    border-radius: 15px;
    overflow: hidden;
    transition: all 0.3s ease;
}

.resource-card:hover {
    border-color: #667eea;
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.1);
    transform: translateY(-3px);
}

.resource-header {
    padding: 20px;
    background: linear-gradient(135deg, #f8f9fa, #e9ecef);
}

.resource-title {
    color: #2c3e50;
    font-weight: 700;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.resource-type {
    padding: 4px 12px;
    border-radius: 15px;
    font-size: 0.8rem;
    font-weight: 600;
}

.resource-type.url {
    background: #e3f2fd;
    color: #1976d2;
}

.resource-type.file {
    background: #f3e5f5;
    color: #7b1fa2;
}

.resource-type.text {
    background: #e8f5e8;
    color: #388e3c;
}

.resource-body {
    padding: 20px;
}

.resource-description {
    color: #666;
    margin-bottom: 15px;
    line-height: 1.6;
}

.resource-content {
    margin-top: 15px;
}

.resource-iframe {
    width: 100%;
    height: 300px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.resource-text-content {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 8px;
    border-left: 4px solid #667eea;
    white-space: pre-wrap;
    line-height: 1.6;
}

.resource-file-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #667eea, #764ba2);
    color: white;
    padding: 12px 20px;
    border-radius: 25px;
    text-decoration: none;
    font-weight: 600;
    transition: all 0.3s ease;
}

.resource-file-link:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
    color: white;
}

.resource-url-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #3498db, #2980b9);
    color: white;
    padding: 12px 20px;
    border-radius: 25px;
    text-decoration: none;
    font-weight: 600;
    transition: all 0.3s ease;
}

.resource-url-link:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(52, 152, 219, 0.4);
    color: white;
}

/* Instructions Section */
.instructions-content {
    background: #f8f9fa;
    padding: 25px;
    border-radius: 12px;
    border-left: 5px solid #667eea;
    line-height: 1.8;
    color: #555;
}

.objectives-content {
    background: #fff3cd;
    padding: 25px;
    border-radius: 12px;
    border-left: 5px solid #ffc107;
    line-height: 1.8;
    color: #555;
}

/* Responsive Design */
@media (max-width: 768px) {
    .hero-title {
        font-size: 1.8rem;
        flex-direction: column;
        text-align: center;
        gap: 10px;
    }
    
    .hero-meta {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .tab-nav {
        flex-direction: column;
        gap: 8px;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .clo-grid,
    .resources-grid {
        grid-template-columns: 1fr;
    }
}

/* Alert Components */
.component-alert {
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
    border: 1px solid;
}

.component-alert.alert-info {
    background: #e3f2fd;
    color: #1976d2;
    border-color: #bbdefb;
}

.component-alert.alert-warning {
    background: #fff3cd;
    color: #856404;
    border-color: #ffeaa7;
}

.component-alert.alert-error {
    background: #f8d7da;
    color: #721c24;
    border-color: #f5c6cb;
}

.component-alert i {
    font-size: 1.5rem;
}

.component-alert div h5 {
    margin-bottom: 5px;
    font-weight: 600;
}

.component-alert div p {
    margin: 0;
}
</style>

<!-- Navigation Section -->
<div class="nav-section">
    <a href="dashboard.php?page=labs&course_id=<?php echo $lab_data['course_id']; ?>" class="back-btn">
        <i class="fas fa-arrow-left"></i>
        Back to Lab Management
    </a>
</div>

<!-- Hero Section -->
<div class="hero-section">
    <h1 class="hero-title">
        <i class="fas fa-flask"></i>
        Lab <?php echo $lab_data['lab_number']; ?>: <?php echo htmlspecialchars($lab_data['lab_title']); ?>
    </h1>
    <p class="hero-subtitle">
        Course: <?php echo htmlspecialchars($lab_data['course_title']); ?>
    </p>
    <p class="hero-subtitle">
        <?php echo htmlspecialchars($lab_data['lab_description']); ?>
    </p>
    
    <div class="hero-meta">
        <div class="hero-meta-item">
            <span class="hero-meta-number"><?php echo $lab_data['max_marks']; ?></span>
            <span class="hero-meta-label">Maximum Marks</span>
        </div>
        <div class="hero-meta-item">
            <span class="hero-meta-number"><?php echo $lab_data['lab_duration_minutes']; ?></span>
            <span class="hero-meta-label">Duration (Minutes)</span>
        </div>
        <div class="hero-meta-item">
            <span class="hero-meta-number"><?php echo count($mapped_clos); ?></span>
            <span class="hero-meta-label">Mapped CLOs</span>
        </div>
        <div class="hero-meta-item">
            <span class="hero-meta-number">
                <?php echo $lab_data['due_date'] ? date('M d', strtotime($lab_data['due_date'])) : 'No Due Date'; ?>
            </span>
            <span class="hero-meta-label">Due Date</span>
        </div>
    </div>
</div>

<!-- Statistics Section -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="color: #3498db;">
            <i class="fas fa-users"></i>
        </div>
        <span class="stat-number"><?php echo $enrolled_count; ?></span>
        <div class="stat-label">Enrolled Students</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="color: #27ae60;">
            <i class="fas fa-file-alt"></i>
        </div>
        <span class="stat-number"><?php echo $submission_stats['submitted_count']; ?></span>
        <div class="stat-label">Submissions</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="color: #f39c12;">
            <i class="fas fa-star"></i>
        </div>
        <span class="stat-number"><?php echo $submission_stats['graded_count']; ?></span>
        <div class="stat-label">Graded</div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="color: #e74c3c;">
            <i class="fas fa-clock"></i>
        </div>
        <span class="stat-number"><?php echo $submission_stats['late_count']; ?></span>
        <div class="stat-label">Late Submissions</div>
    </div>
</div>

<!-- Tab Navigation -->
<div class="tab-nav">
    <button class="tab-btn active" onclick="showTab('details')">
        <i class="fas fa-info-circle"></i>
        Lab Details
    </button>
    <button class="tab-btn" onclick="showTab('resources')">
        <i class="fas fa-paperclip"></i>
        Resources (<?php echo count($lab_resources); ?>)
    </button>
    <button class="tab-btn" onclick="showTab('clos')">
        <i class="fas fa-target"></i>
        CLOs (<?php echo count($mapped_clos); ?>)
    </button>
    <button class="tab-btn" onclick="showTab('rubric')">
        <i class="fas fa-clipboard-check"></i>
        Rubric (<?php echo count($rubric_criteria); ?>)
    </button>
    <button class="tab-btn" onclick="showTab('submissions')">
        <i class="fas fa-file-upload"></i>
        Submissions
    </button>
</div>

<!-- Tab Content -->

<!-- Details Tab -->
<div id="details" class="tab-content active">
    <div class="content-card">
        <div class="content-card-header">
            <h3 class="content-card-title">
                <i class="fas fa-bullseye"></i>
                Lab Objectives
            </h3>
        </div>
        <div class="content-card-body">
            <div class="objectives-content">
                <?php echo nl2br(htmlspecialchars($lab_data['lab_objectives'])); ?>
            </div>
        </div>
    </div>

    <div class="content-card">
        <div class="content-card-header">
            <h3 class="content-card-title">
                <i class="fas fa-list-ol"></i>
                Lab Instructions
            </h3>
        </div>
        <div class="content-card-body">
            <div class="instructions-content">
                <?php echo nl2br(htmlspecialchars($lab_data['lab_instructions'])); ?>
            </div>
        </div>
    </div>
</div>

<!-- Resources Tab -->
<div id="resources" class="tab-content">
    <?php if (empty($lab_resources)): ?>
        <div class="component-alert alert-info">
            <i class="fas fa-info-circle"></i>
            <div>
                <h5>No Resources Available</h5>
                <p>No resources have been added to this lab yet.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="resources-grid">
            <?php foreach ($lab_resources as $resource): ?>
                <div class="resource-card">
                    <div class="resource-header">
                        <h4 class="resource-title">
                            <i class="fas fa-<?php echo $resource['resource_type'] === 'url' ? 'link' : ($resource['resource_type'] === 'file' ? 'file' : 'text'); ?>"></i>
                            <?php echo htmlspecialchars($resource['resource_title']); ?>
                        </h4>
                        <span class="resource-type <?php echo $resource['resource_type']; ?>">
                            <?php echo ucfirst($resource['resource_type']); ?>
                        </span>
                    </div>
                    <div class="resource-body">
                        <?php if ($resource['resource_description']): ?>
                            <p class="resource-description">
                                <?php echo htmlspecialchars($resource['resource_description']); ?>
                            </p>
                        <?php endif; ?>

                        <div class="resource-content">
                            <?php if ($resource['resource_type'] === 'url'): ?>
                                <div style="margin-bottom: 15px;">
                                    <a href="<?php echo htmlspecialchars($resource['resource_url']); ?>" target="_blank" class="resource-url-link">
                                        <i class="fas fa-external-link-alt"></i>
                                        Open Link
                                    </a>
                                </div>
                                <iframe src="<?php echo htmlspecialchars($resource['resource_url']); ?>" 
                                        class="resource-iframe"
                                        sandbox="allow-scripts allow-same-origin"
                                        loading="lazy">
                                </iframe>
                            <?php elseif ($resource['resource_type'] === 'file'): ?>
                                <a href="<?php echo htmlspecialchars($resource['resource_file_path']); ?>" target="_blank" class="resource-file-link">
                                    <i class="fas fa-download"></i>
                                    Download File
                                </a>
                            <?php elseif ($resource['resource_type'] === 'text'): ?>
                                <div class="resource-text-content">
                                    <?php echo htmlspecialchars($resource['resource_text']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- CLOs Tab -->
<div id="clos" class="tab-content">
    <?php if (empty($mapped_clos)): ?>
        <div class="component-alert alert-info">
            <i class="fas fa-info-circle"></i>
            <div>
                <h5>No CLOs Mapped</h5>
                <p>No Course Learning Outcomes have been mapped to this lab yet.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="clo-grid">
            <?php foreach ($mapped_clos as $clo): ?>
                <div class="clo-card">
                    <div class="clo-header">
                        <span class="clo-number">CLO <?php echo $clo['clo_number']; ?></span>
                        <span class="clo-weight"><?php echo $clo['weightage']; ?>%</span>
                    </div>
                    <div class="clo-description">
                        <?php echo htmlspecialchars($clo['clo_description']); ?>
                    </div>
                    <div style="margin-top: 10px; font-size: 0.9rem; color: #888;">
                        <i class="fas fa-layer-group"></i>
                        Level: <?php echo htmlspecialchars($clo['clo_level']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Rubric Tab -->
<div id="rubric" class="tab-content">
    <?php if (empty($rubric_criteria)): ?>
        <div class="component-alert alert-info">
            <i class="fas fa-info-circle"></i>
            <div>
                <h5>No Rubric Defined</h5>
                <p>No rubric criteria have been defined for this lab yet.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="rubric-grid">
            <?php foreach ($rubric_criteria as $criteria): ?>
                <div class="rubric-item">
                    <div class="rubric-header">
                        <h4 class="rubric-title">
                            <?php echo htmlspecialchars($criteria['criteria_name']); ?>
                            <span class="rubric-points"><?php echo $criteria['max_points']; ?> points</span>
                        </h4>
                    </div>
                    <div class="rubric-body">
                        <p class="rubric-description">
                            <?php echo htmlspecialchars($criteria['criteria_description']); ?>
                        </p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Submissions Tab -->
<div id="submissions" class="tab-content">
    <div class="content-card">
        <div class="content-card-header">
            <h3 class="content-card-title">
                <i class="fas fa-file-upload"></i>
                Submission Management
            </h3>
        </div>
        <div class="content-card-body">
            <div style="text-align: center; padding: 40px; color: #666;">
                <i class="fas fa-cogs" style="font-size: 3rem; margin-bottom: 20px; color: #ddd;"></i>
                <h4 style="margin-bottom: 10px;">Submission Management</h4>
                <p>Advanced submission viewing and grading features will be implemented in the next phase.</p>
                <p style="margin-top: 15px;">
                    <strong>Current Stats:</strong><br>
                    Total: <?php echo $submission_stats['total_submissions']; ?> | 
                    Submitted: <?php echo $submission_stats['submitted_count']; ?> | 
                    Graded: <?php echo $submission_stats['graded_count']; ?> | 
                    Late: <?php echo $submission_stats['late_count']; ?>
                </p>
            </div>
        </div>
    </div>
</div>

<script>
function showTab(tabName) {
    // Hide all tab contents
    const tabContents = document.querySelectorAll('.tab-content');
    tabContents.forEach(content => {
        content.classList.remove('active');
    });
    
    // Remove active class from all tab buttons
    const tabButtons = document.querySelectorAll('.tab-btn');
    tabButtons.forEach(button => {
        button.classList.remove('active');
    });
    
    // Show selected tab content
    document.getElementById(tabName).classList.add('active');
    
    // Add active class to clicked button
    event.target.classList.add('active');
}

// Auto-resize iframes based on content
document.addEventListener('DOMContentLoaded', function() {
    const iframes = document.querySelectorAll('.resource-iframe');
    iframes.forEach(iframe => {
        iframe.onload = function() {
            try {
                const height = iframe.contentDocument.body.scrollHeight;
                if (height > 200) {
                    iframe.style.height = Math.min(height, 500) + 'px';
                }
            } catch (e) {
                // Cross-origin iframe, keep default height
            }
        };
    });
});
</script>