<?php
/**
 * Helper Functions
 * 
 * Contains utility functions used throughout the application.
 */

// Prevent direct access
if (!defined('SYSTEM_INIT')) {
    die('Direct access not permitted');
}

/**
 * Sanitize user input
 * @param string $data - Input data to sanitize
 * @return string - Sanitized data
 */
function sanitize($data)
{
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Sanitize for output (prevent XSS)
 * @param string $data
 * @return string
 */
function escape($data)
{
    return htmlspecialchars($data ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency with symbol
 * @param float $amount
 * @param string $currency
 * @return string
 */
function formatCurrency($amount, $currency = 'EGP')
{
    return number_format((float) ($amount ?? 0), 2) . ' ' . $currency;
}

/**
 * Redirect to another page
 * @param string $path - Path relative to project root (e.g., '/auth/login.php')
 */
function redirect($path)
{
    header("Location: " . url($path));
    exit();
}

/**
 * Generate URL with base path
 * @param string $path - Path relative to project root
 * @return string - Full URL
 */
function url($path = '')
{
    static $basePath = null;

    if ($basePath === null) {
        // Get the script name relative to document root
        $scriptName = $_SERVER['SCRIPT_NAME'];

        // We need to find the project folder
        // The project folder is where config/init.php resides
        // We can calculate this from BASE_PATH vs DOCUMENT_ROOT
        $documentRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/');
        $projectRoot = rtrim(str_replace('\\', '/', BASE_PATH), '/');

        // Get the relative path from document root to project
        if (strpos($projectRoot, $documentRoot) === 0) {
            $basePath = substr($projectRoot, strlen($documentRoot));
        } else {
            // Fallback: extract from script name
            $parts = explode('/', trim($scriptName, '/'));
            if (count($parts) > 1) {
                $basePath = '/' . $parts[0];
            } else {
                $basePath = '';
            }
        }
    }

    // Ensure path starts with /
    if ($path && $path[0] !== '/') {
        $path = '/' . $path;
    }

    return $basePath . $path;
}

/**
 * Get current language
 * @return string 'en' or 'ar'
 */
function getLang()
{
    return $_SESSION['lang'] ?? 'en';
}

/**
 * Get current direction (ltr or rtl)
 * @return string
 */
function getDir()
{
    return getLang() === 'ar' ? 'rtl' : 'ltr';
}

/**
 * Translate a key
 * @param string $key
 * @return string
 */
function trans($key)
{
    static $translations = null;
    static $currentLang = null;

    $lang = getLang();

    // Load translations if not loaded or lang changed
    if ($translations === null || $currentLang !== $lang) {
        $file = BASE_PATH . "/lang/{$lang}.php";
        if (file_exists($file)) {
            $translations = require $file;
        } else {
            $translations = [];
        }
        $currentLang = $lang;
    }

    return $translations[$key] ?? $key;
}

/**
 * Set a flash message to be displayed on next page load
 * @param string $type - success, error, warning, info
 * @param string $message
 */
function setFlashMessage($type, $message)
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Get and clear flash message
 * @return array|null
 */
function getFlashMessage()
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Display flash message HTML
 * @return string
 */
function displayFlashMessage()
{
    $flash = getFlashMessage();
    if ($flash) {
        $type = escape($flash['type']);
        $message = escape($flash['message']);
        return "<div class='alert alert-{$type}'>{$message}</div>";
    }
    return '';
}

/**
 * Check if request is POST
 * @return bool
 */
function isPost()
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/**
 * Get POST value with default
 * @param string $key
 * @param mixed $default
 * @return mixed
 */
function post($key, $default = '')
{
    return isset($_POST[$key]) ? sanitize($_POST[$key]) : $default;
}

/**
 * Get GET value with default
 * @param string $key
 * @param mixed $default
 * @return mixed
 */
function get($key, $default = '')
{
    return isset($_GET[$key]) ? sanitize($_GET[$key]) : $default;
}

/**
 * Generate CSRF token
 * @return string
 */
function generateCSRFToken()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token
 * @param string $token
 * @return bool
 */
function validateCSRFToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Generate CSRF token input field
 * @return string
 */
function csrfField()
{
    return '<input type="hidden" name="csrf_token" value="' . generateCSRFToken() . '">';
}

/**
 * Format date for display
 * @param string $date
 * @param string $format
 * @return string
 */
function formatDate($date, $format = 'd/m/Y h:i A')
{
    $formatted = date($format, strtotime($date));

    // Localize AM/PM if language is Arabic
    if (getLang() === 'ar') {
        $formatted = str_replace(
            ['AM', 'PM', 'am', 'pm'],
            ['ص', 'م', 'ص', 'م'],
            $formatted
        );
    }

    return $formatted;
}

/**
 * Format date for input fields
 * @param string $date
 * @return string
 */
function formatDateForInput($date)
{
    return date('Y-m-d', strtotime($date));
}

/**
 * Generate unique invoice number
 * @param PDO $db
 * @return string
 */
function generateInvoiceNumber($db)
{
    $year = date('Y');

    // Get the last invoice number for this year
    $stmt = $db->prepare("SELECT invoice_number FROM invoices WHERE invoice_number LIKE :prefix ORDER BY id DESC LIMIT 1");
    $prefix = "INV-{$year}-%";
    $stmt->execute(['prefix' => $prefix]);
    $lastInvoice = $stmt->fetch();

    if ($lastInvoice) {
        // Extract the number part and increment
        $parts = explode('-', $lastInvoice['invoice_number']);
        $lastNumber = (int) end($parts);
        $newNumber = $lastNumber + 1;
    } else {
        $newNumber = 1;
    }

    return sprintf("INV-%s-%04d", $year, $newNumber);
}

/**
 * Handle file upload
 * @param array $file - $_FILES['field']
 * @param string $uploadDir
 * @param array $allowedTypes
 * @param int $maxSize - Max size in bytes
 * @return array - ['success' => bool, 'filename' => string|null, 'error' => string|null]
 */
function handleFileUpload($file, $uploadDir = 'assets/uploads/', $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'], $maxSize = 5242880)
{
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'filename' => null, 'error' => trans('upload_failed')];
    }

    // Check file size
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'filename' => null, 'error' => trans('file_too_large')];
    }

    // Check file type
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    if (!in_array($mimeType, $allowedTypes)) {
        return ['success' => false, 'filename' => null, 'error' => trans('invalid_file_type')];
    }

    // Create upload directory if it doesn't exist
    $fullPath = __DIR__ . '/../' . $uploadDir;
    if (!is_dir($fullPath)) {
        mkdir($fullPath, 0755, true);
    }

    // Generate unique filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid() . '_' . time() . '.' . $extension;

    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $fullPath . $filename)) {
        return ['success' => true, 'filename' => $uploadDir . $filename, 'error' => null];
    }

    return ['success' => false, 'filename' => null, 'error' => 'Failed to save file'];
}

/**
 * Delete uploaded file
 * @param string $filePath
 * @return bool
 */
function deleteUploadedFile($filePath)
{
    $fullPath = __DIR__ . '/../' . $filePath;
    if (file_exists($fullPath)) {
        return unlink($fullPath);
    }
    return false;
}

/**
 * Get base URL
 * @return string
 */
function baseUrl()
{
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $scriptPath = dirname($_SERVER['SCRIPT_NAME']);

    // Get the root path of the project
    $rootPath = str_replace(basename(dirname($_SERVER['SCRIPT_NAME'])), '', $scriptPath);

    return $protocol . '://' . $host . $rootPath;
}

/**
 * Check if string is valid JSON
 * @param string $string
 * @return bool
 */
function isJson($string)
{
    json_decode($string);
    return json_last_error() === JSON_ERROR_NONE;
}

/**
 * Calculate profit
 * @param float $salePrice
 * @param float $costPrice
 * @param int $quantity
 * @return float
 */
function calculateProfit($salePrice, $costPrice, $quantity)
{
    return ($salePrice - $costPrice) * $quantity;
}

/**
 * Get pagination data
 * @param int $totalItems
 * @param int $currentPage
 * @param int $perPage
 * @return array
 */
function getPagination($totalItems, $currentPage = 1, $perPage = 10)
{
    $totalPages = ceil($totalItems / $perPage);
    $currentPage = max(1, min($currentPage, $totalPages));
    $offset = ($currentPage - 1) * $perPage;

    return [
        'total_items' => $totalItems,
        'per_page' => $perPage,
        'current_page' => $currentPage,
        'total_pages' => $totalPages,
        'offset' => $offset,
        'has_prev' => $currentPage > 1,
        'has_next' => $currentPage < $totalPages
    ];
}

/**
 * Render pagination HTML
 * @param array $pagination
 * @param string $baseUrl
 * @return string
 */
function renderPagination($pagination, $baseUrl)
{
    if ($pagination['total_pages'] <= 1) {
        return '';
    }

    $html = '<nav class="pagination-nav"><ul class="pagination">';

    // Previous button
    if ($pagination['has_prev']) {
        $prevPage = $pagination['current_page'] - 1;
        $html .= "<li><a href='{$baseUrl}?page={$prevPage}'>&laquo; " . trans('previous') . "</a></li>";
    }

    // Page numbers
    for ($i = 1; $i <= $pagination['total_pages']; $i++) {
        $activeClass = $i === $pagination['current_page'] ? 'active' : '';
        $html .= "<li class='{$activeClass}'><a href='{$baseUrl}?page={$i}'>{$i}</a></li>";
    }

    // Next button
    if ($pagination['has_next']) {
        $nextPage = $pagination['current_page'] + 1;
        $html .= "<li><a href='{$baseUrl}?page={$nextPage}'>" . trans('next') . " &raquo;</a></li>";
    }

    $html .= '</ul></nav>';

    return $html;
}
