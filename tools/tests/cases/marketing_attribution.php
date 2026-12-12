<?php
/**
 * Marketing attribution must reach the order.
 *
 * A ?tracking=<code> click stores the code in a cookie (and, since this fix,
 * in the session) and increments the campaign clicks, but every order writer
 * — the one-page checkout, the call-for-price request, the store API —
 * passed marketing_id=0 / tracking='' to addOrder(), so the marketing report
 * forever showed clicks without orders.
 *
 * The resolution therefore lives centrally in
 * ModelCheckoutOrder::resolveMarketingAttribution(), next to the UTM traffic
 * attribution addOrder() already does itself: an explicit caller value wins,
 * then the cookie, then the session; an unknown code resolves to 0 but is
 * still stored verbatim in oc_order.tracking.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once DIR_CATALOG . 'model/checkout/order.php';

/**
 * @param array<string, string> $cookie
 * @param array<string, mixed>  $session_data
 *
 * @return array{0: ModelCheckoutOrder, 1: FakeDb}
 */
function marketing_attribution_model(array $cookie, array $session_data, FakeDb $db): array {
	$request = new stdClass();
	$request->cookie = $cookie;

	$session = new stdClass();
	$session->data = $session_data;

	$registry = new Registry();
	$registry->set('db', $db);
	$registry->set('request', $request);
	$registry->set('session', $session);

	return array(new ModelCheckoutOrder($registry), $db);
}

/**
 * @param array<string, mixed> $data
 *
 * @return array{marketing_id: int, tracking: string}
 */
function marketing_attribution_resolve(ModelCheckoutOrder $model, array $data): array {
	$method = new ReflectionMethod($model, 'resolveMarketingAttribution');

	return $method->invoke($model, $data);
}

return array(
	'the tracking cookie resolves to its campaign' => static function (): void {
		$db = new FakeDb();
		$db->pushResult(array(array('marketing_id' => 7)));
		[$model] = marketing_attribution_model(array('tracking' => 'abc123'), array(), $db);

		$result = marketing_attribution_resolve($model, array('marketing_id' => 0, 'tracking' => ''));

		Assert::same(7, $result['marketing_id'], 'marketing_id resolved from the cookie code');
		Assert::same('abc123', $result['tracking'], 'cookie code stored on the order');
		Assert::true(strpos($db->queries[0], '`oc_marketing`') !== false, 'lookup hits oc_marketing');
	},

	'no tracking anywhere stays unattributed and costs no query' => static function (): void {
		$db = new FakeDb();
		[$model] = marketing_attribution_model(array(), array(), $db);

		$result = marketing_attribution_resolve($model, array('marketing_id' => 0, 'tracking' => ''));

		Assert::same(0, $result['marketing_id'], 'no code, no campaign');
		Assert::same('', $result['tracking'], 'no code stored');
		Assert::count(0, $db->queries, 'no oc_marketing lookup without a code');
	},

	'an unknown code resolves to 0 but is kept verbatim' => static function (): void {
		$db = new FakeDb();
		$db->pushResult(array());
		[$model] = marketing_attribution_model(array('tracking' => 'stale-code'), array(), $db);

		$result = marketing_attribution_resolve($model, array('marketing_id' => 0, 'tracking' => ''));

		Assert::same(0, $result['marketing_id'], 'deleted/unknown campaign does not attribute');
		Assert::same('stale-code', $result['tracking'], 'the code itself is still recorded');
	},

	'the session is the fallback when the cookie is absent' => static function (): void {
		$db = new FakeDb();
		$db->pushResult(array(array('marketing_id' => 3)));
		[$model] = marketing_attribution_model(array(), array('tracking' => 'sess1'), $db);

		$result = marketing_attribution_resolve($model, array('marketing_id' => 0, 'tracking' => ''));

		Assert::same(3, $result['marketing_id'], 'session code resolves');
		Assert::same('sess1', $result['tracking'], 'session code stored');
	},

	'the cookie wins over the session (last click)' => static function (): void {
		$db = new FakeDb();
		$db->pushResult(array(array('marketing_id' => 9)));
		[$model] = marketing_attribution_model(array('tracking' => 'cookie1'), array('tracking' => 'sess1'), $db);

		$result = marketing_attribution_resolve($model, array());

		Assert::same('cookie1', $result['tracking'], 'cookie is the fresher signal');
		Assert::same(9, $result['marketing_id'], 'cookie campaign resolved');
	},

	'explicit caller values win and skip the lookup' => static function (): void {
		$db = new FakeDb();
		[$model] = marketing_attribution_model(array('tracking' => 'abc123'), array(), $db);

		$result = marketing_attribution_resolve($model, array('marketing_id' => 5, 'tracking' => 'caller'));

		Assert::same(5, $result['marketing_id'], 'caller marketing_id untouched');
		Assert::same('caller', $result['tracking'], 'caller tracking untouched');
		Assert::count(0, $db->queries, 'no lookup when the caller already attributed');
	},

	'a caller-supplied code still resolves its campaign' => static function (): void {
		$db = new FakeDb();
		$db->pushResult(array(array('marketing_id' => 11)));
		[$model] = marketing_attribution_model(array(), array(), $db);

		$result = marketing_attribution_resolve($model, array('marketing_id' => 0, 'tracking' => 'caller-code'));

		Assert::same(11, $result['marketing_id'], 'supplied code resolved');
		Assert::same('caller-code', $result['tracking'], 'supplied code stored');
	},

	'addOrder stores the resolved attribution, not the raw order data' => static function (): void {
		$model_source = (string)file_get_contents(DIR_CATALOG . 'model/checkout/order.php');

		Assert::contains('resolveMarketingAttribution($data)', $model_source, 'addOrder resolves attribution centrally');
		Assert::contains("(int)\$marketing['marketing_id']", $model_source, 'INSERT writes the resolved marketing_id');
		Assert::contains("\$marketing['tracking']", $model_source, 'INSERT writes the resolved tracking code');
		Assert::notContains("(int)\$data['marketing_id']", $model_source, 'the caller hard-coded 0 no longer reaches the INSERT');
	},

	'the click handler also records the code in the session' => static function (): void {
		$startup_source = (string)file_get_contents(DIR_CATALOG . 'controller/startup/startup.php');

		Assert::contains("\$this->session->data['tracking']", $startup_source, 'session fallback is populated on a tracking click');
	},
);
