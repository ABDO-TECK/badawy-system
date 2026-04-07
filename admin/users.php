<?php
/**
 * User Management Page (Admin Only)
 * 
 * CRUD operations for managing system users.
 */

require_once __DIR__ . '/../config/init.php';

// Require admin access
requireAdmin();

$db = getDB();
$pageTitle = trans('user_management');

// Handle form submissions
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', trans('invalid_request'));
        redirect('/admin/users.php');
    }

    $action = post('action');

    switch ($action) {
        case 'create':
            $userData = [
                'username' => post('username'),
                'email' => post('email'),
                'password' => $_POST['password'] ?? '',
                'full_name' => post('full_name'),
                'role' => post('role'),
                'is_active' => post('is_active', 1)
            ];

            // Validation
            $errors = [];
            if (empty($userData['username']))
                $errors[] = trans('username_required');
            if (empty($userData['email']))
                $errors[] = trans('email_required');
            if (empty($userData['password']))
                $errors[] = trans('password_required');
            if (strlen($userData['password']) < 6)
                $errors[] = trans('password_min_length');
            if (empty($userData['full_name']))
                $errors[] = trans('fullname_required');
            if (!filter_var($userData['email'], FILTER_VALIDATE_EMAIL))
                $errors[] = trans('invalid_email_format');

            if (!empty($errors)) {
                setFlashMessage('error', implode('<br>', $errors));
            } else {
                $result = createUser($db, $userData);
                setFlashMessage($result['success'] ? 'success' : 'error', $result['success'] ? trans('user_created_success') : $result['message']);
            }
            break;

        case 'update':
            $userId = (int) post('user_id');
            $userData = [
                'username' => post('username'),
                'email' => post('email'),
                'password' => $_POST['password'] ?? '',
                'full_name' => post('full_name'),
                'role' => post('role'),
                'is_active' => post('is_active', 0)
            ];

            // Validation
            $errors = [];
            if (empty($userData['username']))
                $errors[] = trans('username_required');
            if (empty($userData['email']))
                $errors[] = trans('email_required');
            if (!empty($userData['password']) && strlen($userData['password']) < 6) {
                $errors[] = trans('password_min_length');
            }
            if (empty($userData['full_name']))
                $errors[] = trans('fullname_required');

            if (!empty($errors)) {
                setFlashMessage('error', implode('<br>', $errors));
            } else {
                $result = updateUser($db, $userId, $userData);
                setFlashMessage($result['success'] ? 'success' : 'error', $result['success'] ? trans('user_updated_success') : $result['message']);
            }
            break;

        case 'delete':
            $userId = (int) post('user_id');
            $result = deleteUser($db, $userId);
            setFlashMessage($result['success'] ? 'success' : 'error', $result['success'] ? trans('user_deleted_success') : $result['message']);
            break;
    }

    redirect('/admin/users.php');
}

// Get all users
$users = getAllUsers($db);

// Get user for editing if ID provided
$editUser = null;
if (isset($_GET['edit'])) {
    $editUser = getUserById($db, (int) $_GET['edit']);
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="showModal('addUserModal')">
        ➕ <?php echo trans('add_new_user'); ?>
    </button>
</div>

<!-- Users Table -->
<div class="card">
    <div class="card-header">
        <h3><?php echo trans('all_users'); ?></h3>
    </div>
    <div class="card-body">
        <table class="table">
            <thead>
                <tr>
                    <th><?php echo trans('id_col'); ?></th>
                    <th><?php echo trans('username'); ?></th>
                    <th><?php echo trans('full_name'); ?></th>
                    <th><?php echo trans('email'); ?></th>
                    <th><?php echo trans('role'); ?></th>
                    <th><?php echo trans('user_status'); ?></th>
                    <th><?php echo trans('created'); ?></th>
                    <th><?php echo trans('actions'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo $user['id']; ?></td>
                        <td><?php echo escape($user['username']); ?></td>
                        <td><?php echo escape($user['full_name']); ?></td>
                        <td><?php echo escape($user['email']); ?></td>
                        <td>
                            <span class="badge badge-<?php echo $user['role'] === 'admin' ? 'primary' : 'info'; ?>">
                                <?php echo trans($user['role']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo $user['is_active'] ? 'success' : 'danger'; ?>">
                                <?php echo $user['is_active'] ? trans('active') : trans('inactive'); ?>
                            </span>
                        </td>
                        <td><?php echo formatDate($user['created_at'], 'd/m/Y'); ?></td>
                        <td class="actions">
                            <button type="button" class="btn btn-sm btn-secondary"
                                onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)">
                                ✏️ <?php echo trans('edit'); ?>
                            </button>
                            <?php if ($user['id'] != getCurrentUserId()): ?>
                                <form method="POST" style="display:inline;"
                                    onsubmit="return confirm('<?php echo trans('confirm_deactivate_user'); ?>');">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">🗑️</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add User Modal -->
<div id="addUserModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?php echo trans('add_new_user'); ?></h3>
            <button type="button" class="modal-close" onclick="hideModal('addUserModal')">&times;</button>
        </div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="create">

            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_username"><?php echo trans('username'); ?> *</label>
                        <input type="text" id="add_username" name="username" required>
                    </div>
                    <div class="form-group">
                        <label for="add_email"><?php echo trans('email'); ?> *</label>
                        <input type="email" id="add_email" name="email" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="add_full_name"><?php echo trans('full_name'); ?> *</label>
                    <input type="text" id="add_full_name" name="full_name" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="add_password"><?php echo trans('password'); ?> *</label>
                        <input type="password" id="add_password" name="password" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label for="add_role"><?php echo trans('role'); ?> *</label>
                        <select id="add_role" name="role" required>
                            <option value="employee"><?php echo trans('employee'); ?></option>
                            <option value="admin"><?php echo trans('admin'); ?></option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_active" value="1" checked>
                        <?php echo trans('active'); ?>
                    </label>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary"
                    onclick="hideModal('addUserModal')"><?php echo trans('cancel'); ?></button>
                <button type="submit" class="btn btn-primary"><?php echo trans('create_user'); ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div id="editUserModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?php echo trans('edit_user'); ?></h3>
            <button type="button" class="modal-close" onclick="hideModal('editUserModal')">&times;</button>
        </div>
        <form method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="user_id" id="edit_user_id">

            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_username"><?php echo trans('username'); ?> *</label>
                        <input type="text" id="edit_username" name="username" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_email"><?php echo trans('email'); ?> *</label>
                        <input type="email" id="edit_email" name="email" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_full_name"><?php echo trans('full_name'); ?> *</label>
                    <input type="text" id="edit_full_name" name="full_name" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_password"><?php echo trans('password'); ?>
                            (<?php echo trans('password_blank_instruction'); ?>)</label>
                        <input type="password" id="edit_password" name="password" minlength="6">
                    </div>
                    <div class="form-group">
                        <label for="edit_role"><?php echo trans('role'); ?> *</label>
                        <select id="edit_role" name="role" required>
                            <option value="employee"><?php echo trans('employee'); ?></option>
                            <option value="admin"><?php echo trans('admin'); ?></option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_active" id="edit_is_active" value="1">
                        <?php echo trans('active'); ?>
                    </label>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary"
                    onclick="hideModal('editUserModal')"><?php echo trans('cancel'); ?></button>
                <button type="submit" class="btn btn-primary"><?php echo trans('update_user'); ?></button>
            </div>
        </form>
    </div>
</div>

<script>
    function editUser(user) {
        document.getElementById('edit_user_id').value = user.id;
        document.getElementById('edit_username').value = user.username;
        document.getElementById('edit_email').value = user.email;
        document.getElementById('edit_full_name').value = user.full_name;
        document.getElementById('edit_role').value = user.role;
        document.getElementById('edit_is_active').checked = user.is_active == 1;
        document.getElementById('edit_password').value = '';

        showModal('editUserModal');
    }
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>