<?php
session_start();
require_once 'connection.php';

// Check if user is logged in and has admin role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Initialize variables
$message = '';
$error = '';

// Fetch dashboard statistics
try {
    $conn = getDBConnection();
    
    // Get user count
    $userStmt = $conn->prepare("SELECT COUNT(*) as count FROM users");
    $userStmt->execute();
    $userCount = $userStmt->fetch()['count'];
    
    // Get conference count
    $confStmt = $conn->prepare("SELECT COUNT(*) as count FROM conferences WHERE event_date >= CURDATE() ");
    $confStmt->execute();
    $confCount = $confStmt->fetch()['count'];
    
    // Get equipment count
    $equipStmt = $conn->prepare("SELECT COUNT(*) as count FROM equipment");
    $equipStmt->execute();
    $equipCount = $equipStmt->fetch()['count'];
    
    // Get pending tasks count
    $taskStmt = $conn->prepare("SELECT COUNT(*) as count FROM tasks WHERE status = 'pending'");
    $taskStmt->execute();
    $taskCount = $taskStmt->fetch()['count'];
    
} catch (PDOException $e) {
    error_log("Fetch dashboard stats error: " . $e->getMessage());
    $error = "An error occurred while loading dashboard statistics.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Conference Management System</title>
    <link rel="icon" href="/conference/Assets/logo.png" type="image/png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #3a0ca3;
            --accent: #f72585;
            --light: #f8f9fa;
            --dark: #212529;
            --success: #4cc9f0;
            --danger: #e63946;
            --warning: #f9c74f;
            --gray: #6c757d;
            --light-gray: #e9ecef;
            --border-radius: 12px;
            --box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f5f7fa;
            color: var(--dark);
            line-height: 1.6;
        }

        .container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 250px;
            background: linear-gradient(to bottom, var(--primary), var(--secondary));
            color: white;
            padding: 20px 0;
            box-shadow: var(--box-shadow);
            z-index: 1000;
            transition: var(--transition);
        }

        .sidebar.collapsed {
            width: 60px;
        }

        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }

        .sidebar-header h2,
        .sidebar-header h5,
        .sidebar-header p {
            transition: var(--transition);
        }

        .sidebar.collapsed .sidebar-header h2,
        .sidebar.collapsed .sidebar-header h5,
        .sidebar.collapsed .sidebar-header p {
            display: none;
        }

        .sidebar-menu {
            list-style: none;
            padding: 20px 0;
        }

        .sidebar-menu li {
            margin-bottom: 5px;
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: white;
            text-decoration: none;
            transition: var(--transition);
            white-space: nowrap;
        }

        .sidebar.collapsed .sidebar-menu a span {
            display: none;
        }

        .sidebar-menu a:hover, .sidebar-menu a.active {
            background-color: rgba(255, 255, 255, 0.1);
            border-left: 4px solid var(--success);
        }

        .sidebar-menu i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }

        .sidebar.collapsed .sidebar-menu i {
            margin-right: 0;
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
            transition: var(--transition);
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }

        .logout-btn {
            background-color: var(--danger);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            display: inline-block;
        }

        .logout-btn:hover {
            background-color: #c82333;
        }

        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .card {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            transition: var(--transition);
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: var(--box-shadow);
        }

        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            font-size: 1.5rem;
        }

        .card-icon.users {
            background-color: rgba(67, 97, 238, 0.1);
            color: var(--primary);
        }

        .card-icon.conferences {
            background-color: rgba(76, 201, 240, 0.1);
            color: var(--success);
        }

        .card-icon.equipment {
            background-color: rgba(249, 199, 79, 0.1);
            color: var(--warning);
        }

        .card-icon.tasks {
            background-color: rgba(230, 57, 70, 0.1);
            color: var(--danger);
        }

        .card h3 {
            font-size: 1.8rem;
            margin-bottom: 5px;
        }

        .card p {
            color: var(--gray);
            font-size: 0.9rem;
        }

        /* Responsive */
        @media (max-width: 992px) {
            .container {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                height: auto;
                position: static;
            }

            .sidebar.collapsed {
                width: 100%;
            }

            .dashboard-cards {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .dashboard-cards {
                grid-template-columns: 1fr;
            }

            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <button class="toggle-btn" onclick="toggleSidebar()" style="margin:10px 20px; background:none; border:none; color:white; cursor:pointer;">
                <i class="fas fa-bars"></i>
            </button>
            <div class="sidebar-header">
                <h2>Conference MS</h2>
                <h5>Gelian Hotel</h5>
                <p>Admin</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="dashboard_admin.php" class="active"><i class="fas fa-home"></i> <span>Dashboard</span></a></li>
                <li><a href="user_admin.php"><i class="fas fa-users"></i> <span>User Management</span></a></li>
                <li><a href="conferences_admin.php"><i class="fas fa-calendar-alt"></i> <span>Conferences</span></a></li>
                <li><a href="equipment_admin.php"><i class="fas fa-tv"></i> <span>Equipment</span></a></li>
                <li><a href="tasks_admin.php"><i class="fas fa-tasks"></i> <span>Tasks</span></a></li>
                <li><a href="reports_admin.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
                <li><a href="settings_admin.php"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <div class="user-info">
                    <div class="card-icon users" style="width: 40px; height: 40px; margin-right: 10px;">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="user-details">
                        <div class="name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></div>
                        <div class="role">Administrator</div>
                    </div>
                </div>
                <a href="index.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>

            <div class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-home"></i> Admin Dashboard</h2>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <!-- Dashboard Stats -->
                <div class="dashboard-cards">
                    <div class="card">
                        <div class="card-icon users">
                            <i class="fas fa-users"></i>
                        </div>
                        <h3><?php echo $userCount; ?></h3>
                        <p>Total Users</p>
                    </div>

                    <div class="card">
                        <div class="card-icon conferences">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <h3><?php echo $confCount; ?></h3>
                        <p>Upcoming Conferences</p>
                    </div>

                    <div class="card">
                        <div class="card-icon equipment">
                            <i class="fas fa-tv"></i>
                        </div>
                        <h3><?php echo $equipCount; ?></h3>
                        <p>Equipment Items</p>
                    </div>

                    <div class="card">
                        <div class="card-icon tasks">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <h3><?php echo $taskCount; ?></h3>
                        <p>Pending Tasks</p>
                    </div>
                </div>

                <!-- Recent Activity Section -->
                <div class="content-section">
                    <div class="section-header">
                        <h2><i class="fas fa-history"></i> Recent Activity</h2>
                    </div>
                    <p>No recent activity to display. Activity will appear here as you use the system.</p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function toggleSidebar() {
            document.getElementById("sidebar").classList.toggle("collapsed");
        }
    </script>
</body>
</html>
