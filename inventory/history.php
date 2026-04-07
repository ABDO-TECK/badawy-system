<?php
/**
 * Stock Movement History Page
 * 
 * View all inventory movements (IN/OUT) with filtering.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('stock_history');

// Get filter parameters
$productId = (int) get('product_id', 0);
$type = get('type', 'all'); // all, in, out
$dateFrom = get('date_from', '');
$dateTo = get('date_to', '');
$page = max(1, (int) get('page', 1));
$perPage = 20;

// Build query
$where = ["1=1"];
$params = [];

if ($productId) {
    $where[] = "m.product_id = :product_id";
    $params['product_id'] = $productId;
}

if ($type === 'in' || $type === 'out') {
    $where[] = "m.movement_type = :type";
    $params['type'] = $type;
}

if ($dateFrom) {
    $where[] = "DATE(m.created_at) >= :date_from";
    $params['date_from'] = $dateFrom;
}

if ($dateTo) {
    $where[] = "DATE(m.created_at) <= :date_to";
    $params['date_to'] = $dateTo;
}

$whereClause = implode(' AND ', $where);

// Get total count
$stmt = $db->prepare("
    SELECT COUNT(*) as count 
    FROM inventory_movements m 
    WHERE {$whereClause}
");
$stmt->execute($params);
$totalItems = $stmt->fetch()['count'];

$pagination = getPagination($totalItems, $page, $perPage);

// Get movements
$sql = "
    SELECT m.*, p.name as product_name, p.product_type, u.full_name as created_by_name
    FROM inventory_movements m
    JOIN products p ON m.product_id = p.id
    JOIN users u ON m.created_by = u.id
    WHERE {$whereClause}
    ORDER BY m.created_at DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $db->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue(":{$key}", $value);
}
$stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$movements = $stmt->fetchAll();

// Get products for filter dropdown
$products = $db->query("SELECT id, name FROM products WHERE is_active = 1 ORDER BY name")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/inventory/stock_in.php'); ?>" class="btn btn-success">📥
        <?php echo trans('stock_in'); ?></a>
    <?php if (isAdmin()): ?>
        <a href="<?php echo url('/inventory/stock_out.php'); ?>" class="btn btn-warning">📤
            <?php echo trans('stock_out'); ?></a>
    <?php endif; ?>
</div>

<!-- Filters -->
<div class="card">
    <div class="card-body">
        <form method="GET" class="filter-form">
            <div class="filter-group">
                <label><?php echo trans('product'); ?>:</label>
                <select name="product_id" class="form-control">
                    <option value=""><?php echo trans('view_all'); ?></option>
                    <?php foreach ($products as $product): ?>
                        <option value="<?php echo $product['id']; ?>" <?php echo $product['id'] == $productId ? 'selected' : ''; ?>>
                            <?php echo escape($product['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label><?php echo trans('type'); ?>:</label>
                <select name="type" class="form-control">
                    <option value="all" <?php echo $type === 'all' ? 'selected' : ''; ?>><?php echo trans('view_all'); ?>
                    </option>
                    <option value="in" <?php echo $type === 'in' ? 'selected' : ''; ?>>📥 <?php echo trans('stock_in'); ?>
                    </option>
                    <option value="out" <?php echo $type === 'out' ? 'selected' : ''; ?>>📤
                        <?php echo trans('stock_out'); ?></option>
                </select>
            </div>

            <div class="filter-group">
                <label><?php echo trans('date_from'); ?>:</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo escape($dateFrom); ?>">
            </div>

            <div class="filter-group">
                <label><?php echo trans('date_to'); ?>:</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo escape($dateTo); ?>">
            </div>

            <button type="submit" class="btn btn-primary">🔍 <?php echo trans('filter'); ?></button>
            <a href="<?php echo url('/inventory/history.php'); ?>"
                class="btn btn-secondary"><?php echo trans('reset'); ?></a>
        </form>
    </div>
</div>

<!-- Movements Table -->
<div class="card">
    <div class="card-header">
        <h3>📊 <?php echo trans('stock_movement_history'); ?></h3>
        <span class="badge"><?php echo number_format($totalItems); ?> <?php echo trans('records_count'); ?></span>
    </div>
    <div class="card-body">
        <?php if (empty($movements)): ?>
            <p class="no-data"><?php echo trans('no_movements'); ?></p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th><?php echo trans('date'); ?></th>
                        <th><?php echo trans('product'); ?></th>
                        <th><?php echo trans('type'); ?></th>
                        <th><?php echo trans('quantity'); ?></th>
                        <th><?php echo trans('before'); ?></th>
                        <th><?php echo trans('after'); ?></th>
                        <th><?php echo trans('reference'); ?></th>
                        <th><?php echo trans('notes'); ?></th>
                        <th><?php echo trans('by'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($movements as $movement): ?>
                        <tr>
                            <td><?php echo formatDate($movement['created_at']); ?></td>
                            <td>
                                <a href="<?php echo url('/products/edit.php?id=' . $movement['product_id']); ?>">
                                    <?php echo escape($movement['product_name']); ?>
                                </a>
                                <span
                                    class="badge badge-sm badge-<?php echo $movement['product_type'] === 'gypsum' ? 'primary' : 'info'; ?>">
                                    <?php echo ucfirst($movement['product_type']); ?>
                                </span>
                            </td>
                            <td>
                                <span
                                    class="badge badge-<?php echo $movement['movement_type'] === 'in' ? 'success' : 'danger'; ?>">
                                    <?php echo $movement['movement_type'] === 'in' ? '📥 ' . trans('stock_in_badge') : '📤 ' . trans('stock_out_badge'); ?>
                                </span>
                            </td>
                            <td class="<?php echo $movement['movement_type'] === 'in' ? 'text-success' : 'text-danger'; ?>">
                                <strong>
                                    <?php echo $movement['movement_type'] === 'in' ? '+' : '-'; ?>
                                    <?php echo number_format($movement['quantity']); ?>
                                </strong>
                            </td>
                            <td><?php echo number_format($movement['quantity_before']); ?></td>
                            <td><strong><?php echo number_format($movement['quantity_after']); ?></strong></td>
                            <td>
                                <span class="badge badge-secondary">
                                    <?php
                                    $refKey = 'reference_type_' . $movement['reference_type'];
                                    echo trans($refKey);
                                    ?>
                                </span>
                                <?php if ($movement['reference_id'] && $movement['reference_type'] === 'sale'): ?>
                                    <a href="<?php echo url('/sales/view_invoice.php?id=' . $movement['reference_id']); ?>"
                                        class="btn btn-sm btn-link">
                                        <?php echo trans('view_invoice'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td class="notes-cell" title="<?php echo escape($movement['notes']); ?>">
                                <?php echo escape(substr($movement['notes'], 0, 30)); ?>
                                <?php echo strlen($movement['notes']) > 30 ? '...' : ''; ?>
                            </td>
                            <td><?php echo escape($movement['created_by_name']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php echo renderPagination($pagination, url('/inventory/history.php')); ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>