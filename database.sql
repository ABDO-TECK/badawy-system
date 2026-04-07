-- =====================================================
-- Inventory & Sales Management System - Database Schema
-- Gypsum Board Warehouse Management
-- =====================================================

-- Create database
CREATE DATABASE IF NOT EXISTS badawy_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE badawy_system;

-- =====================================================
-- USERS TABLE
-- Stores admin and employee accounts
-- =====================================================
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL, -- BCrypt hashed
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'employee') NOT NULL DEFAULT 'employee',
    language VARCHAR(10) NOT NULL DEFAULT 'ar',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_role (role)
) ENGINE=InnoDB;

-- =====================================================
-- CATEGORIES TABLE
-- User-defined product categories
-- =====================================================
CREATE TABLE IF NOT EXISTS categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_name (name)
) ENGINE=InnoDB;

-- =====================================================
-- PRODUCTS TABLE
-- Stores all product types (Gypsum Boards & Metal Sections)
-- =====================================================
CREATE TABLE IF NOT EXISTS products (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_type ENUM('gypsum', 'metal') NOT NULL,
    category_id INT DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,
    image_path VARCHAR(255),
    
    -- Dimensions (for gypsum boards)
    length DECIMAL(10,2) DEFAULT NULL COMMENT 'Length in cm',
    width DECIMAL(10,2) DEFAULT NULL COMMENT 'Width in cm',
    thickness DECIMAL(10,2) DEFAULT NULL COMMENT 'Thickness in mm',
    
    -- Metal section specific fields
    metal_type ENUM('U', 'C', 'Main', 'Cross') DEFAULT NULL,
    
    -- Stock & Pricing
    quantity INT NOT NULL DEFAULT 0,
    cost_price DECIMAL(10,2) NOT NULL COMMENT 'Cost price per unit',
    sale_price DECIMAL(10,2) NOT NULL COMMENT 'Sale price per unit',
    low_stock_threshold INT NOT NULL DEFAULT 10,
    
    -- Metadata
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_product_type (product_type),
    INDEX idx_name (name),
    INDEX idx_quantity (quantity),
    INDEX idx_category (category_id),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- CUSTOMERS TABLE
-- Stores customer details and balance
-- =====================================================
CREATE TABLE IF NOT EXISTS customers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    address TEXT,
    balance DECIMAL(10, 2) DEFAULT 0.00 COMMENT 'Positive: Dept (They owe us), Negative: Credit (We owe them)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_name (name)
) ENGINE=InnoDB;

-- =====================================================
-- INVENTORY_MOVEMENTS TABLE
-- Tracks all stock IN and OUT movements
-- =====================================================
CREATE TABLE IF NOT EXISTS inventory_movements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    movement_type ENUM('in', 'out') NOT NULL,
    quantity INT NOT NULL,
    quantity_before INT NOT NULL,
    quantity_after INT NOT NULL,
    reference_type ENUM('manual', 'sale', 'adjustment', 'return') NOT NULL DEFAULT 'manual',
    reference_id INT DEFAULT NULL COMMENT 'ID of related invoice/adjustment',
    notes TEXT,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_product (product_id),
    INDEX idx_movement_type (movement_type),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB;

-- =====================================================
-- CUSTOMER_PAYMENTS TABLE
-- Tracks payment history
-- =====================================================
CREATE TABLE IF NOT EXISTS customer_payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id INT NOT NULL,
    amount DECIMAL(12, 2) NOT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by INT NOT NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_customer (customer_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB;

-- =====================================================
-- CUSTOMER_TRANSACTIONS TABLE
-- Ledger for all customer debits and credits
-- =====================================================
CREATE TABLE IF NOT EXISTS customer_transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id INT NOT NULL,
    transaction_type ENUM('invoice', 'payment', 'opening_balance', 'adjustment') NOT NULL,
    amount DECIMAL(12, 2) NOT NULL COMMENT 'Negative for Credit (Payment), Positive for Debit (Invoice)',
    balance_after DECIMAL(12, 2) NOT NULL,
    reference_id INT DEFAULT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by INT NOT NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_customer_date (customer_id, created_at)
) ENGINE=InnoDB;

-- =====================================================
-- SUPPLIERS TABLE
-- Stores supplier information
-- =====================================================
CREATE TABLE IF NOT EXISTS suppliers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(30),
    address TEXT,
    balance DECIMAL(12, 2) DEFAULT 0 COMMENT 'Positive = we owe them, Negative = they owe us',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- SUPPLIER_PAYMENTS TABLE
-- Records payments made to suppliers
-- =====================================================
CREATE TABLE IF NOT EXISTS supplier_payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    supplier_id INT NOT NULL,
    amount DECIMAL(12, 2) NOT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by INT NOT NULL,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_supplier (supplier_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB;

-- =====================================================
-- SUPPLIER_TRANSACTIONS TABLE
-- Ledger for all supplier debits and credits
-- =====================================================
CREATE TABLE IF NOT EXISTS supplier_transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    supplier_id INT NOT NULL,
    transaction_type ENUM('purchase', 'payment', 'opening_balance', 'adjustment') NOT NULL,
    amount DECIMAL(12, 2) NOT NULL COMMENT 'Positive for Debit (Purchase), Negative for Credit (Payment)',
    balance_after DECIMAL(12, 2) NOT NULL,
    reference_id INT DEFAULT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by INT NOT NULL,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_supplier_date (supplier_id, created_at)
) ENGINE=InnoDB;

-- =====================================================
-- INVOICES TABLE
-- Stores sales invoices
-- =====================================================
CREATE TABLE IF NOT EXISTS invoices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_number VARCHAR(20) NOT NULL UNIQUE,
    customer_id INT DEFAULT NULL,
    customer_name VARCHAR(150),
    customer_phone VARCHAR(20),
    customer_address TEXT,
    
    -- Totals
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    remaining_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_cost DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'Total cost for profit calculation',
    total_profit DECIMAL(12,2) NOT NULL DEFAULT 0,
    
    -- Payment
    payment_method ENUM('cash', 'credit') NOT NULL DEFAULT 'cash',
    payment_status ENUM('paid', 'pending', 'partial') NOT NULL DEFAULT 'paid',
    
    -- Metadata
    notes TEXT,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (created_by) REFERENCES users(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    INDEX idx_invoice_number (invoice_number),
    INDEX idx_created_at (created_at),
    INDEX idx_created_by (created_by),
    INDEX idx_customer_id (customer_id),
    INDEX idx_payment_method (payment_method)
) ENGINE=InnoDB;

-- =====================================================
-- INVOICE_ITEMS TABLE
-- Stores individual items in each invoice
-- =====================================================
CREATE TABLE IF NOT EXISTS invoice_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_id INT NOT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(150) NOT NULL COMMENT 'Snapshot of product name at time of sale',
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL COMMENT 'Sale price per unit at time of sale',
    cost_price DECIMAL(10,2) NOT NULL COMMENT 'Cost price per unit at time of sale',
    subtotal DECIMAL(12,2) NOT NULL,
    profit DECIMAL(12,2) NOT NULL COMMENT 'Profit for this line item',
    
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id),
    INDEX idx_invoice (invoice_id),
    INDEX idx_product (product_id)
) ENGINE=InnoDB;

-- =====================================================
-- SETTINGS TABLE (Optional - for system configuration)
-- =====================================================
CREATE TABLE IF NOT EXISTS settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(50) NOT NULL UNIQUE,
    setting_value TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- INSERT DEFAULT ADMIN USER
-- Default password: admin123 (BCrypt hashed)
-- =====================================================
INSERT INTO users (username, email, password, full_name, role) VALUES
('admin', 'admin@system.com', '$2y$10$7YT5GmEU9wHj.cADhVsJBOqzwNDNzVRTxmtIKG/o3umwa77A8wism', 'System Administrator', 'admin'),
('employee1', 'employee1@system.com', '$2y$10$8tKjGfLIPXX7pXCJj5E8xeVL8kBhGPBdbqQgV5mMlYcwEQ6zJGAHa', 'Ahmed Hassan', 'employee');

-- =====================================================
-- INSERT DEFAULT SETTINGS
-- =====================================================
INSERT INTO settings (setting_key, setting_value) VALUES
('company_name', 'Badawy Gypsum Warehouse'),
('company_phone', '+20 123 456 7890'),
('company_address', 'Cairo, Egypt'),
('currency', 'EGP'),
('invoice_prefix', 'INV');
