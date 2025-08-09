<?php
session_start(); // Start session first

// Handle logout request
if (isset($_POST['logout'])) {
    // Destroy session
    session_destroy();
    // Redirect to login with success message
    header('Location: login.php?success=1&message=' . urlencode('You have been successfully logged out.'));
    exit();
}

require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Initialize variables
$errors = [];
$success = '';
$alertType = '';

// Check for success message from registration
if (isset($_GET['success']) && $_GET['success'] == '1' && isset($_GET['message'])) {
    $success = urldecode($_GET['message']);
    $alertType = 'success';
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Clear any previous alerts
    $errors = [];
    $success = '';
    $alertType = '';
    
    // Get form data
    $user_email = trim($_POST['user_email'] ?? '');
    $user_password = trim($_POST['user_password'] ?? '');
    // $remember_me = isset($_POST['remember_me']); // Commented out - remember me functionality disabled
    
    // Validation
    if (empty($user_email)) {
        $errors['user_email'] = 'Email is required';
    } elseif (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
        $errors['user_email'] = 'Please enter a valid email address';
    }
    
    if (empty($user_password)) {
        $errors['user_password'] = 'Password is required';
    }
    
    // If no validation errors, attempt login
    if (empty($errors)) {
        try {
            // Get user from database
            $stmt = $conn->prepare("SELECT user_id, user_name, user_email, user_password, user_role FROM authentication WHERE user_email = ?");
            $stmt->bind_param("s", $user_email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                
                // Verify password
                if (password_verify($user_password, $user['user_password'])) {
                    // Set session variables
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['user_name'] = $user['user_name'];
                    $_SESSION['user_email'] = $user['user_email'];
                    $_SESSION['user_role'] = $user['user_role'];
                    $_SESSION['logged_in'] = true;
                    
                    // Handle remember me
                    /*
                    if ($remember_me) {
                        $token = bin2hex(random_bytes(32));
                        setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/', '', false, true); // 30 days
                        
                        // Store token in database (you might want to create a remember_tokens table)
                        $stmt = $conn->prepare("UPDATE authentication SET remember_token = ? WHERE user_id = ?");
                        $stmt->bind_param("si", $token, $user['user_id']);
                        $stmt->execute();
                    }
                    */
                    
                    // Redirect based on user role
                    switch ($user['user_role']) {
                        case 'admin':
                            header('Location: ../admin/dashboard.php');
                            break;
                        case 'instructor':
                            header('Location: ../instructor/dashboard.php');
                            break;
                        case 'student':
                            header('Location: ../student/dashboard.php');
                            break;
                        default:
                            header('Location: ../admin/dashboard.php');
                    }
                    exit();
                } else {
                    $errors['login'] = 'Invalid email or password';
                    $alertType = 'error';
                }
            } else {
                $errors['login'] = 'Invalid email or password';
                $alertType = 'error';
            }
        } catch (Exception $e) {
            $errors['login'] = 'An error occurred during login. Please try again.';
            $alertType = 'error';
            error_log("Login error: " . $e->getMessage());
        }
    } else {
        $alertType = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Lab Management System</title>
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
            position: relative;
            overflow: hidden;
            margin: 0;
        }

        /* Animated background particles */
        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="25" cy="25" r="2" fill="rgba(255,255,255,0.1)"><animate attributeName="opacity" values="0;1;0" dur="3s" repeatCount="indefinite"/></circle><circle cx="75" cy="25" r="1.5" fill="rgba(255,255,255,0.15)"><animate attributeName="opacity" values="1;0;1" dur="2s" repeatCount="indefinite"/></circle><circle cx="50" cy="75" r="1" fill="rgba(255,255,255,0.2)"><animate attributeName="opacity" values="0;1;0" dur="4s" repeatCount="indefinite"/></circle></svg>');
            animation: float 20s linear infinite;
            pointer-events: none;
        }

        @keyframes float {
            0% { transform: translateY(0px) rotate(0deg); }
            100% { transform: translateY(-100vh) rotate(360deg); }
        }

        .login-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(15px);
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            width: 100%;
            max-width: 850px;
            min-height: 500px;
            position: relative;
            animation: slideUp 0.8s ease-out;
            display: flex;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Left Side - Information */
        .info-section {
            flex: 1;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px 35px;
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

        .info-content {
            position: relative;
            z-index: 2;
        }

        .welcome-header {
            text-align: center;
            margin-bottom: 25px;
        }

        .welcome-header h2 {
            font-size: 1.6rem;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .welcome-header p {
            font-size: 0.9rem;
            opacity: 0.9;
            line-height: 1.4;
        }

        .features-showcase {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 20px;
            margin: 15px 0;
            backdrop-filter: blur(10px);
        }

        .feature-item {
            display: flex;
            align-items: center;
            margin-bottom: 12px;
            font-size: 0.9rem;
            opacity: 0.95;
        }

        .feature-item:last-child {
            margin-bottom: 0;
        }

        .feature-item i {
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 1rem;
        }

        .quote-section {
            text-align: center;
            margin-top: 20px;
            font-style: italic;
            opacity: 0.9;
        }

        .quote-text {
            font-size: 0.9rem;
            margin-bottom: 8px;
        }

        .quote-author {
            font-size: 0.75rem;
            opacity: 0.8;
        }

        /* Right Side - Login Form */
        .login-section {
            flex: 1;
            padding: 30px 35px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: white;
        }

        .login-header {
            text-align: center;
            margin-bottom: 25px;
        }

        .login-header h1 {
            font-size: 1.8rem;
            color: #2c3e50;
            margin-bottom: 8px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .login-header p {
            font-size: 0.95rem;
            color: #7f8c8d;
            margin-bottom: 0;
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
            opacity: 0.7;
            transition: opacity 0.3s ease;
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
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes slideOut {
            from {
                opacity: 1;
                transform: translateX(0);
            }
            to {
                opacity: 0;
                transform: translateX(-20px);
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

        .form-group i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #667eea;
            font-size: 14px;
            z-index: 1;
            margin-top: 12px; /* Adjust for label height */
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
            margin-top: 12px; /* Adjust for label height */
            transition: color 0.3s ease;
            padding: 5px;
        }

        .password-toggle:hover {
            color: #667eea;
        }

        .form-control {
            width: 100%;
            padding: 10px 12px 10px 35px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 0.9rem;
            background: rgba(248, 249, 250, 0.8);
            transition: all 0.3s ease;
            position: relative;
        }

        .form-control:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            transform: translateY(-1px);
        }

        .form-control.error {
            border-color: #dc3545;
            background: rgba(248, 215, 218, 0.3);
        }

        .error-message {
            color: #dc3545;
            font-size: 0.875rem;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 18px;
        }

        .checkbox-group input[type="checkbox"] {
            width: 16px;
            height: 16px;
            accent-color: #667eea;
        }

        .checkbox-group label {
            margin: 0;
            font-weight: 500;
            font-size: 0.85rem;
            color: #555;
            cursor: pointer;
        }

        .btn {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            margin-bottom: 15px;
        }

        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(102, 126, 234, 0.3);
        }

        .btn:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .btn-text {
            transition: opacity 0.3s ease;
        }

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
            border-top: 2px solid white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .links {
            text-align: center;
            margin-top: 15px;
        }

        .links a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            transition: color 0.3s ease;
        }

        .links a:hover {
            color: #764ba2;
            text-decoration: underline;
        }

        .divider {
            text-align: center;
            margin: 15px 0;
            color: #666;
            position: relative;
        }

        .divider::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: #e9ecef;
            z-index: 1;
        }

        .divider span {
            background: rgba(255, 255, 255, 0.95);
            padding: 0 12px;
            position: relative;
            z-index: 2;
            font-size: 0.85rem;
        }

        .forgot-password {
            text-align: right;
            margin-top: 4px;
        }

        .forgot-password a {
            color: #667eea;
            text-decoration: none;
            font-size: 0.8rem;
            transition: color 0.3s ease;
        }

        .forgot-password a:hover {
            color: #764ba2;
            text-decoration: underline;
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .login-container {
                flex-direction: column;
                max-width: 500px;
            }
            
            .info-section,
            .login-section {
                flex: none;
            }
            
            .info-section {
                padding: 25px 30px;
                min-height: 180px;
            }
            
            .login-section {
                padding: 25px 30px;
            }
        }

        @media (max-width: 768px) {
            .login-container {
                margin: 10px;
                border-radius: 12px;
                min-height: auto;
            }
            
            .info-section,
            .login-section {
                padding: 20px 15px;
            }
            
            .login-header h1 {
                font-size: 1.5rem;
            }
            
            .welcome-header h2 {
                font-size: 1.4rem;
            }
        }

        @media (max-width: 480px) {
            .info-section,
            .login-section {
                padding: 15px 12px;
            }
            
            .login-header h1 {
                font-size: 1.3rem;
            }
            
            .welcome-header h2 {
                font-size: 1.2rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Left Side - Information Section -->
        <div class="info-section">
            <div class="info-content">
                <div class="welcome-header">
                    <h2><i class="fas fa-flask"></i> Welcome Back!</h2>
                    <p>Access your Lab Management System dashboard and continue your learning journey</p>
                </div>

                <div class="features-showcase">
                    <div class="feature-item">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Real-time Dashboard Analytics</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-clipboard-list"></i>
                        <span>Lab Task Management</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-users-cog"></i>
                        <span>Student & Course Management</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-chart-bar"></i>
                        <span>Performance Tracking</span>
                    </div>
                    <div class="feature-item">
                        <i class="fas fa-lock"></i>
                        <span>Secure & Reliable Platform</span>
                    </div>
                </div>

                <div class="quote-section">
                    <div class="quote-text">
                        "Excellence in laboratory education through innovative management solutions"
                    </div>
                    <div class="quote-author">
                        - Lab Management System
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Side - Login Form Section -->
        <div class="login-section">
            <div class="login-header">
                <h1><i class="fas fa-sign-in-alt"></i> Sign In</h1>
                <p>Enter your credentials to access your account</p>
            </div>
            
            <!-- Alert Messages -->
            <?php if (!empty($errors) && $alertType === 'error'): ?>
                <div class="alert error" id="errorAlert">
                    <button type="button" class="alert-close" onclick="closeAlert('errorAlert')">&times;</button>
                    <?php if (isset($errors['login'])): ?>
                        <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($errors['login']); ?>
                    <?php else: ?>
                        <i class="fas fa-exclamation-triangle"></i> Please correct the errors below:
                        <ul style="margin: 10px 0 0 20px;">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <?php if (!empty($success) && $alertType === 'success'): ?>
                <div class="alert success" id="successAlert">
                    <button type="button" class="alert-close" onclick="closeAlert('successAlert')">&times;</button>
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                    <div class="alert-progress"></div>
                </div>
            <?php endif; ?>

            <form method="POST" id="loginForm" novalidate>
                <div class="form-group">
                    <label for="user_email">Email Address</label>
                    <i class="fas fa-envelope"></i>
                    <input 
                        type="email" 
                        id="user_email" 
                        name="user_email" 
                        class="form-control <?php echo isset($errors['user_email']) ? 'error' : ''; ?>"
                        value="<?php echo htmlspecialchars($user_email ?? ''); ?>"
                        placeholder="Enter your email address"
                        required
                    >
                    <?php if (isset($errors['user_email'])): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo htmlspecialchars($errors['user_email']); ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="user_password">Password</label>
                    <i class="fas fa-lock"></i>
                    <input 
                        type="password" 
                        id="user_password" 
                        name="user_password" 
                        class="form-control <?php echo isset($errors['user_password']) ? 'error' : ''; ?>"
                        placeholder="Enter your password"
                        required
                    >
                    <i class="fas fa-eye password-toggle" id="togglePassword" onclick="togglePasswordVisibility('user_password', 'togglePassword')"></i>
                    <?php if (isset($errors['user_password'])): ?>
                        <div class="error-message">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo htmlspecialchars($errors['user_password']); ?>
                        </div>
                    <?php endif; ?>
                    <div class="forgot-password">
                        <a href="forgot.php">Forgot your password?</a>
                    </div>
                </div>

                <!-- Remember Me functionality commented out
                <div class="checkbox-group">
                    <input type="checkbox" id="remember_me" name="remember_me">
                    <label for="remember_me">Remember me for 30 days</label>
                </div>
                -->

                <button type="submit" class="btn">
                    <span class="btn-text">Sign In</span>
                    <div class="loading">
                        <div class="spinner"></div>
                    </div>
                </button>

                <div class="divider">
                    <span>Don't have an account?</span>
                </div>

                <div class="links">
                    <a href="registration.php">Create a new account</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Form submission with loading state
        document.getElementById('loginForm').addEventListener('submit', function() {
            const btn = document.querySelector('.btn');
            const btnText = document.querySelector('.btn-text');
            const loading = document.querySelector('.loading');
            
            btnText.style.opacity = '0';
            loading.style.display = 'block';
            btn.disabled = true;
        });

        // Reset form state on page load if there are errors
        document.addEventListener('DOMContentLoaded', function() {
            const btn = document.querySelector('.btn');
            const btnText = document.querySelector('.btn-text');
            const loading = document.querySelector('.loading');
            
            // Reset button state
            if (btn && btnText && loading) {
                btnText.style.opacity = '1';
                loading.style.display = 'none';
                btn.disabled = false;
            }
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

        // Enhanced form validation
        document.getElementById('user_email').addEventListener('blur', function() {
            const email = this.value;
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            
            if (email && !emailRegex.test(email)) {
                this.classList.add('error');
            } else {
                this.classList.remove('error');
            }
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

        // Real-time validation feedback
        document.querySelectorAll('.form-control').forEach(input => {
            input.addEventListener('input', function() {
                if (this.classList.contains('error') && this.value.trim() !== '') {
                    this.classList.remove('error');
                }
            });
        });

        // Enter key handling
        document.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && e.target.tagName !== 'BUTTON') {
                document.getElementById('loginForm').dispatchEvent(new Event('submit', { cancelable: true }));
            }
        });
    </script>
</body>
</html>
