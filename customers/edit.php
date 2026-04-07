<?php
/**
 * Edit Customer Page
 * 
 * Update customer details.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('edit_customer');

$id = (int) get('id');
if (!$id) {
    redirect('/customers/list.php');
}

// Get customer
$stmt = $db->prepare("SELECT * FROM customers WHERE id = :id");
$stmt->execute(['id' => $id]);
$customer = $stmt->fetch();

if (!$customer) {
    redirect('/customers/list.php');
}

$errors = [];
$name = $customer['name'];
$phone = $customer['phone'];
$address = $customer['address'];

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

        // Check unique phone (exclude current user)
        if ($phone) {
            $stmt = $db->prepare("SELECT id FROM customers WHERE phone = :phone AND id != :id");
            $stmt->execute(['phone' => $phone, 'id' => $id]);
            if ($stmt->fetch()) {
                $errors[] = trans('phone_exists');
            }
        }

        if (empty($errors)) {
            try {
                $stmt = $db->prepare("UPDATE customers SET name = :name, phone = :phone, address = :address WHERE id = :id");
                $stmt->execute([
                    'name' => $name,
                    'phone' => $phone ?: null,
                    'address' => $address ?: null,
                    'id' => $id
                ]);

                setFlashMessage('success', trans('customer_updated'));
                redirect('/customers/list.php');

            } catch (PDOException $e) {
                error_log("Edit Customer Error: " . $e->getMessage());
                $errors[] = trans('invalid_request');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>✏️ <?php echo trans('edit_customer'); ?></h2>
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

            <div class="form-group">
                <label><?php echo trans('balance'); ?></label>
                <input type="text" value="<?php echo number_format($customer['balance'], 2); ?>" disabled
                    class="form-control" style="background-color: #f9f9f9;">
                <small
                    class="text-muted"><?php echo trans('manual_adjustment_warning'); // Reusing warning about auto updates ?></small>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-success"><?php echo trans('save'); ?></button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>