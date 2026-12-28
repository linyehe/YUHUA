<?php
/**
 * Plugin Name: YUHUA 管理工作台
 * Description: 产品、内容设置和询盘管理。业务资料独立于主题；未知值不自动补全。
 * Version: 0.1.0
 */
defined('ABSPATH') || exit;
define('YH_MANAGER_DIR', __DIR__);
require_once __DIR__ . '/products.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/inquiries.php';
require_once __DIR__ . '/floating-contact.php';
require_once __DIR__ . '/label-workbench.php';
require_once __DIR__ . '/admin-guide.php';
require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/product-menu.php';
require_once __DIR__ . '/analytics.php';
require_once __DIR__ . '/lead-screening.php';
