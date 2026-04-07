<?php
/**
 * Customer Statement / Transaction History Page
 * 
 * Displays a ledger of all debits and credits for a customer.
 * Professional accounting ledger design.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('transaction_history');

$customerId = (int) get('customer_id');
if (!$customerId) {
    redirect('/customers/list.php');
}

// Get Customer Info
$stmt = $db->prepare("SELECT * FROM customers WHERE id = :id");
$stmt->execute(['id' => $customerId]);
$customer = $stmt->fetch();

if (!$customer) {
    redirect('/customers/list.php');
}

// Filters
$dateFrom = get('date_from');
$dateTo = get('date_to');

// Build Query
$query = "
    SELECT t.*, u.username as created_by_name,
    (
        SELECT GROUP_CONCAT(COALESCE(ii.product_name, '') ORDER BY ii.id SEPARATOR '|||')
        FROM invoice_items ii 
        WHERE t.transaction_type = 'invoice' AND ii.invoice_id = t.reference_id
    ) as transaction_items,
    (
        SELECT GROUP_CONCAT(CONCAT(COALESCE(ii.quantity, 0), ' × ', COALESCE(ii.unit_price, 0)) ORDER BY ii.id SEPARATOR '|||')
        FROM invoice_items ii 
        WHERE t.transaction_type = 'invoice' AND ii.invoice_id = t.reference_id
    ) as transaction_quantities
    FROM customer_transactions t
    LEFT JOIN users u ON t.created_by = u.id
    WHERE t.customer_id = :customer_id
";
$params = ['customer_id' => $customerId];

if ($dateFrom) {
    $query .= " AND DATE(t.created_at) >= :date_from";
    $params['date_from'] = $dateFrom;
}
if ($dateTo) {
    $query .= " AND DATE(t.created_at) <= :date_to";
    $params['date_to'] = $dateTo;
}

$query .= " ORDER BY t.created_at ASC, t.id ASC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Calculate totals for summary
$totalDebit = 0;
$totalCredit = 0;
foreach ($transactions as $t) {
    if ($t['amount'] > 0) {
        $totalDebit += $t['amount'];
    } else {
        $totalCredit += abs($t['amount']);
    }
}

// Get current user for print footer
$currentUser = getCurrentUser();

include __DIR__ . '/../includes/header.php';
?>

<!-- Include Statement CSS -->
<link rel="stylesheet" href="<?php echo url('/assets/css/statement.css'); ?>?v=<?php echo time(); ?>">

<!-- Print Controls (Hidden on Print) -->
<div class="page-header print-hide">
    <h2>📜 <?php echo trans('transaction_history'); ?></h2>
    <div>
        <button onclick="window.print()" class="btn btn-primary">🖨️ <?php echo trans('print_statement'); ?></button>
        <a href="<?php echo url('/customers/list.php'); ?>" class="btn btn-secondary"><?php echo trans('back'); ?></a>
    </div>
</div>

<!-- Filter Form (Hidden on Print) -->
<div class="card print-hide mb-4">
    <div class="card-body">
        <form method="GET" class="filter-form">
            <input type="hidden" name="customer_id" value="<?php echo $customerId; ?>">
            <div class="form-group">
                <label><?php echo trans('from_date'); ?></label>
                <input type="date" name="date_from" value="<?php echo escape($dateFrom); ?>" class="form-control">
            </div>
            <div class="form-group">
                <label><?php echo trans('to_date'); ?></label>
                <input type="date" name="date_to" value="<?php echo escape($dateTo); ?>" class="form-control">
            </div>
            <button type="submit" class="btn btn-primary"><?php echo trans('filter'); ?></button>
            <?php if ($dateFrom || $dateTo): ?>
                <a href="<?php echo url('/customers/history.php?customer_id=' . $customerId); ?>"
                    class="btn btn-light"><?php echo trans('reset'); ?></a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Statement Container (Printable Area) -->
<div class="statement-container">

    <!-- Statement Header -->
    <div class="statement-header">
        <div class="statement-header-top">
            <div class="company-info">
                <div class="company-name"><?php echo trans('app_name'); ?></div>
                <div class="statement-title"><?php echo trans('transaction_history'); ?></div>
            </div>
        </div>

        <div class="customer-info-box">
            <div class="customer-details">
                <h3><?php echo escape($customer['name']); ?></h3>
                <p><strong><?php echo trans('customer_phone'); ?>:</strong>
                    <?php echo escape($customer['phone']) ?: '-'; ?></p>
                <p><strong><?php echo trans('customer_address'); ?>:</strong>
                    <?php echo escape($customer['address']) ?: '-'; ?></p>
            </div>

            <div class="statement-meta">
                <?php if ($dateFrom || $dateTo): ?>
                    <p><strong><?php echo trans('from_date'); ?>:</strong> <?php echo $dateFrom ?: '-'; ?></p>
                    <p><strong><?php echo trans('to_date'); ?>:</strong> <?php echo $dateTo ?: '-'; ?></p>
                <?php else: ?>
                    <p><strong><?php echo trans('date'); ?>:</strong> <?php echo date('Y-m-d'); ?></p>
                <?php endif; ?>
            </div>

            <div class="balance-box <?php echo $customer['balance'] > 0 ? 'balance-debit' : 'balance-credit'; ?>">
                <div class="balance-label"><?php echo trans('current_balance'); ?></div>
                <div class="balance-amount"><?php echo number_format(abs($customer['balance']), 2); ?></div>
                <div class="balance-type">
                    <?php echo $customer['balance'] > 0 ? trans('debit') : ($customer['balance'] < 0 ? trans('credit') : '-'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Statement Table -->
    <?php if (empty($transactions)): ?>
        <div class="alert alert-info"><?php echo trans('no_data'); ?></div>
    <?php else: ?>
        <?php
        // Group transactions by date for visual separation
        $groupedTransactions = [];
        foreach ($transactions as $t) {
            $dateKey = date('Y-m-d', strtotime($t['created_at']));
            if (!isset($groupedTransactions[$dateKey])) {
                $groupedTransactions[$dateKey] = [];
            }
            $groupedTransactions[$dateKey][] = $t;
        }
        ?>

        <div class="table-responsive">
            <table class="statement-table table table-bordered table-striped">
                <thead>
                    <tr>
                        <th style="width: 8%;"><?php echo trans('reference'); ?></th>
                        <th style="width: 12%;"><?php echo trans('date'); ?></th>
                        <th style="width: 10%;"><?php echo trans('transaction_type'); ?></th>
                        <th style="width: 20%;"><?php echo trans('product'); ?></th>
                        <th style="width: 12%;"><?php echo trans('quantity'); ?> / <?php echo trans('price'); ?></th>
                        <th style="width: 12%;"><?php echo trans('debit'); ?></th>
                        <th style="width: 12%;"><?php echo trans('credit'); ?></th>
                        <th style="width: 14%;"><?php echo trans('balance_after'); ?></th>
                        <th><?php echo trans('notes'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($groupedTransactions as $date => $dayTransactions): ?>
                        <!-- Date Separator Row -->
                        <tr class="date-row">
                            <td colspan="7"><?php echo date('l, d M Y', strtotime($date)); ?></td>
                        </tr>

                        <?php foreach ($dayTransactions as $t): ?>
                            <?php
                            // Determine row class based on transaction type
                            $rowClass = '';
                            if ($t['transaction_type'] === 'invoice') {
                                $rowClass = 'row-invoice';
                            } elseif ($t['transaction_type'] === 'payment') {
                                $rowClass = 'row-payment';
                            } elseif ($t['transaction_type'] === 'adjustment') {
                                $rowClass = 'row-adjustment';
                            }
                            ?>
                            <tr class="<?php echo $rowClass; ?>">
                                <td class="text-center">
                                    <?php if ($t['transaction_type'] === 'invoice' && $t['reference_id']): ?>
                                        <a href="<?php echo url('/sales/view_invoice.php?id=' . $t['reference_id']); ?>"
                                            class="print-hide">
                                            #<?php echo $t['reference_id']; ?>
                                        </a>
                                        <span class="print-only">#<?php echo $t['reference_id']; ?></span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?php echo date('h:i A', strtotime($t['created_at'])); ?></td>
                                <td class="text-center"><?php echo trans($t['transaction_type']); ?></td>
                                <td class="text-center">
                                    <?php
                                    if (!empty($t['transaction_items'])) {
                                        echo str_replace('|||', '<br>', escape($t['transaction_items']));
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>
                                <td class="text-center" style="font-family: monospace;">
                                    <?php
                                    if (!empty($t['transaction_quantities'])) {
                                        echo str_replace('|||', '<br>', escape($t['transaction_quantities']));
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>
                                <td class="amount-debit">
                                    <?php echo $t['amount'] > 0 ? number_format($t['amount'], 2) : '-'; ?>
                                </td>
                                <td class="amount-credit">
                                    <?php echo $t['amount'] < 0 ? number_format(abs($t['amount']), 2) : '-'; ?>
                                </td>
                                <td class="amount-balance">
                                    <?php echo number_format($t['balance_after'], 2); ?>
                                </td>
                                <td>
                                    <?php
                                    echo escape($t['notes']);
                                    if (!empty($t['items_summary'])) {
                                        echo '<br><small class="text-muted" style="display:block; margin-top:5px;">🛍️ ' . escape($t['items_summary']) . '</small>';
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Summary Section -->
            <div class="statement-summary">
                <div class="summary-grid">
                    <div class="summary-item summary-debit">
                        <div class="summary-label"><?php echo trans('debit'); ?></div>
                        <div class="summary-value"><?php echo number_format($totalDebit, 2); ?></div>
                    </div>
                    <div class="summary-item summary-credit">
                        <div class="summary-label"><?php echo trans('credit'); ?></div>
                        <div class="summary-value"><?php echo number_format($totalCredit, 2); ?></div>
                    </div>
                    <div class="summary-item summary-balance">
                        <div class="summary-label"><?php echo trans('current_balance'); ?></div>
                        <div class="summary-value"><?php echo number_format(abs($customer['balance']), 2); ?></div>
                    </div>
                </div>
            </div>

            <!-- Print Footer -->
            <div class="statement-footer">
                <div><?php echo trans('date'); ?>: <?php echo date('Y-m-d H:i:s'); ?></div>
                <div><?php echo trans('by'); ?>: <?php echo escape($currentUser['username'] ?? 'System'); ?></div>
            </div>
        <?php endif; ?>
    </div>

    <style>
        /* Print-only elements */
        .print-only {
            display: none;
        }

        @media print {
            .print-only {
                display: inline;
            }
        }
    </style>

    <?php include __DIR__ . '/../includes/footer.php'; ?>