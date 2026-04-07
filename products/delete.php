<?php
/**
 * Delete Product
 * 
 * Soft deletes a product (sets is_active to 0).
 */

require_once __DIR__ . '/../config/init.php';

requireAdmin();

$db = getDB();

// Get product ID
$productId = (int) get('id');
if (!$productId) {
    setFlashMessage('error', trans('product_not_found'));
    redirect('/products/list.php');
}

// Check if product exists
$stmt = $db->prepare("SELECT id, name, image_path FROM products WHERE id = :id AND is_active = 1");
$stmt->execute(['id' => $productId]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', trans('product_not_found'));
    redirect('/products/list.php');
}

try {
    // Soft delete (deactivate)
    $stmt = $db->prepare("UPDATE products SET is_active = 0 WHERE id = :id");
    $stmt->execute(['id' => $productId]);

    setFlashMessage('success', trans('product_deleted_success'));

} catch (PDOException $e) {
    error_log("Delete Product Error: " . $e->getMessage());
    setFlashMessage('error', trans('product_update_failed'));
}

redirect('/products/list.php');
