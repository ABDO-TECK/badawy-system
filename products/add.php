<?php
/**
 * Add Product Page
 * 
 * Form to add new Gypsum Board or Metal Section products.
 */

require_once __DIR__ . '/../config/init.php';

requireAdmin();

$db = getDB();
$pageTitle = trans('add_new_product');

$errors = [];
$formData = [
    'product_type' => 'gypsum',
    'category_id' => '',
    'name' => '',
    'description' => '',
    'length' => '',
    'width' => '',
    'thickness' => '',
    'metal_type' => '',
    'quantity' => 0,
    'cost_price' => '',
    'sale_price' => '',
    'low_stock_threshold' => 10
];

// Load active categories for dropdown
$categories = $db->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC")->fetchAll();

// Handle form submission
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        // Get form data
        $formData = [
            'product_type' => post('product_type'),
            'category_id' => (int) post('category_id') ?: null,
            'name' => post('name'),
            'description' => post('description'),
            'length' => post('length'),
            'width' => post('width'),
            'thickness' => post('thickness'),
            'metal_type' => post('metal_type'),
            'quantity' => (int) post('quantity'),
            'cost_price' => (float) post('cost_price'),
            'sale_price' => (float) post('sale_price'),
            'low_stock_threshold' => (int) post('low_stock_threshold')
        ];
        
        // Validation
        if (empty($formData['name'])) $errors[] = trans('product_name_required');
        if (!in_array($formData['product_type'], ['gypsum', 'metal'])) $errors[] = trans('invalid_product_type');
        if ($formData['cost_price'] <= 0) $errors[] = trans('cost_price_positive');
        if ($formData['sale_price'] <= 0) $errors[] = trans('sale_price_positive');
        if ($formData['sale_price'] < $formData['cost_price']) $errors[] = trans('sale_price_greater_cost');

        // Type specific validation
        if ($formData['product_type'] === 'gypsum') {
            if (empty($formData['length'])) $errors[] = trans('length_required');
            if (empty($formData['width'])) $errors[] = trans('width_required');
            if (empty($formData['thickness'])) $errors[] = trans('thickness_required');
        } else {
            if (empty($formData['metal_type'])) $errors[] = trans('metal_type_required');
            if (empty($formData['length'])) $errors[] = trans('length_required');
        }
        
        // Handle image upload
        $imagePath = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $uploadResult = handleFileUpload($_FILES['image'], 'assets/uploads/products/');
            if ($uploadResult['success']) {
                $imagePath = $uploadResult['filename'];
            } else {
                $errors[] = trans('image_upload_failed') . $uploadResult['error'];
            }
        }
        
        if (empty($errors)) {
            try {
                $stmt = $db->prepare("
                    INSERT INTO products (
                        product_type, category_id, name, description, image_path,
                        length, width, thickness, metal_type,
                        quantity, cost_price, sale_price, low_stock_threshold
                    ) VALUES (
                        :product_type, :category_id, :name, :description, :image_path,
                        :length, :width, :thickness, :metal_type,
                        :quantity, :cost_price, :sale_price, :low_stock_threshold
                    )
                ");
                
                $stmt->execute([
                    'product_type' => $formData['product_type'],
                    'category_id' => $formData['category_id'],
                    'name' => $formData['name'],
                    'description' => $formData['description'],
                    'image_path' => $imagePath,
                    'length' => $formData['length'] ?: null,
                    'width' => $formData['width'] ?: null,
                    'thickness' => $formData['thickness'] ?: null,
                    'metal_type' => $formData['metal_type'] ?: null,
                    'quantity' => $formData['quantity'],
                    'cost_price' => $formData['cost_price'],
                    'sale_price' => $formData['sale_price'],
                    'low_stock_threshold' => $formData['low_stock_threshold']
                ]);
                
                $productId = $db->lastInsertId();
                
                // Log initial stock if quantity > 0
                if ($formData['quantity'] > 0) {
                    $stmt = $db->prepare("
                        INSERT INTO inventory_movements (
                            product_id, movement_type, quantity, 
                            quantity_before, quantity_after, 
                            reference_type, notes, created_by
                        ) VALUES (
                            :product_id, 'in', :quantity, 
                            0, :quantity, 
                            'manual', :initial_note, :created_by
                        )
                    ");
                    $stmt->execute([
                        'product_id' => $productId,
                        'quantity' => $formData['quantity'],
                        'initial_note' => trans('initial_stock_note'),
                        'created_by' => getCurrentUserId()
                    ]);
                }
                
                setFlashMessage('success', trans('product_added_success'));
                redirect('/products/list.php');
                
            } catch (PDOException $e) {
                error_log("Add Product Error: " . $e->getMessage());
                $errors[] = trans('product_add_failed');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/products/list.php'); ?>" class="btn btn-secondary">← <?php echo trans('back_to_products'); ?></a>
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
        <h3><?php echo trans('add_new_product'); ?></h3>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data" class="product-form">
            <?php echo csrfField(); ?>
            
            <!-- Product Type Selection -->
            <div class="form-group">
                <label><?php echo trans('type'); ?> *</label>
                <div class="radio-group">
                    <label class="radio-label">
                        <input type="radio" name="product_type" value="gypsum" 
                               <?php echo $formData['product_type'] === 'gypsum' ? 'checked' : ''; ?>
                               onchange="toggleProductFields()">
                        <span class="radio-icon">🏗️</span>
                        <span><?php echo trans('gypsum'); ?></span>
                    </label>
                    <label class="radio-label">
                        <input type="radio" name="product_type" value="metal" 
                               <?php echo $formData['product_type'] === 'metal' ? 'checked' : ''; ?>
                               onchange="toggleProductFields()">
                        <span class="radio-icon">⚙️</span>
                        <span><?php echo trans('metal'); ?></span>
                    </label>
                </div>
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

            <!-- Basic Info -->
            <div class="form-row">
                <div class="form-group flex-2">
                    <label for="name"><?php echo trans('name'); ?> *</label>
                    <input type="text" id="name" name="name" required
                           value="<?php echo escape($formData['name']); ?>"
                           placeholder="<?php echo trans('name'); ?>">
                </div>
                <div class="form-group">
                    <label for="image"><?php echo trans('product_image'); ?></label>
                    <input type="file" id="image" name="image" accept="image/*">
                </div>
            </div>
            
            <div class="form-group">
                <label for="description"><?php echo trans('description'); ?></label>
                <textarea id="description" name="description" rows="3"
                          placeholder="<?php echo trans('description'); ?>"><?php echo escape($formData['description']); ?></textarea>
            </div>
            
            <!-- Gypsum Board Fields -->
            <div id="gypsum-fields" class="product-type-fields">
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
            </div>
            
            <!-- Metal Section Fields -->
            <div id="metal-fields" class="product-type-fields" style="display: none;">
                <h4>⚙️ <?php echo trans('metal'); ?></h4>
                <div class="form-row">
                    <div class="form-group">
                        <label for="metal_type"><?php echo trans('metal_type'); ?> *</label>
                        <select id="metal_type" name="metal_type">
                            <option value=""><?php echo trans('select_type'); ?></option>
                            <option value="U" <?php echo $formData['metal_type'] === 'U' ? 'selected' : ''; ?>><?php echo trans('u_section'); ?></option>
                            <option value="C" <?php echo $formData['metal_type'] === 'C' ? 'selected' : ''; ?>><?php echo trans('c_section'); ?></option>
                            <option value="Main" <?php echo $formData['metal_type'] === 'Main' ? 'selected' : ''; ?>><?php echo trans('main_runner'); ?></option>
                            <option value="Cross" <?php echo $formData['metal_type'] === 'Cross' ? 'selected' : ''; ?>><?php echo trans('cross_tee'); ?></option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="metal_length"><?php echo trans('length_cm'); ?> *</label>
                        <input type="number" id="metal_length" name="length" step="0.01" min="0"
                               value="<?php echo escape($formData['length']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="metal_thickness"><?php echo trans('thickness_mm'); ?></label>
                        <input type="number" id="metal_thickness" name="thickness" step="0.01" min="0"
                               value="<?php echo escape($formData['thickness']); ?>">
                    </div>
                </div>
            </div>
            
            <!-- Stock & Pricing -->
            <h4>💰 <?php echo trans('stock'); ?></h4>
            <div class="form-row">
                <div class="form-group">
                    <label for="quantity"><?php echo trans('initial_stock'); ?></label>
                    <input type="number" id="quantity" name="quantity" min="0"
                           value="<?php echo $formData['quantity']; ?>">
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
                <button type="submit" class="btn btn-primary btn-lg">➕ <?php echo trans('add_product'); ?></button>
                <a href="<?php echo url('/products/list.php'); ?>" class="btn btn-secondary btn-lg"><?php echo trans('cancel'); ?></a>
            </div>
        </form>
    </div>
</div>

<script>
// Toggle fields based on product type
function toggleProductFields() {
    const productType = document.querySelector('input[name="product_type"]:checked').value;
    const gypsumFields = document.getElementById('gypsum-fields');
    const metalFields = document.getElementById('metal-fields');
    
    if (productType === 'gypsum') {
        gypsumFields.style.display = 'block';
        metalFields.style.display = 'none';
    } else {
        gypsumFields.style.display = 'none';
        metalFields.style.display = 'block';
    }
}

// Calculate profit margin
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
        profitDisplay.className = 'profit-display';
    }
}

document.getElementById('cost_price').addEventListener('input', updateProfitMargin);
document.getElementById('sale_price').addEventListener('input', updateProfitMargin);

// Initialize
toggleProductFields();
updateProfitMargin();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
