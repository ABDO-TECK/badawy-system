<?php
/**
 * Delete Customer Handler
 * 
 * Deletes a customer and ALL related data (invoices, transactions, payments).
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();
requireAdmin(); // Only admins can delete customers

$db = getDB();

$customerId = (int) get('id');

if (!$customerId) {
    setFlashMessage('error', trans('invalid_request'));
    redirect('/customers/list.php');
}

// Get customer info
$stmt = $db->prepare("SELECT * FROM customers WHERE id = :id");
$stmt->execute(['id' => $customerId]);
$customer = $stmt->fetch();

if (!$customer) {
    setFlashMessage('error', trans('customer_not_found'));
    redirect('/customers/list.php');
}

// Count related invoices
$stmt = $db->prepare("SELECT COUNT(*) FROM invoices WHERE customer_id = :id");
$stmt->execute(['id' => $customerId]);
$invoiceCount = $stmt->fetchColumn();

// Verify CSRF token for POST (confirmation)
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', trans('invalid_request'));
        redirect('/customers/list.php');
    }

    try {
        $db->beginTransaction();

        // 1. Get all invoice IDs for this customer
        $stmt = $db->prepare("SELECT id FROM invoices WHERE customer_id = :id");
        $stmt->execute(['id' => $customerId]);
        $invoiceIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // 2. Delete invoice items for all invoices
        if (!empty($invoiceIds)) {
            $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
            $stmt = $db->prepare("DELETE FROM invoice_items WHERE invoice_id IN ($placeholders)");
            $stmt->execute($invoiceIds);

            // 3. Delete invoices
            $stmt = $db->prepare("DELETE FROM invoices WHERE customer_id = ?");
            $stmt->execute([$customerId]);
        }

        // 4. Delete customer transactions
        $stmt = $db->prepare("DELETE FROM customer_transactions WHERE customer_id = :id");
        $stmt->execute(['id' => $customerId]);

        // 5. Delete customer payments
        $stmt = $db->prepare("DELETE FROM customer_payments WHERE customer_id = :id");
        $stmt->execute(['id' => $customerId]);

        // 6. Delete customer
        $stmt = $db->prepare("DELETE FROM customers WHERE id = :id");
        $stmt->execute(['id' => $customerId]);

        $db->commit();

        setFlashMessage('success', trans('customer_deleted'));
        redirect('/customers/list.php');

    } catch (PDOException $e) {
        $db->rollBack();
        error_log("Delete Customer Error: " . $e->getMessage());
        setFlashMessage('error', trans('invalid_request'));
        redirect('/customers/list.php');
    }
}

$pageTitle = trans('delete_customer');
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>🗑️ <?php echo trans('delete_customer'); ?></h2>
    <a href="<?php echo url('/customers/list.php'); ?>" class="btn btn-secondary"><?php echo trans('back'); ?></a>
</div>

<div class="card">
    <div class="card-body">
        <?php if ($invoiceCount > 0): ?>
            <!-- Critical Warning - Customer has invoices -->
            <div class="alert alert-error" style="border: 2px solid #c0392b; background: #fadbd8;">
                <h3 style="color: #c0392b; margin-bottom: 10px;">⚠️ <?php echo trans('critical_warning'); ?></h3>
                <p style="font-size: 15px; margin-bottom: 15px;">
                    <?php echo trans('delete_customer_with_invoices_warning'); ?></p>
                <ul style="margin: 10px 0; padding-left: 20px;">
                    <li><strong><?php echo trans('invoices_count'); ?>:</strong> <?php echo $invoiceCount; ?>
                        <?php echo trans('invoices'); ?></li>
                    <li><?php echo trans('all_invoices_will_be_deleted'); ?></li>
                    <li><?php echo trans('all_transactions_will_be_deleted'); ?></li>
                    <li><?php echo trans('action_cannot_be_undone'); ?></li>
                </ul>
            </div>
        <?php else: ?>
            <div class="alert alert-warning">
                <strong>⚠️ <?php echo trans('confirm_delete'); ?></strong><br>
                <?php echo trans('delete_customer_confirm'); ?>
            </div>
        <?php endif; ?>

        <!-- Customer Details -->
        <div style="margin: 20px 0; padding: 15px; background: #f8f9fa; border-radius: 8px; border: 1px solid #ddd;">
            <h4 style="margin-bottom: 15px;">📋 <?php echo trans('customer_details'); ?></h4>
            <p><strong><?php echo trans('customer_name'); ?>:</strong> <?php echo escape($customer['name']); ?></p>
            <p><strong><?php echo trans('customer_phone'); ?>:</strong> <?php echo escape($customer['phone']) ?: '-'; ?>
            </p>
            <p><strong><?php echo trans('customer_address'); ?>:</strong>
                <?php echo escape($customer['address']) ?: '-'; ?></p>
            <p><strong><?php echo trans('balance'); ?>:</strong>
                <span class="<?php echo $customer['balance'] > 0 ? 'text-danger' : 'text-success'; ?>"
                    style="font-weight: bold;">
                    <?php echo number_format(abs($customer['balance']), 2); ?>
                    (<?php echo $customer['balance'] > 0 ? trans('debit') : trans('credit'); ?>)
                </span>
            </p>
            <?php if ($invoiceCount > 0): ?>
                <p><strong><?php echo trans('invoices_count'); ?>:</strong>
                    <span style="color: #c0392b; font-weight: bold;"><?php echo $invoiceCount; ?></span>
                </p>
            <?php endif; ?>
        </div>

        <form method="POST">
            <?php echo csrfField(); ?>
            <div class="form-actions">
                <button type="submit" class="btn btn-danger"
                    onclick="return confirm('<?php echo trans('final_delete_confirmation'); ?>');">
                    🗑️ <?php echo trans('delete_permanently'); ?>
                </button>
                <a href="<?php echo url('/customers/list.php'); ?>"
                    class="btn btn-secondary"><?php echo trans('cancel'); ?></a>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>