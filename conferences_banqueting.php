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
$conferences = [];
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_date = isset($_GET['date']) ? $_GET['date'] : '';
$filter_organizer = isset($_GET['organizer']) ? $_GET['organizer'] : '';

// Build query with filters
try {
    $conn = getDBConnection();
    
    $query = "SELECT c.*, 
                     GROUP_CONCAT(DISTINCT mr.room_name SEPARATOR ', ') as rooms,
                     COUNT(DISTINCT t.task_id) as task_count,
                     u.username as created_by_name
              FROM conferences c 
              LEFT JOIN conference_rooms cr ON c.conference_id = cr.conference_id 
              LEFT JOIN meeting_rooms mr ON cr.room_id = mr.room_id 
              LEFT JOIN tasks t ON c.conference_id = t.conference_id
              LEFT JOIN users u ON c.created_by = u.user_id";
    
    $where_clauses = [];
    $params = [];
    
    if (!empty($filter_status) && $filter_status !== 'all') {
        $where_clauses[] = "c.status = ?";
        $params[] = $filter_status;
    }
    
    if (!empty($filter_date)) {
        $where_clauses[] = "c.event_date = ?";
        $params[] = $filter_date;
    }
    
    if (!empty($filter_organizer)) {
        $where_clauses[] = "c.organizer_name LIKE ?";
        $params[] = "%$filter_organizer%";
    }
    
    if (count($where_clauses)) {
        $query .= " WHERE " . implode(" AND ", $where_clauses);
    }
    
    $query .= " GROUP BY c.conference_id ORDER BY c.event_date DESC, c.start_time DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $conferences = $stmt->fetchAll();
    
    // Get statistics for filters
    $statsStmt = $conn->prepare("
        SELECT status, COUNT(*) as count 
        FROM conferences 
        WHERE event_date >= CURDATE() 
        GROUP BY status
    ");
    $statsStmt->execute();
    $status_stats = $statsStmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Fetch conferences error: " . $e->getMessage());
    $error = "An error occurred while loading conferences.";
}

// Handle new conference creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_conference'])) {
    $conference_name = sanitizeInput($_POST['conference_name']);
    $organizer_name = sanitizeInput($_POST['organizer_name']);
    $contact_email = sanitizeInput($_POST['contact_email']);
    $contact_phone = sanitizeInput($_POST['contact_phone']);
    $expected_attendees = sanitizeInput($_POST['expected_attendees']);
    $event_date = $_POST['event_date'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $room_id = $_POST['room_id'];
    $new_room_name = !empty($_POST['new_room_name']) ? sanitizeInput($_POST['new_room_name']) : null;
    $new_room_capacity = !empty($_POST['new_room_capacity']) ? sanitizeInput($_POST['new_room_capacity']) : null;
    
    // Validate required fields
    if (empty($conference_name) || empty($organizer_name) || empty($expected_attendees) || 
        empty($event_date) || empty($start_time) || empty($end_time)) {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($contact_email, FILTER_VALIDATE_EMAIL) && !empty($contact_email)) {
        $error = "Please enter a valid email address.";
    } elseif ($start_time >= $end_time) {
        $error = "End time must be after start time.";
    } elseif ($event_date < date('Y-m-d')) {
        $error = "Event date cannot be in the past.";
    } else {
        try {
            // Start transaction
            $conn->beginTransaction();
            
            // If creating a new room
            if (!empty($new_room_name)) {
                $roomStmt = $conn->prepare("
                    INSERT INTO meeting_rooms (room_name, capacity) 
                    VALUES (?, ?)
                ");
                $roomStmt->execute([$new_room_name, $new_room_capacity]);
                $room_id = $conn->lastInsertId();
            }
            
            // Insert new conference
            $insertStmt = $conn->prepare("
                INSERT INTO conferences (conference_name, organizer_name, contact_email, contact_phone, 
                                        expected_attendees, event_date, start_time, end_time, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $insertStmt->execute([
                $conference_name, 
                $organizer_name, 
                $contact_email, 
                $contact_phone, 
                $expected_attendees, 
                $event_date, 
                $start_time, 
                $end_time, 
                $_SESSION['user_id']
            ]);
            
            $conference_id = $conn->lastInsertId();
            
            // Assign room to conference if selected
            if (!empty($room_id)) {
                $roomAssignStmt = $conn->prepare("
                    INSERT INTO conference_rooms (conference_id, room_id) 
                    VALUES (?, ?)
                ");
                $roomAssignStmt->execute([$conference_id, $room_id]);
            }
            
            // Log the action
            $auditStmt = $conn->prepare("
                INSERT INTO audit_log (user_id, action_type, entity_type, entity_id, description) 
                VALUES (?, 'create', 'conference', ?, ?)
            ");
            $description = "Created new conference: $conference_name";
            $auditStmt->execute([$_SESSION['user_id'], $conference_id, $description]);
            
            $conn->commit();
            
            $message = "Conference created successfully!";
            
            // Redirect to avoid form resubmission
            header("Location: conferences_banqueting.php?message=" . urlencode($message) . "&error=" . urlencode($error));
            exit();
        } catch (PDOException $e) {
            $conn->rollBack();
            error_log("Conference creation error: " . $e->getMessage());
            $error = "An error occurred while creating the conference: " . $e->getMessage();
        }
    }
}

// Handle conference facilities update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_facilities'])) {
    $conference_id = $_POST['conference_id'];
    $room_ids = isset($_POST['room_ids']) ? $_POST['room_ids'] : [];
    $setup_notes = $_POST['setup_notes'];
    
    try {
        // First remove any existing room assignments for this conference
        $deleteStmt = $conn->prepare("DELETE FROM conference_rooms WHERE conference_id = ?");
        $deleteStmt->execute([$conference_id]);
        
        // Add new room assignments
        if (!empty($room_ids)) {
            $insertStmt = $conn->prepare("INSERT INTO conference_rooms (conference_id, room_id, setup_notes) VALUES (?, ?, ?)");
            foreach ($room_ids as $room_id) {
                $insertStmt->execute([$conference_id, $room_id, $setup_notes]);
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
            
            $title = "Conference Facilities Updated";
            $message = "Conference '{$conference['conference_name']}' on {$conference['event_date']} has updated room assignments and setup notes";
            
            foreach ($itUsers as $user) {
                $notificationStmt->execute([$user['user_id'], $title, $message, $conference_id]);
            }
            
            // Log the action
            $auditStmt = $conn->prepare("
                INSERT INTO audit_log (user_id, action_type, entity_type, entity_id, description) 
                VALUES (?, 'update', 'conference', ?, ?)
            ");
            $description = "Updated facilities for conference: {$conference['conference_name']}";
            $auditStmt->execute([$_SESSION['user_id'], $conference_id, $description]);
            
            $message = "Conference facilities updated successfully! IT team has been notified.";
        } else {
            $message = "Room assignment cleared successfully!";
        }
        
        // Refresh page to show updated data
        header("Location: conferences_banqueting.php?message=" . urlencode($message) . "&error=" . urlencode($error));
        exit();
    } catch (PDOException $e) {
        error_log("Facilities update error: " . $e->getMessage());
        $error = "An error occurred while updating conference facilities.";
    }
}

// Get all meeting rooms for the facilities form and conference creation
try {
    $roomsStmt = $conn->prepare("SELECT * FROM meeting_rooms WHERE is_active = TRUE ORDER BY room_name");
    $roomsStmt->execute();
    $meetingRooms = $roomsStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Fetch meeting rooms error: " . $e->getMessage());
    $error = "An error occurred while loading meeting rooms.";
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
    <title>Conference Facilities - Banquet Coordinator</title>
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
        
        /* Filters */
        .filters {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .filter-group label {
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .filter-select, .filter-input {
            padding: 10px 12px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 0.9rem;
            min-width: 150px;
        }
        
        .filter-select:focus, .filter-input:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .apply-filters-btn {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 8px;
            cursor: pointer;
            align-self: flex-end;
            transition: var(--transition);
        }
        
        .apply-filters-btn:hover {
            background-color: var(--secondary);
        }
        
        .reset-filters-btn {
            background-color: var(--gray);
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 8px;
            cursor: pointer;
            align-self: flex-end;
            transition: var(--transition);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        
        .reset-filters-btn:hover {
            background-color: #5a6268;
        }
        
        /* Status Filters */
        .status-filters {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .status-filter-btn {
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            border: 2px solid transparent;
            background-color: var(--light);
            color: var(--dark);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .status-filter-btn:hover {
            background-color: #e9ecef;
        }
        
        .status-filter-btn.active {
            border-color: var(--primary);
            background-color: rgba(67, 97, 238, 0.1);
            color: var(--primary);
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
        
        .badge-primary {
            background-color: rgba(67, 97, 238, 0.1);
            color: var(--primary);
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
        }
        
        .action-btn {
            padding: 6px 10px;
            border-radius: 6px;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: var(--transition);
        }
        
        .btn-primary {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background-color: var(--secondary);
        }
        
        .btn-success {
            background-color: var(--success);
            color: white;
        }
        
        .btn-success:hover {
            background-color: #3aa5d0;
        }
        
        /* Forms */
        .facilities-form, .conference-form {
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
        
        .form-group .required::after {
            content: " *";
            color: var(--danger);
        }
        
        .form-select, .form-input, .form-textarea {
            width: 100%;
            padding: 10px 12px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: var(--transition);
        }
        
        .form-select:focus, .form-input:focus, .form-textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }
        
        .form-textarea {
            min-height: 100px;
            resize: vertical;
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
        
        .cancel-btn {
            background-color: var(--gray);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: var(--transition);
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        /* Toggle button for form */
        .toggle-form-btn {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1rem;
            margin-bottom: 20px;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .toggle-form-btn:hover {
            background-color: var(--secondary);
        }
        
        /* Form grid layout */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        
        /* New room fields */
        .new-room-fields {
            display: none;
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-top: 10px;
            border-left: 4px solid var(--primary);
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
        
        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--gray);
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: var(--light-gray);
        }
        
        .empty-state p {
            font-size: 1.1rem;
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
            
            .filters {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .filter-group {
                width: 100%;
            }
            
            .filter-select, .filter-input {
                width: 100%;
            }
            
            .checkbox-group {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .data-table {
                display: block;
                overflow-x: auto;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .status-filters {
                justify-content: center;
            }
            
            .checkbox-group {
                grid-template-columns: 1fr;
            }
            
            .modal-buttons {
                flex-direction: column;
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
                <li><a href="dashboard_banqueting.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="conferences_banqueting.php" class="active"><i class="fas fa-calendar-alt"></i> Conferences</a></li>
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
            
            <!-- Toggle button for new conference form -->
            <button id="toggleFormBtn" class="toggle-form-btn" onclick="toggleConferenceForm()">
                <i class="fas fa-plus-circle"></i> Add New Conference
            </button>
            
            <!-- New Conference Form (initially hidden) -->
            <div id="newConferenceForm" class="content-section" style="display: none;">
                <div class="section-header">
                    <h2><i class="fas fa-calendar-plus"></i> Create New Conference</h2>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="conferences_banqueting.php" class="conference-form">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="conference_name" class="required">Conference Name</label>
                            <input type="text" id="conference_name" name="conference_name" class="form-input" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="organizer_name" class="required">Organizer Name</label>
                            <input type="text" id="organizer_name" name="organizer_name" class="form-input" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="contact_email">Contact Email</label>
                            <input type="email" id="contact_email" name="contact_email" class="form-input">
                        </div>
                        
                        <div class="form-group">
                            <label for="contact_phone">Contact Phone</label>
                            <input type="tel" id="contact_phone" name="contact_phone" class="form-input">
                        </div>
                        
                        <div class="form-group">
                            <label for="expected_attendees" class="required">Expected Attendees (Pax)</label>
                            <input type="number" id="expected_attendees" name="expected_attendees" class="form-input" min="1" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="event_date" class="required">Event Date</label>
                            <input type="date" id="event_date" name="event_date" class="form-input" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="start_time" class="required">Start Time</label>
                            <input type="time" id="start_time" name="start_time" class="form-input" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="end_time" class="required">End Time</label>
                            <input type="time" id="end_time" name="end_time" class="form-input" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="room_id">Room Assignment</label>
                            <select id="room_id" name="room_id" class="form-select" onchange="toggleNewRoomFields()">
                                <option value="">-- Select a Room --</option>
                                <?php if (!empty($meetingRooms)): ?>
                                    <?php foreach ($meetingRooms as $room): ?>
                                        <option value="<?php echo $room['room_id']; ?>">
                                            <?php echo htmlspecialchars($room['room_name']); ?> 
                                            (Capacity: <?php echo $room['capacity']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <option value="new">+ Add New Room</option>
                            </select>
                        </div>
                        
                        <!-- New Room Fields (hidden by default) -->
                        <div id="newRoomFields" class="new-room-fields">
                            <div class="form-group">
                                <label for="new_room_name" class="required">New Room Name</label>
                                <input type="text" id="new_room_name" name="new_room_name" class="form-input">
                            </div>
                            
                            <div class="form-group">
                                <label for="new_room_capacity">Room Capacity</label>
                                <input type="number" id="new_room_capacity" name="new_room_capacity" class="form-input" min="1">
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-buttons">
                        <button type="button" class="cancel-btn" onclick="toggleConferenceForm()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                        <button type="submit" name="create_conference" class="submit-btn">
                            <i class="fas fa-check"></i> Create Conference
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-calendar-alt"></i> Conference Facilities Management</h2>
                </div>
                
                <?php if ($message): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $message; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Status Filters -->
                <div class="status-filters">
                    <a href="conferences_banqueting.php?status=all" class="status-filter-btn <?php echo ($filter_status === 'all' || empty($filter_status)) ? 'active' : ''; ?>">
                        <i class="fas fa-layer-group"></i> All Conferences
                    </a>
                    <?php if (!empty($status_stats)): ?>
                        <?php foreach ($status_stats as $stat): ?>
                            <a href="conferences_banqueting.php?status=<?php echo $stat['status']; ?>" class="status-filter-btn <?php echo $filter_status === $stat['status'] ? 'active' : ''; ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $stat['status'])); ?> (<?php echo $stat['count']; ?>)
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Filters -->
                <form method="GET" action="conferences_banqueting.php">
                    <div class="filters">
                        <div class="filter-group">
                            <label for="date">Event Date</label>
                            <input type="date" id="date" name="date" class="filter-input" value="<?php echo $filter_date; ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label for="organizer">Organizer Name</label>
                            <input type="text" id="organizer" name="organizer" class="filter-input" value="<?php echo $filter_organizer; ?>" placeholder="Search organizer...">
                        </div>
                        
                        <input type="hidden" name="status" value="<?php echo $filter_status; ?>">
                        
                        <button type="submit" class="apply-filters-btn">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        
                        <a href="conferences_banqueting.php" class="reset-filters-btn">
                            <i class="fas fa-times"></i> Reset Filters
                        </a>
                    </div>
                </form>
                
                <!-- Conferences Table -->
                <?php if (!empty($conferences)): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Conference Name</th>
                                <th>Organizer</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Room</th>
                                <th>Pax</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($conferences as $conference): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($conference['conference_name']); ?></td>
                                    <td><?php echo htmlspecialchars($conference['organizer_name']); ?></td>
                                    <td><?php echo date('M j, Y', strtotime($conference['event_date'])); ?></td>
                                    <td><?php echo date('g:i A', strtotime($conference['start_time'])) . ' - ' . date('g:i A', strtotime($conference['end_time'])); ?></td>
                                    <td><?php echo !empty($conference['rooms']) ? $conference['rooms'] : 'Not Assigned'; ?></td>
                                    <td><?php echo $conference['expected_attendees']; ?></td>
                                    <td>
                                        <span class="badge 
                                            <?php 
                                            if ($conference['status'] === 'confirmed') echo 'badge-success';
                                            elseif ($conference['status'] === 'pending') echo 'badge-warning';
                                            elseif ($conference['status'] === 'cancelled') echo 'badge-danger';
                                            else echo 'badge-primary';
                                            ?>
                                        ">
                                            <?php echo ucfirst($conference['status']); ?>
                                        </span>
                                    </td>
                                    <td class="action-buttons">
                                        <a href="#" class="action-btn btn-primary" onclick="openFacilitiesModal(<?php echo $conference['conference_id']; ?>, '<?php echo htmlspecialchars($conference['conference_name']); ?>')">
                                            <i class="fas fa-cog"></i> Facilities
                                        </a>
                                        <a href="conference_details.php?id=<?php echo $conference['conference_id']; ?>" class="action-btn btn-success">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-times"></i>
                        <p>No conferences found matching your criteria.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Facilities Modal -->
    <div id="facilitiesModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Update Conference Facilities</h3>
                <span class="close" onclick="closeFacilitiesModal()">&times;</span>
            </div>
            
            <form id="facilitiesForm" method="POST" action="conferences_banqueting.php">
                <input type="hidden" name="conference_id" id="modalConferenceId">
                
                <div class="form-group">
                    <label>Room Assignment</label>
                    <div class="checkbox-group">
                        <?php if (!empty($meetingRooms)): ?>
                            <?php foreach ($meetingRooms as $room): ?>
                                <div class="checkbox-item">
                                    <input type="checkbox" name="room_ids[]" value="<?php echo $room['room_id']; ?>" id="room_<?php echo $room['room_id']; ?>">
                                    <label for="room_<?php echo $room['room_id']; ?>">
                                        <?php echo htmlspecialchars($room['room_name']); ?> 
                                        (Capacity: <?php echo $room['capacity']; ?>)
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>No meeting rooms available.</p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="setup_notes">Setup Notes</label>
                    <textarea id="setup_notes" name="setup_notes" class="form-textarea" placeholder="Enter any special setup requirements..."></textarea>
                </div>
                
                <div class="modal-buttons">
                    <button type="button" class="cancel-btn" onclick="closeFacilitiesModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" name="update_facilities" class="submit-btn">
                        <i class="fas fa-save"></i> Update Facilities
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Toggle new conference form
        function toggleConferenceForm() {
            const form = document.getElementById('newConferenceForm');
            const button = document.getElementById('toggleFormBtn');
            
            if (form.style.display === 'none') {
                form.style.display = 'block';
                button.innerHTML = '<i class="fas fa-minus-circle"></i> Hide Form';
            } else {
                form.style.display = 'none';
                button.innerHTML = '<i class="fas fa-plus-circle"></i> Add New Conference';
            }
        }
        
        // Toggle new room fields based on selection
        function toggleNewRoomFields() {
            const roomSelect = document.getElementById('room_id');
            const newRoomFields = document.getElementById('newRoomFields');
            
            if (roomSelect.value === 'new') {
                newRoomFields.style.display = 'block';
                // Make new room fields required
                document.getElementById('new_room_name').setAttribute('required', 'required');
            } else {
                newRoomFields.style.display = 'none';
                // Remove required attribute
                document.getElementById('new_room_name').removeAttribute('required');
            }
        }
        
        // Facilities modal functions
        function openFacilitiesModal(conferenceId, conferenceName) {
            document.getElementById('modalConferenceId').value = conferenceId;
            document.getElementById('modalTitle').textContent = `Update Facilities: ${conferenceName}`;
            document.getElementById('facilitiesModal').style.display = 'block';
        }
        
        function closeFacilitiesModal() {
            document.getElementById('facilitiesModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('facilitiesModal');
            if (event.target === modal) {
                closeFacilitiesModal();
            }
        }
        
        // Set minimum date for event date to today
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('event_date').setAttribute('min', today);
        });
    </script>
</body>
</html>