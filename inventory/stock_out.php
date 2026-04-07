<?php
/**
 * Stock Out Page
 * 
 * Manually deduct stock from products (for adjustments, damage, etc.)
 */

require_once __DIR__ . '/../config/init.php';

requireAdmin(); // Only admins can manually deduct stock

$db = getDB();
$pageTitle = trans('stock_adjustment');

// Get all active products
$stmt = $db->query("SELECT id, name, product_type, quantity FROM products WHERE is_active = 1 ORDER BY name");
$products = $stmt->fetchAll();

$errors = [];

// Handle form submission
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        $productId = (int) post('product_id');
        $quantity = (int) post('quantity');
        $reason = post('reason');
        $notes = post('notes');

        // Validation
        if (!$productId)
            $errors[] = trans('select_product_error');
        if ($quantity <= 0)
            $errors[] = trans('quantity_positive_error');
        if (empty($reason))
            $errors[] = trans('select_reason_error');

        if (empty($errors)) {
            try {
                $db->beginTransaction();

                // Get current product quantity
                $stmt = $db->prepare("SELECT quantity, name FROM products WHERE id = :id");
                $stmt->execute(['id' => $productId]);
                $product = $stmt->fetch();

                if (!$product) {
                    throw new Exception(trans('product_not_found'));
                }

                if ($product['quantity'] < $quantity) {
                    throw new Exception(sprintf(trans('insufficient_stock_dynamic'), $product['name'], $product['quantity']));
                }

                $quantityBefore = $product['quantity'];
                $quantityAfter = $quantityBefore - $quantity;

                // Update product quantity
                $stmt = $db->prepare("UPDATE products SET quantity = :quantity WHERE id = :id");
                $stmt->execute([
                    'quantity' => $quantityAfter,
                    'id' => $productId
                ]);

                // Log inventory movement
                $stmt = $db->prepare("
                    INSERT INTO inventory_movements (
                        product_id, movement_type, quantity,
                        quantity_before, quantity_after,
                        reference_type, notes, created_by
                    ) VALUES (
                        :product_id, 'out', :quantity,
                        :quantity_before, :quantity_after,
                        'adjustment', :notes, :created_by
                    )
                ");
                $stmt->execute([
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'quantity_before' => $quantityBefore,
                    'quantity_after' => $quantityAfter,
                    'notes' => trans('reason_prefix') . ": {$reason}. " . ($notes ?: ''),
                    'created_by' => getCurrentUserId()
                ]);

                $db->commit();

                setFlashMessage('success', sprintf(trans('stock_removed_msg'), $quantity, $product['name'], $quantityAfter));
                redirect('/inventory/stock_out.php');

            } catch (Exception $e) {
                $db->rollBack();
                $errors[] = $e->getMessage();
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/inventory/history.php'); ?>" class="btn btn-secondary">📊
        <?php echo trans('view_stock_history'); ?></a>
    <a href="<?php echo url('/inventory/stock_in.php'); ?>" class="btn btn-success">📥
        <?php echo trans('add_stock'); ?></a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?php echo escape($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3>📤 <?php echo trans('stock_adjustment'); ?></h3>
    </div>
    <div class="card-body">
        <div class="alert alert-warning">
            <?php echo trans('manual_adjustment_warning'); ?>
        </div>

        <form method="POST" class="stock-form">
            <?php echo csrfField(); ?>

            <div class="form-row">
                <div class="form-group flex-2">
                    <label for="product_id"><?php echo trans('select_product'); ?> *</label>
                    <select id="product_id" name="product_id" required>
                        <option value="">-- <?php echo trans('select_product'); ?> --</option>
                        <?php foreach ($products as $product): ?>
                            <option value="<?php echo $product['id']; ?>" data-stock="<?php echo $product['quantity']; ?>">
                                <?php echo escape($product['name']); ?>
                                - Current: <?php echo number_format($product['quantity']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="quantity"><?php echo trans('quantity_to_remove'); ?> *</label>
                    <input type="number" id="quantity" name="quantity" min="1" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="reason"><?php echo trans('reason'); ?> *</label>
                    <select id="reason" name="reason" required>
                        <option value="">-- <?php echo trans('reason'); ?> --</option>
                        <option value="Damaged"><?php echo trans('damaged'); ?></option>
                        <option value="Lost"><?php echo trans('lost'); ?></option>
                        <option value="Expired"><?php echo trans('expired'); ?></option>
                        <option value="Stock Correction"><?php echo trans('correction'); ?></option>
                        <option value="Returned to Supplier"><?php echo trans('returned_supplier'); ?></option>
                        <option value="Other"><?php echo trans('other'); ?></option>
                    </select>
                </div>
                <div class="form-group flex-2">
                    <label for="notes"><?php echo trans('notes'); ?></label>
                    <input type="text" id="notes" name="notes" placeholder="Additional details...">
                </div>
            </div>

            <div class="stock-preview" id="stock-preview" style="display: none;">
                <div class="preview-item">
                    <span class="preview-label"><?php echo trans('current_stock'); ?>:</span>
                    <span class="preview-value" id="current-stock">0</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label"><?php echo trans('removing'); ?>:</span>
                    <span class="preview-value text-danger" id="removing-stock">-0</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label"><?php echo trans('new_stock'); ?>:</span>
                    <span class="preview-value text-primary" id="new-stock">0</span>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-danger btn-lg"
                    onclick="return confirm('<?php echo trans('confirm_remove_stock'); ?>');">
                    📤 <?php echo trans('remove_stock'); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function updatePreview() {
        const productSelect = document.getElementById('product_id');
        const quantityInput = document.getElementById('quantity');
        const preview = document.getElementById('stock-preview');

        const selectedOption = productSelect.options[productSelect.selectedIndex];
        const currentStock = parseInt(selectedOption?.dataset?.stock || 0);
        const removingQty = parseInt(quantityInput.value) || 0;

        if (productSelect.value && removingQty > 0) {
            preview.style.display = 'flex';
            document.getElementById('current-stock').textContent = currentStock.toLocaleString();
            document.getElementById('removing-stock').textContent = '-' + removingQty.toLocaleString();

            const newStock = currentStock - removingQty;
            const newStockEl = document.getElementById('new-stock');
            newStockEl.textContent = newStock.toLocaleString();
            newStockEl.className = newStock < 0 ? 'preview-value text-danger' : 'preview-value text-primary';

            // Limit quantity input
            quantityInput.max = currentStock;
        } else {
            preview.style.display = 'none';
        }
    }

    document.getElementById('product_id').addEventListener('change', updatePreview);
    document.getElementById('quantity').addEventListener('input', updatePreview);
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>