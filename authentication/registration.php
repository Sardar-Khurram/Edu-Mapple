<?php
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Initialize variables
$errors = [];
$success = '';
$alertType = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Clear any previous alerts
    $errors = [];
    $success = '';
    $alertType = '';
    
    // Get form data
    $user_name = trim($_POST['user_name'] ?? '');
    $user_email = trim($_POST['user_email'] ?? '');
    $user_password = trim($_POST['user_password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    $user_role = trim($_POST['user_role'] ?? '');
    
    // Validation
    if (empty($user_name)) {
        $errors['user_name'] = 'Full name is required';
    } elseif (strlen($user_name) < 3) {
        $errors['user_name'] = 'Name must be at least 3 characters';
    } elseif (!preg_match('/^[a-zA-Z\s\.]+$/', $user_name)) {
        $errors['user_name'] = 'Name must contain only letters, spaces, and dots';
    }
    
    // Email validation
    if (empty($user_email)) {
        $errors['user_email'] = 'Email is required';
    } elseif (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
        $errors['user_email'] = 'Please enter a valid email address';
    } else {
        // Check if email already exists
        $email_check = $conn->prepare("SELECT user_id FROM authentication WHERE user_email = ?");
        $email_check->bind_param("s", $user_email);
        $email_check->execute();
        if ($email_check->get_result()->num_rows > 0) {
            $errors['user_email'] = 'Email address is already registered';
        }
    }
    
    // Password validation
    if (empty($user_password)) {
        $errors['user_password'] = 'Password is required';
    } elseif (strlen($user_password) < 6) {
        $errors['user_password'] = 'Password must be at least 6 characters';
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/', $user_password)) {
        $errors['user_password'] = 'Password must contain at least one uppercase letter, one lowercase letter, and one number';
    }
    
    // Confirm password validation
    if (empty($confirm_password)) {
        $errors['confirm_password'] = 'Please confirm your password';
    } elseif ($user_password !== $confirm_password) {
        $errors['confirm_password'] = 'Passwords do not match';
    }
    
    // Role validation
    if (empty($user_role)) {
        $errors['user_role'] = 'Please select a role';
    } elseif (!in_array($user_role, ['admin', 'instructor', 'student'])) {
        $errors['user_role'] = 'Invalid role selected';
    }
    
    // If no errors, proceed with registration
    if (empty($errors)) {
        // Hash the password
        $hashed_password = password_hash($user_password, PASSWORD_DEFAULT);
        
        try {
            $stmt = $conn->prepare("INSERT INTO authentication (user_name, user_email, user_password, user_role) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $user_name, $user_email, $hashed_password, $user_role);
            
            if ($stmt->execute()) {
                // Redirect to login page after successful registration
                header('Location: login.php?success=1&message=' . urlencode('Registration successful! Please log in with your credentials.'));
                exit();
            } else {
                $errors['general'] = 'Registration failed. Please try again.';
                $alertType = 'registration_error';
            }
        } catch (Exception $e) {
            $errors['general'] = 'An error occurred during registration. Please try again.';
            $alertType = 'registration_error';
        }
    } else {
        $alertType = 'validation_error';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration - Lab Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            margin: 0;
        }

        .registration-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
            overflow: hidden;
            width: 100%;
            max-width: 850px;
            min-height: 500px;
            display: flex;
            position: relative;
        }

        /* Left Side - Form */
        .form-section {
            flex: 1;
            padding: 25px 30px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: white;
            position: relative;
        }

        .form-header {
            text-align: center;
            margin-bottom: 20px;
        }

        .form-header h1 {
            font-size: 1.6rem;
            color: #2c3e50;
            margin-bottom: 5px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .form-header p {
            font-size: 0.85rem;
            color: #7f8c8d;
            margin-bottom: 0;
        }

        /* Right Side - Information */
        .info-section {
            flex: 1;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        .info-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="25" cy="25" r="2" fill="rgba(255,255,255,0.1)"><animate attributeName="opacity" values="0;1;0" dur="3s" repeatCount="indefinite"/></circle><circle cx="75" cy="25" r="1.5" fill="rgba(255,255,255,0.15)"><animate attributeName="opacity" values="1;0;1" dur="2s" repeatCount="indefinite"/></circle><circle cx="50" cy="75" r="1" fill="rgba(255,255,255,0.2)"><animate attributeName="opacity" values="0;1;0" dur="4s" repeatCount="indefinite"/></circle></svg>');
            animation: float 20s linear infinite;
            pointer-events: none;
        }

        @keyframes float {
            0% { transform: translateY(0px) rotate(0deg); }
            100% { transform: translateY(-100vh) rotate(360deg); }
        }

        .info-content {
            position: relative;
            z-index: 2;
        }

        .info-header {
            text-align: center;
            margin-bottom: 25px;
        }

        .info-header h2 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .info-header p {
            font-size: 0.9rem;
            opacity: 0.9;
            line-height: 1.4;
        }

        .features-list {
            list-style: none;
            padding: 0;
            margin: 20px 0;
        }

        .features-list li {
            display: flex;
            align-items: center;
            margin-bottom: 12px;
            font-size: 0.9rem;
            opacity: 0.95;
        }

        .features-list li i {
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            font-size: 0.9rem;
        }

        .role-info {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 15px;
            margin-top: 20px;
            backdrop-filter: blur(10px);
        }

        .role-info h3 {
            font-size: 1rem;
            margin-bottom: 10px;
            text-align: center;
        }

        .roles-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 8px;
        }

        .role-item {
            background: rgba(255, 255, 255, 0.15);
            border-radius: 6px;
            padding: 8px;
            text-align: center;
            transition: all 0.3s ease;
        }

        .role-item:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: translateY(-1px);
        }

        .role-item .role-icon {
            font-size: 1.2rem;
            margin-bottom: 4px;
            display: block;
        }

        .role-item .role-title {
            font-weight: 600;
            margin-bottom: 3px;
            font-size: 0.8rem;
        }

        .role-item .role-desc {
            font-size: 0.7rem;
            opacity: 0.8;
        }

        .stats-section {
            margin-top: 20px;
            text-align: center;
        }

        .stats-section h3 {
            font-size: 0.95rem;
            margin-bottom: 10px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-top: 10px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 3px;
            display: block;
        }

        .stat-label {
            font-size: 0.7rem;
            opacity: 0.8;
        }

        /* Alert Styles */
        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 25px;
            font-weight: 500;
            position: relative;
            animation: slideIn 0.3s ease-out;
        }

        .alert.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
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
            border-radius: 0 0 10px 10px;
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

        .form-group {
            margin-bottom: 18px;
            position: relative;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            color: #2c3e50;
            font-size: 0.85rem;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 10px 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            background: #fafafa;
            position: relative;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            background: white;
        }

        .form-group.error input,
        .form-group.error select {
            border-color: #e74c3c;
            box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.1);
        }

        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            font-size: 14px;
            cursor: pointer;
            z-index: 2;
            transition: color 0.3s ease;
            padding: 5px;
            margin-top: 15px; /* Adjust for label height */
        }

        .password-toggle:hover {
            color: #667eea;
        }

        .error-message {
            color: #e74c3c;
            font-size: 0.85rem;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
            background: #fdeded;
            padding: 8px 12px;
            border-radius: 6px;
            border-left: 4px solid #e74c3c;
        }

        /* Enhanced Role Selection */
        .role-selection {
            position: relative;
        }

        .role-dropdown {
            appearance: none;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border: 2px solid #dee2e6;
            cursor: pointer;
            font-weight: 600;
            position: relative;
        }

        .role-dropdown:focus {
            border-color: #667eea;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .role-dropdown option {
            background: white;
            color: #2c3e50;
            padding: 10px;
            font-weight: 600;
        }

        .role-dropdown option[value="admin"] {
            background: #ffe6e6;
            color: #c0392b;
        }

        .role-dropdown option[value="instructor"] {
            background: #e6f3ff;
            color: #2980b9;
        }

        .role-dropdown option[value="student"] {
            background: #e6ffe6;
            color: #229954;
        }

        .dropdown-icon {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            pointer-events: none;
            color: #667eea;
            font-size: 1.2rem;
        }

        .role-helper {
            display: flex;
            gap: 10px;
            margin-top: 10px;
            flex-wrap: wrap;
        }

        .role-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-align: center;
            flex: 1;
            min-width: 80px;
        }

        .role-badge.admin {
            background: #ffe6e6;
            color: #c0392b;
            border: 1px solid #f5c6cb;
        }

        .role-badge.instructor {
            background: #e6f3ff;
            color: #2980b9;
            border: 1px solid #b3d9ff;
        }

        .role-badge.student {
            background: #e6ffe6;
            color: #229954;
            border: 1px solid #c3e6cb;
        }

        .password-strength {
            margin-top: 8px;
            font-size: 0.8rem;
        }

        .strength-bar {
            height: 4px;
            border-radius: 2px;
            background: #e0e0e0;
            margin-top: 5px;
            overflow: hidden;
        }

        .strength-fill {
            height: 100%;
            transition: all 0.3s ease;
            border-radius: 2px;
        }

        .btn {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            position: relative;
            overflow: hidden;
        }

        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(102, 126, 234, 0.3);
        }

        .btn:active {
            transform: translateY(0);
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }

        .btn:hover::before {
            left: 100%;
        }

        .login-link {
            text-align: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }

        .login-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            transition: color 0.3s ease;
        }

        .login-link a:hover {
            color: #764ba2;
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .registration-container {
                flex-direction: column;
                max-width: 500px;
            }
            
            .form-section,
            .info-section {
                flex: none;
            }
            
            .info-section {
                order: -1;
                padding: 25px 30px;
                min-height: 200px;
            }
            
            .form-section {
                padding: 25px 30px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 8px;
            }
            
            .stat-number {
                font-size: 1rem;
            }
        }

        @media (max-width: 768px) {
            .registration-container {
                margin: 10px;
                border-radius: 12px;
                min-height: auto;
            }
            
            .form-section,
            .info-section {
                padding: 20px 15px;
            }
            
            .form-header h1 {
                font-size: 1.5rem;
            }
            
            .info-header h2 {
                font-size: 1.3rem;
            }
            
            .role-helper {
                flex-direction: column;
            }
            
            .role-badge {
                flex: none;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 5px;
            }
        }

        @media (max-width: 480px) {
            .form-section,
            .info-section {
                padding: 15px 12px;
            }
            
            .form-header h1 {
                font-size: 1.3rem;
            }
            
            .info-header h2 {
                font-size: 1.2rem;
            }
        }

        /* Loading Animation */
        .loading {
            display: none;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        .spinner {
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="registration-container">
        <!-- Left Side - Form Section -->
        <div class="form-section">
            <div class="form-header">
                <h1><i class="fas fa-user-plus"></i> Create Account</h1>
                <p>Join the Lab Management System</p>
            </div>

            <!-- Success Alert - This will not show since we redirect to login -->
            <?php if ($success && $alertType === 'registration_success'): ?>
                <div class="alert success" id="successAlert">
                    <button class="alert-close" onclick="closeAlert('successAlert')">&times;</button>
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <!-- Error Alert -->
            <?php if (isset($errors['general']) && $alertType === 'registration_error'): ?>
                <div class="alert error" id="errorAlert">
                    <button class="alert-close" onclick="closeAlert('errorAlert')">&times;</button>
                    <i class="fas fa-exclamation-circle"></i> <?php echo $errors['general']; ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <form method="POST" id="registrationForm">
                <!-- Full Name -->
                <div class="form-group <?php echo isset($errors['user_name']) ? 'error' : ''; ?>">
                    <label for="user_name">
                        <i class="fas fa-user"></i> Full Name
                    </label>
                    <input type="text" 
                           id="user_name" 
                           name="user_name" 
                           placeholder="Enter your full name"
                           value="<?php echo htmlspecialchars($_POST['user_name'] ?? ''); ?>">
                    <?php if (isset($errors['user_name'])): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $errors['user_name']; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Email -->
                <div class="form-group <?php echo isset($errors['user_email']) ? 'error' : ''; ?>">
                    <label for="user_email">
                        <i class="fas fa-envelope"></i> Email Address
                    </label>
                    <input type="email" 
                           id="user_email" 
                           name="user_email" 
                           placeholder="Enter your email address"
                           value="<?php echo htmlspecialchars($_POST['user_email'] ?? ''); ?>">
                    <?php if (isset($errors['user_email'])): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $errors['user_email']; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Role Selection -->
                <div class="form-group role-selection <?php echo isset($errors['user_role']) ? 'error' : ''; ?>">
                    <label for="user_role">
                        <i class="fas fa-user-tag"></i> Select Your Role
                    </label>
                    <div style="position: relative;">
                        <select id="user_role" name="user_role" class="role-dropdown">
                            <option value="">Choose your role...</option>
                            <option value="admin" <?php echo (($_POST['user_role'] ?? '') === 'admin') ? 'selected' : ''; ?>>
                                🛡️ Administrator
                            </option>
                            <option value="instructor" <?php echo (($_POST['user_role'] ?? '') === 'instructor') ? 'selected' : ''; ?>>
                                👨‍🏫 Instructor
                            </option>
                            <option value="student" <?php echo (($_POST['user_role'] ?? '') === 'student') ? 'selected' : ''; ?>>
                                🎓 Student
                            </option>
                        </select>
                        <i class="fas fa-chevron-down dropdown-icon"></i>
                    </div>
                    <div class="role-helper">
                        <div class="role-badge admin">Admin</div>
                        <div class="role-badge instructor">Instructor</div>
                        <div class="role-badge student">Student</div>
                    </div>
                    <?php if (isset($errors['user_role'])): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $errors['user_role']; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Password -->
                <div class="form-group <?php echo isset($errors['user_password']) ? 'error' : ''; ?>">
                    <label for="user_password">
                        <i class="fas fa-lock"></i> Password
                    </label>
                    <input type="password" 
                           id="user_password" 
                           name="user_password" 
                           placeholder="Create a strong password">
                    <i class="fas fa-eye password-toggle" id="togglePassword" onclick="togglePasswordVisibility('user_password', 'togglePassword')"></i>
                    <div class="password-strength">
                        <div class="strength-bar">
                            <div class="strength-fill" id="strengthFill"></div>
                        </div>
                        <small id="strengthText">Password strength: <span id="strengthLevel">None</span></small>
                    </div>
                    <?php if (isset($errors['user_password'])): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $errors['user_password']; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Confirm Password -->
                <div class="form-group <?php echo isset($errors['confirm_password']) ? 'error' : ''; ?>">
                    <label for="confirm_password">
                        <i class="fas fa-lock"></i> Confirm Password
                    </label>
                    <input type="password" 
                           id="confirm_password" 
                           name="confirm_password" 
                           placeholder="Confirm your password">
                    <i class="fas fa-eye password-toggle" id="toggleConfirmPassword" onclick="togglePasswordVisibility('confirm_password', 'toggleConfirmPassword')"></i>
                    <?php if (isset($errors['confirm_password'])): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $errors['confirm_password']; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn">
                    <span class="btn-text">
                        <i class="fas fa-user-plus"></i> Create Account
                    </span>
                    <div class="loading">
                        <div class="spinner"></div>
                    </div>
                </button>
            </form>

            <div class="login-link">
                Already have an account? <a href="login.php">Sign in here</a>
            </div>
        </div>

        <!-- Right Side - Information Section -->
        <div class="info-section">
            <div class="info-content">
                <div class="info-header">
                    <h2><i class="fas fa-flask"></i> Lab Management System</h2>
                    <p>Streamline your laboratory operations with our comprehensive management platform</p>
                </div>

                <ul class="features-list">
                    <li>
                        <i class="fas fa-chart-line"></i>
                        <span>Advanced Analytics & Reporting</span>
                    </li>
                    <li>
                        <i class="fas fa-users"></i>
                        <span>Student & Instructor Management</span>
                    </li>
                    <li>
                        <i class="fas fa-tasks"></i>
                        <span>Lab Task Assignment & Tracking</span>
                    </li>
                    <li>
                        <i class="fas fa-graduation-cap"></i>
                        <span>Course Learning Outcomes (CLOs)</span>
                    </li>
                    <li>
                        <i class="fas fa-shield-alt"></i>
                        <span>Secure Data Protection</span>
                    </li>
                </ul>

                <div class="role-info">
                    <h3>Choose Your Role</h3>
                    <div class="roles-grid">
                        <div class="role-item">
                            <span class="role-icon">🛡️</span>
                            <div class="role-title">Administrator</div>
                            <div class="role-desc">Manage system settings, users, and overall operations</div>
                        </div>
                        <div class="role-item">
                            <span class="role-icon">👨‍🏫</span>
                            <div class="role-title">Instructor</div>
                            <div class="role-desc">Create courses, assign tasks, and evaluate student performance</div>
                        </div>
                        <div class="role-item">
                            <span class="role-icon">🎓</span>
                            <div class="role-title">Student</div>
                            <div class="role-desc">Enroll in courses, submit assignments, and track progress</div>
                        </div>
                    </div>
                </div>

                <div class="stats-section">
                    <h3>Join Our Growing Community</h3>
                    <div class="stats-grid">
                        <div class="stat-item">
                            <span class="stat-number">500+</span>
                            <span class="stat-label">Students</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number">50+</span>
                            <span class="stat-label">Instructors</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number">100+</span>
                            <span class="stat-label">Lab Tasks</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Password strength checker
        document.getElementById('user_password').addEventListener('input', function() {
            const password = this.value;
            const strengthFill = document.getElementById('strengthFill');
            const strengthLevel = document.getElementById('strengthLevel');
            
            let strength = 0;
            let level = 'None';
            let color = '#e0e0e0';
            
            if (password.length >= 6) strength += 1;
            if (password.match(/[a-z]/)) strength += 1;
            if (password.match(/[A-Z]/)) strength += 1;
            if (password.match(/[0-9]/)) strength += 1;
            if (password.match(/[^a-zA-Z0-9]/)) strength += 1;
            
            switch(strength) {
                case 0:
                case 1:
                    level = 'Very Weak';
                    color = '#e74c3c';
                    break;
                case 2:
                    level = 'Weak';
                    color = '#f39c12';
                    break;
                case 3:
                    level = 'Fair';
                    color = '#f1c40f';
                    break;
                case 4:
                    level = 'Good';
                    color = '#27ae60';
                    break;
                case 5:
                    level = 'Strong';
                    color = '#2ecc71';
                    break;
            }
            
            strengthFill.style.width = (strength * 20) + '%';
            strengthFill.style.background = color;
            strengthLevel.textContent = level;
            strengthLevel.style.color = color;
        });

        // Password visibility toggle function
        function togglePasswordVisibility(passwordFieldId, toggleIconId) {
            const passwordField = document.getElementById(passwordFieldId);
            const toggleIcon = document.getElementById(toggleIconId);
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        // Form submission with loading state
        document.getElementById('registrationForm').addEventListener('submit', function() {
            const btn = document.querySelector('.btn');
            const btnText = document.querySelector('.btn-text');
            const loading = document.querySelector('.loading');
            
            btnText.style.opacity = '0';
            loading.style.display = 'block';
            btn.disabled = true;
        });

        // Alert management functions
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
            const alerts = document.querySelectorAll('.alert');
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

        // Role selection enhancement
        document.getElementById('user_role').addEventListener('change', function() {
            const selectedRole = this.value;
            const badges = document.querySelectorAll('.role-badge');
            
            badges.forEach(badge => {
                badge.style.opacity = '0.5';
                badge.style.transform = 'scale(0.95)';
            });
            
            if (selectedRole) {
                const selectedBadge = document.querySelector(`.role-badge.${selectedRole}`);
                if (selectedBadge) {
                    selectedBadge.style.opacity = '1';
                    selectedBadge.style.transform = 'scale(1.05)';
                }
            }
        });
    </script>
</body>
</html>
