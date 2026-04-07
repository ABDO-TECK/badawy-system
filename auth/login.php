<?php
/**
 * Login Page
 * 
 * Handles user authentication with session-based login.
 */

require_once __DIR__ . '/../config/init.php';

// Redirect if already logged in
if (isLoggedIn()) {
    redirect('/index.php');
}

$error = '';

// Handle login form submission
if (isPost()) {
    // Validate CSRF token
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = trans('invalid_request');
    } else {
        $username = post('username');
        $password = $_POST['password'] ?? ''; // Don't sanitize password

        if (empty($username) || empty($password)) {
            $error = trans('enter_both_fields');
        } else {
            $db = getDB();
            $result = loginUser($db, $username, $password);

            if ($result['success']) {
                setFlashMessage('success', sprintf(trans('welcome_user'), escape($_SESSION['full_name'])));
                redirect('/index.php');
            } else {
                $error = $result['message'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo getLang(); ?>" dir="<?php echo getDir(); ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo trans('login'); ?> - <?php echo trans('app_name'); ?></title>
    <link rel="stylesheet" href="<?php echo url('/assets/css/style.css'); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <?php if (getDir() === 'rtl'): ?>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Cairo', sans-serif !important; }</style>
    <?php endif; ?>
</head>

<body class="login-page">
    <div class="login-container">
        <div class="login-box">
            <div class="login-header">
                <div class="login-logo">📦</div>
                <h1><?php echo trans('app_name'); ?></h1>
                <p><?php echo trans('inv_sales_mgmt'); ?></p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo escape($error); ?></div>
            <?php endif; ?>

            <form method="POST" action="" class="login-form">
                <?php echo csrfField(); ?>

                <div class="form-group">
                    <label for="username"><?php echo trans('username'); ?></label>
                    <input type="text" id="username" name="username" value="<?php echo escape(post('username')); ?>"
                        placeholder="<?php echo trans('enter_username'); ?>" required autofocus>
                </div>

                <div class="form-group">
                    <label for="password"><?php echo trans('password'); ?></label>
                    <input type="password" id="password" name="password"
                        placeholder="<?php echo trans('enter_password'); ?>" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">
                    <?php echo trans('login_btn'); ?>
                </button>
            </form>

            <div class="login-footer">
                <p class="text-muted"><?php echo trans('default_credentials'); ?></p>
            </div>
        </div>
    </div>
</body>

</html>