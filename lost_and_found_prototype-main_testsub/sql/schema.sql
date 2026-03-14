    -- Database: lostfound_db

    -- Ensure a clean start by dropping existing tables
    DROP TABLE IF EXISTS items;
    DROP TABLE IF EXISTS users;

    -- Create the Users Table
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin', 'user') NOT NULL DEFAULT 'user'
    );

    -- Create the Items Table (Updated with admin_action_log and reporter_name)
    CREATE TABLE IF NOT EXISTS items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        category VARCHAR(100),

        -- ADDED FIELD: Name of the person who reported the item
        reporter_name VARCHAR(255), 
        
        -- NEW CRITICAL FIELDS: Reporter Contact Info
        phone_number VARCHAR(100) NULL, 
        facebook_link VARCHAR(255) NULL, 
        
        -- NEW FIELD: Who found the LOST item (optional) [FIX]
        found_by_name VARCHAR(255) NULL,

        -- Fields for Lost Items
        location_lost VARCHAR(255),
        date_lost DATE,

        -- Fields for Found Items
        location_found VARCHAR(255),
        date_found DATE,

        photo VARCHAR(255),

        -- Status
        status ENUM('Lost', 'Found', 'Claimed', 'Deleted') DEFAULT 'Lost',

        -- Link to the admin who approved the claim
        claimed_by INT,
        FOREIGN KEY (claimed_by) REFERENCES users(id) ON DELETE SET NULL,

        -- NEW FIELD: Stores JSON string of public claim details (name, ID, proof, etc.)
        claimer_details TEXT NULL, 
        
        -- NEW FIELD: Logs admin actions (Approval/Rejection) for audit trail
        admin_action_log TEXT NULL, 

        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    -- NEW TABLE: Activity Report Metrics
    CREATE TABLE IF NOT EXISTS report_metrics (
        id INT PRIMARY KEY, -- Fixed ID (1) for single row storage
        total_reports_submitted INT NOT NULL DEFAULT 0,
        total_lost_items INT NOT NULL DEFAULT 0,
        total_found_items INT NOT NULL DEFAULT 0,
        reset_date DATE NOT NULL
    );

    -- Initial insertion for the first quarter's tracking
    INSERT INTO report_metrics (id, reset_date)
    VALUES (1, DATE(NOW()))
    ON DUPLICATE KEY UPDATE 
        reset_date = VALUES(reset_date);

    -- Insert sample admin user
    -- Password hash is for 'admin123'
    INSERT IGNORE INTO users (username, password, role) 
    VALUES (
        'admin', 
        '$2y$10$pxA1HWWl31Bh5DZyZcONg.GhiPf3OVotjcf3yRx2l4SFkkDMDbOTy', 
        'admin'
    );
