-- Database: conference_management_system
CREATE DATABASE IF NOT EXISTS conference_management;
USE conference_management;

-- Table: Users (for authentication and role management)
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    role ENUM('banqueting_coordinator', 'it_technician', 'it_manager', 'admin') NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    failed_login_attempts INT DEFAULT 0,
    account_locked_until DATETIME NULL,
    last_login DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table: MeetingRooms (predefined meeting spaces)
CREATE TABLE meeting_rooms (
    room_id INT AUTO_INCREMENT PRIMARY KEY,
    room_name VARCHAR(50) UNIQUE NOT NULL,
    description TEXT NULL,
    capacity INT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Pre-populate meeting rooms
INSERT INTO meeting_rooms (room_name, description, capacity) VALUES
('Mt. Kenya Ballroom A', 'Mt. Kenya Ballroom Partition A', 100),
('Mt. Kenya Ballroom B', 'Mt. Kenya Ballroom Partition B', 100),
('Mt. Kenya Ballroom C', 'Mt. Kenya Ballroom Partition C', 100),
('Mtelo', 'Meeting Room Mtelo', 30),
('Mbooni', 'Meeting Room Mbooni', 25),
('Kyulu', 'Meeting Room Kyulu', 20),
('Nzani', 'Meeting Room Nzani', 15),
('Lukenya', 'Meeting Room Lukenya', 40),
('Oldonyo', 'Meeting Room Oldonyo', 35),
('Suswa', 'Meeting Room Suswa', 50),
('Mt. Elgon', 'Meeting Room Mt. Elgon', 45),
('Dome Tent', 'Outdoor Dome Tent', 80),
('Pantry', 'Pantry Area', 10),
('Reception', 'Reception Area', 20),
('Konza', 'Meeting Room Konza', 25),
('Ngong', 'Meeting Room Ngong', 30);

-- Table: EquipmentTypes (categorize equipment)
CREATE TABLE equipment_types (
    type_id INT AUTO_INCREMENT PRIMARY KEY,
    type_name VARCHAR(50) UNIQUE NOT NULL,
    description TEXT NULL,
    is_consumable BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Pre-populate equipment types
INSERT INTO equipment_types (type_name, description) VALUES
('TV + Stand', 'Television with stand'),
('Projector', 'Video projector'),
('PA System', 'Public Address system'),
('Microphone', 'Wireless or wired microphone'),
('Type-C to HDMI', 'Type-C to HDMI converter'),
('VGA to HDMI', 'VGA to HDMI converter'),
('Power Extension', 'Power extension cord'),
('Special Accessory', 'Other special accessories');

-- Table: Equipment (inventory of all equipment)
CREATE TABLE equipment (
    equipment_id INT AUTO_INCREMENT PRIMARY KEY,
    type_id INT NOT NULL,
    serial_number VARCHAR(100) UNIQUE NULL,
    model VARCHAR(100) NULL,
    purchase_date DATE NULL,
    current_condition ENUM('excellent', 'good', 'fair', 'poor', 'broken') DEFAULT 'good',
    is_available BOOLEAN DEFAULT TRUE,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (type_id) REFERENCES equipment_types(type_id) ON DELETE RESTRICT
);

-- Table: Conferences (main conference events)
CREATE TABLE conferences (
    conference_id INT AUTO_INCREMENT PRIMARY KEY,
    conference_name VARCHAR(200) NOT NULL,
    organizer_name VARCHAR(200) NOT NULL,
    contact_email VARCHAR(100) NULL,
    contact_phone VARCHAR(20) NULL,
    expected_attendees INT NULL,
    event_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    created_by INT NOT NULL,
    status ENUM('scheduled', 'in_progress', 'completed', 'cancelled') DEFAULT 'scheduled',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT
);

-- Table: ConferenceRooms (junction table for conferences and rooms - many-to-many)
CREATE TABLE conference_rooms (
    conference_room_id INT AUTO_INCREMENT PRIMARY KEY,
    conference_id INT NOT NULL,
    room_id INT NOT NULL,
    setup_notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_conference_room (conference_id, room_id),
    FOREIGN KEY (conference_id) REFERENCES conferences(conference_id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES meeting_rooms(room_id) ON DELETE RESTRICT
);

-- Table: EquipmentAllocations (equipment assigned to specific conference rooms)
CREATE TABLE equipment_allocations (
    allocation_id INT AUTO_INCREMENT PRIMARY KEY,
    conference_room_id INT NOT NULL,
    equipment_id INT NOT NULL,
    quantity INT DEFAULT 1,
    allocated_by INT NOT NULL,
    allocation_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expected_retrieval_time TIMESTAMP NULL,
    actual_retrieval_time TIMESTAMP NULL,
    condition_before ENUM('excellent', 'good', 'fair', 'poor') NULL,
    condition_after ENUM('excellent', 'good', 'fair', 'poor', 'damaged', 'missing') NULL,
    notes TEXT NULL,
    FOREIGN KEY (conference_room_id) REFERENCES conference_rooms(conference_room_id) ON DELETE CASCADE,
    FOREIGN KEY (equipment_id) REFERENCES equipment(equipment_id) ON DELETE RESTRICT,
    FOREIGN KEY (allocated_by) REFERENCES users(user_id) ON DELETE RESTRICT
);

-- Table: Tasks (for IT team task assignments)
CREATE TABLE tasks (
    task_id INT AUTO_INCREMENT PRIMARY KEY,
    conference_id INT NOT NULL,
    assigned_to INT NOT NULL,
    task_type ENUM('setup', 'teardown', 'maintenance') NOT NULL,
    description TEXT NULL,
    priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
    status ENUM('pending', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    deadline DATETIME NULL,
    completed_at TIMESTAMP NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (conference_id) REFERENCES conferences(conference_id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_to) REFERENCES users(user_id) ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT
);

-- Table: Notifications (system notifications)
CREATE TABLE notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'warning', 'error', 'success') DEFAULT 'info',
    is_read BOOLEAN DEFAULT FALSE,
    related_entity_type ENUM('conference', 'task', 'equipment') NULL,
    related_entity_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Table: AuditLog (for tracking all user actions)
CREATE TABLE audit_log (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action_type VARCHAR(50) NOT NULL,
    entity_type VARCHAR(50) NOT NULL,
    entity_id INT NULL,
    description TEXT NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
);

-- Table: Reports (store generated reports metadata)
CREATE TABLE reports (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    report_type ENUM('weekly_usage', 'monthly_usage', 'damage_report', 'trend_analysis') NOT NULL,
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    generated_by INT NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_format ENUM('pdf', 'excel') NOT NULL,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (generated_by) REFERENCES users(user_id) ON DELETE RESTRICT
);

-- Indexes for better performance
CREATE INDEX idx_conferences_date ON conferences(event_date);
CREATE INDEX idx_conferences_status ON conferences(status);
CREATE INDEX idx_equipment_available ON equipment(is_available);
CREATE INDEX idx_equipment_type ON equipment(type_id);
CREATE INDEX idx_allocations_conference ON equipment_allocations(conference_room_id);
CREATE INDEX idx_allocations_equipment ON equipment_allocations(equipment_id);
CREATE INDEX idx_tasks_assigned ON tasks(assigned_to);
CREATE INDEX idx_tasks_status ON tasks(status);
CREATE INDEX idx_notifications_user ON notifications(user_id);
CREATE INDEX idx_audit_log_user ON audit_log(user_id);
CREATE INDEX idx_audit_log_entity ON audit_log(entity_type, entity_id);