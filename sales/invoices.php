<?php
/**
 * Invoice List Page
 * 
 * View all invoices with filtering options.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('all_invoices');

// Get filter parameters
$dateFrom = get('date_from', '');
$dateTo = get('date_to', '');
$paymentMethod = get('payment_method', '');
$createdBy = (int) get('created_by', 0);
$search = get('search', '');
$page = max(1, (int) get('page', 1));
$perPage = 15;

// Build query
$where = ["1=1"];
$params = [];

if ($dateFrom) {
    $where[] = "DATE(i.created_at) >= :date_from";
    $params['date_from'] = $dateFrom;
}

if ($dateTo) {
    $where[] = "DATE(i.created_at) <= :date_to";
    $params['date_to'] = $dateTo;
}

if ($paymentMethod) {
    $where[] = "i.payment_method = :payment_method";
    $params['payment_method'] = $paymentMethod;
}

if ($createdBy) {
    $where[] = "i.created_by = :created_by";
    $params['created_by'] = $createdBy;
}

if ($search) {
    $where[] = "(i.invoice_number LIKE :search OR i.customer_name LIKE :search)";
    $params['search'] = "%{$search}%";
}

$whereClause = implode(' AND ', $where);

// Get total count
$stmt = $db->prepare("SELECT COUNT(*) as count FROM invoices i WHERE {$whereClause}");
$stmt->execute($params);
$totalItems = $stmt->fetch()['count'];

$pagination = getPagination($totalItems, $page, $perPage);

// Get invoices
$sql = "
    SELECT i.*, u.full_name as created_by_name,
           (SELECT COUNT(*) FROM invoice_items WHERE invoice_id = i.id) as item_count
    FROM invoices i
    JOIN users u ON i.created_by = u.id
    WHERE {$whereClause}
    ORDER BY i.created_at DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $db->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue(":{$key}", $value);
}
$stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$invoices = $stmt->fetchAll();

// Get employees for filter
$employees = $db->query("SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name")->fetchAll();

// Get summary stats
$summaryParams = $params;
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_invoices,
        COALESCE(SUM(total_amount), 0) as total_revenue,
        COALESCE(SUM(total_profit), 0) as total_profit
    FROM invoices i
    WHERE {$whereClause}
");
$stmt->execute($summaryParams);
$summary = $stmt->fetch();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/sales/create_invoice.php'); ?>" class="btn btn-primary">🧾
        <?php echo trans('new_invoice'); ?></a>
</div>

<!-- Summary Stats -->
<div class="stats-grid stats-small">
    <div class="stat-card">
        <div class="stat-content">
            <h3><?php echo number_format($summary['total_invoices']); ?></h3>
            <p><?php echo trans('all_invoices'); ?></p>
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
</div>

<!-- Filters -->
<div class="card">
    <div class="card-body">
        <form method="GET" class="filter-form">
            <div class="filter-group">
                <label><?php echo trans('filter'); ?>:</label>
                <input type="text" name="search" class="form-control"
                    placeholder="<?php echo trans('invoice_number'); ?> / <?php echo trans('customer_name'); ?>"
                    value="<?php echo escape($search); ?>">
            </div>

            <div class="filter-group">
                <label><?php echo trans('date_from'); ?>:</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo escape($dateFrom); ?>">
            </div>

            <div class="filter-group">
                <label><?php echo trans('date_to'); ?>:</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo escape($dateTo); ?>">
            </div>

            <div class="filter-group">
                <label><?php echo trans('payment'); ?>:</label>
                <select name="payment_method" class="form-control">
                    <option value=""><?php echo trans('view_all'); ?></option>
                    <option value="cash" <?php echo $paymentMethod === 'cash' ? 'selected' : ''; ?>>
                        <?php echo trans('cash'); ?></option>
                    <option value="credit" <?php echo $paymentMethod === 'credit' ? 'selected' : ''; ?>>
                        <?php echo trans('credit'); ?></option>
                </select>
            </div>

            <?php if (isAdmin()): ?>
                <div class="filter-group">
                    <label><?php echo trans('created_by_label'); ?>:</label>
                    <select name="created_by" class="form-control">
                        <option value=""><?php echo trans('view_all'); ?></option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?php echo $emp['id']; ?>" <?php echo $createdBy == $emp['id'] ? 'selected' : ''; ?>>
                                <?php echo escape($emp['full_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary">🔍 <?php echo trans('filter'); ?></button>
            <a href="<?php echo url('/sales/invoices.php'); ?>"
                class="btn btn-secondary"><?php echo trans('reset'); ?></a>
        </form>
    </div>
</div>

<!-- Invoices Table -->
<div class="card">
    <div class="card-header">
        <h3>📑 <?php echo trans('all_invoices'); ?></h3>
    </div>
    <div class="card-body">
        <?php if (empty($invoices)): ?>
            <p class="no-data"><?php echo trans('no_data'); ?></p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th><?php echo trans('invoice_number'); ?></th>
                        <th><?php echo trans('date'); ?></th>
                        <th><?php echo trans('customer_name'); ?></th>
                        <th><?php echo trans('items'); ?></th>
                        <th><?php echo trans('total'); ?></th>
                        <th><?php echo trans('profit'); ?></th>
                        <th><?php echo trans('payment'); ?></th>
                        <th><?php echo trans('by'); ?></th>
                        <th><?php echo trans('action'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices as $invoice): ?>
                        <tr>
                            <td>
                                <a href="<?php echo url('/sales/view_invoice.php?id=' . $invoice['id']); ?>"
                                    class="invoice-link">
                                    <?php echo escape($invoice['invoice_number']); ?>
                                </a>
                            </td>
                            <td><?php echo formatDate($invoice['created_at'], 'd/m/Y H:i'); ?></td>
                            <td><?php echo escape($invoice['customer_name'] ?: trans('walk_in')); ?></td>
                            <td>
                                <span class="badge"><?php echo $invoice['item_count']; ?> <?php echo trans('items_count'); ?></span>
                            </td>
                            <td><strong><?php echo formatCurrency($invoice['total_amount']); ?></strong></td>
                            <td class="text-success"><?php echo formatCurrency($invoice['total_profit']); ?></td>
                            <td>
                                <span
                                    class="badge badge-<?php echo $invoice['payment_method'] === 'cash' ? 'success' : 'info'; ?>">
                                    <?php echo $invoice['payment_method'] === 'cash' ? '💵 ' . trans('cash') : '💳 ' . trans('credit'); ?>
                                </span>
                            </td>
                            <td><?php echo escape($invoice['created_by_name']); ?></td>
                            <td class="actions">
                                <a href="<?php echo url('/sales/view_invoice.php?id=' . $invoice['id']); ?>"
                                    class="btn btn-sm btn-secondary" title="<?php echo trans('view'); ?>">👁️</a>
                                <a href="<?php echo url('/sales/invoice_pdf.php?id=' . $invoice['id']); ?>"
                                    class="btn btn-sm btn-primary" title="<?php echo trans('print'); ?>" target="_blank">🖨️</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php echo renderPagination($pagination, url('/sales/invoices.php')); ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>