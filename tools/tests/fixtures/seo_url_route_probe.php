<?php
/**
 * Probe process for tools/tests/cases/seo_url_generated_routes.php.
 *
 * `isValidGeneratedRoute()` resolves candidate routes against DIR_APPLICATION,
 * which the suite's bootstrap points at the admin tree. The dash-URL decoder is
 * a catalog concern, so the probe defines the catalog application itself and
 * reflects the private helper — the assertions live in the case file.
 *
 * Prints one JSON object: `route => bool`.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

define('DB_PREFIX', 'oc_');
define('DIR_SYSTEM', dirname(__DIR__, 3) . '/upload/system/');
define('DIR_APPLICATION', dirname(__DIR__, 3) . '/upload/catalog/');

require_once DIR_SYSTEM . 'engine/controller.php';
require_once DIR_APPLICATION . 'controller/startup/seo_url.php';

$controller = (new \ReflectionClass('ControllerStartupSeoUrl'))->newInstanceWithoutConstructor();

$is_valid = new \ReflectionMethod('ControllerStartupSeoUrl', 'isValidGeneratedRoute');
$is_valid->setAccessible(true);

$routes = array(
	// Real catalog routes: the controller file (or the controller holding the
	// method) exists, so the legacy dash form may be redirected to it.
	'checkout/cart',
	'account/return/add',
	'product/category',
	'extension/module/account',
	// Not routes: no controller/catalog controller file backs them. These are
	// old keywords of deleted or renamed entities ("/kitchen-2").
	'automotive/2',
	'kitchen/x',
	'home/kitchen/1',
);

$result = array();

foreach ($routes as $route) {
	$result[$route] = (bool) $is_valid->invoke($controller, $route);
}

echo json_encode($result, JSON_UNESCAPED_SLASHES);
