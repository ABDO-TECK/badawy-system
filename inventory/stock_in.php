<?php
/**
 * Stock In Page
 * 
 * Add incoming stock to products.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();
requireAdmin();

$db = getDB();
$pageTitle = trans('stock_in');

// Get pre-selected product if provided
$selectedProductId = (int) get('product_id', 0);

// Get all active products
$stmt = $db->query("SELECT id, name, product_type, quantity FROM products WHERE is_active = 1 ORDER BY name");
$products = $stmt->fetchAll();

$errors = [];
$success = false;

// Handle form submission
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        $productId = (int) post('product_id');
        $quantity = (int) post('quantity');
        $notes = post('notes');

        // Validation
        if (!$productId)
            $errors[] = trans('select_product_error');
        if ($quantity <= 0)
            $errors[] = trans('quantity_positive_error');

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

                $quantityBefore = $product['quantity'];
                $quantityAfter = $quantityBefore + $quantity;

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
                        :product_id, 'in', :quantity,
                        :quantity_before, :quantity_after,
                        'manual', :notes, :created_by
                    )
                ");
                $stmt->execute([
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'quantity_before' => $quantityBefore,
                    'quantity_after' => $quantityAfter,
                    'notes' => $notes ?: 'Stock added manually',
                    'created_by' => getCurrentUserId()
                ]);

                $db->commit();

                setFlashMessage('success', sprintf(trans('stock_added_msg'), $quantity, $product['name'], $quantityAfter));
                redirect('/inventory/stock_in.php');

            } catch (Exception $e) {
                $db->rollBack();
                error_log("Stock In Error: " . $e->getMessage());
                $errors[] = trans('stock_add_failed');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/inventory/history.php'); ?>" class="btn btn-secondary">📊
        <?php echo trans('view_stock_history'); ?></a>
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
        <h3>📥 <?php echo trans('add_incoming_stock'); ?></h3>
    </div>
    <div class="card-body">
        <form method="POST" class="stock-form">
            <?php echo csrfField(); ?>

            <div class="form-row">
                <div class="form-group flex-2">
                    <label for="product_id"><?php echo trans('select_product'); ?> *</label>
                    <select id="product_id" name="product_id" required class="select-search">
                        <option value="">-- <?php echo trans('select_product'); ?> --</option>
                        <?php foreach ($products as $product): ?>
                            <option value="<?php echo $product['id']; ?>" data-stock="<?php echo $product['quantity']; ?>"
                                <?php echo $product['id'] == $selectedProductId ? 'selected' : ''; ?>>
                                <?php echo escape($product['name']); ?>
                                (<?php echo ucfirst($product['product_type']); ?>)
                                - Current: <?php echo number_format($product['quantity']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="quantity"><?php echo trans('quantity_to_add'); ?> *</label>
                    <input type="number" id="quantity" name="quantity" min="1" required placeholder="Enter quantity">
                </div>
            </div>

            <div class="form-group">
                <label for="notes"><?php echo trans('notes'); ?> (<?php echo trans('optional'); ?>)</label>
                <textarea id="notes" name="notes" rows="2"
                    placeholder="e.g. Supplier delivery, Purchase order #123"></textarea>
            </div>

            <div class="stock-preview" id="stock-preview" style="display: none;">
                <div class="preview-item">
                    <span class="preview-label"><?php echo trans('current_stock'); ?>:</span>
                    <span class="preview-value" id="current-stock">0</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label"><?php echo trans('adding'); ?>:</span>
                    <span class="preview-value text-success" id="adding-stock">+0</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label"><?php echo trans('new_stock'); ?>:</span>
                    <span class="preview-value text-primary" id="new-stock">0</span>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success btn-lg">📥 <?php echo trans('add_stock'); ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Quick Stock Entry for Multiple Products -->
<div class="card">
    <div class="card-header">
        <h3>📦 <?php echo trans('current_stock'); ?></h3>
    </div>
    <div class="card-body">
        <table class="table">
            <thead>
                <tr>
                    <th><?php echo trans('product'); ?></th>
                    <th><?php echo trans('type'); ?></th>
                    <th><?php echo trans('current_stock'); ?></th>
                    <th><?php echo trans('action'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $product): ?>
                    <tr class="<?php echo $product['quantity'] == 0 ? 'row-danger' : ''; ?>">
                        <td><?php echo escape($product['name']); ?></td>
                        <td>
                            <span
                                class="badge badge-<?php echo $product['product_type'] === 'gypsum' ? 'primary' : 'info'; ?>">
                                <?php echo ucfirst($product['product_type']); ?>
                            </span>
                        </td>
                        <td>
                            <strong><?php echo number_format($product['quantity']); ?></strong>
                        </td>
                        <td>
                            <button type="button" class="btn btn-sm btn-success quick-add"
                                data-id="<?php echo $product['id']; ?>" data-name="<?php echo escape($product['name']); ?>"
                                data-stock="<?php echo $product['quantity']; ?>">
                                ➕ <?php echo trans('quick_add'); ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    // Update stock preview
    function updatePreview() {
        const productSelect = document.getElementById('product_id');
        const quantityInput = document.getElementById('quantity');
        const preview = document.getElementById('stock-preview');

        const selectedOption = productSelect.options[productSelect.selectedIndex];
        const currentStock = parseInt(selectedOption?.dataset?.stock || 0);
        const addingQty = parseInt(quantityInput.value) || 0;

        if (productSelect.value && addingQty > 0) {
            preview.style.display = 'flex';
            document.getElementById('current-stock').textContent = currentStock.toLocaleString();
            document.getElementById('adding-stock').textContent = '+' + addingQty.toLocaleString();
            document.getElementById('new-stock').textContent = (currentStock + addingQty).toLocaleString();
        } else {
            preview.style.display = 'none';
        }
    }

    document.getElementById('product_id').addEventListener('change', updatePreview);
    document.getElementById('quantity').addEventListener('input', updatePreview);

    // Quick add buttons
    document.querySelectorAll('.quick-add').forEach(btn => {
        btn.addEventListener('click', function () {
            const productId = this.dataset.id;
            document.getElementById('product_id').value = productId;
            document.getElementById('quantity').focus();
            updatePreview();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });

    // Initialize
    updatePreview();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>