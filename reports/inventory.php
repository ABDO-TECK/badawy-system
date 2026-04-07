<?php
/**
 * Inventory Report Page
 * 
 * Current stock levels, low stock alerts, and stock movement history.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('inventory_report');

// Get filter
$filter = get('filter', 'all'); // all, low, out

// Build query
$where = ["is_active = 1"];
if ($filter === 'low') {
    $where[] = "quantity <= low_stock_threshold AND quantity > 0";
} elseif ($filter === 'out') {
    $where[] = "quantity = 0";
}

$whereClause = implode(' AND ', $where);

// Get products
$stmt = $db->query("
    SELECT * FROM products 
    WHERE {$whereClause}
    ORDER BY 
        CASE WHEN quantity = 0 THEN 0 
             WHEN quantity <= low_stock_threshold THEN 1 
             ELSE 2 END,
        name ASC
");
$products = $stmt->fetchAll();

// Get summary statistics
$stmt = $db->query("
    SELECT 
        COUNT(*) as total_products,
        SUM(CASE WHEN quantity = 0 THEN 1 ELSE 0 END) as out_of_stock,
        SUM(CASE WHEN quantity <= low_stock_threshold AND quantity > 0 THEN 1 ELSE 0 END) as low_stock,
        SUM(quantity) as total_units,
        SUM(quantity * cost_price) as total_value
    FROM products 
    WHERE is_active = 1
");
$summary = $stmt->fetch();

// Get stock movement summary for today
$stmt = $db->query("
    SELECT 
        movement_type,
        SUM(quantity) as total
    FROM inventory_movements 
    WHERE DATE(created_at) = CURDATE()
    GROUP BY movement_type
");
$todayMovements = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/inventory/stock_in.php'); ?>" class="btn btn-success">📥
        <?php echo trans('add_stock'); ?></a>
    <a href="<?php echo url('/inventory/history.php'); ?>" class="btn btn-secondary">📊
        <?php echo trans('stock_history'); ?></a>
</div>

<!-- Summary Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon">📦</div>
        <div class="stat-content">
            <h3><?php echo number_format($summary['total_products']); ?></h3>
            <p><?php echo trans('total_products'); ?></p>
        </div>
    </div>
    <div class="stat-card stat-success">
        <div class="stat-icon">📊</div>
        <div class="stat-content">
            <h3><?php echo number_format($summary['total_units'] ?? 0); ?></h3>
            <p><?php echo trans('total_units'); ?></p>
        </div>
    </div>
    <div class="stat-card stat-warning">
        <div class="stat-icon">⚠️</div>
        <div class="stat-content">
            <h3><?php echo number_format($summary['low_stock'] ?? 0); ?></h3>
            <p><?php echo trans('low_stock'); ?></p>
        </div>
    </div>
    <div class="stat-card stat-danger">
        <div class="stat-icon">🚫</div>
        <div class="stat-content">
            <h3><?php echo number_format($summary['out_of_stock'] ?? 0); ?></h3>
            <p><?php echo trans('out_of_stock'); ?></p>
        </div>
    </div>
</div>

<!-- Today's Activity -->
<div class="card">
    <div class="card-header">
        <h3>📅 <?php echo trans('today_activity'); ?></h3>
    </div>
    <div class="card-body">
        <div class="activity-summary">
            <div class="activity-item in">
                <span class="activity-icon">📥</span>
                <span class="activity-value">+<?php echo number_format($todayMovements['in'] ?? 0); ?></span>
                <span class="activity-label"><?php echo trans('items_in'); ?></span>
            </div>
            <div class="activity-item out">
                <span class="activity-icon">📤</span>
                <span class="activity-value">-<?php echo number_format($todayMovements['out'] ?? 0); ?></span>
                <span class="activity-label"><?php echo trans('items_out'); ?></span>
            </div>
            <div class="activity-item value">
                <span class="activity-icon">💰</span>
                <span class="activity-value"><?php echo formatCurrency($summary['total_value']); ?></span>
                <span class="activity-label"><?php echo trans('inventory_value'); ?></span>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card">
    <div class="card-body">
        <div class="filter-tabs">
            <a href="?filter=all" class="filter-tab <?php echo $filter === 'all' ? 'active' : ''; ?>">
                <?php echo trans('all_products'); ?> (<?php echo (int) ($summary['total_products'] ?? 0); ?>)
            </a>
            <a href="?filter=low" class="filter-tab warning <?php echo $filter === 'low' ? 'active' : ''; ?>">
                ⚠️ <?php echo trans('low_stock'); ?> (<?php echo (int) ($summary['low_stock'] ?? 0); ?>)
            </a>
            <a href="?filter=out" class="filter-tab danger <?php echo $filter === 'out' ? 'active' : ''; ?>">
                🚫 <?php echo trans('out_of_stock'); ?> (<?php echo (int) ($summary['out_of_stock'] ?? 0); ?>)
            </a>
        </div>
    </div>
</div>

<!-- Products Table -->
<div class="card">
    <div class="card-header">
        <h3>📋 <?php echo trans('stock_levels'); ?></h3>
    </div>
    <div class="card-body">
        <?php if (empty($products)): ?>
            <p class="no-data success-text">✓ <?php echo trans('no_data'); ?></p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th><?php echo trans('product'); ?></th>
                        <th><?php echo trans('type'); ?></th>
                        <th><?php echo trans('current_stock'); ?></th>
                        <th><?php echo trans('threshold'); ?></th>
                        <th><?php echo trans('status'); ?></th>
                        <th><?php echo trans('stock_value'); ?></th>
                        <th><?php echo trans('action'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                        <?php
                        $status = 'normal';
                        $statusText = trans('in_stock');
                        $statusClass = 'success';

                        if ($product['quantity'] == 0) {
                            $status = 'out';
                            $statusText = trans('out_of_stock');
                            $statusClass = 'danger';
                        } elseif ($product['quantity'] <= $product['low_stock_threshold']) {
                            $status = 'low';
                            $statusText = trans('low_stock');
                            $statusClass = 'warning';
                        } else {
                            $statusText = trans('in_stock');
                        }

                        $stockValue = $product['quantity'] * $product['cost_price'];
                        ?>
                        <tr class="row-<?php echo $statusClass; ?>">
                            <td>
                                <strong><?php echo escape($product['name']); ?></strong>
                            </td>
                            <td>
                                <span
                                    class="badge badge-<?php echo $product['product_type'] === 'gypsum' ? 'primary' : 'info'; ?>">
                                    <?php echo ucfirst($product['product_type']); ?>
                                </span>
                            </td>
                            <td class="text-<?php echo $statusClass; ?>">
                                <strong><?php echo number_format($product['quantity']); ?></strong>
                            </td>
                            <td><?php echo number_format($product['low_stock_threshold']); ?></td>
                            <td>
                                <span class="badge badge-<?php echo $statusClass; ?>">
                                    <?php echo $statusText; ?>
                                </span>
                            </td>
                            <td><?php echo formatCurrency($stockValue); ?></td>
                            <td>
                                <a href="<?php echo url('/inventory/stock_in.php?product_id=' . $product['id']); ?>"
                                    class="btn btn-sm btn-success">📥 <?php echo trans('add'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>