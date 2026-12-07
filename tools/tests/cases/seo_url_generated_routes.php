<?php
/**
 * SEO URL: generated (dash / slash) routes must exist.
 *
 * The core redirects an old dash-based URL to the slash form of the route it
 * looks like: `/account-return-add` → `/account/return/add`. The check behind
 * that was purely syntactic, so *any* unknown 2–3 segment keyword was treated
 * as a generated route: `/automotive-2` (the old keyword of a renamed category)
 * was 301'd to `/automotive/2`, where no controller exists — a redirect to a
 * dead page, and one that fires before any redirect rule configured for the
 * original URL (the storefront then only sees the dead slash URL, so the rule
 * can never match). `/home-kitchen-1` even became `/home/kitchen/1`.
 *
 * The route now has to resolve to a controller file, exactly the way
 * Action::__construct() resolves it.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Runs the probe once per suite run and returns `route => bool`.
 *
 * @return array<string, bool>
 */
function seo_url_route_probe(): array {
	static $probe = null;

	if ($probe !== null) {
		return $probe;
	}

	$script = TESTS_DIR . '/fixtures/seo_url_route_probe.php';
	Assert::true(is_file($script), 'missing fixture: ' . $script);

	$output = array();
	$status = 0;

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output, $status);

	$raw = implode("\n", $output);

	Assert::same(0, $status, 'the seo url route probe failed: ' . $raw);

	$decoded = json_decode($raw, true);

	Assert::true(is_array($decoded), 'the probe must print one JSON object, got: ' . $raw);

	$probe = $decoded;

	return $probe;
}

return array(
	'generated routes: a route backed by a controller file is accepted' => static function (): void {
		$probe = seo_url_route_probe();

		Assert::same(true, $probe['checkout/cart'], 'checkout/cart.php exists');
		Assert::same(true, $probe['product/category'], 'product/category.php exists');
	},

	'generated routes: a method segment resolves through its controller file' => static function (): void {
		// account/return/add: the file is account/return.php, `add` is the method.
		Assert::same(true, seo_url_route_probe()['account/return/add']);
	},

	'generated routes: a route with no controller file is rejected' => static function (): void {
		$probe = seo_url_route_probe();

		Assert::same(false, $probe['automotive/2'], 'the old /automotive-2 keyword must not be redirected');
		Assert::same(false, $probe['kitchen/x']);
		Assert::same(false, $probe['home/kitchen/1'], 'the old /home-kitchen-1 keyword must not be redirected');
	},

	'generated routes: the existence check mirrors the loader, not a route list' => static function (): void {
		$source = repo_file('upload/catalog/controller/startup/seo_url.php');

		Assert::contains('return $this->controllerRouteExists($potential_route);', $source);
		Assert::contains("DIR_APPLICATION .\n                        \"controller/\"", $source);
	},
);
