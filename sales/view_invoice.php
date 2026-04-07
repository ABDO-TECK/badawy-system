<?php
/**
 * View Invoice Page
 * 
 * Display single invoice details.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();

// Get invoice ID
$invoiceId = (int) get('id');
if (!$invoiceId) {
    setFlashMessage('error', trans('invoice_not_found'));
    redirect('/sales/invoices.php');
}

// Get invoice
$stmt = $db->prepare("
    SELECT i.*, u.full_name as created_by_name
    FROM invoices i
    JOIN users u ON i.created_by = u.id
    WHERE i.id = :id
");
$stmt->execute(['id' => $invoiceId]);
$invoice = $stmt->fetch();

if (!$invoice) {
    setFlashMessage('error', trans('invoice_not_found'));
    redirect('/sales/invoices.php');
}

$pageTitle = trans('invoice') . ' ' . $invoice['invoice_number'];

// Get invoice items
$stmt = $db->prepare("
    SELECT ii.*, p.product_type
    FROM invoice_items ii
    JOIN products p ON ii.product_id = p.id
    WHERE ii.invoice_id = :invoice_id
");
$stmt->execute(['invoice_id' => $invoiceId]);
$items = $stmt->fetchAll();

// Get company settings
$stmt = $db->query("SELECT setting_key, setting_value FROM settings");
$settings = [];
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/sales/invoices.php'); ?>" class="btn btn-secondary">←
        <?php echo trans('back_to_invoices'); ?></a>
    <a href="<?php echo url('/sales/invoice_pdf.php?id=' . $invoice['id']); ?>" class="btn btn-primary"
        target="_blank">🖨️ <?php echo trans('print_invoice'); ?></a>
    <a href="<?php echo url('/sales/create_invoice.php'); ?>" class="btn btn-success">➕
        <?php echo trans('new_invoice'); ?></a>
</div>

<div class="invoice-view">
    <div class="invoice-header-section">
        <div class="invoice-company">
            <h2><?php echo escape($settings['company_name'] ?? trans('app_name')); ?></h2>
            <p><?php echo escape($settings['company_phone'] ?? ''); ?></p>
            <p><?php echo escape($settings['company_address'] ?? ''); ?></p>
        </div>
        <div class="invoice-info">
            <h1><?php echo trans('invoice_title'); ?></h1>
            <table class="info-table">
                <tr>
                    <th><?php echo trans('invoice_number'); ?>:</th>
                    <td><?php echo escape($invoice['invoice_number']); ?></td>
                </tr>
                <tr>
                    <th><?php echo trans('date'); ?>:</th>
                    <td><?php echo formatDate($invoice['created_at']); ?></td>
                </tr>
                <tr>
                    <th><?php echo trans('payment'); ?>:</th>
                    <td>
                        <span
                            class="badge badge-<?php echo $invoice['payment_method'] === 'cash' ? 'success' : 'info'; ?>">
                            <?php echo trans($invoice['payment_method']); ?>
                        </span>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <div class="invoice-parties">
        <div class="invoice-customer">
            <h4><?php echo trans('bill_to'); ?>:</h4>
            <?php if ($invoice['customer_name']): ?>
                <p><strong><?php echo escape($invoice['customer_name']); ?></strong></p>
                <?php if ($invoice['customer_phone']): ?>
                    <p>📞 <?php echo escape($invoice['customer_phone']); ?></p>
                <?php endif; ?>
                <?php if ($invoice['customer_address']): ?>
                    <p>📍 <?php echo escape($invoice['customer_address']); ?></p>
                <?php endif; ?>
            <?php else: ?>
                <p><em><?php echo trans('walk_in_customer'); ?></em></p>
            <?php endif; ?>
        </div>
        <div class="invoice-meta">
            <p><strong><?php echo trans('created_by_label'); ?>:</strong>
                <?php echo escape($invoice['created_by_name']); ?></p>
        </div>
    </div>

    <div class="invoice-items-section">
        <table class="table invoice-table">
            <thead>
                <tr>
                    <th><?php echo trans('id_col'); ?></th>
                    <th><?php echo trans('product'); ?></th>
                    <th><?php echo trans('type'); ?></th>
                    <th><?php echo trans('quantity'); ?></th>
                    <th><?php echo trans('unit_price'); ?></th>
                    <th><?php echo trans('subtotal'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $index => $item): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td><?php echo escape($item['product_name']); ?></td>
                        <td>
                            <span
                                class="badge badge-sm badge-<?php echo $item['product_type'] === 'gypsum' ? 'primary' : 'info'; ?>">
                                <?php echo trans($item['product_type']); ?>
                            </span>
                        </td>
                        <td><?php echo number_format($item['quantity']); ?></td>
                        <td><?php echo formatCurrency($item['unit_price']); ?></td>
                        <td><?php echo formatCurrency($item['subtotal']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-right"><?php echo trans('subtotal'); ?>:</td>
                    <td><?php echo formatCurrency($invoice['subtotal']); ?></td>
                </tr>
                <?php if ($invoice['discount'] > 0): ?>
                    <tr>
                        <td colspan="5" class="text-right"><?php echo trans('discount'); ?>:</td>
                        <td class="text-danger">-<?php echo formatCurrency($invoice['discount']); ?></td>
                    </tr>
                <?php endif; ?>
                <tr class="total-row">
                    <td colspan="5" class="text-right"><strong><?php echo trans('total'); ?>:</strong></td>
                    <td><strong><?php echo formatCurrency($invoice['total_amount']); ?></strong></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <?php if (isAdmin()): ?>
        <div class="invoice-profit-section">
            <h4>💰 <?php echo trans('profit_analysis_admin'); ?></h4>
            <div class="profit-stats">
                <div class="profit-item">
                    <span class="label"><?php echo trans('total_cost'); ?>:</span>
                    <span class="value"><?php echo formatCurrency($invoice['total_cost']); ?></span>
                </div>
                <div class="profit-item">
                    <span class="label"><?php echo trans('total_revenue'); ?>:</span>
                    <span class="value"><?php echo formatCurrency($invoice['total_amount']); ?></span>
                </div>
                <div class="profit-item highlight">
                    <span class="label"><?php echo trans('total_profit'); ?>:</span>
                    <span class="value text-success"><?php echo formatCurrency($invoice['total_profit']); ?></span>
                </div>
                <div class="profit-item">
                    <span class="label"><?php echo trans('profit_margin'); ?>:</span>
                    <span class="value">
                        <?php
                        $margin = $invoice['total_cost'] > 0
                            ? (($invoice['total_profit'] / $invoice['total_cost']) * 100)
                            : 0;
                        echo number_format($margin, 1) . '%';
                        ?>
                    </span>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($invoice['notes']): ?>
        <div class="invoice-notes">
            <h4><?php echo trans('notes_section'); ?>:</h4>
            <p><?php echo nl2br(escape($invoice['notes'])); ?></p>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>