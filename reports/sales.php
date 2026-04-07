<?php
/**
 * Sales Report Page
 * 
 * Daily, monthly, by product, and by employee sales reports.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('sales_report');

// Get filter parameters
$reportType = get('type', 'daily'); // daily, monthly, product, employee
$dateFrom = get('date_from', date('Y-m-01'));
$dateTo = get('date_to', date('Y-m-d'));

// Daily Sales Report
if ($reportType === 'daily') {
    $stmt = $db->prepare("
        SELECT 
            DATE(created_at) as sale_date,
            COUNT(*) as invoice_count,
            SUM(total_amount) as total_revenue,
            SUM(total_profit) as total_profit,
            SUM(total_cost) as total_cost
        FROM invoices
        WHERE DATE(created_at) BETWEEN :date_from AND :date_to
        GROUP BY DATE(created_at)
        ORDER BY sale_date DESC
    ");
    $stmt->execute(['date_from' => $dateFrom, 'date_to' => $dateTo]);
    $reportData = $stmt->fetchAll();
}

// Monthly Sales Report
elseif ($reportType === 'monthly') {
    $stmt = $db->query("
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            DATE_FORMAT(created_at, '%M %Y') as month_name,
            COUNT(*) as invoice_count,
            SUM(total_amount) as total_revenue,
            SUM(total_profit) as total_profit
        FROM invoices
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month DESC
        LIMIT 12
    ");
    $reportData = $stmt->fetchAll();
}

// Sales by Product
elseif ($reportType === 'product') {
    $stmt = $db->prepare("
        SELECT 
            ii.product_id,
            ii.product_name,
            p.product_type,
            SUM(ii.quantity) as total_quantity,
            SUM(ii.subtotal) as total_revenue,
            SUM(ii.profit) as total_profit,
            COUNT(DISTINCT ii.invoice_id) as invoice_count
        FROM invoice_items ii
        JOIN products p ON ii.product_id = p.id
        JOIN invoices i ON ii.invoice_id = i.id
        WHERE DATE(i.created_at) BETWEEN :date_from AND :date_to
        GROUP BY ii.product_id, ii.product_name, p.product_type
        ORDER BY total_revenue DESC
    ");
    $stmt->execute(['date_from' => $dateFrom, 'date_to' => $dateTo]);
    $reportData = $stmt->fetchAll();
}

// Sales by Employee
elseif ($reportType === 'employee') {
    $stmt = $db->prepare("
        SELECT 
            u.id as user_id,
            u.full_name,
            COUNT(*) as invoice_count,
            SUM(i.total_amount) as total_revenue,
            SUM(i.total_profit) as total_profit,
            AVG(i.total_amount) as avg_invoice
        FROM invoices i
        JOIN users u ON i.created_by = u.id
        WHERE DATE(i.created_at) BETWEEN :date_from AND :date_to
        GROUP BY u.id, u.full_name
        ORDER BY total_revenue DESC
    ");
    $stmt->execute(['date_from' => $dateFrom, 'date_to' => $dateTo]);
    $reportData = $stmt->fetchAll();
}

// Get overall summary
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_invoices,
        COALESCE(SUM(total_amount), 0) as total_revenue,
        COALESCE(SUM(total_profit), 0) as total_profit,
        COALESCE(AVG(total_amount), 0) as avg_invoice
    FROM invoices
    WHERE DATE(created_at) BETWEEN :date_from AND :date_to
");
$stmt->execute(['date_from' => $dateFrom, 'date_to' => $dateTo]);
$summary = $stmt->fetch();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/sales/create_invoice.php'); ?>" class="btn btn-primary">🧾
        <?php echo trans('new_invoice'); ?></a>
</div>

<!-- Summary Stats -->
<div class="stats-grid">
    <div class="stat-card stat-primary">
        <div class="stat-content">
            <h3><?php echo number_format($summary['total_invoices']); ?></h3>
            <p><?php echo trans('total_invoices'); ?></p>
        </div>
    </div>
    <div class="stat-card stat-success">
        <div class="stat-content">
            <h3><?php echo formatCurrency($summary['total_revenue']); ?></h3>
            <p><?php echo trans('total_revenue'); ?></p>
        </div>
    </div>
    <div class="stat-card stat-info">
        <div class="stat-content">
            <h3><?php echo formatCurrency($summary['total_profit']); ?></h3>
            <p><?php echo trans('total_profit'); ?></p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-content">
            <h3><?php echo formatCurrency($summary['avg_invoice']); ?></h3>
            <p><?php echo trans('avg_invoice'); ?></p>
        </div>
    </div>
</div>

<!-- Report Type Tabs & Filters -->
<div class="card">
    <div class="card-body">
        <form method="GET" class="report-filter-form">
            <div class="filter-tabs">
                <button type="submit" name="type" value="daily"
                    class="filter-tab <?php echo $reportType === 'daily' ? 'active' : ''; ?>">
                    📅 <?php echo trans('daily'); ?>
                </button>
                <button type="submit" name="type" value="monthly"
                    class="filter-tab <?php echo $reportType === 'monthly' ? 'active' : ''; ?>">
                    📆 <?php echo trans('monthly'); ?>
                </button>
                <button type="submit" name="type" value="product"
                    class="filter-tab <?php echo $reportType === 'product' ? 'active' : ''; ?>">
                    📦 <?php echo trans('by_product'); ?>
                </button>
                <button type="submit" name="type" value="employee"
                    class="filter-tab <?php echo $reportType === 'employee' ? 'active' : ''; ?>">
                    👥 <?php echo trans('by_employee'); ?>
                </button>
            </div>

            <?php if ($reportType !== 'monthly'): ?>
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
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Report Data -->
<div class="card">
    <div class="card-header">
        <h3>
            <?php
            switch ($reportType) {
                case 'daily':
                    echo '📅 ' . trans('daily_sales_report');
                    break;
                case 'monthly':
                    echo '📆 ' . trans('monthly_sales_report');
                    break;
                case 'product':
                    echo '📦 ' . trans('sales_by_product');
                    break;
                case 'employee':
                    echo '👥 ' . trans('sales_by_employee');
                    break;
            }
            ?>
        </h3>
    </div>
    <div class="card-body">
        <?php if (empty($reportData)): ?>
            <p class="no-data"><?php echo trans('no_data'); ?></p>
        <?php else: ?>

            <?php if ($reportType === 'daily'): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th><?php echo trans('date'); ?></th>
                            <th><?php echo trans('count'); ?></th>
                            <th><?php echo trans('revenue'); ?></th>
                            <th><?php echo trans('profit'); ?></th>
                            <th><?php echo trans('margin'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $row): ?>
                            <tr>
                                <td><?php echo formatDate($row['sale_date'], 'l, d M Y'); ?></td>
                                <td><?php echo number_format($row['invoice_count']); ?></td>
                                <td><strong><?php echo formatCurrency($row['total_revenue']); ?></strong></td>
                                <td class="text-success"><?php echo formatCurrency($row['total_profit']); ?></td>
                                <td>
                                    <?php
                                    $margin = $row['total_cost'] > 0
                                        ? (($row['total_profit'] / $row['total_cost']) * 100)
                                        : 0;
                                    echo number_format($margin, 1) . '%';
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($reportType === 'monthly'): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th><?php echo trans('month'); ?></th>
                            <th><?php echo trans('count'); ?></th>
                            <th><?php echo trans('revenue'); ?></th>
                            <th><?php echo trans('total_profit'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $row): ?>
                            <tr>
                                <td><strong><?php echo escape($row['month_name']); ?></strong></td>
                                <td><?php echo number_format($row['invoice_count']); ?></td>
                                <td><strong><?php echo formatCurrency($row['total_revenue']); ?></strong></td>
                                <td class="text-success"><?php echo formatCurrency($row['total_profit']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($reportType === 'product'): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th><?php echo trans('product'); ?></th>
                            <th><?php echo trans('type'); ?></th>
                            <th><?php echo trans('qty_sold'); ?></th>
                            <th><?php echo trans('revenue'); ?></th>
                            <th><?php echo trans('total_profit'); ?></th>
                            <th><?php echo trans('invoices'); ?></th>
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
                                <td><strong><?php echo formatCurrency($row['total_revenue']); ?></strong></td>
                                <td class="text-success"><?php echo formatCurrency($row['total_profit']); ?></td>
                                <td><?php echo number_format($row['invoice_count']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php elseif ($reportType === 'employee'): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th><?php echo trans('full_name'); ?></th>
                            <th><?php echo trans('invoices'); ?></th>
                            <th><?php echo trans('revenue'); ?></th>
                            <th><?php echo trans('total_profit'); ?></th>
                            <th><?php echo trans('avg_invoice'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $row): ?>
                            <tr>
                                <td><strong><?php echo escape($row['full_name']); ?></strong></td>
                                <td><?php echo number_format($row['invoice_count']); ?></td>
                                <td><strong><?php echo formatCurrency($row['total_revenue']); ?></strong></td>
                                <td class="text-success"><?php echo formatCurrency($row['total_profit']); ?></td>
                                <td><?php echo formatCurrency($row['avg_invoice']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>