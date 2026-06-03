CREATE DATABASE IF NOT EXISTS srams;
USE srams;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE,
    password VARCHAR(255),
    role ENUM('admin','analyst','viewer') DEFAULT 'viewer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE assets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    asset_type VARCHAR(50),
    owner VARCHAR(100),
    location VARCHAR(200),
    criticality INT CHECK (criticality BETWEEN 1 AND 5)
);

CREATE TABLE threats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    category VARCHAR(50),
    default_likelihood INT
);

CREATE TABLE vulnerabilities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    description TEXT,
    exploit_difficulty INT,
    asset_type_affected VARCHAR(50)
);

CREATE TABLE risk_assessments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    asset_id INT,
    threat_id INT,
    vulnerability_id INT,
    likelihood INT,
    impact INT,
    risk_score INT,
    priority VARCHAR(20),
    assessed_by INT,
    assessed_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE incidents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200),
    description TEXT,
    severity VARCHAR(20),
    status VARCHAR(20) DEFAULT 'open',
    reported_by INT,
    incident_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100),
    table_name VARCHAR(100),
    record_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert default admin user (password = 'admin123')
INSERT INTO users (username, password, role) VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');