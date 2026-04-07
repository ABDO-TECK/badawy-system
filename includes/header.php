<?php
/**
 * Header Include
 * 
 * Common header for all pages with navigation and user info.
 */

// Get current page for navigation highlighting
$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir = basename(dirname($_SERVER['PHP_SELF']));

// Get user info if logged in
$user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="<?php echo getLang(); ?>" dir="<?php echo getDir(); ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? escape($pageTitle) . ' - ' : ''; ?><?php echo trans('app_name'); ?></title>
    <link rel="stylesheet" href="<?php echo url('/assets/css/style.css'); ?>?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <?php if (getDir() === 'rtl'): ?>
        <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
        <style>
            body {
                font-family: 'Cairo', sans-serif !important;
            }
        </style>
    <?php endif; ?>
</head>

<body>
    <?php if (isLoggedIn()): ?>
        <div class="app-container">
            <!-- Sidebar Navigation -->
            <aside class="sidebar">
                <div class="sidebar-header">
                    <div class="logo">
                        <span class="logo-icon">📦</span>
                        <span class="logo-text"><?php echo trans('app_name'); ?></span>
                    </div>
                </div>

                <nav class="sidebar-nav">
                    <ul>
                        <li
                            class="<?php echo $currentPage === 'index.php' && ($currentDir === 'badawy system' || $currentDir === 'badawy-system') ? 'active' : ''; ?>">
                            <a href="<?php echo url('/index.php'); ?>">
                                <span class="nav-icon">🏠</span>
                                <span><?php echo trans('dashboard'); ?></span>
                            </a>
                        </li>

                        <li class="nav-section"><?php echo trans('products'); ?></li>
                        <li
                            class="<?php echo $currentDir === 'products' && $currentPage === 'list.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/products/list.php'); ?>">
                                <span class="nav-icon">📋</span>
                                <span><?php echo trans('product_list'); ?></span>
                            </a>
                        </li>
                        <?php if (isAdmin()): ?>
                            <li class="<?php echo $currentDir === 'products' && $currentPage === 'add.php' ? 'active' : ''; ?>">
                                <a href="<?php echo url('/products/add.php'); ?>">
                                    <span class="nav-icon">➕</span>
                                    <span><?php echo trans('add_product'); ?></span>
                                </a>
                            </li>
                        <?php endif; ?>

                        <li class="nav-section"><?php echo trans('inventory'); ?></li>
                        <?php if (isAdmin()): ?>
                            <li
                                class="<?php echo $currentDir === 'inventory' && $currentPage === 'stock_in.php' ? 'active' : ''; ?>">
                                <a href="<?php echo url('/inventory/stock_in.php'); ?>">
                                    <span class="nav-icon">📥</span>
                                    <span><?php echo trans('stock_in'); ?></span>
                                </a>
                            </li>
                        <?php endif; ?>
                        <li
                            class="<?php echo $currentDir === 'inventory' && $currentPage === 'history.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/inventory/history.php'); ?>">
                                <span class="nav-icon">📊</span>
                                <span><?php echo trans('movement_history'); ?></span>
                            </a>
                        </li>

                        <li class="nav-section"><?php echo trans('customers'); ?></li>
                        <li
                            class="<?php echo $currentDir === 'customers' && $currentPage === 'list.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/customers/list.php'); ?>">
                                <span class="nav-icon">👥</span>
                                <span><?php echo trans('customer_list'); ?></span>
                            </a>
                        </li>

                        <li class="nav-section"><?php echo trans('suppliers'); ?></li>
                        <li
                            class="<?php echo $currentDir === 'suppliers' && $currentPage === 'list.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/suppliers/list.php'); ?>">
                                <span class="nav-icon">🏭</span>
                                <span><?php echo trans('supplier_list'); ?></span>
                            </a>
                        </li>

                        <li class="nav-section"><?php echo trans('sales'); ?></li>
                        <li
                            class="<?php echo $currentDir === 'sales' && $currentPage === 'create_invoice.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/sales/create_invoice.php'); ?>">
                                <span class="nav-icon">🧾</span>
                                <span><?php echo trans('new_invoice'); ?></span>
                            </a>
                        </li>
                        <li
                            class="<?php echo $currentDir === 'sales' && $currentPage === 'invoices.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/sales/invoices.php'); ?>">
                                <span class="nav-icon">📑</span>
                                <span><?php echo trans('invoices'); ?></span>
                            </a>
                        </li>

                        <li class="nav-section"><?php echo trans('reports'); ?></li>
                        <li
                            class="<?php echo $currentDir === 'reports' && $currentPage === 'inventory.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/reports/inventory.php'); ?>">
                                <span class="nav-icon">📦</span>
                                <span><?php echo trans('inventory_report'); ?></span>
                            </a>
                        </li>
                        <li
                            class="<?php echo $currentDir === 'reports' && $currentPage === 'sales.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/reports/sales.php'); ?>">
                                <span class="nav-icon">💰</span>
                                <span><?php echo trans('sales_report'); ?></span>
                            </a>
                        </li>
                        <li
                            class="<?php echo $currentDir === 'reports' && $currentPage === 'profits.php' ? 'active' : ''; ?>">
                            <a href="<?php echo url('/reports/profits.php'); ?>">
                                <span class="nav-icon">📈</span>
                                <span><?php echo trans('profit_report'); ?></span>
                            </a>
                        </li>

                        <?php if (isAdmin()): ?>
                            <li class="nav-section"><?php echo trans('admin_section'); ?></li>
                            <li class="<?php echo $currentDir === 'products' && $currentPage === 'list.php' && isset($_GET['show_categories']) ? 'active' : ''; ?>">
                                <a href="<?php echo url('/products/list.php?show_categories=1'); ?>">
                                    <span class="nav-icon">🏷️</span>
                                    <span><?php echo trans('categories'); ?></span>
                                </a>
                            </li>
                            <li class="<?php echo $currentDir === 'admin' && $currentPage === 'users.php' ? 'active' : ''; ?>">
                                <a href="<?php echo url('/admin/users.php'); ?>">
                                    <span class="nav-icon">👥</span>
                                    <span><?php echo trans('users'); ?></span>
                                </a>
                            </li>
                            <li
                                class="<?php echo $currentDir === 'admin' && $currentPage === 'settings.php' ? 'active' : ''; ?>">
                                <a href="<?php echo url('/admin/settings.php'); ?>">
                                    <span class="nav-icon">⚙️</span>
                                    <span><?php echo trans('settings'); ?></span>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>

                <div class="sidebar-footer">
                    <div class="user-info">
                        <div class="user-avatar"><?php echo strtoupper(substr($user['full_name'], 0, 1)); ?></div>
                        <div class="user-details">
                            <span class="user-name"><?php echo escape($user['full_name']); ?></span>
                            <span class="user-role"><?php echo ucfirst($user['role']); ?></span>
                        </div>
                    </div>
                    <a href="<?php echo url('/auth/logout.php'); ?>" class="logout-btn" title="<?php echo trans('logout'); ?>">🚪</a>
                </div>
            </aside>

            <!-- Main Content -->
            <main class="main-content">
                <header class="top-header">
                    <div class="header-left">
                        <button class="sidebar-toggle" id="sidebarToggle">☰</button>
                        <h1 class="page-title"><?php echo isset($pageTitle) ? escape($pageTitle) : trans('dashboard'); ?></h1>
                    </div>
                    <div class="header-right">
                        <div class="lang-switch">
                            <?php
                            $queryParams = $_GET;
                            $queryParams['lang'] = getLang() === 'en' ? 'ar' : 'en';
                            $queryString = http_build_query($queryParams);
                            ?>
                            <?php if (getLang() === 'en'): ?>
                                <a href="?<?php echo escape($queryString); ?>" class="lang-btn">🇺🇸 English ➜ 🇪🇬 عربي</a>
                            <?php else: ?>
                                <a href="?<?php echo escape($queryString); ?>" class="lang-btn">🇪🇬 عربي ➜ 🇺🇸 English</a>
                            <?php endif; ?>
                        </div>
                        <span class="current-date"><?php echo date('l, F j, Y'); ?></span>
                    </div>
                </header>

                <div class="content-wrapper">
                    <?php echo displayFlashMessage(); ?>
                <?php else: ?>
                    <div class="auth-container">
                    <?php endif; ?>