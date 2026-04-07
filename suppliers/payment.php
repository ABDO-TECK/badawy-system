<?php
/**
 * Supplier Payment Page
 * 
 * Record payments TO suppliers
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('pay_supplier');

$supplierId = (int) get('supplier_id');
if (!$supplierId) {
    redirect('/suppliers/list.php');
}

// Get Supplier
$stmt = $db->prepare("SELECT * FROM suppliers WHERE id = :id");
$stmt->execute(['id' => $supplierId]);
$supplier = $stmt->fetch();

if (!$supplier) {
    setFlashMessage('error', trans('supplier_not_found'));
    redirect('/suppliers/list.php');
}

$errors = [];

if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        $amount = (float) post('amount');
        $notes = post('notes', '');

        if ($amount <= 0) {
            $errors[] = trans('amount_required');
        }

        if (empty($errors)) {
            try {
                $db->beginTransaction();

                // Insert payment record
                $stmt = $db->prepare("
                    INSERT INTO supplier_payments (supplier_id, amount, notes, created_by)
                    VALUES (:supplier_id, :amount, :notes, :created_by)
                ");
                $stmt->execute([
                    'supplier_id' => $supplierId,
                    'amount' => $amount,
                    'notes' => $notes,
                    'created_by' => getCurrentUserId()
                ]);
                $paymentId = $db->lastInsertId();

                // Update supplier balance (subtract payment from balance)
                $stmt = $db->prepare("UPDATE suppliers SET balance = balance - :amount WHERE id = :id");
                $stmt->execute(['amount' => $amount, 'id' => $supplierId]);

                // Get new balance
                $stmt = $db->prepare("SELECT balance FROM suppliers WHERE id = :id");
                $stmt->execute(['id' => $supplierId]);
                $newBalance = $stmt->fetchColumn();

                // Log transaction (Credit - Payment made)
                $stmt = $db->prepare("
                    INSERT INTO supplier_transactions (
                        supplier_id, transaction_type, amount, balance_after,
                        reference_id, notes, created_by
                    ) VALUES (
                        :supplier_id, 'payment', :amount, :balance_after,
                        :reference_id, :notes, :created_by
                    )
                ");
                $stmt->execute([
                    'supplier_id' => $supplierId,
                    'amount' => -$amount, // Negative for credit (payment)
                    'balance_after' => $newBalance,
                    'reference_id' => $paymentId,
                    'notes' => $notes ?: trans('payment'),
                    'created_by' => getCurrentUserId()
                ]);

                $db->commit();

                setFlashMessage('success', trans('payment_recorded'));
                redirect('/suppliers/list.php');

            } catch (PDOException $e) {
                $db->rollBack();
                error_log("Supplier Payment Error: " . $e->getMessage());
                $errors[] = trans('invalid_request');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>💰 <?php echo trans('pay_supplier'); ?></h2>
    <a href="<?php echo url('/suppliers/list.php'); ?>" class="btn btn-secondary"><?php echo trans('back'); ?></a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?php echo escape($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3>🏭 <?php echo escape($supplier['name']); ?></h3>
    </div>
    <div class="card-body">
        <div class="customer-balance-info"
            style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
            <p><strong><?php echo trans('current_balance'); ?>:</strong>
                <?php
                $balance = $supplier['balance'];
                $balanceClass = $balance > 0 ? 'text-danger' : ($balance < 0 ? 'text-success' : '');
                $balanceType = $balance > 0 ? trans('we_owe_supplier') : ($balance < 0 ? trans('supplier_owes_us') : '-');
                ?>
                <span class="<?php echo $balanceClass; ?>" style="font-size: 20px; font-weight: bold;">
                    <?php echo number_format(abs($balance), 2); ?>
                </span>
                <span class="text-muted">(<?php echo $balanceType; ?>)</span>
            </p>
        </div>

        <form method="POST">
            <?php echo csrfField(); ?>

            <div class="form-group">
                <label for="amount"><?php echo trans('amount'); ?> *</label>
                <input type="number" id="amount" name="amount" min="0.01" step="0.01" required autofocus
                    style="font-size: 24px; text-align: center;">
            </div>

            <div class="form-group">
                <label for="notes"><?php echo trans('notes'); ?></label>
                <textarea id="notes" name="notes" rows="2"></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success btn-lg">💰 <?php echo trans('record_payment'); ?></button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>