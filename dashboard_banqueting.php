<?php
session_start();
require_once 'connection.php';

// Check if user is logged in and has banqueting_coordinator role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'banqueting_coordinator') {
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
    
    // Get all meeting rooms
    $roomsStmt = $conn->prepare("SELECT * FROM meeting_rooms WHERE is_active = TRUE ORDER BY room_name");
    $roomsStmt->execute();
    $meetingRooms = $roomsStmt->fetchAll();
    
    // Get conferences that need room assignments
    $unassignedStmt = $conn->prepare("
        SELECT c.* 
        FROM conferences c 
        LEFT JOIN conference_rooms cr ON c.conference_id = cr.conference_id 
        WHERE cr.conference_id IS NULL AND c.event_date >= CURDATE()
        ORDER BY c.event_date, c.start_time
    ");
    $unassignedStmt->execute();
    $unassignedConferences = $unassignedStmt->fetchAll();

} catch (PDOException $e) {
    error_log("Fetch dashboard stats error: " . $e->getMessage());
    $error = "An error occurred while loading dashboard statistics.";
}

// Handle room assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_rooms'])) {
    $conference_id = $_POST['conference_id'];
    $room_ids = isset($_POST['room_ids']) ? $_POST['room_ids'] : [];
    
    try {
        // First remove any existing room assignments for this conference
        $deleteStmt = $conn->prepare("DELETE FROM conference_rooms WHERE conference_id = ?");
        $deleteStmt->execute([$conference_id]);
        
        // Add new room assignments
        if (!empty($room_ids)) {
            $insertStmt = $conn->prepare("INSERT INTO conference_rooms (conference_id, room_id) VALUES (?, ?)");
            foreach ($room_ids as $room_id) {
                $insertStmt->execute([$conference_id, $room_id]);
            }
            
            // Create notification for IT team
            $confInfoStmt = $conn->prepare("SELECT conference_name, event_date FROM conferences WHERE conference_id = ?");
            $confInfoStmt->execute([$conference_id]);
            $conference = $confInfoStmt->fetch();
            
            // Notify all IT technicians and managers
            $itUsersStmt = $conn->prepare("SELECT user_id FROM users WHERE role IN ('it_technician', 'it_manager') AND is_active = TRUE");
            $itUsersStmt->execute();
            $itUsers = $itUsersStmt->fetchAll();
            
            $notificationStmt = $conn->prepare("
                INSERT INTO notifications (user_id, title, message, type, related_entity_type, related_entity_id) 
                VALUES (?, ?, ?, 'info', 'conference', ?)
            ");
            
            $title = "Room Assignment Updated";
            $message = "Conference '{$conference['conference_name']}' on {$conference['event_date']} has been assigned to new room(s)";
            
            foreach ($itUsers as $user) {
                $notificationStmt->execute([$user['user_id'], $title, $message, $conference_id]);
            }
            
            // Log the action
            $auditStmt = $conn->prepare("
                INSERT INTO audit_log (user_id, action_type, entity_type, entity_id, description) 
                VALUES (?, 'update', 'conference', ?, ?)
            ");
            $description = "Assigned rooms to conference: {$conference['conference_name']}";
            $auditStmt->execute([$_SESSION['user_id'], $conference_id, $description]);
            
            $message = "Room assignment updated successfully! IT team has been notified.";
        } else {
            $message = "Room assignment cleared successfully!";
        }
        
        // Refresh page to show updated data
        header("Location: dashboard_banqueting.php?message=" . urlencode($message) . "&error=" . urlencode($error));
        exit();
    } catch (PDOException $e) {
        error_log("Room assignment error: " . $e->getMessage());
        $error = "An error occurred while updating room assignments.";
    }
}

// Get message and error from URL if redirected
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}
if (isset($_GET['error'])) {
    $error = $_GET['error'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Banquet Coordinator Dashboard - Conference Management System</title>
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
        
        .card-icon.rooms {
            background-color: rgba(67, 97, 238, 0.1);
            color: var(--primary);
        }
        
        .card-icon.unassigned {
            background-color: rgba(249, 199, 79, 0.1);
            color: var(--warning);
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
        
        /* Forms */
        .room-assignment-form {
            background-color: var(--light);
            padding: 20px;
            border-radius: var(--border-radius);
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .form-select, .form-input {
            width: 100%;
            padding: 10px 12px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 0.9rem;
        }
        
        .form-select:focus, .form-input:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }
        
        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .submit-btn {
            background-color: var(--success);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1rem;
            transition: var(--transition);
        }
        
        .submit-btn:hover {
            background-color: #3aa5d0;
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
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 10% auto;
            padding: 20px;
            border-radius: var(--border-radius);
            width: 80%;
            max-width: 600px;
            box-shadow: var(--box-shadow);
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .modal-header h3 {
            margin: 0;
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        
        .close:hover,
        .close:focus {
            color: black;
            text-decoration: none;
        }
        
        .modal-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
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
            
            .checkbox-group {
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
            
            .data-table {
                display: block;
                overflow-x: auto;
            }
            
            .checkbox-group {
                grid-template-columns: 1fr;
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
                <p>Banquet Coordinator</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="dashboard_banqueting.php" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="conferences_banqueting.php"><i class="fas fa-calendar-alt"></i> Conferences</a></li>
                <li><a href="rooms_banqueting.php"><i class="fas fa-door-open"></i> Room Management</a></li>
                <li><a href="reports_banqueting.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <div class="user-info">
                    <div class="card-icon conferences" style="width: 40px; height: 40px; margin-right: 10px;">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div class="user-details">
                        <div class="name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></div>
                        <div class="role">Banquet Coordinator</div>
                    </div>
                </div>
                <a href="index.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-home"></i> Banquet Coordinator Dashboard</h2>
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
                        <div class="card-icon rooms">
                            <i class="fas fa-door-open"></i>
                        </div>
                        <h3><?php echo count($meetingRooms); ?></h3>
                        <p>Available Rooms</p>
                    </div>
                    
                    <div class="card">
                        <div class="card-icon unassigned">
                            <i class="fas fa-exclamation-circle"></i>
                        </div>
                        <h3><?php echo count($unassignedConferences); ?></h3>
                        <p>Conferences Needing Room Assignment</p>
                    </div>
                </div>
                
                <!-- Room Assignment Section -->
                <div class="content-section">
                    <div class="section-header">
                        <h2><i class="fas fa-door-open"></i> Room Assignment</h2>
                    </div>
                    
                    <form method="POST" action="dashboard_banqueting.php" class="room-assignment-form">
                        <div class="form-group">
                            <label for="conference_id">Select Conference</label>
                            <select id="conference_id" name="conference_id" class="form-select" required>
                                <option value="">-- Select a Conference --</option>
                                <?php 
                                // Get all upcoming conferences
                                $upcomingStmt = $conn->prepare("
                                    SELECT c.*, GROUP_CONCAT(mr.room_name SEPARATOR ', ') as rooms 
                                    FROM conferences c 
                                    LEFT JOIN conference_rooms cr ON c.conference_id = cr.conference_id 
                                    LEFT JOIN meeting_rooms mr ON cr.room_id = mr.room_id 
                                    WHERE c.event_date >= CURDATE() 
                                    GROUP BY c.conference_id 
                                    ORDER BY c.event_date, c.start_time
                                ");
                                $upcomingStmt->execute();
                                $upcomingConferences = $upcomingStmt->fetchAll();
                                
                                foreach ($upcomingConferences as $conference): 
                                    $roomInfo = $conference['rooms'] ? " (Currently: {$conference['rooms']})" : " (No rooms assigned)";
                                ?>
                                    <option value="<?php echo $conference['conference_id']; ?>">
                                        <?php echo htmlspecialchars($conference['conference_name'] . ' - ' . 
                                            date('M j, Y', strtotime($conference['event_date'])) . $roomInfo); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Assign Rooms</label>
                            <div class="checkbox-group">
                                <?php foreach ($meetingRooms as $room): ?>
                                    <div class="checkbox-item">
                                        <input type="checkbox" name="room_ids[]" value="<?php echo $room['room_id']; ?>" 
                                               id="room_<?php echo $room['room_id']; ?>">
                                        <label for="room_<?php echo $room['room_id']; ?>">
                                            <?php echo htmlspecialchars($room['room_name']); ?>
                                            <?php if ($room['capacity']): ?>
                                                (Capacity: <?php echo $room['capacity']; ?>)
                                            <?php endif; ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <button type="submit" name="assign_rooms" class="submit-btn">
                            <i class="fas fa-save"></i> Save Room Assignment
                        </button>
                    </form>
                </div>
                
                <!-- Today's Conferences Section -->
                <div class="content-section">
                    <div class="section-header">
                        <h2><i class="fas fa-calendar-day"></i> Today's Conferences</h2>
                        <a href="conferences_banqueting.php" class="view-all-btn">View All</a>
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
                
                <!-- Conferences Needing Room Assignment Section -->
                <div class="content-section">
                    <div class="section-header">
                        <h2><i class="fas fa-exclamation-circle"></i> Conferences Needing Room Assignment</h2>
                    </div>
                    
                    <?php if (count($unassignedConferences) > 0): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Conference Name</th>
                                    <th>Organizer</th>
                                    <th>Date & Time</th>
                                    <th>Attendees</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($unassignedConferences as $conference): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($conference['conference_name']); ?></td>
                                        <td><?php echo htmlspecialchars($conference['organizer_name']); ?></td>
                                        <td>
                                            <?php echo date('M j, Y', strtotime($conference['event_date'])); ?><br>
                                            <?php echo date('g:i A', strtotime($conference['start_time'])) . ' - ' . date('g:i A', strtotime($conference['end_time'])); ?>
                                        </td>
                                        <td><?php echo $conference['expected_attendees'] ? $conference['expected_attendees'] : 'N/A'; ?></td>
                                        <td>
                                            <button class="assign-room-btn" data-conference-id="<?php echo $conference['conference_id']; ?>" 
                                                    data-conference-name="<?php echo htmlspecialchars($conference['conference_name']); ?>">
                                                <i class="fas fa-door-open"></i> Assign Room
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>All conferences have room assignments. Good job!</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Room Assignment Modal -->
    <div id="roomAssignmentModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Assign Room to: <span id="modalConferenceName"></span></h3>
                <span class="close">&times;</span>
            </div>
            <form method="POST" action="dashboard_banqueting.php">
                <input type="hidden" name="conference_id" id="modalConferenceId">
                
                <div class="form-group">
                    <label>Select Rooms</label>
                    <div class="checkbox-group">
                        <?php foreach ($meetingRooms as $room): ?>
                            <div class="checkbox-item">
                                <input type="checkbox" name="room_ids[]" value="<?php echo $room['room_id']; ?>" 
                                       id="modal_room_<?php echo $room['room_id']; ?>">
                                <label for="modal_room_<?php echo $room['room_id']; ?>">
                                    <?php echo htmlspecialchars($room['room_name']); ?>
                                    <?php if ($room['capacity']): ?>
                                        (Capacity: <?php echo $room['capacity']; ?>)
                                    <?php endif; ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="modal-buttons">
                    <button type="button" class="logout-btn" onclick="closeModal()">Cancel</button>
                    <button type="submit" name="assign_rooms" class="submit-btn">Save Assignment</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Get the modal
        const modal = document.getElementById("roomAssignmentModal");
        const closeBtn = document.getElementsByClassName("close")[0];
        
        // Function to open room assignment modal
        function openRoomAssignment(conferenceId, conferenceName) {
            document.getElementById("modalConferenceId").value = conferenceId;
            document.getElementById("modalConferenceName").textContent = conferenceName;
            modal.style.display = "block";
        }
        
        // Close the modal when the user clicks on <span> (x)
        closeBtn.onclick = function() {
            modal.style.display = "none";
        }
        
        // Close the modal when the user clicks anywhere outside of it
        window.onclick = function(event) {
            if (event.target == modal) {
                modal.style.display = "none";
            }
        }
        
        // Function to close modal
        function closeModal() {
            modal.style.display = "none";
        }
        
        // Add event listeners to all assign room buttons
        document.addEventListener('DOMContentLoaded', function() {
            const assignButtons = document.querySelectorAll('.assign-room-btn');
            assignButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const conferenceId = this.getAttribute('data-conference-id');
                    const conferenceName = this.getAttribute('data-conference-name');
                    openRoomAssignment(conferenceId, conferenceName);
                });
            });
        });
        
        // Auto-close alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.opacity = '0';
                alert.style.transition = 'opacity 0.5s ease';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>