<?php
/**
 * Profit Report Page
 * 
 * Profit analysis per invoice, per product, and by date range.
 */

require_once __DIR__ . '/../config/init.php';

requireAdmin(); // Profit reports are admin-only

$db = getDB();
$pageTitle = trans('profit_report');

// Get filter parameters
$reportType = get('type', 'invoices'); // invoices, products, summary
$dateFrom = get('date_from', date('Y-m-01'));
$dateTo = get('date_to', date('Y-m-d'));

// Profit by Invoices
if ($reportType === 'invoices') {
    $stmt = $db->prepare("
        SELECT 
            i.*,
            u.full_name as created_by_name,
            (SELECT COUNT(*) FROM invoice_items WHERE invoice_id = i.id) as item_count
        FROM invoices i
        JOIN users u ON i.created_by = u.id
        WHERE DATE(i.created_at) BETWEEN :date_from AND :date_to
        ORDER BY i.created_at DESC
    ");
    $stmt->execute(['date_from' => $dateFrom, 'date_to' => $dateTo]);
    $reportData = $stmt->fetchAll();
}

// Profit by Products
elseif ($reportType === 'products') {
    $stmt = $db->prepare("
        SELECT 
            ii.product_id,
            ii.product_name,
            p.product_type,
            SUM(ii.quantity) as total_quantity,
            SUM(ii.quantity * ii.cost_price) as total_cost,
            SUM(ii.subtotal) as total_revenue,
            SUM(ii.profit) as total_profit,
            AVG((ii.unit_price - ii.cost_price) / ii.cost_price * 100) as avg_margin
        FROM invoice_items ii
        JOIN products p ON ii.product_id = p.id
        JOIN invoices i ON ii.invoice_id = i.id
        WHERE DATE(i.created_at) BETWEEN :date_from AND :date_to
        GROUP BY ii.product_id, ii.product_name, p.product_type
        ORDER BY total_profit DESC
    ");
    $stmt->execute(['date_from' => $dateFrom, 'date_to' => $dateTo]);
    $reportData = $stmt->fetchAll();
}

// Daily Profit Summary
elseif ($reportType === 'summary') {
    $stmt = $db->prepare("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as invoice_count,
            SUM(total_cost) as total_cost,
            SUM(total_amount) as total_revenue,
            SUM(total_profit) as total_profit
        FROM invoices
        WHERE DATE(created_at) BETWEEN :date_from AND :date_to
        GROUP BY DATE(created_at)
        ORDER BY date DESC
    ");
    $stmt->execute(['date_from' => $dateFrom, 'date_to' => $dateTo]);
    $reportData = $stmt->fetchAll();
}

// Get overall summary
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_invoices,
        COALESCE(SUM(total_cost), 0) as total_cost,
        COALESCE(SUM(total_amount), 0) as total_revenue,
        COALESCE(SUM(total_profit), 0) as total_profit,
        COALESCE(SUM(discount), 0) as total_discount
    FROM invoices
    WHERE DATE(created_at) BETWEEN :date_from AND :date_to
");
$stmt->execute(['date_from' => $dateFrom, 'date_to' => $dateTo]);
$summary = $stmt->fetch();

// Calculate margin
$profitMargin = $summary['total_cost'] > 0
    ? (($summary['total_profit'] / $summary['total_cost']) * 100)
    : 0;

include __DIR__ . '/../includes/header.php';
?>

<!-- Profit Summary Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-content">
            <h3><?php echo formatCurrency($summary['total_cost']); ?></h3>
            <p><?php echo trans('total_cost'); ?></p>
        </div>
    </div>
    <div class="stat-card stat-primary">
        <div class="stat-content">
            <h3><?php echo formatCurrency($summary['total_revenue']); ?></h3>
            <p><?php echo trans('total_revenue'); ?></p>
        </div>
    </div>
    <div class="stat-card stat-success">
        <div class="stat-content">
            <h3><?php echo formatCurrency($summary['total_profit']); ?></h3>
            <p><?php echo trans('total_profit'); ?></p>
        </div>
    </div>
    <div class="stat-card stat-info">
        <div class="stat-content">
            <h3><?php echo number_format($profitMargin, 1); ?>%</h3>
            <p><?php echo trans('profit_margin'); ?></p>
        </div>
    </div>
</div>

<!-- Profit Breakdown Visual -->
<div class="card">
    <div class="card-header">
        <h3>💰 <?php echo trans('profit_breakdown'); ?></h3>
    </div>
    <div class="card-body">
        <div class="profit-breakdown">
            <div class="breakdown-bar">
                <?php
                $total           = (float) ($summary['total_revenue'] ?? 0);
                $costPercent     = $total > 0 ? ((float)($summary['total_cost']     ?? 0) / $total) * 100 : 0;
                $discountPercent = $total > 0 ? ((float)($summary['total_discount'] ?? 0) / $total) * 100 : 0;
                $profitPercent   = 100 - $costPercent - $discountPercent;
                ?>
                <div class="bar-segment cost" style="width: <?php echo max(0, $costPercent); ?>%;">
                    <?php echo trans('cost'); ?> (<?php echo number_format($costPercent, 1); ?>%)
                </div>
                <?php if ($summary['total_discount'] > 0): ?>
                    <div class="bar-segment discount" style="width: <?php echo max(0, $discountPercent); ?>%;">
                        <?php echo trans('discount'); ?>
                    </div>
                <?php endif; ?>
                <div class="bar-segment profit" style="width: <?php echo max(0, $profitPercent); ?>%;">
                    <?php echo trans('profit'); ?> (<?php echo number_format($profitPercent, 1); ?>%)
                </div>
            </div>
            <div class="breakdown-legend">
                <span class="legend-item"><span class="dot cost"></span> <?php echo trans('cost'); ?>:
                    <?php echo formatCurrency($summary['total_cost']); ?></span>
                <?php if ($summary['total_discount'] > 0): ?>
                    <span class="legend-item"><span class="dot discount"></span> <?php echo trans('discount'); ?>:
                        <?php echo formatCurrency($summary['total_discount']); ?></span>
                <?php endif; ?>
                <span class="legend-item"><span class="dot profit"></span> <?php echo trans('profit'); ?>:
                    <?php echo formatCurrency($summary['total_profit']); ?></span>
            </div>
        </div>
    </div>
</div>

<!-- Report Type Tabs & Filters -->
<div class="card">
    <div class="card-body">
        <form method="GET" class="report-filter-form">
            <div class="filter-tabs">
                <button type="submit" name="type" value="invoices"
                    class="filter-tab <?php echo $reportType === 'invoices' ? 'active' : ''; ?>">
                    🧾 <?php echo trans('by_invoice'); ?>
                </button>
                <button type="submit" name="type" value="products"
                    class="filter-tab <?php echo $reportType === 'products' ? 'active' : ''; ?>">
                    📦 <?php echo trans('by_product'); ?>
                </button>
                <button type="submit" name="type" value="summary"
                    class="filter-tab <?php echo $reportType === 'summary' ? 'active' : ''; ?>">
                    📊 <?php echo trans('daily_summary'); ?>
                </button>
            </div>

            <div class="date-filter">
                <div class="filter-group">
                    <label><?php echo trans('date_from'); ?>:</label>
                    <input type="date" name="date_from" value="<?php echo escape($dateFrom); ?>">
                </div>
                <div class="filter-group">
                    <label><?php echo trans('date_to'); ?>:</label>
                    <input type="date" name="date_to" value="<?php echo escape($dateTo); ?>">
                </div>
                <input type="hidden" name="type" value="<?php echo escape($reportType); ?>">
                <button type="submit" class="btn btn-primary"><?php echo trans('apply'); ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Report Data -->
<div class="card">
    <div class="card-header">
        <h3>
            <?php
            switch ($reportType) {
                case 'invoices':
                    echo '🧾 ' . trans('profit_by_invoice');
                    break;
                case 'products':
                    echo '📦 ' . trans('profit_by_product');
                    break;
                case 'summary':
                    echo '📊 ' . trans('daily_profit_summary');
                    break;
            }
            ?>
        </h3>
    </div>
    <div class="card-body">
        <?php if (empty($reportData)): ?>
            <p class="no-data"><?php echo trans('no_data'); ?></p>
        <?php else: ?>

            <?php if ($reportType === 'invoices'): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th><?php echo trans('invoice_number'); ?></th>
                            <th><?php echo trans('date'); ?></th>
                            <th><?php echo trans('customer_name'); ?></th>
                            <th><?php echo trans('items'); ?></th>
                            <th><?php echo trans('cost'); ?></th>
                            <th><?php echo trans('revenue'); ?></th>
                            <th><?php echo trans('profit'); ?></th>
                            <th><?php echo trans('margin'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $row): ?>
                            <?php
                            $margin = $row['total_cost'] > 0
                                ? (($row['total_profit'] / $row['total_cost']) * 100)
                                : 0;
                            ?>
                            <tr>
                                <td>
                                    <a href="<?php echo url('/sales/view_invoice.php?id=' . $row['id']); ?>">
                                        <?php echo escape($row['invoice_number']); ?>
                                    </a>
                                </td>
                                <td><?php echo formatDate($row['created_at'], 'd/m/Y'); ?></td>
                                <td><?php echo escape($row['customer_name'] ?: trans('walk_in_customer')); ?></td>
                                <td><?php echo $row['item_count']; ?></td>
                                <td><?php echo formatCurrency($row['total_cost']); ?></td>
                                <td><strong><?php echo formatCurrency($row['total_amount']); ?></strong></td>
                                <td class="text-success"><strong><?php echo formatCurrency($row['total_profit']); ?></strong></td>
                                <td>
                                    <span
                                        class="badge badge-<?php echo $margin >= 20 ? 'success' : ($margin >= 10 ? 'warning' : 'danger'); ?>">
                                        <?php echo number_format($margin, 1); ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($reportType === 'products'): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th><?php echo trans('product'); ?></th>
                            <th><?php echo trans('type'); ?></th>
                            <th><?php echo trans('qty_sold'); ?></th>
                            <th><?php echo trans('total_cost'); ?></th>
                            <th><?php echo trans('revenue'); ?></th>
                            <th><?php echo trans('profit'); ?></th>
                            <th><?php echo trans('avg_margin'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $row): ?>
                            <tr>
                                <td><strong><?php echo escape($row['product_name']); ?></strong></td>
                                <td>
                                    <span class="badge badge-<?php echo $row['product_type'] === 'gypsum' ? 'primary' : 'info'; ?>">
                                        <?php echo trans($row['product_type']); ?>
                                    </span>
                                </td>
                                <td><?php echo number_format($row['total_quantity']); ?></td>
                                <td><?php echo formatCurrency($row['total_cost']); ?></td>
                                <td><strong><?php echo formatCurrency($row['total_revenue']); ?></strong></td>
                                <td class="text-success"><strong><?php echo formatCurrency($row['total_profit']); ?></strong></td>
                                <td>
                                    <?php $avgMargin = (float) ($row['avg_margin'] ?? 0); ?>
                                    <span
                                        class="badge badge-<?php echo $avgMargin >= 20 ? 'success' : ($avgMargin >= 10 ? 'warning' : 'danger'); ?>">
                                        <?php echo number_format($avgMargin, 1); ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($reportType === 'summary'): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th><?php echo trans('date'); ?></th>
                            <th><?php echo trans('invoices'); ?></th>
                            <th><?php echo trans('total_cost'); ?></th>
                            <th><?php echo trans('revenue'); ?></th>
                            <th><?php echo trans('total_profit'); ?></th>
                            <th><?php echo trans('margin'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $row): ?>
                            <?php
                            $margin = $row['total_cost'] > 0
                                ? (($row['total_profit'] / $row['total_cost']) * 100)
                                : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo formatDate($row['date'], 'l, d M Y'); ?></strong></td>
                                <td><?php echo number_format($row['invoice_count']); ?></td>
                                <td><?php echo formatCurrency($row['total_cost']); ?></td>
                                <td><strong><?php echo formatCurrency($row['total_revenue']); ?></strong></td>
                                <td class="text-success"><strong><?php echo formatCurrency($row['total_profit']); ?></strong></td>
                                <td>
                                    <span
                                        class="badge badge-<?php echo $margin >= 20 ? 'success' : ($margin >= 10 ? 'warning' : 'danger'); ?>">
                                        <?php echo number_format($margin, 1); ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>