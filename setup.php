<?php
/**
 * Database Setup & Migration Script
 * 
 * Run this script to:
 * 1. Create the database if it doesn't exist
 * 2. Create tables from database.sql
 * 3. Perform schema updates (migrations) for existing installations
 *
 * SECURITY: Access is protected by a setup token.
 * Pass ?token=<SETUP_TOKEN> in the URL to run setup.
 * Change the value below before deployment.
 */

// ── Access Protection ──────────────────────────────────────────────────────
// Localhost is always allowed (XAMPP / local development).
// From any other IP a ?token= parameter is required.
define('SETUP_TOKEN', 'CHANGE_THIS_SECRET_TOKEN_BEFORE_USE');

$clientIp      = $_SERVER['REMOTE_ADDR'] ?? '';
$isLocalhost   = in_array($clientIp, ['127.0.0.1', '::1', 'localhost'], true);
$providedToken = $_GET['token'] ?? '';
$tokenValid    = hash_equals(SETUP_TOKEN, $providedToken);

if (!$isLocalhost && !$tokenValid) {
    http_response_code(403);
    die('<h1>403 Forbidden</h1><p>Setup access denied. Provide a valid <code>?token=</code> parameter.</p>');
}
// ──────────────────────────────────────────────────────────────────────────

// Configuration
define('SYSTEM_INIT', true);
require_once __DIR__ . '/config/database.php';

// Disable time limit for long operations
set_time_limit(0);

echo "<h1>🛠️ System Setup & Database Migration</h1>";
echo "<pre>";

try {
    // 1. Connect to MySQL Server (without selecting DB)
    echo "Connecting to MySQL server...\n";
    $pdo = new PDO("mysql:host=" . DB_HOST, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 2. Create Database
    echo "Creating database '" . DB_NAME . "' if not exists...\n";
    $pdo->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // 3. Select Database
    echo "Selecting database...\n";
    $pdo->exec("USE " . DB_NAME);

    // 4. Run database.sql
    echo "Reading database.sql...\n";
    $sqlFile = __DIR__ . '/database.sql';
    if (!file_exists($sqlFile)) {
        die("Error: database.sql not found!");
    }

    $sql = file_get_contents($sqlFile);

    // Split SQL into individual queries
    // Remove comments
    $lines = explode("\n", $sql);
    $cleanSql = "";
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line && !str_starts_with($line, '--') && !str_starts_with($line, '#')) {
            $cleanSql .= $line . "\n";
        }
    }

    $queries = explode(";", $cleanSql);

    echo "Executing SQL commands...\n";
    foreach ($queries as $query) {
        $query = trim($query);
        if (!empty($query)) {
            try {
                $pdo->exec($query);
            } catch (PDOException $e) {
                // Ignore "Table already exists" or "Duplicate column" errors if they happen
                // But since we use IF NOT EXISTS, CREATE should be fine.
                // INSERT queries might fail if data exists, just log it.
                if (strpos($e->getMessage(), 'during a COMMIT') === false) {
                    echo "  - Note: " . $e->getMessage() . "\n";
                }
            }
        }
    }
    echo "✓ Basic schema applied.\n";

    // 5. Explicit Migrations (For existing databases)
    echo "\nRunning migrations for existing installations...\n";

    // MIGRATION: Add customer_id column to invoices
    if (!columnExists($pdo, 'invoices', 'customer_id')) {
        echo "  - Adding 'customer_id' column to 'invoices' table...\n";
        $pdo->exec("ALTER TABLE invoices ADD COLUMN customer_id INT DEFAULT NULL AFTER invoice_number");
        $pdo->exec("ALTER TABLE invoices ADD CONSTRAINT fk_invoices_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL");
        $pdo->exec("CREATE INDEX idx_customer_id ON invoices(customer_id)");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'customer_id' column already exists.\n";
    }

    // MIGRATION: Add paid_amount and remaining_amount to invoices (Partial Payments)
    if (!columnExists($pdo, 'invoices', 'paid_amount')) {
        echo "  - Adding 'paid_amount' and 'remaining_amount' to 'invoices'...\n";
        $pdo->exec("ALTER TABLE invoices ADD COLUMN paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER total_amount");
        $pdo->exec("ALTER TABLE invoices ADD COLUMN remaining_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER paid_amount");
        echo "    ✓ Applied.\n";
    }

    // MIGRATION: Create customer_payments table (if not exists via db.sql)
    // database.sql execution above handles CREATE IF NOT EXISTS, so this is just a check
    if (!tableExists($pdo, 'customer_payments')) {
        echo "  - Creating 'customer_payments' table...\n";
        $pdo->exec("
            CREATE TABLE customer_payments (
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
            ) ENGINE=InnoDB
        ");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'customer_payments' table already exists.\n";
    }

    // MIGRATION: Create customer_transactions table
    if (!tableExists($pdo, 'customer_transactions')) {
        echo "  - Creating 'customer_transactions' table...\n";
        $pdo->exec("
            CREATE TABLE customer_transactions (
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
            ) ENGINE=InnoDB
        ");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'customer_transactions' table already exists.\n";
    }

    // MIGRATION: Create suppliers table
    if (!tableExists($pdo, 'suppliers')) {
        echo "  - Creating 'suppliers' table...\n";
        $pdo->exec("
            CREATE TABLE suppliers (
                id INT PRIMARY KEY AUTO_INCREMENT,
                name VARCHAR(150) NOT NULL,
                phone VARCHAR(30),
                address TEXT,
                balance DECIMAL(12, 2) DEFAULT 0 COMMENT 'Positive = we owe them, Negative = they owe us',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB
        ");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'suppliers' table already exists.\n";
    }

    // MIGRATION: Create supplier_payments table
    if (!tableExists($pdo, 'supplier_payments')) {
        echo "  - Creating 'supplier_payments' table...\n";
        $pdo->exec("
            CREATE TABLE supplier_payments (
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
            ) ENGINE=InnoDB
        ");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'supplier_payments' table already exists.\n";
    }

    // MIGRATION: Create supplier_transactions table
    if (!tableExists($pdo, 'supplier_transactions')) {
        echo "  - Creating 'supplier_transactions' table...\n";
        $pdo->exec("
            CREATE TABLE supplier_transactions (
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
            ) ENGINE=InnoDB
        ");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'supplier_transactions' table already exists.\n";
    }

    // MIGRATION: Create categories table
    if (!tableExists($pdo, 'categories')) {
        echo "  - Creating 'categories' table...\n";
        $pdo->exec("
            CREATE TABLE categories (
                id INT PRIMARY KEY AUTO_INCREMENT,
                name VARCHAR(100) NOT NULL,
                description TEXT,
                sort_order INT DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_name (name)
            ) ENGINE=InnoDB
        ");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'categories' table already exists.\n";
    }

    // MIGRATION: Drop product_type column (replaced by categories)
    if (columnExists($pdo, 'products', 'product_type')) {
        echo "  - Removing 'product_type' column from 'products' table...\n";
        // Drop index first if it exists
        try { $pdo->exec("ALTER TABLE products DROP INDEX idx_product_type"); } catch (PDOException $e) {}
        $pdo->exec("ALTER TABLE products DROP COLUMN product_type");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'product_type' column already removed.\n";
    }

    // MIGRATION: Drop metal_type column (replaced by categories)
    if (columnExists($pdo, 'products', 'metal_type')) {
        echo "  - Removing 'metal_type' column from 'products' table...\n";
        $pdo->exec("ALTER TABLE products DROP COLUMN metal_type");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'metal_type' column already removed.\n";
    }

    // MIGRATION: Add category_id column to products
    if (!columnExists($pdo, 'products', 'category_id')) {
        echo "  - Adding 'category_id' column to 'products' table...\n";
        $pdo->exec("ALTER TABLE products ADD COLUMN category_id INT DEFAULT NULL AFTER product_type");
        $pdo->exec("ALTER TABLE products ADD INDEX idx_category (category_id)");
        $pdo->exec("ALTER TABLE products ADD CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL");
        echo "    ✓ Applied.\n";
    } else {
        echo "  - 'category_id' column already exists.\n";
    }

    // MIGRATION: Update customers table structure if needed (e.g. if created manually before)
    // (Currently checking just existence of table is enough because CREATE IF NOT EXISTS handled it)

    echo "\n✅ Setup Completed Successfully!\n";
    echo "You can now delete this file or keep it for future updates.\n";
    echo "</pre>";
    echo '<br><a href="index.php">Go to Dashboard</a>';

} catch (PDOException $e) {
    die("❌ Error: " . $e->getMessage());
}

/**
 * Check if a column exists in a table
 */
function columnExists($pdo, $table, $column)
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :dbname AND TABLE_NAME = :table AND COLUMN_NAME = :column");
    $stmt->execute(['dbname' => DB_NAME, 'table' => $table, 'column' => $column]);
    return $stmt->fetchColumn() > 0;
}

/**
 * Check if a table exists
 */
function tableExists($pdo, $table)
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = :dbname AND TABLE_NAME = :table");
    $stmt->execute(['dbname' => DB_NAME, 'table' => $table]);
    return $stmt->fetchColumn() > 0;
}
?>