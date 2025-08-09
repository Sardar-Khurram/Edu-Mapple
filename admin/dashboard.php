<?php
// dashboard.php

require_once 'filter_admin_authentication.php';

// Determine which component to load
$component = 'overview.php';
if (isset($_GET['page'])) {
    switch ($_GET['page']) {
        case 'students':
            $component = 'student.php';
            break;
        case 'courses':
            $component = 'course.php';
            break;
        case 'instructors':
            $component = 'instructor.php';
            break;
        case 'enrollment':
            $component = 'enrollment.php';
            break;
        case 'create-clos':
            $component = 'clo_creation.php';
            break;
        default:
            $component = 'overview.php';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Lab Management System</title>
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
            overflow-x: hidden;
        }

        /* Sidebar Styles */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 280px;
            height: 100vh;
            background: linear-gradient(180deg, #2c3e50 0%, #34495e 100%);
            color: #fff;
            padding: 0;
            box-shadow: 4px 0 20px rgba(0,0,0,0.15);
            z-index: 1000;
            transition: all 0.3s ease;
        }

        .sidebar.collapsed {
            width: 70px;
        }

        .sidebar-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 25px 20px;
            text-align: center;
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .sidebar.collapsed .sidebar-header {
            padding: 25px 10px;
            justify-content: center;
        }

        .sidebar-header::before {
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

        .sidebar h2 {
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 1px;
            margin: 0;
            position: relative;
            z-index: 2;
            transition: all 0.3s ease;
        }

        .sidebar.collapsed h2 {
            opacity: 0;
            width: 0;
            overflow: hidden;
        }

        .sidebar-subtitle {
            font-size: 12px;
            opacity: 0.8;
            margin-top: 5px;
            position: relative;
            z-index: 2;
            transition: all 0.3s ease;
        }

        .sidebar.collapsed .sidebar-subtitle {
            opacity: 0;
            width: 0;
            overflow: hidden;
        }

        .sidebar-toggle-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 8px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            transition: all 0.3s ease;
            position: relative;
            z-index: 2;
        }

        .sidebar-toggle-btn:hover {
            background: rgba(255,255,255,0.3);
            transform: scale(1.1);
        }

        .sidebar.collapsed .sidebar-toggle-btn {
            margin: 0;
        }

        .sidebar-title-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            transition: all 0.3s ease;
        }

        .sidebar-nav {
            padding: 20px 0;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            color: #bdc3c7;
            padding: 18px 25px;
            text-decoration: none;
            font-size: 15px;
            font-weight: 500;
            transition: all 0.3s ease;
            position: relative;
            margin: 2px 15px;
            border-radius: 12px;
            white-space: nowrap;
        }

        .sidebar.collapsed a {
            padding: 18px 12px;
            margin: 2px 5px;
            justify-content: center;
        }

        .sidebar a i {
            margin-right: 15px;
            font-size: 16px;
            width: 20px;
            text-align: center;
            transition: all 0.3s ease;
            flex-shrink: 0;
        }

        .sidebar.collapsed a i {
            margin-right: 0;
        }

        .sidebar a .nav-text {
            transition: all 0.3s ease;
        }

        .sidebar.collapsed a .nav-text {
            opacity: 0;
            width: 0;
            overflow: hidden;
        }

        .sidebar a:hover {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.2) 0%, rgba(118, 75, 162, 0.2) 100%);
            color: #fff;
            transform: translateX(8px);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }

        .sidebar.collapsed a:hover {
            transform: translateX(0) scale(1.1);
        }

        .sidebar a:hover i {
            transform: scale(1.2);
            color: #667eea;
        }

        .sidebar a.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
            transform: translateX(5px);
        }

        .sidebar.collapsed a.active {
            transform: translateX(0) scale(1.1);
        }

        .sidebar a.active i {
            color: #fff;
            transform: scale(1.1);
        }

        .sidebar a.active::before {
            content: '';
            position: absolute;
            left: -15px;
            top: 50%;
            transform: translateY(-50%);
            width: 4px;
            height: 60%;
            background: #fff;
            border-radius: 2px;
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            min-height: 100vh;
            background: #f8f9fa;
            transition: all 0.3s ease;
        }

        .main-content.collapsed {
            margin-left: 70px;
        }

        .header {
            background: #fff;
            padding: 20px 30px;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .header-title {
            font-size: 24px;
            font-weight: 700;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-title i {
            color: #667eea;
            font-size: 28px;
        }

        .breadcrumb {
            color: #6c757d;
            font-size: 14px;
            margin-top: 5px;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 20px;
            border-radius: 25px;
            font-weight: 500;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
        }

        .admin-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
        }

        .admin-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            background: white;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            min-width: 200px;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.3s ease;
            margin-top: 10px;
        }

        .admin-dropdown.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .admin-dropdown::before {
            content: '';
            position: absolute;
            top: -8px;
            right: 20px;
            width: 0;
            height: 0;
            border-left: 8px solid transparent;
            border-right: 8px solid transparent;
            border-bottom: 8px solid white;
        }

        .dropdown-header {
            padding: 15px 20px;
            border-bottom: 1px solid #e9ecef;
            background: #f8f9fa;
            border-radius: 12px 12px 0 0;
        }

        .dropdown-user-name {
            font-weight: 600;
            color: #2c3e50;
            margin: 0;
        }

        .dropdown-user-role {
            font-size: 0.85rem;
            color: #6c757d;
            margin: 2px 0 0 0;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            color: #2c3e50;
            text-decoration: none;
            transition: all 0.3s ease;
            border: none;
            background: none;
            width: 100%;
            cursor: pointer;
        }

        .dropdown-item:hover {
            background: #f8f9fa;
            color: #667eea;
        }

        .dropdown-item i {
            width: 16px;
            text-align: center;
        }

        .dropdown-item.logout {
            border-top: 1px solid #e9ecef;
            color: #e74c3c;
            border-radius: 0 0 12px 12px;
        }

        .dropdown-item.logout:hover {
            background: #f8d7da;
            color: #c82333;
        }

        .admin-avatar {
            width: 35px;
            height: 35px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }

        .notification-btn {
            position: relative;
            background: #fff;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 12px;
            color: #6c757d;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .notification-btn:hover {
            border-color: #667eea;
            color: #667eea;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.2);
        }

        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        .component-container {
            padding: 30px;
            min-height: calc(100vh - 80px);
        }

        /* Mobile Responsive */
        .sidebar-toggle {
            display: none;
            background: #667eea;
            border: none;
            color: white;
            padding: 10px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 18px;
            transition: all 0.3s ease;
        }

        .sidebar-toggle:hover {
            background: #5a67d8;
            transform: scale(1.05);
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                width: 260px;
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .sidebar.collapsed {
                width: 260px;
            }

            .main-content {
                margin-left: 0;
            }

            .main-content.collapsed {
                margin-left: 0;
            }

            .sidebar-toggle {
                display: block;
            }

            .header-title {
                font-size: 20px;
            }

            .admin-info {
                padding: 8px 15px;
                font-size: 14px;
            }

            .component-container {
                padding: 20px 15px;
            }
        }

        /* Loading Animation */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 4px solid #e9ecef;
            border-top: 4px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Custom scrollbar */
        .sidebar::-webkit-scrollbar {
            width: 6px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: rgba(255,255,255,0.1);
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255,255,255,0.3);
            border-radius: 3px;
        }

        .sidebar::-webkit-scrollbar-thumb:hover {
            background: rgba(255,255,255,0.5);
        }

        /* Tooltip for collapsed sidebar */
        .sidebar.collapsed a {
            position: relative;
        }

        .sidebar.collapsed a::after {
            content: attr(data-tooltip);
            position: absolute;
            left: 100%;
            top: 50%;
            transform: translateY(-50%);
            background: #2c3e50;
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 14px;
            white-space: nowrap;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
            margin-left: 10px;
            z-index: 1001;
        }

        .sidebar.collapsed a:hover::after {
            opacity: 1;
            visibility: visible;
        }

        .sidebar.collapsed a::before {
            content: '';
            position: absolute;
            left: 100%;
            top: 50%;
            transform: translateY(-50%);
            border: 6px solid transparent;
            border-right-color: #2c3e50;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
            margin-left: 4px;
            z-index: 1001;
        }

        .sidebar.collapsed a:hover::before {
            opacity: 1;
            visibility: visible;
        }
    </style>
</head>
<body>
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-title-container">
                <h2>Admin Panel</h2>
                <div class="sidebar-subtitle">Lab Management</div>
            </div>
            <button class="sidebar-toggle-btn" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
        </div>
        <div class="sidebar-nav">
            <a href="dashboard.php?page=overview" class="<?php echo (!isset($_GET['page']) || $_GET['page']=='overview') ? 'active' : ''; ?>">
                <i class="fas fa-tachometer-alt"></i>
                <span class="nav-text">Dashboard Overview</span>
            </a>
            <a href="dashboard.php?page=students" class="<?php echo (isset($_GET['page']) && $_GET['page']=='students') ? 'active' : ''; ?>">
                <i class="fas fa-user-graduate"></i>
                <span class="nav-text">Student Management</span>
            </a>
            <a href="dashboard.php?page=instructors" class="<?php echo (isset($_GET['page']) && $_GET['page']=='instructors') ? 'active' : ''; ?>">
                <i class="fas fa-chalkboard-teacher"></i>
                <span class="nav-text">Instructor Management</span>
            </a>
            <a href="dashboard.php?page=courses" class="<?php echo (isset($_GET['page']) && $_GET['page']=='courses') ? 'active' : ''; ?>">
                <i class="fas fa-book"></i>
                <span class="nav-text">Course Management</span>
            </a>
            <a href="dashboard.php?page=create-clos" class="<?php echo (isset($_GET['page']) && $_GET['page']=='create-clos') ? 'active' : ''; ?>">
                <i class="fas fa-bullseye"></i>
                <span class="nav-text">Create CLOs</span>
            </a>
            <a href="dashboard.php?page=enrollment" class="<?php echo (isset($_GET['page']) && $_GET['page']=='enrollment') ? 'active' : ''; ?>">
                <i class="fas fa-user-plus"></i>
                <span class="nav-text">Enrollment Management</span>
            </a>
        </div>
    </div>
    <div class="main-content" id="mainContent">
        <div class="header">
            <div class="header-left">
                <button class="sidebar-toggle" onclick="toggleSidebar()">
                    <i class="fas fa-bars"></i>
                </button>
                <div>
                    <div class="header-title">
                        <i class="fas fa-cogs"></i>
                        Admin Dashboard
                    </div>
                    <div class="breadcrumb">Lab Management System</div>
                </div>
            </div>
            <div class="header-right">
                <div class="notification-btn">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge">3</span>
                </div>
                <div class="admin-info" onclick="toggleAdminProfile()">
                    <div class="admin-avatar">
                        <i class="fas fa-user"></i>
                    </div>
                    <span><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Admin'); ?></span>
                    <i class="fas fa-chevron-down"></i>
                    
                    <!-- Admin Dropdown Menu -->
                    <div class="admin-dropdown" id="adminDropdown">
                        <div class="dropdown-header">
                            <div class="dropdown-user-name"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Admin'); ?></div>
                            <div class="dropdown-user-role"><?php echo ucfirst(htmlspecialchars($_SESSION['user_role'] ?? 'admin')); ?></div>
                        </div>
                        <a href="#" class="dropdown-item">
                            <i class="fas fa-user-cog"></i>
                            <span>Profile Settings</span>
                        </a>
                        <a href="#" class="dropdown-item">
                            <i class="fas fa-bell"></i>
                            <span>Notifications</span>
                        </a>
                        <a href="#" class="dropdown-item">
                            <i class="fas fa-cog"></i>
                            <span>System Settings</span>
                        </a>
                        <button onclick="logout()" class="dropdown-item logout">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Logout</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="component-container">
            <?php
            // Securely include only allowed files
            $allowed = ['overview.php', 'student.php', 'course.php', 'instructor.php', 'enrollment.php', 'clo_creation.php'];
            if (in_array($component, $allowed) && file_exists($component)) {
                include $component;
            } else {
                echo "<div class='alert alert-error'>Component not found: " . htmlspecialchars($component) . "</div>";
            }
            ?>
        </div>
    </div>

    <script>

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const mainContent = document.getElementById('mainContent');
            
            sidebar.classList.toggle('collapsed');
            mainContent.classList.toggle('collapsed');
            
            // Save sidebar state in localStorage
            const isCollapsed = sidebar.classList.contains('collapsed');
            localStorage.setItem('sidebarCollapsed', isCollapsed);
        }

        function toggleAdminProfile() {
            const dropdown = document.getElementById('adminDropdown');
            dropdown.classList.toggle('show');
        }

        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const adminInfo = document.querySelector('.admin-info');
            const dropdown = document.getElementById('adminDropdown');
            
            if (!adminInfo.contains(event.target)) {
                dropdown.classList.remove('show');
            }
        });

        // Logout function
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                // Create a form to submit logout request
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '../authentication/login.php';
                
                const logoutInput = document.createElement('input');
                logoutInput.type = 'hidden';
                logoutInput.name = 'logout';
                logoutInput.value = '1';
                
                form.appendChild(logoutInput);
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Load sidebar state on page load
        document.addEventListener('DOMContentLoaded', function() {
            const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
            if (isCollapsed) {
                document.getElementById('sidebar').classList.add('collapsed');
                document.getElementById('mainContent').classList.add('collapsed');
            }
        });

        // Handle mobile sidebar toggle
        function toggleMobileSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('active');
        }

        // Close mobile sidebar when clicking outside
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('sidebar');
            const sidebarToggle = document.querySelector('.sidebar-toggle');
            
            if (window.innerWidth <= 768 && 
                !sidebar.contains(event.target) && 
                !sidebarToggle.contains(event.target) &&
                sidebar.classList.contains('active')) {
                sidebar.classList.remove('active');
            }
        });

        // Update mobile sidebar behavior
        window.addEventListener('resize', function() {
            const sidebar = document.getElementById('sidebar');
            if (window.innerWidth > 768) {
                sidebar.classList.remove('active');
            }
        });
    </script>
</body>
</html>