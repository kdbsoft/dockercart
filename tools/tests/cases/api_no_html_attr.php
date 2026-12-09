<?php
/**
 * Admin API: quotes in free-text identifiers must not break out of HTML.
 *
 * The panel renders with Twig `autoescape = false` and relies on "escape on
 * input": `Request::clean()` runs `htmlspecialchars()` over every form value,
 * so a product stored from the panel has `"` saved as `&quot;`. The REST API
 * bypasses `Request::clean()` (raw JSON), and its `no_html` rule only rejected
 * `<`/`>`, so `{"model": "15\" onfocus=alert(1) autofocus=\""}` reached
 * `value="{{ product.model }}"` as live markup — stored XSS in the admin panel.
 *
 * Product identifiers are now escaped on write and decoded on read, exactly
 * like `descriptions` already were; `no_html` additionally rejects control
 * characters, and `image` is validated as a relative media path. Quotes
 * themselves stay allowed (a 15-inch laptop is a legitimate model name).
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Api\Error;
use Dockercart\Api\HttpException;
use Dockercart\Api\Serializer;
use Dockercart\Api\Validator;

/**
 * Validates and returns the normalized value (or null when it was rejected).
 */
function api_attr_validate(array $rules, $value) {
	$validator = new Validator();

	try {
		$data = $validator->validate(array('field' => $value), array('field' => $rules));

		return $data['field'];
	} catch (HttpException $exception) {
		return null;
	}
}

return [
	'api attributes: no_html rejects markup and control characters' => static function (): void {
		$rules = array('string', 'max:64', 'no_html');

		Assert::same('ABC-100', api_attr_validate($rules, 'ABC-100'));

		// Quotes are legitimate characters and are escaped on write instead.
		Assert::same('15" laptop', api_attr_validate($rules, '15" laptop'));
		Assert::same("O'Brien", api_attr_validate($rules, "O'Brien"));

		Assert::same(null, api_attr_validate($rules, '<script>alert(1)</script>'));
		Assert::same(null, api_attr_validate($rules, 'a > b'));
		Assert::same(null, api_attr_validate($rules, "line\x07break"), 'control characters forge log/CSV cells');
		Assert::same(null, api_attr_validate($rules, "nul\x00byte"));

		// TAB is allowed (it is printable whitespace).
		Assert::same("a\tb", api_attr_validate($rules, "a\tb"));
	},

	'api attributes: the path rule only accepts relative media paths' => static function (): void {
		$rules = array('string', 'max:255', 'path');

		foreach (array('catalog/demo/product.jpg', 'blog/2026/my image.png', 'no_image.png', 'a_b-c/1.2.webp') as $path) {
			Assert::same($path, api_attr_validate($rules, $path), 'must accept ' . $path);
		}

		foreach (array(
			'',
			'../config.php',
			'catalog/../../etc/passwd',
			'http://evil.example/x.jpg',
			'catalog/x.jpg" onerror="alert(1)',
			"catalog/'x'.jpg",
			'catalog/x.jpg?a=1',
			'catalog\\x.jpg',
			str_repeat('a', 256),
		) as $path) {
			Assert::same(null, api_attr_validate($rules, $path), 'must reject ' . var_export($path, true));
		}

		// The validator exposes the same check for nested gallery entries.
		$validator = new Validator();

		Assert::true($validator->isSafePath('catalog/x.jpg'));
		Assert::false($validator->isSafePath('catalog/../x.jpg'));
	},

	'api attributes: product identifiers are escaped on write and decoded on read' => static function (): void {
		$file = 'upload/system/library/dockercart/api/payload/product.php';
		$source = repo_file($file);

		Assert::contains('private const TEXT_LIMITS', $source, 'the column limits must be declared once');

		foreach (array('model', 'sku', 'upc', 'ean', 'jan', 'isbn', 'mpn') as $field) {
			Assert::contains("'" . $field . "' =>", $source, $field . ' must be in TEXT_LIMITS');
		}

		// expand() is the single write path for create and patch.
		$start = strpos($source, 'private function expand(');
		$body = substr($source, $start, strpos($source, 'private function videos(') - $start);

		Assert::contains('encodeTextWithin(', $body, 'expand() must escape the identifiers');
		Assert::contains('TEXT_LIMITS', $body, 'the escaped value must be bounded by the column width');

		// toResponse() is the single read path.
		$start = strpos($source, 'public function toResponse(');
		$response = substr($source, $start, strpos($source, 'public function descriptionsToResponse(') - $start);

		foreach (array('model', 'sku', 'upc', 'ean', 'jan', 'isbn', 'mpn') as $field) {
			Assert::contains("'" . $field . "'", $response);
		}

		Assert::same(
			7,
			substr_count($response, 'Serializer::decodeText((string)'),
			'every escaped identifier must be decoded for the response'
		);

		// image is a path, and gallery entries go through the same rule.
		Assert::contains("'image'            => ['string', 'max:255', 'path']", $source);
		Assert::contains('isSafePath($path)', $source, 'gallery entries must be validated too');

		// Round trip: what the panel would store is what the API returns.
		$value = '15" laptop & <bag>';
		$stored = Serializer::encodeText($value);

		Assert::notContains('<', $stored);
		Assert::contains('&quot;', $stored);
		Assert::contains('&lt;bag&gt;', $stored, 'angle brackets must not disappear');
		Assert::same($value, Serializer::decodeText($stored));
	},

	'api attributes: tracking numbers are a carrier allowlist' => static function (): void {
		$source = repo_file('upload/admin/controller/api/sale/orders.php');

		// The pattern must be the documented allowlist and must reject the CSV
		// formula prefixes (`=`, `+`, `@`) as a side effect.
		Assert::contains('#^[A-Za-z0-9._/\\-]+$#', $source, 'tracking numbers need an explicit allowlist');

		$pattern = '#^[A-Za-z0-9._/\-]+$#';

		foreach (array('1Z999AA10123456784', 'RX123456785DE', 'SF-100.2/A') as $ok) {
			Assert::same(1, preg_match($pattern, $ok), $ok . ' must be accepted');
		}

		// `-` stays allowed (carrier formats use it); the CSV export prefixes
		// formula-looking cells separately, so `-1` is not a formula risk here.
		Assert::same(1, preg_match($pattern, '-1'));

		foreach (array('=HYPERLINK("http://x")', '+1', '@cmd', 'AA 11', '"><script>') as $bad) {
			Assert::same(0, preg_match($pattern, $bad), $bad . ' must be rejected');
		}
	},

	'api attributes: failures are reported as validation_failed' => static function (): void {
		$validator = new Validator();

		try {
			$validator->validate(array('image' => '../x.jpg'), array('image' => array('string', 'path')));

			throw new TestFailure('an unsafe path must be rejected');
		} catch (HttpException $exception) {
			Assert::same(Error::VALIDATION_FAILED, $exception->getErrorCode());
			Assert::same(array('image' => array('format')), $exception->getFields());
		}
	},
];
