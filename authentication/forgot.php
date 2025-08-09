<?php
require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

// Initialize variables
$errors = [];
$success = '';
$alertType = '';
$step = 'email'; // email, code, reset

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'send_code') {
        // Step 1: Send verification code
        $user_email = trim($_POST['user_email'] ?? '');
        
        if (empty($user_email)) {
            $errors['user_email'] = 'Email is required';
        } elseif (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
            $errors['user_email'] = 'Please enter a valid email address';
        } else {
            // Check if email exists
            $stmt = $conn->prepare("SELECT user_id, user_name FROM authentication WHERE user_email = ?");
            $stmt->bind_param("s", $user_email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                // Generate verification code
                $code = sprintf("%06d", mt_rand(100000, 999999));
                $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                
                // Store code in database (you might want to create a password_reset table)
                $stmt = $conn->prepare("UPDATE authentication SET reset_code = ?, reset_expires = ? WHERE user_email = ?");
                $stmt->bind_param("sss", $code, $expires, $user_email);
                $stmt->execute();
                
                // In a real application, you would send the code via email
                // For demonstration, we'll show it on screen
                $success = "Verification code sent to your email. Code: " . $code;
                $alertType = 'success';
                $step = 'code';
                session_start();
                $_SESSION['reset_email'] = $user_email;
            } else {
                $errors['user_email'] = 'No account found with this email address';
                $alertType = 'error';
            }
        }
    } elseif ($action === 'verify_code') {
        // Step 2: Verify code
        session_start();
        $user_email = $_SESSION['reset_email'] ?? '';
        $reset_code = trim($_POST['reset_code'] ?? '');
        
        if (empty($reset_code)) {
            $errors['reset_code'] = 'Verification code is required';
        } elseif (strlen($reset_code) !== 6 || !is_numeric($reset_code)) {
            $errors['reset_code'] = 'Please enter a valid 6-digit code';
        } else {
            // Check code
            $stmt = $conn->prepare("SELECT user_id FROM authentication WHERE user_email = ? AND reset_code = ? AND reset_expires > NOW()");
            $stmt->bind_param("ss", $user_email, $reset_code);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $success = "Code verified successfully. You can now reset your password.";
                $alertType = 'success';
                $step = 'reset';
                $_SESSION['code_verified'] = true;
            } else {
                $errors['reset_code'] = 'Invalid or expired verification code';
                $alertType = 'error';
                $step = 'code';
            }
        }
    } elseif ($action === 'reset_password') {
        // Step 3: Reset password
        session_start();
        $user_email = $_SESSION['reset_email'] ?? '';
        $code_verified = $_SESSION['code_verified'] ?? false;
        
        if (!$code_verified) {
            $errors['general'] = 'Session expired. Please start over.';
            $alertType = 'error';
            $step = 'email';
        } else {
            $new_password = trim($_POST['new_password'] ?? '');
            $confirm_password = trim($_POST['confirm_password'] ?? '');
            
            // Password validation
            if (empty($new_password)) {
                $errors['new_password'] = 'New password is required';
            } elseif (strlen($new_password) < 8) {
                $errors['new_password'] = 'Password must be at least 8 characters long';
            } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/', $new_password)) {
                $errors['new_password'] = 'Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character';
            }
            
            if (empty($confirm_password)) {
                $errors['confirm_password'] = 'Please confirm your password';
            } elseif ($new_password !== $confirm_password) {
                $errors['confirm_password'] = 'Passwords do not match';
            }
            
            if (empty($errors)) {
                // Update password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE authentication SET user_password = ?, reset_code = NULL, reset_expires = NULL WHERE user_email = ?");
                $stmt->bind_param("ss", $hashed_password, $user_email);
                
                if ($stmt->execute()) {
                    $success = "Your password has been successfully reset. You can now log in with your new password.";
                    $alertType = 'success';
                    // Clear session
                    unset($_SESSION['reset_email']);
                    unset($_SESSION['code_verified']);
                    $step = 'complete';
                } else {
                    $errors['general'] = 'An error occurred while resetting your password. Please try again.';
                    $alertType = 'error';
                }
            } else {
                $alertType = 'error';
                $step = 'reset';
            }
        }
    }
} else {
    // Check if we have session data to determine step
    session_start();
    if (isset($_SESSION['reset_email'])) {
        if (isset($_SESSION['code_verified']) && $_SESSION['code_verified']) {
            $step = 'reset';
        } else {
            $step = 'code';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Lab Management System</title>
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

        .reset-container {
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

        .security-header {
            text-align: center;
            margin-bottom: 25px;
        }

        .security-header h2 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .security-header p {
            font-size: 0.9rem;
            opacity: 0.9;
            line-height: 1.4;
        }

        .security-features {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 20px;
            margin: 15px 0;
            backdrop-filter: blur(10px);
        }

        .security-item {
            display: flex;
            align-items: center;
            margin-bottom: 12px;
            font-size: 0.9rem;
            opacity: 0.95;
        }

        .security-item:last-child {
            margin-bottom: 0;
        }

        .security-item i {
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

        .steps-info {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
            backdrop-filter: blur(10px);
        }

        .steps-info h3 {
            font-size: 1rem;
            margin-bottom: 10px;
            text-align: center;
        }

        .step-list {
            list-style: none;
            padding: 0;
        }

        .step-list li {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
            font-size: 0.85rem;
            opacity: 0.9;
        }

        .step-list li:last-child {
            margin-bottom: 0;
        }

        .step-number {
            background: rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            font-weight: 600;
            font-size: 0.8rem;
        }

        /* Right Side - Reset Form */
        .reset-section {
            flex: 1;
            padding: 30px 35px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: white;
        }

        .reset-header {
            text-align: center;
            margin-bottom: 25px;
        }

        .reset-header h1 {
            font-size: 1.8rem;
            color: #2c3e50;
            margin-bottom: 8px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .reset-header p {
            font-size: 0.95rem;
            color: #7f8c8d;
            margin-bottom: 0;
        }

        /* Progress Steps */
        .progress-steps {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
            position: relative;
        }

        .progress-steps::before {
            content: '';
            position: absolute;
            top: 20px;
            left: 20px;
            right: 20px;
            height: 2px;
            background: #e9ecef;
            z-index: 1;
        }

        .progress-line {
            position: absolute;
            top: 20px;
            left: 20px;
            height: 2px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: width 0.5s ease;
            z-index: 2;
        }

        .step {
            background: #e9ecef;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: #6c757d;
            position: relative;
            z-index: 3;
            transition: all 0.3s ease;
        }

        .step.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .step.completed {
            background: #28a745;
            color: white;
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

        .alert-close:hover {
            opacity: 1;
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

        .form-group {
            margin-bottom: 25px;
            position: relative;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
            font-size: 0.95rem;
        }

        .form-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #667eea;
            font-size: 16px;
            z-index: 1;
            margin-top: 12px; /* Adjust for label height */
        }

        .form-control {
            width: 100%;
            padding: 15px 45px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            font-size: 16px;
            background: rgba(248, 249, 250, 0.8);
            transition: all 0.3s ease;
            position: relative;
        }

        .form-control:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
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

        .btn {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            margin-bottom: 20px;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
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
            margin-top: 20px;
        }

        .links a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s ease;
        }

        .links a:hover {
            color: #764ba2;
            text-decoration: underline;
        }

        .code-input {
            text-align: center;
            font-size: 24px;
            letter-spacing: 8px;
            font-weight: bold;
            font-family: 'Courier New', monospace;
        }

        .password-strength {
            margin-top: 10px;
        }

        .strength-bar {
            height: 6px;
            background: #e9ecef;
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 5px;
        }

        .strength-fill {
            height: 100%;
            width: 0%;
            border-radius: 3px;
            transition: all 0.3s ease;
        }

        .strength-text {
            font-size: 0.875rem;
            font-weight: 500;
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .reset-container {
                flex-direction: column;
                max-width: 600px;
            }
            
            .info-section,
            .reset-section {
                flex: none;
            }
            
            .info-section {
                padding: 40px 30px;
                min-height: 250px;
            }
            
            .reset-section {
                padding: 40px 30px;
            }
        }

        @media (max-width: 768px) {
            .reset-container {
                margin: 10px;
                border-radius: 15px;
                min-height: auto;
            }
            
            .info-section,
            .reset-section {
                padding: 30px 20px;
            }
            
            .reset-header h1 {
                font-size: 2rem;
            }
            
            .security-header h2 {
                font-size: 1.8rem;
            }
        }

        @media (max-width: 480px) {
            .info-section,
            .reset-section {
                padding: 20px 15px;
            }
            
            .reset-header h1 {
                font-size: 1.8rem;
            }
            
            .security-header h2 {
                font-size: 1.6rem;
            }
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <!-- Left Side - Information Section -->
        <div class="info-section">
            <div class="info-content">
                <div class="security-header">
                    <h2><i class="fas fa-shield-alt"></i> Secure Password Reset</h2>
                    <p>Your account security is our top priority. Follow our secure process to reset your password safely.</p>
                </div>

                <div class="security-features">
                    <div class="security-item">
                        <i class="fas fa-lock"></i>
                        <span>Encrypted Data Transmission</span>
                    </div>
                    <div class="security-item">
                        <i class="fas fa-clock"></i>
                        <span>Time-Limited Reset Codes</span>
                    </div>
                    <div class="security-item">
                        <i class="fas fa-envelope-circle-check"></i>
                        <span>Email Verification Required</span>
                    </div>
                    <div class="security-item">
                        <i class="fas fa-key"></i>
                        <span>Strong Password Requirements</span>
                    </div>
                    <div class="security-item">
                        <i class="fas fa-user-shield"></i>
                        <span>Account Protection Measures</span>
                    </div>
                </div>

                <div class="steps-info">
                    <h3>Reset Process</h3>
                    <ul class="step-list">
                        <li>
                            <span class="step-number">1</span>
                            <span>Enter your registered email address</span>
                        </li>
                        <li>
                            <span class="step-number">2</span>
                            <span>Check your email for verification code</span>
                        </li>
                        <li>
                            <span class="step-number">3</span>
                            <span>Enter the 6-digit verification code</span>
                        </li>
                        <li>
                            <span class="step-number">4</span>
                            <span>Create your new secure password</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Right Side - Reset Form Section -->
        <div class="reset-section">
            <div class="reset-header">
                <h1><i class="fas fa-key"></i> Reset Password</h1>
                <p>
                    <?php if ($step === 'email'): ?>
                        Enter your email to receive a verification code
                    <?php elseif ($step === 'code'): ?>
                        Enter the verification code sent to your email
                    <?php elseif ($step === 'reset'): ?>
                        Create your new password
                    <?php else: ?>
                        Password reset completed
                    <?php endif; ?>
                </p>
            </div>
            
            <!-- Progress Steps -->
            <div class="progress-steps">
                <div class="progress-line" style="width: <?php echo $step === 'email' ? '0%' : ($step === 'code' ? '50%' : '100%'); ?>"></div>
                <div class="step <?php echo $step === 'email' ? 'active' : 'completed'; ?>">1</div>
                <div class="step <?php echo $step === 'code' ? 'active' : ($step === 'reset' || $step === 'complete' ? 'completed' : ''); ?>">2</div>
                <div class="step <?php echo $step === 'reset' ? 'active' : ($step === 'complete' ? 'completed' : ''); ?>">3</div>
            </div>

            <!-- Alert Messages -->
            <?php if (!empty($errors) && $alertType === 'error'): ?>
                <div class="alert error" id="errorAlert">
                    <button type="button" class="alert-close" onclick="closeAlert('errorAlert')">&times;</button>
                    <?php if (isset($errors['general'])): ?>
                        <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($errors['general']); ?>
                    <?php else: ?>
                        <i class="fas fa-exclamation-triangle"></i> Please correct the errors below:
                        <ul style="margin: 10px 0 0 20px;">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert success" id="successAlert">
                    <button type="button" class="alert-close" onclick="closeAlert('successAlert')">&times;</button>
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <?php if ($step === 'email'): ?>
                <!-- Step 1: Email Input -->
                <form method="POST" id="emailForm" novalidate>
                    <input type="hidden" name="action" value="send_code">
                    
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

                    <button type="submit" class="btn">
                        <span class="btn-text">Send Verification Code</span>
                        <div class="loading">
                            <div class="spinner"></div>
                        </div>
                    </button>
                </form>

            <?php elseif ($step === 'code'): ?>
                <!-- Step 2: Code Verification -->
                <form method="POST" id="codeForm" novalidate>
                    <input type="hidden" name="action" value="verify_code">
                    
                    <div class="form-group">
                        <label for="reset_code">Verification Code</label>
                        <i class="fas fa-shield-alt"></i>
                        <input 
                            type="text" 
                            id="reset_code" 
                            name="reset_code" 
                            class="form-control code-input <?php echo isset($errors['reset_code']) ? 'error' : ''; ?>"
                            placeholder="000000"
                            maxlength="6"
                            pattern="[0-9]{6}"
                            required
                        >
                        <?php if (isset($errors['reset_code'])): ?>
                            <div class="error-message">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo htmlspecialchars($errors['reset_code']); ?>
                            </div>
                        <?php endif; ?>
                        <small style="color: #666; margin-top: 5px; display: block;">
                            Enter the 6-digit code sent to your email
                        </small>
                    </div>

                    <button type="submit" class="btn">
                        <span class="btn-text">Verify Code</span>
                        <div class="loading">
                            <div class="spinner"></div>
                        </div>
                    </button>
                </form>

            <?php elseif ($step === 'reset'): ?>
                <!-- Step 3: Password Reset -->
                <form method="POST" id="resetForm" novalidate>
                    <input type="hidden" name="action" value="reset_password">
                    
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <i class="fas fa-lock"></i>
                        <input 
                            type="password" 
                            id="new_password" 
                            name="new_password" 
                            class="form-control <?php echo isset($errors['new_password']) ? 'error' : ''; ?>"
                            placeholder="Enter your new password"
                            required
                        >
                        <?php if (isset($errors['new_password'])): ?>
                            <div class="error-message">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo htmlspecialchars($errors['new_password']); ?>
                            </div>
                        <?php endif; ?>
                        <div class="password-strength">
                            <div class="strength-bar">
                                <div class="strength-fill" id="strengthFill"></div>
                            </div>
                            <div class="strength-text" id="strengthLevel">Enter password</div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <i class="fas fa-lock"></i>
                        <input 
                            type="password" 
                            id="confirm_password" 
                            name="confirm_password" 
                            class="form-control <?php echo isset($errors['confirm_password']) ? 'error' : ''; ?>"
                            placeholder="Confirm your new password"
                            required
                        >
                        <?php if (isset($errors['confirm_password'])): ?>
                            <div class="error-message">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php echo htmlspecialchars($errors['confirm_password']); ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn">
                        <span class="btn-text">Reset Password</span>
                        <div class="loading">
                            <div class="spinner"></div>
                        </div>
                    </button>
                </form>

            <?php else: ?>
                <!-- Step 4: Completion -->
                <div style="text-align: center; padding: 20px 0;">
                    <i class="fas fa-check-circle" style="font-size: 4rem; color: #28a745; margin-bottom: 20px;"></i>
                    <h3 style="color: #28a745; margin-bottom: 15px;">Password Reset Successful!</h3>
                    <p style="color: #666; margin-bottom: 25px;">Your password has been successfully updated. You can now log in with your new password.</p>
                    <a href="login.php" class="btn" style="display: inline-block; text-decoration: none; width: auto; padding: 12px 30px;">
                        Go to Login
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($step !== 'complete'): ?>
                <div class="links">
                    <a href="login.php">Back to Login</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Form submission with loading state
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function() {
                const btn = this.querySelector('.btn');
                const btnText = this.querySelector('.btn-text');
                const loading = this.querySelector('.loading');
                
                if (btnText && loading) {
                    btnText.style.opacity = '0';
                    loading.style.display = 'block';
                    btn.disabled = true;
                }
            });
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
                }, 7000); // 7 seconds for forgot password
            });
        });

        // Code input formatting
        const codeInput = document.getElementById('reset_code');
        if (codeInput) {
            codeInput.addEventListener('input', function() {
                // Remove non-digits
                this.value = this.value.replace(/\D/g, '');
                
                // Limit to 6 digits
                if (this.value.length > 6) {
                    this.value = this.value.slice(0, 6);
                }
            });

            codeInput.addEventListener('paste', function(e) {
                e.preventDefault();
                const paste = (e.clipboardData || window.clipboardData).getData('text');
                const digits = paste.replace(/\D/g, '').slice(0, 6);
                this.value = digits;
            });
        }

        // Password strength checker
        const passwordInput = document.getElementById('new_password');
        if (passwordInput) {
            const strengthFill = document.getElementById('strengthFill');
            const strengthLevel = document.getElementById('strengthLevel');
            
            passwordInput.addEventListener('input', function() {
                const password = this.value;
                let strength = 0;
                let level = 'Very Weak';
                let color = '#dc3545';
                
                // Length check
                if (password.length >= 8) strength++;
                
                // Uppercase check
                if (/[A-Z]/.test(password)) strength++;
                
                // Lowercase check
                if (/[a-z]/.test(password)) strength++;
                
                // Number check
                if (/\d/.test(password)) strength++;
                
                // Special character check
                if (/[@$!%*?&]/.test(password)) strength++;
                
                switch (strength) {
                    case 0:
                    case 1:
                        level = 'Very Weak';
                        color = '#dc3545';
                        break;
                    case 2:
                        level = 'Weak';
                        color = '#fd7e14';
                        break;
                    case 3:
                        level = 'Fair';
                        color = '#ffc107';
                        break;
                    case 4:
                        level = 'Good';
                        color = '#28a745';
                        break;
                    case 5:
                        level = 'Strong';
                        color = '#20c997';
                        break;
                }
                
                strengthFill.style.width = (strength * 20) + '%';
                strengthFill.style.background = color;
                strengthLevel.textContent = level;
                strengthLevel.style.color = color;
            });
        }

        // Real-time validation feedback
        document.querySelectorAll('.form-control').forEach(input => {
            input.addEventListener('input', function() {
                if (this.classList.contains('error') && this.value.trim() !== '') {
                    this.classList.remove('error');
                }
            });
        });
    </script>
</body>
</html>
