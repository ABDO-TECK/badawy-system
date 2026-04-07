<?php
/**
 * Edit Product Page
 * 
 * Form to edit existing products.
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

// Get product data
$stmt = $db->prepare("SELECT * FROM products WHERE id = :id AND is_active = 1");
$stmt->execute(['id' => $productId]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', trans('product_not_found'));
    redirect('/products/list.php');
}

$pageTitle = trans('edit_product');
$errors = [];
$formData = $product;

// Load active categories for dropdown
$categories = $db->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC")->fetchAll();

// Handle form submission
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        // Get form data
        $formData = array_merge($product, [
            'category_id' => (int) post('category_id') ?: null,
            'name' => post('name'),
            'description' => post('description'),
            'length' => post('length'),
            'width' => post('width'),
            'thickness' => post('thickness'),
            'metal_type' => post('metal_type'),
            'cost_price' => (float) post('cost_price'),
            'sale_price' => (float) post('sale_price'),
            'low_stock_threshold' => (int) post('low_stock_threshold')
        ]);

        // Validation
        if (empty($formData['name']))
            $errors[] = trans('product_name_required');
        if ($formData['cost_price'] <= 0)
            $errors[] = trans('cost_price_positive');
        if ($formData['sale_price'] <= 0)
            $errors[] = trans('sale_price_positive');

        // Handle image upload
        $imagePath = $product['image_path'];
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $uploadResult = handleFileUpload($_FILES['image'], 'assets/uploads/products/');
            if ($uploadResult['success']) {
                // Delete old image
                if ($product['image_path']) {
                    deleteUploadedFile($product['image_path']);
                }
                $imagePath = $uploadResult['filename'];
            } else {
                $errors[] = trans('image_upload_failed') . $uploadResult['error'];
            }
        }

        // Handle image deletion
        if (isset($_POST['delete_image']) && $_POST['delete_image'] === '1') {
            if ($product['image_path']) {
                deleteUploadedFile($product['image_path']);
            }
            $imagePath = null;
        }

        if (empty($errors)) {
            try {
                $stmt = $db->prepare("
                    UPDATE products SET
                        category_id = :category_id,
                        name = :name,
                        description = :description,
                        image_path = :image_path,
                        length = :length,
                        width = :width,
                        thickness = :thickness,
                        metal_type = :metal_type,
                        cost_price = :cost_price,
                        sale_price = :sale_price,
                        low_stock_threshold = :low_stock_threshold
                    WHERE id = :id
                ");

                $stmt->execute([
                    'id' => $productId,
                    'category_id' => $formData['category_id'],
                    'name' => $formData['name'],
                    'description' => $formData['description'],
                    'image_path' => $imagePath,
                    'length' => $formData['length'] ?: null,
                    'width' => $formData['width'] ?: null,
                    'thickness' => $formData['thickness'] ?: null,
                    'metal_type' => $formData['metal_type'] ?: null,
                    'cost_price' => $formData['cost_price'],
                    'sale_price' => $formData['sale_price'],
                    'low_stock_threshold' => $formData['low_stock_threshold']
                ]);

                setFlashMessage('success', trans('product_updated_success'));
                redirect('/products/list.php');

            } catch (PDOException $e) {
                error_log("Update Product Error: " . $e->getMessage());
                $errors[] = trans('product_update_failed');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/products/list.php'); ?>" class="btn btn-secondary">←
        <?php echo trans('back_to_products'); ?></a>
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
        <h3><?php echo trans('edit_product'); ?>: <?php echo escape($product['name']); ?></h3>
        <span class="badge badge-<?php echo $product['product_type'] === 'gypsum' ? 'primary' : 'info'; ?>">
            <?php echo trans($product['product_type']); ?>
        </span>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data" class="product-form">
            <?php echo csrfField(); ?>

            <!-- Basic Info -->
            <div class="form-row">
                <div class="form-group flex-2">
                    <label for="name"><?php echo trans('name'); ?> *</label>
                    <input type="text" id="name" name="name" required value="<?php echo escape($formData['name']); ?>">
                </div>
                <div class="form-group">
                    <label for="image"><?php echo trans('product_image'); ?></label>
                    <input type="file" id="image" name="image" accept="image/*">
                    <?php if ($product['image_path']): ?>
                        <div class="current-image">
                            <img src="<?php echo url('/' . $product['image_path']); ?>" alt="<?php echo trans('current_image'); ?>"
                                style="max-width: 100px;">
                            <label class="checkbox-label">
                                <input type="checkbox" name="delete_image" value="1">
                                <?php echo trans('delete_image'); ?>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-group">
                <label for="description"><?php echo trans('description'); ?></label>
                <textarea id="description" name="description"
                    rows="3"><?php echo escape($formData['description']); ?></textarea>
            </div>

            <!-- Category -->
            <?php if (!empty($categories)): ?>
            <div class="form-group">
                <label for="category_id"><?php echo trans('category'); ?></label>
                <select id="category_id" name="category_id" class="form-control">
                    <option value=""><?php echo trans('uncategorized'); ?></option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>" <?php echo $formData['category_id'] == $cat['id'] ? 'selected' : ''; ?>>
                            <?php echo escape($cat['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <!-- Dimensions -->
            <?php if ($product['product_type'] === 'gypsum'): ?>
                <h4>📐 <?php echo trans('dimensions'); ?></h4>
                <div class="form-row">
                    <div class="form-group">
                        <label for="length"><?php echo trans('length_cm'); ?> *</label>
                        <input type="number" id="length" name="length" step="0.01" min="0"
                            value="<?php echo escape($formData['length']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="width"><?php echo trans('width_cm'); ?> *</label>
                        <input type="number" id="width" name="width" step="0.01" min="0"
                            value="<?php echo escape($formData['width']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="thickness"><?php echo trans('thickness_mm'); ?> *</label>
                        <input type="number" id="thickness" name="thickness" step="0.01" min="0"
                            value="<?php echo escape($formData['thickness']); ?>">
                    </div>
                </div>
            <?php else: ?>
                <h4>⚙️ <?php echo trans('metal'); ?></h4>
                <div class="form-row">
                    <div class="form-group">
                        <label for="metal_type"><?php echo trans('metal_type'); ?> *</label>
                        <select id="metal_type" name="metal_type">
                            <option value=""><?php echo trans('select_type'); ?></option>
                            <option value="U" <?php echo $formData['metal_type'] === 'U' ? 'selected' : ''; ?>>
                                <?php echo trans('u_section'); ?>
                            </option>
                            <option value="C" <?php echo $formData['metal_type'] === 'C' ? 'selected' : ''; ?>>
                                <?php echo trans('c_section'); ?>
                            </option>
                            <option value="Main" <?php echo $formData['metal_type'] === 'Main' ? 'selected' : ''; ?>>
                                <?php echo trans('main_runner'); ?>
                            </option>
                            <option value="Cross" <?php echo $formData['metal_type'] === 'Cross' ? 'selected' : ''; ?>>
                                <?php echo trans('cross_tee'); ?>
                            </option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="length"><?php echo trans('length_cm'); ?> *</label>
                        <input type="number" id="length" name="length" step="0.01" min="0"
                            value="<?php echo escape($formData['length']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="thickness"><?php echo trans('thickness_mm'); ?></label>
                        <input type="number" id="thickness" name="thickness" step="0.01" min="0"
                            value="<?php echo escape($formData['thickness']); ?>">
                    </div>
                </div>
            <?php endif; ?>

            <!-- Stock & Pricing -->
            <h4>💰 <?php echo trans('stock'); ?></h4>
            <div class="form-row">
                <div class="form-group">
                    <label><?php echo trans('current_stock'); ?></label>
                    <div
                        class="static-value <?php echo $product['quantity'] <= $product['low_stock_threshold'] ? 'text-warning' : ''; ?>">
                        <?php echo number_format($product['quantity']); ?> <?php echo trans('units'); ?>
                        <a href="<?php echo url('/inventory/stock_in.php?product_id=' . $product['id']); ?>"
                            class="btn btn-sm btn-success">
                            <?php echo trans('add_stock'); ?>
                        </a>
                    </div>
                </div>
                <div class="form-group">
                    <label for="low_stock_threshold"><?php echo trans('low_stock_threshold'); ?></label>
                    <input type="number" id="low_stock_threshold" name="low_stock_threshold" min="0"
                        value="<?php echo $formData['low_stock_threshold']; ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="cost_price"><?php echo trans('cost_price'); ?> *</label>
                    <div class="input-group">
                        <input type="number" id="cost_price" name="cost_price" step="0.01" min="0" required
                            value="<?php echo escape($formData['cost_price']); ?>">
                        <span class="input-addon"><?php echo trans('currency'); ?></span>
                    </div>
                </div>
                <div class="form-group">
                    <label for="sale_price"><?php echo trans('sale_price'); ?> *</label>
                    <div class="input-group">
                        <input type="number" id="sale_price" name="sale_price" step="0.01" min="0" required
                            value="<?php echo escape($formData['sale_price']); ?>">
                        <span class="input-addon"><?php echo trans('currency'); ?></span>
                    </div>
                </div>
                <div class="form-group">
                    <label><?php echo trans('profit_margin'); ?></label>
                    <div class="profit-display" id="profit-display">-</div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg">💾 <?php echo trans('save_changes'); ?></button>
                <a href="<?php echo url('/products/list.php'); ?>"
                    class="btn btn-secondary btn-lg"><?php echo trans('cancel'); ?></a>
            </div>
        </form>
    </div>
</div>

<script>
    function updateProfitMargin() {
        const costPrice = parseFloat(document.getElementById('cost_price').value) || 0;
        const salePrice = parseFloat(document.getElementById('sale_price').value) || 0;
        const profitDisplay = document.getElementById('profit-display');

        if (costPrice > 0 && salePrice > 0) {
            const profit = salePrice - costPrice;
            const margin = ((profit / costPrice) * 100).toFixed(1);
            profitDisplay.innerHTML = `${profit.toFixed(2)} <?php echo trans('currency'); ?> (${margin}%)`;
            profitDisplay.className = profit >= 0 ? 'profit-display text-success' : 'profit-display text-danger';
        } else {
            profitDisplay.innerHTML = '-';
        }
    }

    document.getElementById('cost_price').addEventListener('input', updateProfitMargin);
    document.getElementById('sale_price').addEventListener('input', updateProfitMargin);
    updateProfitMargin();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>