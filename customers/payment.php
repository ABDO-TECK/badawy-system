<?php
/**
 * Record Customer Payment Page
 * 
 * Record a payment from a customer to reduce their debt.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('record_payment');

$customerId = (int) get('customer_id');
$customer = null;

if ($customerId) {
    $stmt = $db->prepare("SELECT * FROM customers WHERE id = :id");
    $stmt->execute(['id' => $customerId]);
    $customer = $stmt->fetch();
}

// Get all customers for dropdown if not selected
if (!$customer) {
    $stmt = $db->query("SELECT id, name, balance FROM customers ORDER BY name");
    $allCustomers = $stmt->fetchAll();
}

$errors = [];

if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        $postedCustomerId = (int) post('customer_id');
        $amount = (float) post('amount');
        $notes = post('notes');

        if (!$postedCustomerId || $amount <= 0) {
            $errors[] = trans('invalid_request');
        } else {
            try {
                $db->beginTransaction();

                // 1. Insert Payment Record
                $stmt = $db->prepare("
                    INSERT INTO customer_payments (customer_id, amount, notes, created_by)
                    VALUES (:customer_id, :amount, :notes, :created_by)
                ");
                $stmt->execute([
                    'customer_id' => $postedCustomerId,
                    'amount' => $amount,
                    'notes' => $notes,
                    'created_by' => getCurrentUserId()
                ]);
                $paymentId = $db->lastInsertId();

                // 2. Update Customer Balance (Subtract amount)
                $stmt = $db->prepare("UPDATE customers SET balance = balance - :amount WHERE id = :id");
                $stmt->execute(['amount' => $amount, 'id' => $postedCustomerId]);

                // Get New Balance
                $stmt = $db->prepare("SELECT balance FROM customers WHERE id = :id");
                $stmt->execute(['id' => $postedCustomerId]);
                $newBalance = $stmt->fetchColumn();

                // 3. Log Transaction (Credit)
                $stmt = $db->prepare("
                    INSERT INTO customer_transactions (
                        customer_id, transaction_type, amount, balance_after, 
                        reference_id, notes, created_by
                    ) VALUES (
                        :customer_id, 'payment', :amount, :balance_after,
                        :reference_id, :notes, :created_by
                    )
                ");
                $stmt->execute([
                    'customer_id' => $postedCustomerId,
                    'amount' => -$amount, // Negative for credit
                    'balance_after' => $newBalance,
                    'reference_id' => $paymentId,
                    'notes' => $notes,
                    'created_by' => getCurrentUserId()
                ]);

                // Let's capture the payment ID from step 1 to stick in reference_id
                // But wait, step 1 was just executed. I need to capture lastInsertId() right after step 1.
                // Re-writing to capture ID.

                $db->commit();

                setFlashMessage('success', trans('payment_added'));
                redirect('/customers/list.php');

            } catch (Exception $e) {
                $db->rollBack();
                error_log("Record Payment Error: " . $e->getMessage());
                $errors[] = trans('invalid_request');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>💰 <?php echo trans('record_payment'); ?></h2>
    <a href="<?php echo url('/customers/list.php'); ?>" class="btn btn-secondary"><?php echo trans('back'); ?></a>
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
    <div class="card-body">
        <form method="POST">
            <?php echo csrfField(); ?>

            <div class="form-group">
                <label for="customer_id"><?php echo trans('customer_name'); ?> *</label>
                <?php if ($customer): ?>
                    <input type="text" value="<?php echo escape($customer['name']); ?>" disabled class="form-control">
                    <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                    <div class="mt-2">
                        <strong><?php echo trans('balance_due'); ?>:</strong>
                        <span class="text-danger"><?php echo number_format($customer['balance'], 2); ?></span>
                    </div>
                <?php else: ?>
                    <select name="customer_id" id="customer_select" class="form-control" required
                        onchange="updateBalanceInfo(this)">
                        <option value="">-- <?php echo trans('select_customer'); ?> --</option>
                        <?php foreach ($allCustomers as $c): ?>
                            <option value="<?php echo $c['id']; ?>" data-balance="<?php echo $c['balance']; ?>">
                                <?php echo escape($c['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div id="balance_display" class="mt-2" style="display:none;">
                        <strong><?php echo trans('balance'); ?>:</strong> <span id="balance_value"></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="amount"><?php echo trans('amount'); ?> *</label>
                <input type="number" id="amount" name="amount" class="form-control" step="0.01" min="0.01" required>
            </div>

            <div class="form-group">
                <label for="notes"><?php echo trans('notes'); ?></label>
                <textarea id="notes" name="notes" rows="3"></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">✅ <?php echo trans('save'); ?></button>
            </div>
        </form>
    </div>
</div>

<script>
    function updateBalanceInfo(select) {
        const selected = select.options[select.selectedIndex];
        const balance = parseFloat(selected.dataset.balance || 0);
        const display = document.getElementById('balance_display');
        const valueSpan = document.getElementById('balance_value');

        if (select.value) {
            display.style.display = 'block';
            valueSpan.textContent = balance.toFixed(2);
            valueSpan.className = balance > 0 ? 'text-danger' : 'text-success';
        } else {
            display.style.display = 'none';
        }
    }
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>