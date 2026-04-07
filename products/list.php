<?php
/**
 * Product List Page
 *
 * Displays all products with filtering and search capabilities.
 * Admins can also manage product categories directly from this page.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('products');

// ─── Category CRUD (Admin only) ───────────────────────────────────────────────
if (isPost() && isAdmin()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', trans('invalid_request'));
        redirect('/products/list.php');
    }

    $catAction = post('cat_action');

    if ($catAction === 'create') {
        $name        = trim(post('cat_name'));
        $description = trim(post('cat_description'));

        if (empty($name)) {
            setFlashMessage('error', trans('category_name_required'));
        } else {
            try {
                $stmt = $db->prepare("INSERT INTO categories (name, description) VALUES (:name, :description)");
                $stmt->execute(['name' => $name, 'description' => $description]);
                setFlashMessage('success', trans('category_added'));
            } catch (Exception $e) {
                setFlashMessage('error', trans('error_occurred'));
            }
        }
        redirect('/products/list.php?show_categories=1');
    }

    if ($catAction === 'update') {
        $id          = (int) post('cat_id');
        $name        = trim(post('cat_name'));
        $description = trim(post('cat_description'));
        $isActive    = post('cat_is_active', 0) ? 1 : 0;

        if (empty($name)) {
            setFlashMessage('error', trans('category_name_required'));
        } else {
            try {
                $stmt = $db->prepare("UPDATE categories SET name=:name, description=:description, is_active=:is_active WHERE id=:id");
                $stmt->execute(['name' => $name, 'description' => $description, 'is_active' => $isActive, 'id' => $id]);
                setFlashMessage('success', trans('category_updated'));
            } catch (Exception $e) {
                setFlashMessage('error', trans('error_occurred'));
            }
        }
        redirect('/products/list.php?show_categories=1');
    }

    if ($catAction === 'delete') {
        $id = (int) post('cat_id');
        try {
            $db->prepare("UPDATE products SET category_id = NULL WHERE category_id = :id")->execute(['id' => $id]);
            $db->prepare("DELETE FROM categories WHERE id = :id")->execute(['id' => $id]);
            setFlashMessage('success', trans('category_deleted'));
        } catch (Exception $e) {
            setFlashMessage('error', trans('error_occurred'));
        }
        redirect('/products/list.php?show_categories=1');
    }
}

// ─── Load Categories ──────────────────────────────────────────────────────────
$allCategories   = [];   // active only – used by filter dropdown
$managedCategories = []; // all – used by admin management table

try {
    $allCategories = $db->query(
        "SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC"
    )->fetchAll();

    if (isAdmin()) {
        $managedCategories = $db->query("
            SELECT c.*, COUNT(p.id) AS products_count
            FROM categories c
            LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1
            GROUP BY c.id
            ORDER BY c.sort_order ASC, c.name ASC
        ")->fetchAll();
    }
} catch (PDOException $e) {
    // categories table may not exist yet – fail gracefully
    $allCategories     = [];
    $managedCategories = [];
}

// ─── Product Filter Parameters ────────────────────────────────────────────────
$filter         = get('filter', 'all');
$categoryFilter = (int) get('category_id', 0);
$search         = get('search', '');
$page           = max(1, (int) get('page', 1));
$perPage        = 15;
$showCategories = (bool) get('show_categories', 0);

// ─── Build Product Query ──────────────────────────────────────────────────────
$where  = ["p.is_active = 1"];
$params = [];

if ($filter === 'gypsum') {
    $where[] = "p.product_type = 'gypsum'";
} elseif ($filter === 'metal') {
    $where[] = "p.product_type = 'metal'";
} elseif ($filter === 'low_stock') {
    $where[] = "p.quantity <= p.low_stock_threshold";
}

if ($categoryFilter > 0) {
    $where[]              = "p.category_id = :category_id";
    $params['category_id'] = $categoryFilter;
}

if (!empty($search)) {
    $where[]         = "(p.name LIKE :search OR p.description LIKE :search)";
    $params['search'] = "%{$search}%";
}

$whereClause = implode(' AND ', $where);

// Total count
$stmt = $db->prepare("SELECT COUNT(*) as count FROM products p WHERE {$whereClause}");
$stmt->execute($params);
$totalItems = $stmt->fetch()['count'];

$pagination = getPagination($totalItems, $page, $perPage);

// Products with category name
$stmt = $db->prepare("
    SELECT p.*, c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE {$whereClause}
    ORDER BY p.name ASC
    LIMIT :limit OFFSET :offset
");

foreach ($params as $key => $value) {
    $stmt->bindValue(":{$key}", $value);
}
$stmt->bindValue(':limit',  $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pagination['offset'],   PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<!-- ─── Page Actions ─────────────────────────────────────────────────────── -->
<div class="page-actions">
    <?php if (isAdmin()): ?>
        <a href="<?php echo url('/products/add.php'); ?>" class="btn btn-primary">
            ➕ <?php echo trans('add_product'); ?>
        </a>
        <button type="button"
            class="btn btn-secondary"
            onclick="toggleCategoriesPanel()">
            🏷️ <?php echo trans('manage_categories'); ?>
            <?php if (!empty($managedCategories)): ?>
                <span class="badge badge-info"><?php echo count($managedCategories); ?></span>
            <?php endif; ?>
        </button>
    <?php endif; ?>
</div>

<?php if (isAdmin()): ?>
<!-- ─── Categories Management Panel ────────────────────────────────────────── -->
<div id="categoriesPanel" class="card" style="<?php echo $showCategories ? '' : 'display:none;'; ?>">
    <div class="card-header" style="display:flex; align-items:center; justify-content:space-between;">
        <h3>🏷️ <?php echo trans('manage_categories'); ?>
            <span class="badge badge-info"><?php echo count($managedCategories); ?></span>
        </h3>
        <button type="button" class="btn btn-sm btn-primary" onclick="showModal('addCategoryModal')">
            ➕ <?php echo trans('add_category'); ?>
        </button>
    </div>
    <div class="card-body">
        <?php if (empty($managedCategories)): ?>
            <p class="no-data"><?php echo trans('no_categories'); ?></p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th><?php echo trans('id_col'); ?></th>
                        <th><?php echo trans('category_name'); ?></th>
                        <th><?php echo trans('description'); ?></th>
                        <th><?php echo trans('products'); ?></th>
                        <th><?php echo trans('status'); ?></th>
                        <th><?php echo trans('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($managedCategories as $cat): ?>
                        <tr>
                            <td><?php echo $cat['id']; ?></td>
                            <td><strong><?php echo escape($cat['name']); ?></strong></td>
                            <td class="notes-cell" title="<?php echo escape($cat['description']); ?>">
                                <?php echo escape(mb_substr($cat['description'] ?? '', 0, 50)); ?>
                                <?php echo mb_strlen($cat['description'] ?? '') > 50 ? '…' : ''; ?>
                            </td>
                            <td><span class="badge badge-info"><?php echo $cat['products_count']; ?></span></td>
                            <td>
                                <span class="badge badge-<?php echo $cat['is_active'] ? 'success' : 'danger'; ?>">
                                    <?php echo $cat['is_active'] ? trans('active') : trans('inactive'); ?>
                                </span>
                            </td>
                            <td class="actions">
                                <button type="button" class="btn btn-sm btn-secondary"
                                    onclick="editCategory(<?php echo htmlspecialchars(json_encode($cat)); ?>)">
                                    ✏️ <?php echo trans('edit'); ?>
                                </button>
                                <form method="POST" style="display:inline;"
                                    onsubmit="return confirm('<?php echo trans('confirm_delete_category'); ?>');">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="cat_action" value="delete">
                                    <input type="hidden" name="cat_id"     value="<?php echo $cat['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">
                                        🗑️ <?php echo trans('delete'); ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Add Category Modal -->
<div id="addCategoryModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>➕ <?php echo trans('add_category'); ?></h3>
            <button type="button" class="modal-close" onclick="hideModal('addCategoryModal')">&times;</button>
        </div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="cat_action" value="create">
            <div class="modal-body">
                <div class="form-group">
                    <label for="add_cat_name"><?php echo trans('category_name'); ?> *</label>
                    <input type="text" id="add_cat_name" name="cat_name" required autofocus>
                </div>
                <div class="form-group">
                    <label for="add_cat_desc"><?php echo trans('description'); ?> (<?php echo trans('optional'); ?>)</label>
                    <textarea id="add_cat_desc" name="cat_description" rows="3" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="hideModal('addCategoryModal')">
                    <?php echo trans('cancel'); ?>
                </button>
                <button type="submit" class="btn btn-primary"><?php echo trans('save'); ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Category Modal -->
<div id="editCategoryModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>✏️ <?php echo trans('edit_category'); ?></h3>
            <button type="button" class="modal-close" onclick="hideModal('editCategoryModal')">&times;</button>
        </div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="cat_action" value="update">
            <input type="hidden" name="cat_id"     id="edit_cat_id">
            <div class="modal-body">
                <div class="form-group">
                    <label for="edit_cat_name"><?php echo trans('category_name'); ?> *</label>
                    <input type="text" id="edit_cat_name" name="cat_name" required>
                </div>
                <div class="form-group">
                    <label for="edit_cat_desc"><?php echo trans('description'); ?> (<?php echo trans('optional'); ?>)</label>
                    <textarea id="edit_cat_desc" name="cat_description" rows="3" class="form-control"></textarea>
                </div>
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="cat_is_active" id="edit_cat_active" value="1">
                        <?php echo trans('active'); ?>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="hideModal('editCategoryModal')">
                    <?php echo trans('cancel'); ?>
                </button>
                <button type="submit" class="btn btn-primary"><?php echo trans('save_changes'); ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ─── Filters ──────────────────────────────────────────────────────────── -->
<div class="card">
    <div class="card-body">
        <form method="GET" class="filter-form">
            <div class="filter-group">
                <label><?php echo trans('type'); ?>:</label>
                <div class="btn-group">
                    <a href="?filter=all&category_id=<?php echo $categoryFilter; ?>&search=<?php echo urlencode($search); ?>"
                        class="btn btn-sm <?php echo $filter === 'all'       ? 'btn-primary'   : 'btn-secondary'; ?>">
                        <?php echo trans('view_all'); ?>
                    </a>
                    <a href="?filter=gypsum&category_id=<?php echo $categoryFilter; ?>&search=<?php echo urlencode($search); ?>"
                        class="btn btn-sm <?php echo $filter === 'gypsum'    ? 'btn-primary'   : 'btn-secondary'; ?>">
                        <?php echo trans('gypsum'); ?>
                    </a>
                    <a href="?filter=metal&category_id=<?php echo $categoryFilter; ?>&search=<?php echo urlencode($search); ?>"
                        class="btn btn-sm <?php echo $filter === 'metal'     ? 'btn-primary'   : 'btn-secondary'; ?>">
                        <?php echo trans('metal'); ?>
                    </a>
                    <a href="?filter=low_stock&category_id=<?php echo $categoryFilter; ?>&search=<?php echo urlencode($search); ?>"
                        class="btn btn-sm <?php echo $filter === 'low_stock' ? 'btn-warning'   : 'btn-secondary'; ?>">
                        ⚠️ <?php echo trans('low_stock'); ?>
                    </a>
                </div>
            </div>

            <?php if (!empty($allCategories)): ?>
            <div class="filter-group">
                <label><?php echo trans('category'); ?>:</label>
                <select name="category_id" class="form-control" onchange="this.form.submit()">
                    <option value="0"><?php echo trans('view_all'); ?></option>
                    <?php foreach ($allCategories as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>"
                            <?php echo $categoryFilter == $cat['id'] ? 'selected' : ''; ?>>
                            <?php echo escape($cat['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="hidden" name="filter" value="<?php echo escape($filter); ?>">
            </div>
            <?php endif; ?>

            <div class="filter-group search-group">
                <input type="text" name="search"
                    placeholder="<?php echo trans('search_products'); ?>"
                    value="<?php echo escape($search); ?>"
                    class="form-control">
                <?php if (empty($allCategories)): ?>
                    <input type="hidden" name="filter" value="<?php echo escape($filter); ?>">
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">🔍</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Products Grid ────────────────────────────────────────────────────── -->
<div class="products-grid">
    <?php if (empty($products)): ?>
        <div class="no-data-card">
            <p><?php echo trans('no_products_found'); ?></p>
            <?php if (isAdmin()): ?>
                <a href="<?php echo url('/products/add.php'); ?>" class="btn btn-primary">
                    <?php echo trans('add_first_product'); ?>
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php foreach ($products as $product): ?>
            <div class="product-card <?php echo $product['quantity'] <= $product['low_stock_threshold'] ? 'low-stock' : ''; ?>">
                <div class="product-image">
                    <?php if ($product['image_path'] && file_exists(__DIR__ . '/../' . $product['image_path'])): ?>
                        <img src="<?php echo url('/' . $product['image_path']); ?>"
                             alt="<?php echo escape($product['name']); ?>">
                    <?php else: ?>
                        <div class="no-image">
                            <?php echo $product['product_type'] === 'gypsum' ? '🏗️' : '⚙️'; ?>
                        </div>
                    <?php endif; ?>
                    <span class="product-type-badge badge-<?php echo $product['product_type'] === 'gypsum' ? 'primary' : 'info'; ?>">
                        <?php echo trans($product['product_type']); ?>
                    </span>
                </div>

                <div class="product-info">
                    <h3 class="product-name"><?php echo escape($product['name']); ?></h3>

                    <div class="product-specs">
                        <?php if ($product['product_type'] === 'gypsum'): ?>
                            <span><?php echo $product['length']; ?> × <?php echo $product['width']; ?> <?php echo trans('dim_cm'); ?></span>
                            <span><?php echo trans('thickness_mm'); ?>: <?php echo $product['thickness']; ?></span>
                        <?php else: ?>
                            <span><?php echo trans('type'); ?>: <?php echo escape($product['metal_type']); ?></span>
                            <span><?php echo trans('length_cm'); ?>: <?php echo $product['length']; ?></span>
                        <?php endif; ?>
                        <?php if (!empty($product['category_name'])): ?>
                            <span class="badge badge-sm badge-secondary">🏷️ <?php echo escape($product['category_name']); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="product-stock <?php echo $product['quantity'] <= $product['low_stock_threshold'] ? 'text-warning' : ''; ?>">
                        <span class="stock-label"><?php echo trans('stock'); ?>:</span>
                        <span class="stock-value"><?php echo number_format($product['quantity']); ?></span>
                        <?php if ($product['quantity'] <= $product['low_stock_threshold']): ?>
                            <span class="stock-warning">⚠️</span>
                        <?php endif; ?>
                    </div>

                    <div class="product-prices">
                        <div class="price cost">
                            <span class="price-label"><?php echo trans('cost'); ?>:</span>
                            <span class="price-value"><?php echo formatCurrency($product['cost_price']); ?></span>
                        </div>
                        <div class="price sale">
                            <span class="price-label"><?php echo trans('price'); ?>:</span>
                            <span class="price-value"><?php echo formatCurrency($product['sale_price']); ?></span>
                        </div>
                    </div>
                </div>

                <div class="product-actions">
                    <a href="<?php echo url('/inventory/stock_in.php?product_id=' . $product['id']); ?>"
                        class="btn btn-sm btn-success" title="<?php echo trans('add_stock'); ?>">📥</a>
                    <?php if (isAdmin()): ?>
                        <a href="<?php echo url('/products/edit.php?id=' . $product['id']); ?>"
                            class="btn btn-sm btn-secondary" title="<?php echo trans('edit'); ?>">✏️</a>
                        <a href="<?php echo url('/products/delete.php?id=' . $product['id']); ?>"
                            class="btn btn-sm btn-danger" title="<?php echo trans('delete'); ?>"
                            onclick="return confirm('<?php echo trans('confirm_delete_product'); ?>');">🗑️</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- ─── Pagination ───────────────────────────────────────────────────────── -->
<?php echo renderPagination($pagination, url('/products/list.php')); ?>

<script>
function toggleCategoriesPanel() {
    const panel = document.getElementById('categoriesPanel');
    if (!panel) return;
    const visible = panel.style.display !== 'none';
    panel.style.display = visible ? 'none' : 'block';
    if (!visible) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function editCategory(cat) {
    document.getElementById('edit_cat_id').value      = cat.id;
    document.getElementById('edit_cat_name').value    = cat.name;
    document.getElementById('edit_cat_desc').value    = cat.description || '';
    document.getElementById('edit_cat_active').checked = cat.is_active == 1;
    showModal('editCategoryModal');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
