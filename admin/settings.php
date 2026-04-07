<?php
/**
 * Admin Settings Page
 * 
 * Manage system-wide settings like company name, currency, etc.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();
requireAdmin();

$db = getDB();
$pageTitle = trans('system_settings');

$errors = [];
$success = false;

// Handle form submission
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        $settings = [
            'company_name' => post('company_name'),
            'company_phone' => post('company_phone'),
            'company_address' => post('company_address'),
            'currency' => post('currency'),
        ];

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value) ON DUPLICATE KEY UPDATE setting_value = :value");

            foreach ($settings as $key => $value) {
                $stmt->execute(['key' => $key, 'value' => $value]);
            }

            $db->commit();
            setFlashMessage('success', trans('settings_updated_success'));
            redirect('/admin/settings.php');

        } catch (Exception $e) {
            $db->rollBack();
            error_log("Settings Update Error: " . $e->getMessage());
            $errors[] = trans('error_occurred');
        }
    }
}

// Get current settings
$stmt = $db->query("SELECT setting_key, setting_value FROM settings");
$currentSettings = [];
while ($row = $stmt->fetch()) {
    $currentSettings[$row['setting_key']] = $row['setting_value'];
}

include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h3>⚙️ <?php echo trans('system_settings'); ?></h3>
    </div>
    <div class="card-body">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo escape($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST">
            <?php echo csrfField(); ?>

            <div class="form-section-title"><?php echo trans('company_info'); ?></div>

            <div class="form-group">
                <label for="company_name"><?php echo trans('company_name'); ?></label>
                <input type="text" id="company_name" name="company_name"
                    value="<?php echo escape($currentSettings['company_name'] ?? ''); ?>" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="company_phone"><?php echo trans('company_phone'); ?></label>
                    <input type="text" id="company_phone" name="company_phone"
                        value="<?php echo escape($currentSettings['company_phone'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="company_address"><?php echo trans('company_address'); ?></label>
                    <input type="text" id="company_address" name="company_address"
                        value="<?php echo escape($currentSettings['company_address'] ?? ''); ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="currency"><?php echo trans('currency'); ?></label>
                <input type="text" id="currency" name="currency"
                    value="<?php echo escape($currentSettings['currency'] ?? 'EGP'); ?>" required>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg"><?php echo trans('save'); ?></button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>