<?php

declare(strict_types=1);

use PHPUnit\Framework\Assert;

$suite = getenv('WP_TESTS_DIR') ?: getenv('WP_PHPUNIT__DIR');
if (!$suite || !is_readable($suite . '/includes/functions.php')) {
    throw new RuntimeException('Install the test dependencies with composer install --working-dir=tests.');
}
define('WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php');
require_once $suite . '/includes/functions.php';

/**
 * Load the plugin and optionally The SEO Framework in the isolated test site.
 */
function rrze_faudir_test_load_plugin(): void {
    $tsf = getenv('RRZE_FAUDIR_TSF_FILE');
    if ($tsf) {
        if (wp_is_stream($tsf) || !path_is_absolute($tsf) || !is_readable($tsf) || basename($tsf) !== 'autodescription.php') {
            throw new RuntimeException('RRZE_FAUDIR_TSF_FILE must point to an absolute, readable autodescription.php.');
        }
        require_once $tsf;
    }
    require_once dirname(__DIR__) . '/rrze-faudir.php';
}

/**
 * Prevent external traffic while preserving responses supplied by HTTP fixtures.
 *
 * @param mixed $response Response from an earlier pre_http_request filter.
 * @return mixed The fixture response or a local transport error.
 */
function rrze_faudir_test_block_http($response) {
    return $response === false ? new WP_Error('unexpected_http', 'HTTP request has no test fixture.') : $response;
}

/**
 * Check that a repeated section reuses its markup but labels itself with its own heading.
 *
 * @param string $first Original section.
 * @param string $cached Second rendering of the same block or shortcode.
 */
function rrze_faudir_assert_cached_section(string $first, string $cached): void {
    $ids = [];
    foreach ([$first, $cached] as $html) {
        $tags = new WP_HTML_Tag_Processor($html);
        Assert::assertTrue($tags->next_tag('SECTION'));
        $id = $tags->get_attribute('aria-labelledby');
        Assert::assertNotEmpty($id);
        Assert::assertTrue($tags->next_tag('H1'));
        Assert::assertSame($id, $tags->get_attribute('id'));
        $ids[] = $id;
    }

    Assert::assertNotSame($ids[0], $ids[1]);
    Assert::assertSame($first, str_replace('="' . $ids[1] . '"', '="' . $ids[0] . '"', $cached));
}

tests_add_filter('muplugins_loaded', 'rrze_faudir_test_load_plugin');
tests_add_filter('pre_http_request', 'rrze_faudir_test_block_http', PHP_INT_MAX);
require $suite . '/includes/bootstrap.php';

if (getenv('RRZE_FAUDIR_TSF_FILE')) {
    // Let TSF install its defaults in the parent, then test normal frontend requests.
    putenv('WP_TESTS_SKIP_INSTALL=1');
}
