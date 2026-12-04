-- =====================================================
-- SALES ANALYSIS SYSTEM DATABASE
-- RetailPulse demo schema
-- =====================================================

CREATE DATABASE IF NOT EXISTS sales_analysis_db;
USE sales_analysis_db;

-- =====================================================
-- 1. USERS TABLE
-- =====================================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(100) NOT NULL,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('Admin','Manager','Sales Clerk') DEFAULT 'Sales Clerk',
    status ENUM('Active','Inactive') DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 2. BRANCHES TABLE
-- =====================================================
CREATE TABLE branches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_name VARCHAR(100) NOT NULL,
    branch_code VARCHAR(50) UNIQUE,
    location VARCHAR(255),
    phone VARCHAR(30),
    email VARCHAR(100),
    status ENUM('Active','Inactive') DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 3. CATEGORIES TABLE
-- =====================================================
CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 4. PRODUCTS TABLE (Sales Reference Only - NOT Inventory)
-- =====================================================
CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_no VARCHAR(50) UNIQUE,
    item_description VARCHAR(255) NOT NULL,
    category_id INT,
    default_price DECIMAL(12,2),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL
);

-- =====================================================
-- 5. SALES TABLE
-- =====================================================
CREATE TABLE sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_no VARCHAR(50) UNIQUE NOT NULL,
    branch_id INT NOT NULL,
    sale_date DATE NOT NULL,
    total_amount DECIMAL(12,2) DEFAULT 0,
    total_quantity INT DEFAULT 0,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(branch_id) REFERENCES branches(id) ON DELETE RESTRICT,
    FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- =====================================================
-- 6. SALES DETAILS TABLE
-- =====================================================
CREATE TABLE sale_details (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sale_id INT NOT NULL,
    product_id INT,
    item_no VARCHAR(50),
    item_description VARCHAR(255) NOT NULL,
    category_id INT,
    quantity INT NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    total DECIMAL(12,2) NOT NULL,
    FOREIGN KEY(sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE SET NULL,
    FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL
);

-- =====================================================
-- 7. SALES TARGETS TABLE
-- =====================================================
CREATE TABLE sales_targets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    target_month DATE NOT NULL,
    target_amount DECIMAL(12,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(branch_id) REFERENCES branches(id) ON DELETE CASCADE
);

-- =====================================================
-- 8. ALERTS TABLE
-- =====================================================
CREATE TABLE alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    alert_type ENUM('Branch Decline','Product Decline','Category Decline','Low Revenue','No Sales'),
    message TEXT,
    reference_id INT,
    status ENUM('Unread','Read') DEFAULT 'Unread',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 9. COMPANY SETTINGS TABLE
-- =====================================================
CREATE TABLE company_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150),
    logo VARCHAR(255),
    currency VARCHAR(10) DEFAULT 'GHS',
    address VARCHAR(255),
    phone VARCHAR(50),
    email VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- =====================================================
-- 10. ACTIVITY LOGS TABLE
-- =====================================================
CREATE TABLE activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(255),
    table_name VARCHAR(100),
    record_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- =====================================================
-- 11. BACKUP HISTORY TABLE
-- =====================================================
CREATE TABLE backup_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255),
    backup_location VARCHAR(255),
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- =====================================================
-- INDEXES FOR FAST REPORTING
-- =====================================================
CREATE INDEX idx_sales_date ON sales(sale_date);
CREATE INDEX idx_sales_branch ON sales(branch_id);
CREATE INDEX idx_sale_details_product ON sale_details(product_id);
CREATE INDEX idx_sale_details_category ON sale_details(category_id);
CREATE INDEX idx_product_item ON products(item_no);
