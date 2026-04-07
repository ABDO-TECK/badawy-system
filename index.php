<?php
/**
 * Main Dashboard / Index Page
 * 
 * Displays overview statistics and quick access to common actions.
 */

require_once __DIR__ . '/config/init.php';

// Require login
requireLogin();

$db = getDB();
$pageTitle = trans('dashboard');

// Get statistics
try {
    // Total products
    $stmt = $db->query("SELECT COUNT(*) as count FROM products WHERE is_active = 1");
    $totalProducts = $stmt->fetch()['count'];

    // Low stock products (quantity <= threshold)
    $stmt = $db->query("SELECT COUNT(*) as count FROM products WHERE is_active = 1 AND quantity <= low_stock_threshold");
    $lowStockCount = $stmt->fetch()['count'];

    // Today's sales
    $stmt = $db->prepare("SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total FROM invoices WHERE DATE(created_at) = CURDATE()");
    $stmt->execute();
    $todaySales = $stmt->fetch();

    // This month's sales
    $stmt = $db->prepare("SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total, COALESCE(SUM(total_profit), 0) as profit FROM invoices WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $stmt->execute();
    $monthSales = $stmt->fetch();

    // Recent invoices
    $stmt = $db->query("
        SELECT i.*, u.full_name as created_by_name 
        FROM invoices i 
        LEFT JOIN users u ON i.created_by = u.id 
        ORDER BY i.created_at DESC 
        LIMIT 5
    ");
    $recentInvoices = $stmt->fetchAll();


    // Low stock products list
    $stmt = $db->query("
        SELECT id, name, product_type, quantity, low_stock_threshold 
        FROM products 
        WHERE is_active = 1 AND quantity <= low_stock_threshold 
        ORDER BY quantity ASC 
        LIMIT 5
    ");
    $lowStockProducts = $stmt->fetchAll();

    // Get gypsum and metal counts
    $stmt = $db->query("SELECT product_type, COUNT(*) as count, SUM(quantity) as total_qty FROM products WHERE is_active = 1 GROUP BY product_type");
    $productStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Dashboard Error: " . $e->getMessage());
    $totalProducts = $lowStockCount = 0;
    $todaySales = $monthSales = ['count' => 0, 'total' => 0, 'profit' => 0];
    $recentInvoices = $lowStockProducts = [];
}

include __DIR__ . '/includes/header.php';
?>

<div class="dashboard">
    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card stat-primary">
            <div class="stat-icon">📦</div>
            <div class="stat-content">
                <h3><?php echo number_format($totalProducts); ?></h3>
                <p><?php echo trans('total_products'); ?></p>
            </div>
        </div>

        <div class="stat-card stat-warning">
            <div class="stat-icon">⚠️</div>
            <div class="stat-content">
                <h3><?php echo number_format($lowStockCount); ?></h3>
                <p><?php echo trans('low_stock'); ?></p>
            </div>
        </div>

        <div class="stat-card stat-success">
            <div class="stat-icon">💰</div>
            <div class="stat-content">
                <h3><?php echo formatCurrency($todaySales['total']); ?></h3>
                <p><?php echo trans('daily_sales'); ?> (<?php echo $todaySales['count']; ?>)</p>
            </div>
        </div>

        <div class="stat-card stat-info">
            <div class="stat-icon">📈</div>
            <div class="stat-content">
                <h3><?php echo formatCurrency($monthSales['profit']); ?></h3>
                <p><?php echo trans('monthly_profit'); ?></p>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions">
        <h2><?php echo trans('quick_actions'); ?></h2>
        <div class="action-buttons">
            <a href="<?php echo url('/sales/create_invoice.php'); ?>" class="action-btn action-primary">
                <span class="action-icon">🧾</span>
                <span><?php echo trans('new_invoice'); ?></span>
            </a>
            <a href="<?php echo url('/inventory/stock_in.php'); ?>" class="action-btn action-success">
                <span class="action-icon">📥</span>
                <span><?php echo trans('add_stock'); ?></span>
            </a>
            <a href="<?php echo url('/products/add.php'); ?>" class="action-btn action-info">
                <span class="action-icon">➕</span>
                <span><?php echo trans('add_product'); ?></span>
            </a>
            <a href="<?php echo url('/reports/sales.php'); ?>" class="action-btn action-secondary">
                <span class="action-icon">📊</span>
                <span><?php echo trans('view_reports'); ?></span>
            </a>
        </div>
    </div>

    <div class="dashboard-grid">
        <!-- Recent Invoices -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3><?php echo trans('recent_invoices'); ?></h3>
                <a href="<?php echo url('/sales/invoices.php'); ?>" class="view-all"><?php echo trans('view_all'); ?>
                    →</a>
            </div>
            <div class="card-body">
                <?php if (empty($recentInvoices)): ?>
                    <p class="no-data"><?php echo trans('no_invoices'); ?></p>
                <?php else: ?>
                    <table class="table table-compact">
                        <thead>
                            <tr>
                                <th><?php echo trans('invoice_number'); ?></th>
                                <th><?php echo trans('customer_name'); ?></th>
                                <th><?php echo trans('total'); ?></th>
                                <th><?php echo trans('date'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentInvoices as $invoice): ?>
                                <tr>
                                    <td>
                                        <a href="<?php echo url('/sales/view_invoice.php?id=' . $invoice['id']); ?>">
                                            <?php echo escape($invoice['invoice_number']); ?>
                                        </a>
                                    </td>
                                    <td><?php echo escape($invoice['customer_name'] ?: trans('walk_in')); ?></td>
                                    <td><?php echo formatCurrency($invoice['total_amount']); ?></td>
                                    <td><?php echo formatDate($invoice['created_at'], 'd/m H:i'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Low Stock Alert -->
        <div class="dashboard-card <?php echo $lowStockCount > 0 ? 'card-warning' : ''; ?>">
            <div class="card-header">
                <h3>⚠️ <?php echo trans('low_stock_alert'); ?></h3>
                <a href="<?php echo url('/reports/inventory.php?filter=low'); ?>"
                    class="view-all"><?php echo trans('view_all'); ?> →</a>
            </div>
            <div class="card-body">
                <?php if (empty($lowStockProducts)): ?>
                    <p class="no-data success-text"><?php echo trans('all_stocked'); ?></p>
                <?php else: ?>
                    <table class="table table-compact">
                        <thead>
                            <tr>
                                <th><?php echo trans('product'); ?></th>
                                <th><?php echo trans('type'); ?></th>
                                <th><?php echo trans('stock'); ?></th>
                                <th><?php echo trans('threshold'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lowStockProducts as $product): ?>
                                <tr class="<?php echo $product['quantity'] == 0 ? 'row-danger' : 'row-warning'; ?>">
                                    <td>
                                        <a href="<?php echo url('/products/edit.php?id=' . $product['id']); ?>">
                                            <?php echo escape($product['name']); ?>
                                        </a>
                                    </td>
                                    <td>
                                        <span
                                            class="badge badge-<?php echo $product['product_type'] === 'gypsum' ? 'primary' : 'info'; ?>">
                                            <?php echo trans($product['product_type']); ?>
                                        </span>
                                    </td>
                                    <td class="<?php echo $product['quantity'] == 0 ? 'text-danger' : 'text-warning'; ?>">
                                        <strong><?php echo number_format($product['quantity']); ?></strong>
                                    </td>
                                    <td><?php echo number_format($product['low_stock_threshold']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Monthly Summary -->
    <div class="dashboard-card full-width">
        <div class="card-header">
            <h3>📊 <?php echo trans('this_month_summary'); ?></h3>
        </div>
        <div class="card-body">
            <div class="summary-stats">
                <div class="summary-item">
                    <span class="summary-label"><?php echo trans('total_invoices'); ?></span>
                    <span class="summary-value"><?php echo number_format($monthSales['count']); ?></span>
                </div>
                <div class="summary-item">
                    <span class="summary-label"><?php echo trans('total_revenue'); ?></span>
                    <span class="summary-value"><?php echo formatCurrency($monthSales['total']); ?></span>
                </div>
                <div class="summary-item">
                    <span class="summary-label"><?php echo trans('total_profit'); ?></span>
                    <span class="summary-value text-success"><?php echo formatCurrency($monthSales['profit']); ?></span>
                </div>
                <div class="summary-item">
                    <span class="summary-label"><?php echo trans('avg_invoice_value'); ?></span>
                    <span class="summary-value">
                        <?php echo $monthSales['count'] > 0 ? formatCurrency($monthSales['total'] / $monthSales['count']) : formatCurrency(0); ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>