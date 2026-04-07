<?php
/**
 * Redirect: category management has moved to the products list page.
 */
require_once __DIR__ . '/../config/init.php';
redirect('/products/list.php?show_categories=1');
