<?php
/**
 * Add Customer Page
 * 
 * Manually add a new customer with optional opening balance.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('add_customer');

$errors = [];
$name = '';
$phone = '';
$address = '';
$openingBalance = 0;
$balanceType = 'debit'; // debit = customer owes us, credit = we owe customer

if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        $name = post('name');
        $phone = post('phone');
        $address = post('address');
        $openingBalance = abs((float) post('opening_balance', 0));
        $balanceType = post('balance_type', 'debit');

        if (empty($name)) {
            $errors[] = trans('fullname_required');
        }

        // Check if phone exists
        if ($phone) {
            $stmt = $db->prepare("SELECT id FROM customers WHERE phone = :phone");
            $stmt->execute(['phone' => $phone]);
            if ($stmt->fetch()) {
                $errors[] = trans('phone_exists');
            }
        }

        if (empty($errors)) {
            try {
                $db->beginTransaction();

                // Calculate actual balance (positive = debit, negative = credit)
                $actualBalance = ($balanceType === 'credit') ? -$openingBalance : $openingBalance;

                // Insert customer
                $stmt = $db->prepare("INSERT INTO customers (name, phone, address, balance) VALUES (:name, :phone, :address, :balance)");
                $stmt->execute([
                    'name' => $name,
                    'phone' => $phone ?: null,
                    'address' => $address ?: null,
                    'balance' => $actualBalance
                ]);
                $customerId = $db->lastInsertId();

                // Log opening balance transaction if not zero
                if ($openingBalance > 0) {
                    $stmt = $db->prepare("
                        INSERT INTO customer_transactions (
                            customer_id, transaction_type, amount, balance_after, 
                            reference_id, notes, created_by
                        ) VALUES (
                            :customer_id, 'opening_balance', :amount, :balance_after,
                            :reference_id, :notes, :created_by
                        )
                    ");
                    $stmt->execute([
                        'customer_id' => $customerId,
                        'amount' => $actualBalance, // Positive for debit, negative for credit
                        'balance_after' => $actualBalance,
                        'reference_id' => null,
                        'notes' => trans('opening_balance'),
                        'created_by' => getCurrentUserId()
                    ]);
                }

                $db->commit();
                setFlashMessage('success', trans('customer_added'));
                redirect('/customers/list.php');

            } catch (PDOException $e) {
                $db->rollBack();
                error_log("Add Customer Error: " . $e->getMessage());
                $errors[] = trans('invalid_request');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>➕ <?php echo trans('add_customer'); ?></h2>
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
                <label for="name"><?php echo trans('name'); ?> *</label>
                <input type="text" id="name" name="name" value="<?php echo escape($name); ?>" required>
            </div>

            <div class="form-group">
                <label for="phone"><?php echo trans('customer_phone'); ?></label>
                <input type="tel" id="phone" name="phone" value="<?php echo escape($phone); ?>">
            </div>

            <div class="form-group">
                <label for="address"><?php echo trans('customer_address'); ?></label>
                <textarea id="address" name="address" rows="3"><?php echo escape($address); ?></textarea>
            </div>

            <!-- Opening Balance Section -->
            <div class="card" style="background: #f8f9fa; margin-top: 20px;">
                <div class="card-header">
                    <h3>💰 <?php echo trans('opening_balance'); ?> (<?php echo trans('optional'); ?>)</h3>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group" style="flex: 2;">
                            <label for="opening_balance"><?php echo trans('amount'); ?></label>
                            <input type="number" id="opening_balance" name="opening_balance" 
                                   value="<?php echo escape($openingBalance); ?>" min="0" step="0.01" placeholder="0.00">
                        </div>
                        <div class="form-group" style="flex: 1;">
                            <label><?php echo trans('transaction_type'); ?></label>
                            <div class="radio-group" style="margin-top: 8px;">
                                <label class="radio-label">
                                    <input type="radio" name="balance_type" value="debit" 
                                           <?php echo $balanceType === 'debit' ? 'checked' : ''; ?>>
                                    <span style="color: #C0392B;">🔺 <?php echo trans('debit'); ?></span>
                                </label>
                                <label class="radio-label">
                                    <input type="radio" name="balance_type" value="credit"
                                           <?php echo $balanceType === 'credit' ? 'checked' : ''; ?>>
                                    <span style="color: #27AE60;">🔻 <?php echo trans('credit'); ?></span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <small class="text-muted">
                        <?php echo trans('debit'); ?>: <?php echo trans('customer_owes_you'); ?> | 
                        <?php echo trans('credit'); ?>: <?php echo trans('you_owe_customer'); ?>
                    </small>
                </div>
            </div>

            <div class="form-actions" style="margin-top: 20px;">
                <button type="submit" class="btn btn-success"><?php echo trans('save'); ?></button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>