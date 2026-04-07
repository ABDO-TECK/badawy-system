<?php
/**
 * Authentication and Authorization Functions
 * 
 * Handles user authentication, session management, and role-based access control.
 */

// Prevent direct access
if (!defined('SYSTEM_INIT')) {
    die('Direct access not permitted');
}

/**
 * Check if user is logged in
 * @return bool
 */
function isLoggedIn()
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Get current logged in user ID
 * @return int|null
 */
function getCurrentUserId()
{
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current logged in user data
 * @return array|null
 */
function getCurrentUser()
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'],
        'full_name' => $_SESSION['full_name'],
        'role' => $_SESSION['user_role'],
        'email' => $_SESSION['email']
    ];
}

/**
 * Check if current user is admin
 * @return bool
 */
function isAdmin()
{
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

/**
 * Check if current user is employee
 * @return bool
 */
function isEmployee()
{
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'employee';
}

/**
 * Require user to be logged in
 * Redirects to login page if not authenticated
 */
function requireLogin()
{
    if (!isLoggedIn()) {
        setFlashMessage('error', trans('login_required'));
        redirect('/auth/login.php');
    }
}

/**
 * Require user to be admin
 * Redirects to dashboard with error if not admin
 */
function requireAdmin()
{
    requireLogin();

    if (!isAdmin()) {
        setFlashMessage('error', trans('access_denied'));
        redirect('/index.php');
    }
}

/**
 * Login user
 * @param PDO $db
 * @param string $username
 * @param string $password
 * @return array - ['success' => bool, 'message' => string]
 */
function loginUser($db, $username, $password)
{
    try {
        try {
            // Try to select with language column
            $stmt = $db->prepare("SELECT id, username, email, password, full_name, role, is_active, language FROM users WHERE username = :username OR email = :email LIMIT 1");
            $stmt->execute(['username' => $username, 'email' => $username]);
            $user = $stmt->fetch();
        } catch (PDOException $e) {
            // Fallback if language column doesn't exist yet
            $stmt = $db->prepare("SELECT id, username, email, password, full_name, role, is_active FROM users WHERE username = :username OR email = :email LIMIT 1");
            $stmt->execute(['username' => $username, 'email' => $username]);
            $user = $stmt->fetch();
        }

        if (!$user) {
            return ['success' => false, 'message' => trans('invalid_credentials')];
        }

        if (!$user['is_active']) {
            return ['success' => false, 'message' => trans('account_deactivated')];
        }

        if (!password_verify($password, $user['password'])) {
            return ['success' => false, 'message' => trans('invalid_credentials')];
        }

        // Regenerate session ID for security
        session_regenerate_id(true);

        // Set session variables
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['login_time'] = time();

        // Sync Session Language to User Preference if conflict exists
        // If Session is Arabic (user intent) and User is English (default), update User to Arabic
        if (
            isset($_SESSION['lang']) && $_SESSION['lang'] === 'ar' &&
            isset($user['language']) && $user['language'] === 'en'
        ) {
            try {
                $upd = $db->prepare("UPDATE users SET language = 'ar' WHERE id = ?");
                $upd->execute([$user['id']]);
                $user['language'] = 'ar';
            } catch (Exception $e) {
                // Ignore update error
            }
        }

        // Set language preference if available
        if (!empty($user['language'])) {
            $_SESSION['lang'] = $user['language'];
        }

        return ['success' => true, 'message' => trans('login_success')];

    } catch (PDOException $e) {
        error_log("Login Error: " . $e->getMessage());
        // Show detailed error in development (remove in production)
        return ['success' => false, 'message' => trans('error_occurred')];
    }
}

/**
 * Logout user
 */
function logoutUser()
{
    // Clear all session data
    $_SESSION = [];

    // Delete session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    // Destroy session
    session_destroy();
}

/**
 * Create new user
 * @param PDO $db
 * @param array $userData
 * @return array - ['success' => bool, 'message' => string, 'user_id' => int|null]
 */
function createUser($db, $userData)
{
    try {
        // Check if username exists
        $stmt = $db->prepare("SELECT id FROM users WHERE username = :username");
        $stmt->execute(['username' => $userData['username']]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => trans('username_exists'), 'user_id' => null];
        }

        // Check if email exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = :email");
        $stmt->execute(['email' => $userData['email']]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => trans('email_exists'), 'user_id' => null];
        }

        // Hash password
        $hashedPassword = password_hash($userData['password'], PASSWORD_BCRYPT);

        // Insert user
        $stmt = $db->prepare("
            INSERT INTO users (username, email, password, full_name, role, is_active)
            VALUES (:username, :email, :password, :full_name, :role, :is_active)
        ");

        $stmt->execute([
            'username' => $userData['username'],
            'email' => $userData['email'],
            'password' => $hashedPassword,
            'full_name' => $userData['full_name'],
            'role' => $userData['role'],
            'is_active' => $userData['is_active'] ?? 1
        ]);

        $userId = $db->lastInsertId();

        return ['success' => true, 'message' => trans('user_created_success'), 'user_id' => $userId];

    } catch (PDOException $e) {
        error_log("Create User Error: " . $e->getMessage());
        return ['success' => false, 'message' => trans('error_occurred'), 'user_id' => null];
    }
}

/**
 * Update user
 * @param PDO $db
 * @param int $userId
 * @param array $userData
 * @return array - ['success' => bool, 'message' => string]
 */
function updateUser($db, $userId, $userData)
{
    try {
        // Check if username exists for other users
        $stmt = $db->prepare("SELECT id FROM users WHERE username = :username AND id != :id");
        $stmt->execute(['username' => $userData['username'], 'id' => $userId]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => trans('username_exists')];
        }

        // Check if email exists for other users
        $stmt = $db->prepare("SELECT id FROM users WHERE email = :email AND id != :id");
        $stmt->execute(['email' => $userData['email'], 'id' => $userId]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => trans('email_exists')];
        }

        // Build update query
        if (!empty($userData['password'])) {
            $hashedPassword = password_hash($userData['password'], PASSWORD_BCRYPT);
            $stmt = $db->prepare("
                UPDATE users 
                SET username = :username, email = :email, password = :password, 
                    full_name = :full_name, role = :role, is_active = :is_active
                WHERE id = :id
            ");
            $stmt->execute([
                'id' => $userId,
                'username' => $userData['username'],
                'email' => $userData['email'],
                'password' => $hashedPassword,
                'full_name' => $userData['full_name'],
                'role' => $userData['role'],
                'is_active' => $userData['is_active']
            ]);
        } else {
            $stmt = $db->prepare("
                UPDATE users 
                SET username = :username, email = :email, 
                    full_name = :full_name, role = :role, is_active = :is_active
                WHERE id = :id
            ");
            $stmt->execute([
                'id' => $userId,
                'username' => $userData['username'],
                'email' => $userData['email'],
                'full_name' => $userData['full_name'],
                'role' => $userData['role'],
                'is_active' => $userData['is_active']
            ]);
        }

        return ['success' => true, 'message' => trans('user_updated_success')];

    } catch (PDOException $e) {
        error_log("Update User Error: " . $e->getMessage());
        return ['success' => false, 'message' => trans('error_occurred')];
    }
}

/**
 * Delete user
 * @param PDO $db
 * @param int $userId
 * @return array - ['success' => bool, 'message' => string]
 */
function deleteUser($db, $userId)
{
    try {
        // Prevent deleting own account
        if ($userId == getCurrentUserId()) {
            return ['success' => false, 'message' => trans('cannot_delete_own')];
        }

        // Check if user has related records (soft delete instead)
        $stmt = $db->prepare("UPDATE users SET is_active = 0 WHERE id = :id");
        $stmt->execute(['id' => $userId]);

        return ['success' => true, 'message' => trans('user_deleted_success')];

    } catch (PDOException $e) {
        error_log("Delete User Error: " . $e->getMessage());
        return ['success' => false, 'message' => trans('error_occurred')];
    }
}

/**
 * Get all users
 * @param PDO $db
 * @param bool $activeOnly
 * @return array
 */
function getAllUsers($db, $activeOnly = false)
{
    try {
        $sql = "SELECT id, username, email, full_name, role, is_active, created_at FROM users";
        if ($activeOnly) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY created_at DESC";

        $stmt = $db->query($sql);
        return $stmt->fetchAll();

    } catch (PDOException $e) {
        error_log("Get Users Error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get user by ID
 * @param PDO $db
 * @param int $userId
 * @return array|null
 */
function getUserById($db, $userId)
{
    try {
        $stmt = $db->prepare("SELECT id, username, email, full_name, role, is_active, created_at FROM users WHERE id = :id");
        $stmt->execute(['id' => $userId]);
        return $stmt->fetch();

    } catch (PDOException $e) {
        error_log("Get User Error: " . $e->getMessage());
        return null;
    }
}
