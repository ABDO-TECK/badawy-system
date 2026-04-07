<?php
/**
 * Invoice PDF / Print Page
 * 
 * Generates a printable invoice page.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();

// Get invoice ID
$invoiceId = (int) get('id');
if (!$invoiceId) {
    die('Invoice not found.');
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
    die('Invoice not found.');
}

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

$companyName = $settings['company_name'] ?? 'Badawy Gypsum Warehouse';
$companyPhone = $settings['company_phone'] ?? '';
$companyAddress = $settings['company_address'] ?? '';
$currency = $settings['currency'] ?? 'EGP';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo trans('invoice_number'); ?> <?php echo escape($invoice['invoice_number']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 14px;
            color: #333;
            background: #fff;
            padding: 20px;
        }

        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 30px;
            border: 1px solid #ddd;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 3px solid #2c3e50;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }

        .company-info h1 {
            font-size: 28px;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .company-info p {
            color: #666;
            margin: 2px 0;
        }

        .invoice-title {
            text-align: right;
        }

        .invoice-title h2 {
            font-size: 36px;
            color: #2c3e50;
            letter-spacing: 3px;
        }

        .invoice-title .invoice-number {
            font-size: 16px;
            color: #666;
            margin-top: 5px;
        }

        .invoice-details {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
        }

        .bill-to,
        .invoice-meta {
            flex: 1;
        }

        .bill-to h3,
        .invoice-meta h3 {
            font-size: 12px;
            text-transform: uppercase;
            color: #999;
            margin-bottom: 10px;
            letter-spacing: 1px;
        }

        .bill-to p,
        .invoice-meta p {
            margin: 3px 0;
        }

        .invoice-meta {
            text-align: right;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }

        .items-table th {
            background: #2c3e50;
            color: #fff;
            padding: 12px;
            text-align: left;
            font-weight: 500;
        }

        .items-table th:last-child,
        .items-table td:last-child {
            text-align: right;
        }

        .items-table td {
            padding: 12px;
            border-bottom: 1px solid #eee;
        }

        .items-table tbody tr:hover {
            background: #f9f9f9;
        }

        .totals-section {
            display: flex;
            justify-content: flex-end;
        }

        .totals-table {
            width: 300px;
        }

        .totals-table tr td {
            padding: 8px 12px;
        }

        .totals-table tr td:first-child {
            text-align: right;
            color: #666;
        }

        .totals-table tr td:last-child {
            text-align: right;
            font-weight: 500;
        }

        .totals-table .total-row {
            border-top: 2px solid #2c3e50;
            font-size: 18px;
        }

        .totals-table .total-row td {
            padding-top: 15px;
            color: #2c3e50;
        }

        .payment-info {
            margin-top: 30px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 5px;
        }

        .payment-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: 500;
            font-size: 12px;
            text-transform: uppercase;
        }

        .payment-badge.cash {
            background: #27ae60;
            color: #fff;
        }

        .payment-badge.credit {
            background: #3498db;
            color: #fff;
        }

        .footer {
            margin-top: 50px;
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid #eee;
            color: #999;
            font-size: 12px;
        }

        .notes {
            margin-top: 30px;
            padding: 15px;
            background: #fff3cd;
            border-radius: 5px;
        }

        .notes h4 {
            margin-bottom: 5px;
            color: #856404;
        }

        @media print {
            body {
                padding: 0;
            }

            .invoice-container {
                border: none;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }
        }

        .print-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 10px 25px;
            background: #2c3e50;
            color: #fff;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }

        .print-btn:hover {
            background: #1a252f;
        }
    </style>
</head>

<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ <?php echo trans('print_invoice'); ?></button>

    <div class="invoice-container">
        <div class="header">
            <div class="company-info">
                <h1><?php echo escape($companyName); ?></h1>
                <?php if ($companyPhone): ?>
                    <p>📞 <?php echo escape($companyPhone); ?></p>
                <?php endif; ?>
                <?php if ($companyAddress): ?>
                    <p>📍 <?php echo escape($companyAddress); ?></p>
                <?php endif; ?>
            </div>
            <div class="invoice-title">
                <h2><?php echo strtoupper(trans('invoice_number')); ?></h2>
                <p class="invoice-number"><?php echo escape($invoice['invoice_number']); ?></p>
            </div>
        </div>

        <div class="invoice-details">
            <div class="bill-to">
                <h3><?php echo trans('bill_to'); ?></h3>
                <?php if ($invoice['customer_name']): ?>
                    <p><strong><?php echo escape($invoice['customer_name']); ?></strong></p>
                    <?php if ($invoice['customer_phone']): ?>
                        <p><?php echo escape($invoice['customer_phone']); ?></p>
                    <?php endif; ?>
                    <?php if ($invoice['customer_address']): ?>
                        <p><?php echo escape($invoice['customer_address']); ?></p>
                    <?php endif; ?>
                <?php else: ?>
                    <p><em><?php echo trans('walk_in_customer'); ?></em></p>
                <?php endif; ?>
            </div>
            <div class="invoice-meta">
                <h3><?php echo trans('invoice_details'); ?></h3>
                <p><strong><?php echo trans('date'); ?>:</strong>
                    <?php echo formatDate($invoice['created_at']); ?></p>
                <!-- Time is included in formatDate default -->
                <p><strong><?php echo trans('cashier'); ?>:</strong> <?php echo escape($invoice['created_by_name']); ?>
                </p>
            </div>
        </div>

        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">#</th>
                    <th style="width: 45%;"><?php echo trans('product'); ?></th>
                    <th style="width: 15%;"><?php echo trans('quantity'); ?></th>
                    <th style="width: 17%;"><?php echo trans('unit_price'); ?></th>
                    <th style="width: 18%;"><?php echo trans('subtotal'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $index => $item): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td><?php echo escape($item['product_name']); ?></td>
                        <td><?php echo number_format($item['quantity']); ?></td>
                        <td><?php echo number_format($item['unit_price'], 2); ?>     <?php echo $currency; ?></td>
                        <td><?php echo number_format($item['subtotal'], 2); ?>     <?php echo $currency; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="totals-section">
            <table class="totals-table">
                <tr>
                    <td><?php echo trans('subtotal'); ?>:</td>
                    <td><?php echo number_format($invoice['subtotal'], 2); ?> <?php echo $currency; ?></td>
                </tr>
                <?php if ($invoice['discount'] > 0): ?>
                    <tr>
                        <td><?php echo trans('discount'); ?>:</td>
                        <td>-<?php echo number_format($invoice['discount'], 2); ?>     <?php echo $currency; ?></td>
                    </tr>
                <?php endif; ?>
                <tr class="total-row">
                    <td><strong><?php echo trans('total'); ?>:</strong></td>
                    <td><strong><?php echo number_format($invoice['total_amount'], 2); ?>
                            <?php echo $currency; ?></strong></td>
                </tr>
            </table>
        </div>

        <div class="payment-info">
            <strong><?php echo trans('payment_method'); ?>:</strong>
            <span class="payment-badge <?php echo $invoice['payment_method']; ?>">
                <?php echo $invoice['payment_method'] === 'cash' ? '💵 ' . trans('cash') : '💳 ' . trans('credit'); ?>
            </span>
        </div>

        <?php if ($invoice['notes']): ?>
            <div class="notes">
                <h4><?php echo trans('notes'); ?>:</h4>
                <p><?php echo nl2br(escape($invoice['notes'])); ?></p>
            </div>
        <?php endif; ?>

        <div class="footer">
            <p><?php echo trans('thank_you_business'); ?></p>
            <p><?php echo escape($companyName); ?> - <?php echo date('Y'); ?></p>
        </div>
    </div>
</body>

</html>