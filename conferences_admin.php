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

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $conference_id = $_POST['conference_id'];
    $status = $_POST['status'];
    
    try {
        $stmt = $conn->prepare("UPDATE conferences SET status = ?, updated_at = NOW() WHERE conference_id = ?");
        $stmt->execute([$status, $conference_id]);
        
        $message = "Conference status updated successfully!";
        
        // Refresh page to show updated data
        header("Location: conferences_admin.php?message=" . urlencode($message) . "&error=" . urlencode($error));
        exit();
    } catch (PDOException $e) {
        error_log("Update status error: " . $e->getMessage());
        $error = "An error occurred while updating the conference status.";
    }
}

// Handle conference deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_conference'])) {
    $conference_id = $_POST['conference_id'];
    
    try {
        $stmt = $conn->prepare("DELETE FROM conferences WHERE conference_id = ?");
        $stmt->execute([$conference_id]);
        
        $message = "Conference deleted successfully!";
        
        // Refresh page to show updated data
        header("Location: conferences_admin.php?message=" . urlencode($message) . "&error=" . urlencode($error));
        exit();
    } catch (PDOException $e) {
        error_log("Delete conference error: " . $e->getMessage());
        $error = "An error occurred while deleting the conference.";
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
    <title>Conference Management - Admin</title>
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
        
        .btn-danger {
            background-color: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #c82333;
        }
        
        /* Status Update Form */
        .status-form {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .status-select {
            padding: 6px 10px;
            border: 2px solid #e9ecef;
            border-radius: 6px;
            font-size: 0.9rem;
        }
        
        .update-btn {
            background-color: var(--success);
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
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
            max-width: 500px;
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
                <p>Admin</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="dashboard_admin.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="user_admin.php"><i class="fas fa-users"></i> User Management</a></li>
                <li><a href="conferences_admin.php" class="active"><i class="fas fa-calendar-alt"></i> Conferences</a></li>
                <li><a href="equipment_admin.php"><i class="fas fa-tv"></i> Equipment</a></li>
                <li><a href="tasks_admin.php"><i class="fas fa-tasks"></i> Tasks</a></li>
                <li><a href="reports_admin.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                <li><a href="settings_admin.php"><i class="fas fa-cog"></i> Settings</a></li>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <div class="user-info">
                    <div class="card-icon users" style="width: 40px; height: 40px; margin-right: 10px;">
                        <i class="fas fa-user-cog"></i>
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
                    <h2><i class="fas fa-calendar-alt"></i> Conference Management</h2>
                    <a href="add_conference.php" class="view-all-btn"><i class="fas fa-plus"></i> Add Conference</a>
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
                
                <!-- Status Filters -->
                <div class="status-filters">
                    <a href="conferences_admin.php?status=all" class="status-filter-btn <?php echo ($filter_status === 'all' || empty($filter_status)) ? 'active' : ''; ?>">
                        <i class="fas fa-layer-group"></i> All Conferences
                    </a>
                    <?php if (!empty($status_stats)): ?>
                        <?php foreach ($status_stats as $stat): ?>
                            <a href="conferences_admin.php?status=<?php echo $stat['status']; ?>" class="status-filter-btn <?php echo $filter_status === $stat['status'] ? 'active' : ''; ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $stat['status'])); ?> (<?php echo $stat['count']; ?>)
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Filters -->
                <form method="GET" action="conferences_admin.php">
                    <div class="filters">
                        <div class="filter-group">
                            <label for="status">Status</label>
                            <select id="status" name="status" class="filter-select">
                                <option value="all" <?php echo ($filter_status === 'all' || empty($filter_status)) ? 'selected' : ''; ?>>All Statuses</option>
                                <option value="scheduled" <?php echo $filter_status === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                <option value="in_progress" <?php echo $filter_status === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                <option value="completed" <?php echo $filter_status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                <option value="cancelled" <?php echo $filter_status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="date">Date</label>
                            <input type="date" id="date" name="date" class="filter-input" value="<?php echo $filter_date; ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label for="organizer">Organizer</label>
                            <input type="text" id="organizer" name="organizer" class="filter-input" placeholder="Search organizer" value="<?php echo htmlspecialchars($filter_organizer); ?>">
                        </div>
                        
                        <button type="submit" class="apply-filters-btn">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        
                        <a href="conferences_admin.php" class="reset-filters-btn">
                            <i class="fas fa-times"></i> Reset
                        </a>
                    </div>
                </form>
                
                <!-- Conferences Table -->
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Conference Name</th>
                                <th>Organizer</th>
                                <th>Date & Time</th>
                                <th>Room(s)</th>
                                <th>Attendees</th>
                                <th>Tasks</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($conferences) > 0): ?>
                                <?php foreach ($conferences as $conference): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($conference['conference_name']); ?></td>
                                        <td><?php echo htmlspecialchars($conference['organizer_name']); ?></td>
                                        <td>
                                            <?php echo date('M j, Y', strtotime($conference['event_date'])); ?><br>
                                            <?php echo date('g:i A', strtotime($conference['start_time'])) . ' - ' . date('g:i A', strtotime($conference['end_time'])); ?>
                                        </td>
                                        <td><?php echo $conference['rooms'] ? htmlspecialchars($conference['rooms']) : 'Not assigned'; ?></td>
                                        <td><?php echo $conference['expected_attendees'] ? $conference['expected_attendees'] : 'N/A'; ?></td>
                                        <td><?php echo $conference['task_count']; ?> tasks</td>
                                        <td>
                                            <span class="badge 
                                                <?php 
                                                switch($conference['status']) {
                                                    case 'scheduled': echo 'badge-success'; break;
                                                    case 'in_progress': echo 'badge-warning'; break;
                                                    case 'completed': echo 'badge-primary'; break;
                                                    case 'cancelled': echo 'badge-danger'; break;
                                                    default: echo 'badge-success';
                                                }
                                                ?>
                                            "><?php echo ucfirst(str_replace('_', ' ', $conference['status'])); ?></span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="conference_detail.php?id=<?php echo $conference['conference_id']; ?>" class="action-btn btn-primary">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <a href="edit_conference.php?id=<?php echo $conference['conference_id']; ?>" class="action-btn btn-success">
                                                    <i class="fas fa-edit"></i> Edit
                                                </a>
                                                <form method="POST" action="conferences_admin.php" class="status-form">
                                                    <input type="hidden" name="conference_id" value="<?php echo $conference['conference_id']; ?>">
                                                    <select name="status" class="status-select" onchange="this.form.submit()">
                                                        <option value="scheduled" <?php echo $conference['status'] === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                                        <option value="in_progress" <?php echo $conference['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                                        <option value="completed" <?php echo $conference['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                                        <option value="cancelled" <?php echo $conference['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                                    </select>
                                                    <input type="hidden" name="update_status" value="1">
                                                </form>
                                                <button class="action-btn btn-danger" onclick="confirmDelete(<?php echo $conference['conference_id']; ?>, '<?php echo htmlspecialchars($conference['conference_name']); ?>')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8">
                                        <div class="empty-state">
                                            <i class="fas fa-calendar-times"></i>
                                            <p>No conferences found</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Confirm Deletion</h3>
                <span class="close">&times;</span>
            </div>
            <p>Are you sure you want to delete the conference: <strong id="conferenceName"></strong>?</p>
            <p class="text-danger">This action cannot be undone.</p>
            <form id="deleteForm" method="POST" action="conferences_admin.php">
                <input type="hidden" name="conference_id" id="deleteConferenceId">
                <input type="hidden" name="delete_conference" value="1">
                <div class="modal-buttons">
                    <button type="button" class="action-btn btn-primary" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="action-btn btn-danger">Delete</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Get the modal
        const modal = document.getElementById("deleteModal");
        const closeBtn = document.getElementsByClassName("close")[0];
        
        // Function to confirm deletion
        function confirmDelete(conferenceId, conferenceName) {
            document.getElementById("deleteConferenceId").value = conferenceId;
            document.getElementById("conferenceName").textContent = conferenceName;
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