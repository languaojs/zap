<?php
/**
 * Part of the Zap PHP Framework.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

require_once BASE_PATH . '/vendor/autoload.php';

$environmentFile = BASE_PATH . DIRECTORY_SEPARATOR . '.env';
if (is_file($environmentFile)) {
    \Zap\Core\Utils\Envy::load($environmentFile);
}