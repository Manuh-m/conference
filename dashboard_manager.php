<?php
session_start();
require_once 'connection.php';

// Check if user is logged in and has IT manager role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'it_manager') {
    header("Location: index.php");
    exit();
}

// Initialize variables
$message = '';
$error = '';

// Fetch dashboard statistics
try {
    $conn = getDBConnection();
    
    // Get upcoming conferences count
    $confStmt = $conn->prepare("SELECT COUNT(*) as count FROM conferences WHERE event_date >= CURDATE()");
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
    
    // Get damaged equipment count
    $damagedStmt = $conn->prepare("SELECT COUNT(*) as count FROM equipment WHERE current_condition IN ('poor', 'broken')");
    $damagedStmt->execute();
    $damagedCount = $damagedStmt->fetch()['count'];
    
    // Get today's conferences
    $todayStmt = $conn->prepare("
        SELECT c.*, GROUP_CONCAT(mr.room_name SEPARATOR ', ') as rooms 
        FROM conferences c 
        LEFT JOIN conference_rooms cr ON c.conference_id = cr.conference_id 
        LEFT JOIN meeting_rooms mr ON cr.room_id = mr.room_id 
        WHERE c.event_date = CURDATE() 
        GROUP BY c.conference_id 
        ORDER BY c.start_time
    ");
    $todayStmt->execute();
    $todaysConferences = $todayStmt->fetchAll();
    
    // Get pending tasks with details
    $pendingTasksStmt = $conn->prepare("
        SELECT t.*, c.conference_name, c.event_date, c.start_time, u.first_name, u.last_name 
        FROM tasks t 
        JOIN conferences c ON t.conference_id = c.conference_id 
        JOIN users u ON t.assigned_to = u.user_id 
        WHERE t.status = 'pending' 
        ORDER BY t.deadline ASC 
        LIMIT 5
    ");
    $pendingTasksStmt->execute();
    $pendingTasks = $pendingTasksStmt->fetchAll();
    
    // Get equipment status summary
    $equipStatusStmt = $conn->prepare("
        SELECT current_condition, COUNT(*) as count 
        FROM equipment 
        GROUP BY current_condition
    ");
    $equipStatusStmt->execute();
    $equipmentStatus = $equipStatusStmt->fetchAll();
    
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
    <title>IT Manager Dashboard - Conference Management System</title>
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
        }
        
        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }
        
        .sidebar-header h2 {
            font-size: 1.5rem;
            margin-top: 10px;
        }
        
        .sidebar-header p {
            font-size: 0.9rem;
            opacity: 0.8;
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
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .user-info {
            display: flex;
            align-items: center;
        }
        
        .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 10px;
            background-color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
        
        .user-details {
            line-height: 1.3;
        }
        
        .user-details .name {
            font-weight: 600;
        }
        
        .user-details .role {
            font-size: 0.85rem;
            color: var(--gray);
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
        
        .card-icon.damaged {
            background-color: rgba(247, 37, 133, 0.1);
            color: var(--accent);
        }
        
        .card h3 {
            font-size: 1.8rem;
            margin-bottom: 5px;
        }
        
        .card p {
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        /* Content Sections */
        .content-section {
            background: white;
            border-radius: var(--border-radius);
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .section-header h2 {
            font-size: 1.5rem;
            color: var(--dark);
        }
        
        .view-all-btn {
            background-color: var(--primary);
            color: white;
            padding: 8px 15px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: var(--transition);
        }
        
        .view-all-btn:hover {
            background-color: var(--secondary);
        }
        
        /* Tables */
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th,
        .data-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .data-table th {
            background-color: var(--light);
            font-weight: 600;
        }
        
        .data-table tr:hover {
            background-color: #f8f9fa;
        }
        
        .badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .badge-success {
            background-color: rgba(76, 201, 240, 0.1);
            color: var(--success);
        }
        
        .badge-warning {
            background-color: rgba(249, 199, 79, 0.1);
            color: var(--warning);
        }
        
        .badge-danger {
            background-color: rgba(230, 57, 70, 0.1);
            color: var(--danger);
        }
        
        /* Charts */
        .chart-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .chart-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
        }
        
        .chart-title {
            font-size: 1.1rem;
            margin-bottom: 15px;
            color: var(--dark);
            text-align: center;
        }
        
        .chart {
            height: 200px;
            display: flex;
            align-items: flex-end;
            justify-content: space-around;
            padding: 10px;
        }
        
        .chart-bar {
            width: 40px;
            background-color: var(--primary);
            margin: 0 5px;
            position: relative;
            border-radius: 4px 4px 0 0;
        }
        
        .chart-label {
            position: absolute;
            bottom: -25px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 0.8rem;
            color: var(--gray);
        }
        
        /* Alerts */
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
            display: flex;
            align-items: center;
        }
        
        .alert-success {
            background-color: rgba(76, 201, 240, 0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }
        
        .alert-error {
            background-color: rgba(230, 57, 70, 0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }
        
        .alert i {
            margin-right: 10px;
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
            
            .dashboard-cards {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .chart-container {
                grid-template-columns: 1fr;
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
            
            .data-table {
                display: block;
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h2>Conference MS</h2>
                <h5>Gelian Hotel</h5>
                <p>IT Manager</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="dashboard_manager.php" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="conferences_manager.php"><i class="fas fa-calendar-alt"></i> Conferences</a></li>
                <li><a href="equipment_manager.php"><i class="fas fa-tv"></i> Equipment</a></li>
                <li><a href="allocations_manager.php"><i class="fas fa-list-check"></i> Allocations</a></li>
                <li><a href="tasks_manager.php"><i class="fas fa-tasks"></i> Tasks</a></li>
                <li><a href="reports_manager.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                <li><a href="technicians_manager.php"><i class="fas fa-users"></i> Technicians</a></li>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <div class="user-info">
                    <div class="card-icon conferences" style="width: 40px; height: 40px; margin-right: 10px;">
                        <i class="fas fa-user-cog"></i>
                    </div>
                    <div class="user-details">
                        <div class="name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></div>
                        <div class="role">IT Manager</div>
                    </div>
                </div>
                <a href="index.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-home"></i> IT Manager Dashboard</h2>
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
                    
                    <div class="card">
                        <div class="card-icon damaged">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <h3><?php echo $damagedCount; ?></h3>
                        <p>Damaged Equipment</p>
                    </div>
                </div>
                
                <!-- Today's Conferences Section -->
                <div class="content-section">
                    <div class="section-header">
                        <h2><i class="fas fa-calendar-day"></i> Today's Conferences</h2>
                        <a href="conferences_manager.php" class="view-all-btn">View All</a>
                    </div>
                    
                    <?php if (count($todaysConferences) > 0): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Conference Name</th>
                                    <th>Organizer</th>
                                    <th>Time</th>
                                    <th>Room(s)</th>
                                    <th>Attendees</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($todaysConferences as $conference): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($conference['conference_name']); ?></td>
                                        <td><?php echo htmlspecialchars($conference['organizer_name']); ?></td>
                                        <td><?php echo date('g:i A', strtotime($conference['start_time'])) . ' - ' . date('g:i A', strtotime($conference['end_time'])); ?></td>
                                        <td><?php echo $conference['rooms'] ? htmlspecialchars($conference['rooms']) : 'Not assigned'; ?></td>
                                        <td><?php echo $conference['expected_attendees'] ? $conference['expected_attendees'] : 'N/A'; ?></td>
                                        <td>
                                            <span class="badge 
                                                <?php 
                                                switch($conference['status']) {
                                                    case 'scheduled': echo 'badge-success'; break;
                                                    case 'in_progress': echo 'badge-warning'; break;
                                                    case 'completed': echo 'badge-success'; break;
                                                    case 'cancelled': echo 'badge-danger'; break;
                                                    default: echo 'badge-success';
                                                }
                                                ?>
                                            "><?php echo ucfirst(str_replace('_', ' ', $conference['status'])); ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>No conferences scheduled for today.</p>
                    <?php endif; ?>
                </div>
                
                <!-- Pending Tasks Section -->
                <div class="content-section">
                    <div class="section-header">
                        <h2><i class="fas fa-tasks"></i> Pending Tasks</h2>
                        <a href="tasks_manager.php" class="view-all-btn">View All</a>
                    </div>
                    
                    <?php if (count($pendingTasks) > 0): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Task Description</th>
                                    <th>Conference</th>
                                    <th>Assigned To</th>
                                    <th>Deadline</th>
                                    <th>Priority</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingTasks as $task): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($task['description']); ?></td>
                                        <td><?php echo htmlspecialchars($task['conference_name']); ?> (<?php echo date('M j', strtotime($task['event_date'])); ?>)</td>
                                        <td><?php echo htmlspecialchars($task['first_name'] . ' ' . $task['last_name']); ?></td>
                                        <td><?php echo $task['deadline'] ? date('M j, g:i A', strtotime($task['deadline'])) : 'Not set'; ?></td>
                                        <td>
                                            <span class="badge 
                                                <?php 
                                                switch($task['priority']) {
                                                    case 'low': echo 'badge-success'; break;
                                                    case 'medium': echo 'badge-warning'; break;
                                                    case 'high': echo 'badge-warning'; break;
                                                    case 'urgent': echo 'badge-danger'; break;
                                                    default: echo 'badge-warning';
                                                }
                                                ?>
                                            "><?php echo ucfirst($task['priority']); ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>No pending tasks.</p>
                    <?php endif; ?>
                </div>
                
                <!-- Equipment Status Section -->
                <div class="content-section">
                    <div class="section-header">
                        <h2><i class="fas fa-chart-pie"></i> Equipment Status</h2>
                    </div>
                    
                    <div class="chart-container">
                        <div class="chart-card">
                            <div class="chart-title">Equipment Condition</div>
                            <div class="chart" id="equipmentConditionChart">
                                <?php 
                                $conditions = ['excellent', 'good', 'fair', 'poor', 'broken'];
                                $colors = ['#4cc9f0', '#4361ee', '#f9c74f', '#f72585', '#e63946'];
                                $maxCount = 0;
                                
                                // Find the maximum count for scaling
                                foreach ($equipmentStatus as $status) {
                                    if ($status['count'] > $maxCount) {
                                        $maxCount = $status['count'];
                                    }
                                }
                                
                                $i = 0;
                                foreach ($conditions as $condition) {
                                    $count = 0;
                                    foreach ($equipmentStatus as $status) {
                                        if ($status['current_condition'] === $condition) {
                                            $count = $status['count'];
                                            break;
                                        }
                                    }
                                    
                                    $height = $maxCount > 0 ? ($count / $maxCount) * 160 : 0;
                                    echo '<div class="chart-bar" style="height: ' . $height . 'px; background-color: ' . $colors[$i] . ';">';
                                    echo '<span class="chart-label">' . ucfirst($condition) . ' (' . $count . ')</span>';
                                    echo '</div>';
                                    $i++;
                                }
                                ?>
                            </div>
                        </div>
                        
                        <div class="chart-card">
                            <div class="chart-title">Equipment Availability</div>
                            <div class="chart" id="equipmentAvailabilityChart">
                                <?php
                                try {
                                    $availStmt = $conn->prepare("SELECT is_available, COUNT(*) as count FROM equipment GROUP BY is_available");
                                    $availStmt->execute();
                                    $availability = $availStmt->fetchAll();
                                    
                                    $available = 0;
                                    $unavailable = 0;
                                    
                                    foreach ($availability as $status) {
                                        if ($status['is_available'] == 1) {
                                            $available = $status['count'];
                                        } else {
                                            $unavailable = $status['count'];
                                        }
                                    }
                                    
                                    $maxCount = max($available, $unavailable);
                                    $availableHeight = $maxCount > 0 ? ($available / $maxCount) * 160 : 0;
                                    $unavailableHeight = $maxCount > 0 ? ($unavailable / $maxCount) * 160 : 0;
                                    
                                    echo '<div class="chart-bar" style="height: ' . $availableHeight . 'px; background-color: #4cc9f0;">';
                                    echo '<span class="chart-label">Available (' . $available . ')</span>';
                                    echo '</div>';
                                    
                                    echo '<div class="chart-bar" style="height: ' . $unavailableHeight . 'px; background-color: #f72585;">';
                                    echo '<span class="chart-label">Unavailable (' . $unavailable . ')</span>';
                                    echo '</div>';
                                    
                                } catch (PDOException $e) {
                                    error_log("Fetch availability error: " . $e->getMessage());
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Function to refresh the page every 5 minutes to get updated data
        setTimeout(function() {
            window.location.reload();
        }, 300000); // 300000 ms = 5 minutes
        
        // Simple animation for chart bars
        document.addEventListener('DOMContentLoaded', function() {
            const chartBars = document.querySelectorAll('.chart-bar');
            chartBars.forEach(bar => {
                const height = bar.style.height;
                bar.style.height = '0';
                setTimeout(() => {
                    bar.style.transition = 'height 1s ease';
                    bar.style.height = height;
                }, 100);
            });
        });
    </script>
</body>
</html>