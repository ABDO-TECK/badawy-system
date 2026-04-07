<?php
/**
 * Edit Supplier Page
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('edit_supplier');

$supplierId = (int) get('id');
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
$name = $supplier['name'];
$phone = $supplier['phone'];
$address = $supplier['address'];

if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        $name = post('name');
        $phone = post('phone');
        $address = post('address');

        if (empty($name)) {
            $errors[] = trans('fullname_required');
        }

        // Check if phone exists (exclude current supplier)
        if ($phone) {
            $stmt = $db->prepare("SELECT id FROM suppliers WHERE phone = :phone AND id != :id");
            $stmt->execute(['phone' => $phone, 'id' => $supplierId]);
            if ($stmt->fetch()) {
                $errors[] = trans('phone_exists');
            }
        }

        if (empty($errors)) {
            try {
                $stmt = $db->prepare("UPDATE suppliers SET name = :name, phone = :phone, address = :address WHERE id = :id");
                $stmt->execute([
                    'name' => $name,
                    'phone' => $phone ?: null,
                    'address' => $address ?: null,
                    'id' => $supplierId
                ]);

                setFlashMessage('success', trans('supplier_updated'));
                redirect('/suppliers/list.php');

            } catch (PDOException $e) {
                error_log("Edit Supplier Error: " . $e->getMessage());
                $errors[] = trans('invalid_request');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>✏️ <?php echo trans('edit_supplier'); ?></h2>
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
    <div class="card-body">
        <form method="POST">
            <?php echo csrfField(); ?>

            <div class="form-group">
                <label for="name"><?php echo trans('name'); ?> *</label>
                <input type="text" id="name" name="name" value="<?php echo escape($name); ?>" required>
            </div>

            <div class="form-group">
                <label for="phone"><?php echo trans('supplier_phone'); ?></label>
                <input type="tel" id="phone" name="phone" value="<?php echo escape($phone); ?>">
            </div>

            <div class="form-group">
                <label for="address"><?php echo trans('supplier_address'); ?></label>
                <textarea id="address" name="address" rows="3"><?php echo escape($address); ?></textarea>
            </div>

            <!-- Current Balance (Read Only) -->
            <div class="form-group">
                <label><?php echo trans('current_balance'); ?></label>
                <div style="padding: 10px; background: #f8f9fa; border-radius: 5px;">
                    <?php
                    $balance = $supplier['balance'];
                    $balanceClass = $balance > 0 ? 'text-danger' : ($balance < 0 ? 'text-success' : '');
                    ?>
                    <span class="<?php echo $balanceClass; ?>" style="font-weight: bold; font-size: 18px;">
                        <?php echo number_format(abs($balance), 2); ?>
                    </span>
                    <span class="text-muted">
                        (<?php echo $balance > 0 ? trans('we_owe_supplier') : ($balance < 0 ? trans('supplier_owes_us') : '-'); ?>)
                    </span>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success"><?php echo trans('save'); ?></button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>