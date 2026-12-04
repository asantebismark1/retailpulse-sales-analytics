<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Helpers.php';

// Autoload models and services on demand
spl_autoload_register(function ($class) {
    foreach (['/../models/', '/../services/'] as $dir) {
        $file = __DIR__ . $dir . $class . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});
