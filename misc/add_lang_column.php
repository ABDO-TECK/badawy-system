<?php
require_once __DIR__ . '/../config/init.php';

$db = getDB();

try {
    // Check if column exists
    $check = $db->query("SHOW COLUMNS FROM users LIKE 'language'");

    if ($check->rowCount() == 0) {
        // Add column
        $db->exec("ALTER TABLE users ADD COLUMN language VARCHAR(5) DEFAULT 'en' AFTER role");
        echo "Column 'language' added successfully.";
    } else {
        echo "Column 'language' already exists.";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
