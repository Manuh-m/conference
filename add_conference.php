<?php
session_start();
require_once 'connection.php';

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['banqueting_coordinator', 'admin'])) {
    header("Location: index.php");
    exit();
}

// Initialize variables
$message = '';
$error = '';
$conferenceData = [
    'conference_name' => '',
    'organizer_name' => '',
    'contact_email' => '',
    'contact_phone' => '',
    'expected_attendees' => '',
    'event_date' => '',
    'start_time' => '',
    'end_time' => ''
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_conference'])) {
    // Sanitize input data
    $conference_name = sanitizeInput($_POST['conference_name']);
    $organizer_name = sanitizeInput($_POST['organizer_name']);
    $contact_email = sanitizeInput($_POST['contact_email']);
    $contact_phone = sanitizeInput($_POST['contact_phone']);
    $expected_attendees = sanitizeInput($_POST['expected_attendees']);
    $event_date = $_POST['event_date'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    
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
            $conn = getDBConnection();
            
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
            
            // Log the action
            $auditStmt = $conn->prepare("
                INSERT INTO audit_log (user_id, action_type, entity_type, entity_id, description) 
                VALUES (?, 'create', 'conference', ?, ?)
            ");
            $description = "Created new conference: $conference_name";
            $auditStmt->execute([$_SESSION['user_id'], $conference_id, $description]);
            
            $message = "Conference created successfully!";
            
            // Redirect based on user role
            if ($_SESSION['role'] === 'banqueting_coordinator') {
                header("Location: conferences_banqueting.php?message=" . urlencode($message));
            } else {
                header("Location: conferences_admin.php?message=" . urlencode($message));
            }
            exit();
            
        } catch (PDOException $e) {
            error_log("Conference creation error: " . $e->getMessage());
            $error = "An error occurred while creating the conference. Please try again.";
        }
    }
    
    // Preserve form data if there was an error
    $conferenceData = [
        'conference_name' => $conference_name,
        'organizer_name' => $organizer_name,
        'contact_email' => $contact_email,
        'contact_phone' => $contact_phone,
        'expected_attendees' => $expected_attendees,
        'event_date' => $event_date,
        'start_time' => $start_time,
        'end_time' => $end_time
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Conference - Conference Management System</title>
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
        
        .back-btn {
            background-color: var(--gray);
            color: white;
            padding: 8px 15px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .back-btn:hover {
            background-color: #5a6268;
        }
        
        /* Forms */
        .conference-form {
            background-color: var(--light);
            padding: 20px;
            border-radius: var(--border-radius);
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }
        
        .form-group .required::after {
            content: " *";
            color: var(--danger);
        }
        
        .form-input, .form-select, .form-textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: var(--transition);
        }
        
        .form-input:focus, .form-select:focus, .form-textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }
        
        .form-textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .submit-btn {
            background-color: var(--success);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .submit-btn:hover {
            background-color: #3aa5d0;
            transform: translateY(-2px);
        }
        
        .cancel-btn {
            background-color: var(--gray);
            color: white;
            border: none;
            padding: 12px 25px;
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
            
            .button-group {
                flex-direction: column;
                width: 100%;
            }
            
            .submit-btn, .cancel-btn {
                width: 100%;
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
                <p><?php echo ucfirst(str_replace('_', ' ', $_SESSION['role'])); ?></p>
            </div>
            <ul class="sidebar-menu">
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <li><a href="dashboard_admin.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="user_admin.php"><i class="fas fa-users"></i> User Management</a></li>
                    <li><a href="conferences_admin.php" class="active"><i class="fas fa-calendar-alt"></i> Conferences</a></li>
                    <li><a href="equipment_admin.php"><i class="fas fa-tv"></i> Equipment</a></li>
                    <li><a href="tasks_admin.php"><i class="fas fa-tasks"></i> Tasks</a></li>
                    <li><a href="reports_admin.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                    <li><a href="settings_admin.php"><i class="fas fa-cog"></i> Settings</a></li>
                <?php else: ?>
                    <li><a href="dashboard_banqueting.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="conferences_banqueting.php" class="active"><i class="fas fa-calendar-alt"></i> Conferences</a></li>
                    <li><a href="rooms_banqueting.php"><i class="fas fa-door-open"></i> Room Management</a></li>
                    <li><a href="reports_banqueting.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                <?php endif; ?>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <div class="user-info">
                    <div class="card-icon users" style="width: 40px; height: 40px; margin-right: 10px;">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div class="user-details">
                        <div class="name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></div>
                        <div class="role"><?php echo ucfirst(str_replace('_', ' ', $_SESSION['role'])); ?></div>
                    </div>
                </div>
                <a href="index.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-calendar-plus"></i> Add New Conference</h2>
                    <a href="<?php echo $_SESSION['role'] === 'admin' ? 'conferences_admin.php' : 'conferences_banqueting.php'; ?>" class="back-btn">
                        <i class="fas fa-arrow-left"></i> Back to Conferences
                    </a>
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
                
                <form method="POST" action="add_conference.php" class="conference-form">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="conference_name" class="required">Conference Name</label>
                            <input type="text" id="conference_name" name="conference_name" class="form-input" 
                                   value="<?php echo htmlspecialchars($conferenceData['conference_name']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="organizer_name" class="required">Organizer Name</label>
                            <input type="text" id="organizer_name" name="organizer_name" class="form-input" 
                                   value="<?php echo htmlspecialchars($conferenceData['organizer_name']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="contact_email">Contact Email</label>
                            <input type="email" id="contact_email" name="contact_email" class="form-input" 
                                   value="<?php echo htmlspecialchars($conferenceData['contact_email']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="contact_phone">Contact Phone</label>
                            <input type="tel" id="contact_phone" name="contact_phone" class="form-input" 
                                   value="<?php echo htmlspecialchars($conferenceData['contact_phone']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="expected_attendees" class="required">Expected Attendees (Pax)</label>
                            <input type="number" id="expected_attendees" name="expected_attendees" class="form-input" 
                                   value="<?php echo htmlspecialchars($conferenceData['expected_attendees']); ?>" min="1" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="event_date" class="required">Event Date</label>
                            <input type="date" id="event_date" name="event_date" class="form-input" 
                                   value="<?php echo $conferenceData['event_date'] ? $conferenceData['event_date'] : date('Y-m-d'); ?>" 
                                   min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="start_time" class="required">Start Time</label>
                            <input type="time" id="start_time" name="start_time" class="form-input" 
                                   value="<?php echo $conferenceData['start_time'] ? $conferenceData['start_time'] : '09:00'; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="end_time" class="required">End Time</label>
                            <input type="time" id="end_time" name="end_time" class="form-input" 
                                   value="<?php echo $conferenceData['end_time'] ? $conferenceData['end_time'] : '17:00'; ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-top: 30px; display: flex; gap: 15px;">
                        <button type="submit" name="create_conference" class="submit-btn">
                            <i class="fas fa-plus-circle"></i> Create Conference
                        </button>
                        <a href="<?php echo $_SESSION['role'] === 'admin' ? 'conferences_admin.php' : 'conferences_banqueting.php'; ?>" class="cancel-btn">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Set minimum end time based on start time
        document.getElementById('start_time').addEventListener('change', function() {
            const startTime = this.value;
            const endTimeInput = document.getElementById('end_time');
            
            if (startTime) {
                // Set end time to 1 hour after start time if it's before start time
                const [startHours, startMinutes] = startTime.split(':').map(Number);
                let endHours = startHours + 1;
                if (endHours > 23) endHours = 23;
                
                const suggestedEndTime = `${endHours.toString().padStart(2, '0')}:${startMinutes.toString().padStart(2, '0')}`;
                
                if (!endTimeInput.value || endTimeInput.value <= startTime) {
                    endTimeInput.value = suggestedEndTime;
                }
                
                endTimeInput.min = suggestedEndTime;
            }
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