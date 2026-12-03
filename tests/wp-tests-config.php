<?php

declare(strict_types=1);

// The core test installer recreates its tables. Always use the dedicated FAUdir test database.
define('DB_NAME', 'rrze_faudir_tests');
define('DB_USER', getenv('WP_TESTS_DB_USER') ?: 'root');
define('DB_PASSWORD', (string) getenv('WP_TESTS_DB_PASSWORD'));
define('DB_HOST', getenv('WP_TESTS_DB_HOST') ?: 'localhost');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
$table_prefix = 'wptests_';

define('ABSPATH', rtrim(getenv('WP_CORE_DIR') ?: dirname(__DIR__, 4), '/\\') . '/');
define('WP_CONTENT_DIR', sys_get_temp_dir() . '/rrze-faudir-test-content');
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('WP_TESTS_DOMAIN', 'faudir.example.org');
define('WP_TESTS_EMAIL', 'admin@example.org');
define('WP_TESTS_TITLE', 'FAUdir integration tests');
define('WP_PHP_BINARY', PHP_BINARY);
define('WP_DEBUG', true);
