-- ======================================================
-- KINORU DISPENSARY INFORMATION MANAGEMENT SYSTEM
-- Complete Database Schema
-- For: WAMP / MySQL 5.7+
-- ======================================================

-- Create database (run this separately if needed)
CREATE DATABASE IF NOT EXISTS kinoru_dispensary
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE kinoru_dispensary;

-- ======================================================
-- TABLE 1: users (All system users with roles)
-- ======================================================
CREATE TABLE users (
    user_id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL, -- Will store hashed passwords
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    role ENUM('admin', 'clinical_officer', 'lab_technician', 'pharmacist', 'records_officer', 'nurse', 'facility_incharge', 'scmo') NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    last_login DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by INT,
    INDEX idx_role (role),
    INDEX idx_active (is_active)
);

-- ======================================================
-- TABLE 2: patients
-- ======================================================
CREATE TABLE patients (
    patient_id INT PRIMARY KEY AUTO_INCREMENT,
    unique_number VARCHAR(20) UNIQUE NOT NULL, -- Format: KIN/YYYY/XXXXX
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    date_of_birth DATE,
    gender ENUM('Male', 'Female', 'Other') NOT NULL,
    phone VARCHAR(20),
    alternate_phone VARCHAR(20),
    email VARCHAR(100),
    id_number VARCHAR(20), -- National ID
    county VARCHAR(50),
    sub_county VARCHAR(50),
    location VARCHAR(50),
    village VARCHAR(50),
    next_of_kin_name VARCHAR(100),
    next_of_kin_phone VARCHAR(20),
    emergency_contact VARCHAR(20),
    blood_group ENUM('A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-', 'Unknown') DEFAULT 'Unknown',
    allergies TEXT,
    chronic_conditions TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT,
    INDEX idx_unique_number (unique_number),
    INDEX idx_name (first_name, last_name),
    INDEX idx_phone (phone),
    INDEX idx_gender (gender),
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ======================================================
-- TABLE 3: visits (OPD consultations)
-- ======================================================
CREATE TABLE visits (
    visit_id INT PRIMARY KEY AUTO_INCREMENT,
    visit_number VARCHAR(20) UNIQUE NOT NULL, -- Format: VIS/YYYY/XXXXX
    patient_id INT NOT NULL,
    visit_date DATE NOT NULL,
    visit_time TIME DEFAULT CURRENT_TIME,
    visit_type ENUM('first', 'review', 'emergency', 'follow_up') DEFAULT 'first',
    triage_pulse INT,
    triage_bp_systolic INT,
    triage_bp_diastolic INT,
    triage_temperature DECIMAL(4,1),
    triage_weight DECIMAL(5,2),
    triage_height DECIMAL(5,2),
    triage_bmi DECIMAL(4,1),
    triage_respiratory_rate INT,
    triage_oxygen_saturation INT,
    chief_complaint TEXT,
    history_of_presenting_illness TEXT,
    past_medical_history TEXT,
    drug_allergies TEXT,
    clinical_notes TEXT,
    diagnosis TEXT,
    treatment_plan TEXT,
    status ENUM('pending', 'in_progress', 'awaiting_lab', 'awaiting_pharmacy', 'completed', 'referred') DEFAULT 'pending',
    referred_to VARCHAR(100),
    referral_reason TEXT,
    referral_date DATE,
    follow_up_date DATE,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_visit_number (visit_number),
    INDEX idx_patient (patient_id),
    INDEX idx_visit_date (visit_date),
    INDEX idx_status (status),
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ======================================================
-- TABLE 4: lab_requests
-- ======================================================
CREATE TABLE lab_requests (
    lab_request_id INT PRIMARY KEY AUTO_INCREMENT,
    request_number VARCHAR(20) UNIQUE NOT NULL,
    visit_id INT NOT NULL,
    requested_by INT NOT NULL,
    test_type VARCHAR(100) NOT NULL,
    test_category ENUM('hematology', 'urinalysis', 'stool', 'microbiology', 'chemistry', 'malaria', 'pregnancy', 'covid19', 'other') DEFAULT 'other',
    priority ENUM('routine', 'urgent', 'stat') DEFAULT 'routine',
    clinical_notes TEXT,
    status ENUM('pending', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME,
    completed_by INT,
    result_value TEXT,
    result_notes TEXT,
    reference_range VARCHAR(100),
    interpretation TEXT,
    INDEX idx_request_number (request_number),
    INDEX idx_visit (visit_id),
    INDEX idx_status (status),
    FOREIGN KEY (visit_id) REFERENCES visits(visit_id) ON DELETE CASCADE,
    FOREIGN KEY (requested_by) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (completed_by) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ======================================================
-- TABLE 5: drug_categories
-- ======================================================
CREATE TABLE drug_categories (
    category_id INT PRIMARY KEY AUTO_INCREMENT,
    category_name VARCHAR(50) UNIQUE NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ======================================================
-- TABLE 6: drugs (Pharmacy inventory)
-- ======================================================
CREATE TABLE drugs (
    drug_id INT PRIMARY KEY AUTO_INCREMENT,
    drug_code VARCHAR(20) UNIQUE NOT NULL,
    drug_name VARCHAR(100) NOT NULL,
    generic_name VARCHAR(100),
    category_id INT,
    dosage_form ENUM('tablet', 'capsule', 'syrup', 'injection', 'ointment', 'drops', 'inhaler', 'other') DEFAULT 'tablet',
    strength VARCHAR(50),
    unit VARCHAR(20) DEFAULT 'tablet',
    current_stock INT DEFAULT 0,
    reorder_level INT DEFAULT 50,
    maximum_stock INT DEFAULT 1000,
    unit_cost DECIMAL(10,2),
    selling_price DECIMAL(10,2),
    expiry_date DATE,
    batch_number VARCHAR(50),
    manufacturer VARCHAR(100),
    requires_prescription BOOLEAN DEFAULT TRUE,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_drug_code (drug_code),
    INDEX idx_name (drug_name),
    INDEX idx_expiry (expiry_date),
    INDEX idx_stock (current_stock),
    FOREIGN KEY (category_id) REFERENCES drug_categories(category_id) ON DELETE SET NULL
);

-- ======================================================
-- TABLE 7: prescriptions
-- ======================================================
CREATE TABLE prescriptions (
    prescription_id INT PRIMARY KEY AUTO_INCREMENT,
    prescription_number VARCHAR(20) UNIQUE NOT NULL,
    visit_id INT NOT NULL,
    prescribed_by INT NOT NULL,
    prescribed_date DATE NOT NULL,
    status ENUM('pending', 'dispensed', 'partially_dispensed', 'cancelled') DEFAULT 'pending',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_prescription_number (prescription_number),
    INDEX idx_visit (visit_id),
    INDEX idx_status (status),
    FOREIGN KEY (visit_id) REFERENCES visits(visit_id) ON DELETE CASCADE,
    FOREIGN KEY (prescribed_by) REFERENCES users(user_id) ON DELETE CASCADE
);

-- ======================================================
-- TABLE 8: prescription_items
-- ======================================================
CREATE TABLE prescription_items (
    item_id INT PRIMARY KEY AUTO_INCREMENT,
    prescription_id INT NOT NULL,
    drug_id INT NOT NULL,
    quantity INT NOT NULL,
    dosage_instruction VARCHAR(200) NOT NULL, -- e.g., "1 tablet twice daily after meals"
    duration_days INT,
    times_per_day INT,
    quantity_dispensed INT DEFAULT 0,
    status ENUM('pending', 'dispensed', 'partial', 'cancelled') DEFAULT 'pending',
    INDEX idx_prescription (prescription_id),
    INDEX idx_drug (drug_id),
    FOREIGN KEY (prescription_id) REFERENCES prescriptions(prescription_id) ON DELETE CASCADE,
    FOREIGN KEY (drug_id) REFERENCES drugs(drug_id) ON DELETE CASCADE
);

-- ======================================================
-- TABLE 9: pharmacy_dispenses
-- ======================================================
CREATE TABLE pharmacy_dispenses (
    dispense_id INT PRIMARY KEY AUTO_INCREMENT,
    dispense_number VARCHAR(20) UNIQUE NOT NULL,
    prescription_id INT NOT NULL,
    dispensed_by INT NOT NULL,
    dispensed_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    notes TEXT,
    INDEX idx_dispense_number (dispense_number),
    INDEX idx_prescription (prescription_id),
    FOREIGN KEY (prescription_id) REFERENCES prescriptions(prescription_id) ON DELETE CASCADE,
    FOREIGN KEY (dispensed_by) REFERENCES users(user_id) ON DELETE CASCADE
);

-- ======================================================
-- TABLE 10: dispense_items (track individual items dispensed)
-- ======================================================
CREATE TABLE dispense_items (
    dispense_item_id INT PRIMARY KEY AUTO_INCREMENT,
    dispense_id INT NOT NULL,
    prescription_item_id INT NOT NULL,
    quantity_dispensed INT NOT NULL,
    batch_number VARCHAR(50),
    expiry_date DATE,
    FOREIGN KEY (dispense_id) REFERENCES pharmacy_dispenses(dispense_id) ON DELETE CASCADE,
    FOREIGN KEY (prescription_item_id) REFERENCES prescription_items(item_id) ON DELETE CASCADE
);

-- ======================================================
-- TABLE 11: stock_movements (Inventory tracking)
-- ======================================================
CREATE TABLE stock_movements (
    movement_id INT PRIMARY KEY AUTO_INCREMENT,
    drug_id INT NOT NULL,
    movement_type ENUM('receipt', 'dispense', 'adjustment', 'return', 'expiry_writeoff') NOT NULL,
    quantity INT NOT NULL,
    reference_number VARCHAR(50), -- Links to receipt or dispense number
    notes TEXT,
    movement_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    performed_by INT,
    batch_number VARCHAR(50),
    expiry_date DATE,
    INDEX idx_drug (drug_id),
    INDEX idx_movement_date (movement_date),
    INDEX idx_type (movement_type),
    FOREIGN KEY (drug_id) REFERENCES drugs(drug_id) ON DELETE CASCADE,
    FOREIGN KEY (performed_by) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ======================================================
-- TABLE 12: referrals (External referrals)
-- ======================================================
CREATE TABLE referrals (
    referral_id INT PRIMARY KEY AUTO_INCREMENT,
    referral_number VARCHAR(20) UNIQUE NOT NULL,
    visit_id INT NOT NULL,
    referred_by INT NOT NULL,
    referred_to_facility VARCHAR(150) NOT NULL,
    referral_reason TEXT NOT NULL,
    referral_notes TEXT,
    referral_date DATE NOT NULL,
    referred_department VARCHAR(100),
    referral_status ENUM('pending', 'accepted', 'completed', 'cancelled') DEFAULT 'pending',
    feedback_from_facility TEXT,
    feedback_date DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_referral_number (referral_number),
    INDEX idx_visit (visit_id),
    INDEX idx_status (referral_status),
    FOREIGN KEY (visit_id) REFERENCES visits(visit_id) ON DELETE CASCADE,
    FOREIGN KEY (referred_by) REFERENCES users(user_id) ON DELETE CASCADE
);

-- ======================================================
-- TABLE 13: appointments
-- ======================================================
CREATE TABLE appointments (
    appointment_id INT PRIMARY KEY AUTO_INCREMENT,
    appointment_number VARCHAR(20) UNIQUE NOT NULL,
    patient_id INT NOT NULL,
    scheduled_date DATE NOT NULL,
    scheduled_time TIME NOT NULL,
    appointment_type ENUM('review', 'follow_up', 'lab', 'review_lab', 'specialist') DEFAULT 'review',
    reason TEXT,
    status ENUM('scheduled', 'checked_in', 'completed', 'cancelled', 'no_show') DEFAULT 'scheduled',
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_patient (patient_id),
    INDEX idx_date (scheduled_date),
    INDEX idx_status (status),
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ======================================================
-- TABLE 14: system_logs (Audit trail)
-- ======================================================
CREATE TABLE system_logs (
    log_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_value TEXT,
    new_value TEXT,
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id),
    INDEX idx_action (action),
    INDEX idx_created (created_at),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
);

-- ======================================================
-- TABLE 15: reports (Stored report definitions/queries)
-- ======================================================
CREATE TABLE reports (
    report_id INT PRIMARY KEY AUTO_INCREMENT,
    report_name VARCHAR(100) NOT NULL,
    report_type ENUM('daily', 'weekly', 'monthly', 'quarterly', 'annual', 'custom') NOT NULL,
    report_category ENUM('clinical', 'pharmacy', 'lab', 'financial', 'administrative') NOT NULL,
    sql_query TEXT,
    parameters JSON,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_active BOOLEAN DEFAULT TRUE,
    INDEX idx_type (report_type),
    INDEX idx_category (report_category)
);

-- ======================================================
-- INSERT DEFAULT DATA
-- ======================================================

-- Insert drug categories
INSERT INTO drug_categories (category_name, description) VALUES
('Analgesics', 'Pain relievers and fever reducers'),
('Antibiotics', 'Anti-bacterial medications'),
('Antimalarials', 'Medications for malaria treatment'),
('Antihypertensives', 'Blood pressure medications'),
('Antidiabetics', 'Diabetes medications'),
('Antiretrovirals', 'HIV/AIDS medications'),
('Vaccines', 'Immunization drugs'),
('Vitamins & Supplements', 'Nutritional supplements'),
('Antifungals', 'Fungal infection treatments'),
('Antihistamines', 'Allergy medications');

-- Insert default admin user (password is 'Admin@123' - change after first login)
-- Password hash for 'Admin@123' using SHA2 with salt will be handled in PHP
-- For now, insert placeholder - PHP will hash on first run or you'll create via setup
INSERT INTO users (username, password, full_name, email, phone, role, is_active) VALUES
('admin', '$2y$10$YourHashWillBeReplacedByPHPSetup', 'System Administrator', 'admin@kinoru.go.ke', '0700000000', 'admin', TRUE),
('facility_incharge', '$2y$10$YourHashWillBeReplacedByPHPSetup', 'Dr. James Mwenda', 'incharge@kinoru.go.ke', '0712345678', 'facility_incharge', TRUE),
('scmo', '$2y$10$YourHashWillBeReplacedByPHPSetup', 'Dr. Sarah Kariuki', 'scmo@meru.go.ke', '0723456789', 'scmo', TRUE);

-- Insert sample clinical officer
INSERT INTO users (username, password, full_name, email, phone, role, is_active) VALUES
('co_john', '$2y$10$YourHashWillBeReplacedByPHPSetup', 'John Mutuma', 'john.mutuma@kinoru.go.ke', '0734567890', 'clinical_officer', TRUE),
('nurse_mary', '$2y$10$YourHashWillBeReplacedByPHPSetup', 'Mary Wanjiku', 'mary.wanjiku@kinoru.go.ke', '0745678901', 'nurse', TRUE),
('lab_peter', '$2y$10$YourHashWillBeReplacedByPHPSetup', 'Peter Muthomi', 'peter.muthomi@kinoru.go.ke', '0756789012', 'lab_technician', TRUE),
('pharm_grace', '$2y$10$YourHashWillBeReplacedByPHPSetup', 'Grace Kiende', 'grace.kiende@kinoru.go.ke', '0767890123', 'pharmacist', TRUE),
('records_ann', '$2y$10$YourHashWillBeReplacedByPHPSetup', 'Ann Karimi', 'ann.karimi@kinoru.go.ke', '0778901234', 'records_officer', TRUE);

-- Insert sample reports templates
INSERT INTO reports (report_name, report_type, report_category, sql_query, is_active) VALUES
('Daily Patient Summary', 'daily', 'clinical', 'SELECT COUNT(*) as total_patients, visit_date FROM visits WHERE visit_date = CURDATE() GROUP BY visit_date', TRUE),
('Weekly Disease Surveillance', 'weekly', 'clinical', 'SELECT diagnosis, COUNT(*) as cases FROM visits WHERE visit_date BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND CURDATE() GROUP BY diagnosis ORDER BY cases DESC LIMIT 10', TRUE),
('Monthly Pharmacy Report', 'monthly', 'pharmacy', 'SELECT d.drug_name, SUM(di.quantity_dispensed) as total_dispensed FROM drugs d JOIN prescription_items pi ON d.drug_id = pi.drug_id JOIN prescriptions p ON pi.prescription_id = p.prescription_id WHERE MONTH(p.prescribed_date) = MONTH(CURDATE()) GROUP BY d.drug_id ORDER BY total_dispensed DESC', TRUE),
('Lab Utilization Report', 'monthly', 'lab', 'SELECT test_category, COUNT(*) as total_requests, SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as completed FROM lab_requests WHERE MONTH(requested_at) = MONTH(CURDATE()) GROUP BY test_category', TRUE),
('Stock Alert Report', 'weekly', 'pharmacy', 'SELECT drug_name, current_stock, reorder_level FROM drugs WHERE current_stock <= reorder_level AND is_active = TRUE ORDER BY current_stock ASC', TRUE),
('Referral Summary', 'monthly', 'administrative', 'SELECT referred_to_facility, COUNT(*) as total_referrals, referral_status FROM referrals WHERE MONTH(referral_date) = MONTH(CURDATE()) GROUP BY referred_to_facility, referral_status', TRUE);

-- Create indexes for performance
CREATE INDEX idx_visits_patient_date ON visits(patient_id, visit_date);
CREATE INDEX idx_prescriptions_visit_status ON prescriptions(visit_id, status);
CREATE INDEX idx_lab_requests_visit_status ON lab_requests(visit_id, status);
CREATE INDEX idx_drugs_stock_level ON drugs(current_stock, reorder_level);

-- Create a view for active patient summary
CREATE VIEW active_patients_view AS
SELECT 
    p.patient_id,
    p.unique_number,
    CONCAT(p.first_name, ' ', p.last_name) AS full_name,
    p.phone,
    MAX(v.visit_date) AS last_visit_date,
    COUNT(v.visit_id) AS total_visits
FROM patients p
LEFT JOIN visits v ON p.patient_id = v.patient_id
GROUP BY p.patient_id;

-- Create a view for daily activity summary
CREATE VIEW daily_activity_summary AS
SELECT 
    CURDATE() AS report_date,
    (SELECT COUNT(*) FROM visits WHERE visit_date = CURDATE()) AS total_visits,
    (SELECT COUNT(*) FROM lab_requests WHERE DATE(requested_at) = CURDATE()) AS total_lab_requests,
    (SELECT COUNT(*) FROM prescriptions WHERE DATE(prescribed_date) = CURDATE()) AS total_prescriptions,
    (SELECT COUNT(*) FROM pharmacy_dispenses WHERE DATE(dispensed_date) = CURDATE()) AS total_dispenses,
    (SELECT COUNT(*) FROM referrals WHERE referral_date = CURDATE()) AS total_referrals;

-- ======================================================
-- STORED PROCEDURES
-- ======================================================

DELIMITER //

-- Procedure to generate unique patient number
CREATE PROCEDURE generate_patient_number(OUT new_number VARCHAR(20))
BEGIN
    DECLARE year_part VARCHAR(4);
    DECLARE sequence INT;
    SET year_part = YEAR(CURDATE());
    SELECT IFNULL(MAX(CAST(SUBSTRING_INDEX(unique_number, '/', -1) AS UNSIGNED)), 0) + 1 INTO sequence 
    FROM patients 
    WHERE unique_number LIKE CONCAT('KIN/', year_part, '/%');
    SET new_number = CONCAT('KIN/', year_part, '/', LPAD(sequence, 5, '0'));
END //

-- Procedure to generate unique visit number
CREATE PROCEDURE generate_visit_number(OUT new_number VARCHAR(20))
BEGIN
    DECLARE year_part VARCHAR(4);
    DECLARE sequence INT;
    SET year_part = YEAR(CURDATE());
    SELECT IFNULL(MAX(CAST(SUBSTRING_INDEX(visit_number, '/', -1) AS UNSIGNED)), 0) + 1 INTO sequence 
    FROM visits 
    WHERE visit_number LIKE CONCAT('VIS/', year_part, '/%');
    SET new_number = CONCAT('VIS/', year_part, '/', LPAD(sequence, 5, '0'));
END //

-- Procedure to update drug stock when dispensed
CREATE PROCEDURE update_drug_stock(IN drug_id_param INT, IN quantity_param INT)
BEGIN
    UPDATE drugs 
    SET current_stock = current_stock - quantity_param,
        updated_at = NOW()
    WHERE drug_id = drug_id_param;
    
    -- Log stock movement
    INSERT INTO stock_movements (drug_id, movement_type, quantity, movement_date)
    VALUES (drug_id_param, 'dispense', quantity_param, NOW());
END //

-- Procedure to get patient visit history
CREATE PROCEDURE get_patient_visit_history(IN patient_id_param INT)
BEGIN
    SELECT 
        v.visit_id,
        v.visit_number,
        v.visit_date,
        v.diagnosis,
        v.status,
        u.full_name AS attended_by,
        (SELECT COUNT(*) FROM lab_requests WHERE visit_id = v.visit_id) AS lab_count,
        (SELECT COUNT(*) FROM prescriptions WHERE visit_id = v.visit_id) AS prescription_count
    FROM visits v
    LEFT JOIN users u ON v.created_by = u.user_id
    WHERE v.patient_id = patient_id_param
    ORDER BY v.visit_date DESC;
END //

DELIMITER ;

-- ======================================================
-- TRIGGERS
-- ======================================================

-- Trigger to log stock changes.
DELIMITER //
CREATE TRIGGER after_drug_update
AFTER UPDATE ON drugs
FOR EACH ROW
BEGIN
    IF OLD.current_stock != NEW.current_stock THEN
        INSERT INTO system_logs (action, table_name, record_id, old_value, new_value)
        VALUES ('stock_update', 'drugs', NEW.drug_id, 
                CAST(OLD.current_stock AS CHAR), 
                CAST(NEW.current_stock AS CHAR));
    END IF;
END //
DELIMITER ;

-- ======================================================
-- FINAL OUTPUT MESSAGE
-- ======================================================
SELECT 'DATABASE SETUP COMPLETE!' AS Status;
SELECT 'Kinoru Dispensary Database Created Successfully' AS Message;
SELECT COUNT(*) AS TotalTables FROM information_schema.tables WHERE table_schema = 'kinoru_dispensary';

-- Note: After running this script, you MUST:
-- 1. Update the admin password using PHP password_hash('Admin@123', PASSWORD_DEFAULT)
-- 2. Configure your database connection in the PHP config file
-- 3. Run the PHP setup script to hash all default passwords