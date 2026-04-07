<?php
/**
 * Delete Supplier Handler
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();
requireAdmin();

$db = getDB();

$supplierId = (int) get('id');

if (!$supplierId) {
    setFlashMessage('error', trans('invalid_request'));
    redirect('/suppliers/list.php');
}

// Get supplier info
$stmt = $db->prepare("SELECT * FROM suppliers WHERE id = :id");
$stmt->execute(['id' => $supplierId]);
$supplier = $stmt->fetch();

if (!$supplier) {
    setFlashMessage('error', trans('supplier_not_found'));
    redirect('/suppliers/list.php');
}

// Verify CSRF token for POST
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', trans('invalid_request'));
        redirect('/suppliers/list.php');
    }

    try {
        $db->beginTransaction();

        // Delete supplier transactions
        $stmt = $db->prepare("DELETE FROM supplier_transactions WHERE supplier_id = :id");
        $stmt->execute(['id' => $supplierId]);

        // Delete supplier payments
        $stmt = $db->prepare("DELETE FROM supplier_payments WHERE supplier_id = :id");
        $stmt->execute(['id' => $supplierId]);

        // Delete supplier
        $stmt = $db->prepare("DELETE FROM suppliers WHERE id = :id");
        $stmt->execute(['id' => $supplierId]);

        $db->commit();

        setFlashMessage('success', trans('supplier_deleted'));
        redirect('/suppliers/list.php');

    } catch (PDOException $e) {
        $db->rollBack();
        error_log("Delete Supplier Error: " . $e->getMessage());
        setFlashMessage('error', trans('invalid_request'));
        redirect('/suppliers/list.php');
    }
}

$pageTitle = trans('delete_supplier');
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>🗑️ <?php echo trans('delete_supplier'); ?></h2>
    <a href="<?php echo url('/suppliers/list.php'); ?>" class="btn btn-secondary"><?php echo trans('back'); ?></a>
</div>

<div class="card">
    <div class="card-body">
        <div class="alert alert-warning">
            <strong>⚠️ <?php echo trans('confirm_delete'); ?></strong><br>
            <?php echo trans('delete_supplier_confirm'); ?>
        </div>

        <div style="margin: 20px 0; padding: 15px; background: #f8f9fa; border-radius: 8px;">
            <h4 style="margin-bottom: 15px;">📋 <?php echo trans('supplier_details'); ?></h4>
            <p><strong><?php echo trans('supplier_name'); ?>:</strong> <?php echo escape($supplier['name']); ?></p>
            <p><strong><?php echo trans('supplier_phone'); ?>:</strong> <?php echo escape($supplier['phone']) ?: '-'; ?>
            </p>
            <p><strong><?php echo trans('balance'); ?>:</strong>
                <span class="<?php echo $supplier['balance'] > 0 ? 'text-danger' : 'text-success'; ?>"
                    style="font-weight: bold;">
                    <?php echo number_format(abs($supplier['balance']), 2); ?>
                </span>
            </p>
        </div>

        <form method="POST">
            <?php echo csrfField(); ?>
            <div class="form-actions">
                <button type="submit" class="btn btn-danger"
                    onclick="return confirm('<?php echo trans('final_delete_confirmation'); ?>');">
                    🗑️ <?php echo trans('delete_permanently'); ?>
                </button>
                <a href="<?php echo url('/suppliers/list.php'); ?>"
                    class="btn btn-secondary"><?php echo trans('cancel'); ?></a>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>