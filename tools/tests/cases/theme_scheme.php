<?php
/**
 * Theme page scheme — document format rules.
 *
 * `Dockercart\Theme\Scheme` is the single validator used by the importer and by
 * `module-packager.php`, so these cases pin the contract both sides rely on:
 * errors block an apply/build, warnings only report a store that will render
 * less than the demo.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\Scheme;

/**
 * Smallest document that passes: one layout, one route, one module instance.
 *
 * @return array<string, mixed>
 */
function theme_scheme_fixture(): array {
	return array(
		'version' => 1,
		'theme' => 'boston',
		'name' => array('en-gb' => 'Boston default'),
		'layout' => array(
			array(
				'key' => 'home',
				'name' => array('en-gb' => 'Homepage'),
				'routes' => array('common/home'),
				'modules' => array(
					array(
						'position' => 'content_top',
						'sort' => 0,
						'code' => 'category',
						'instance' => array(
							'key' => 'home-categories',
							'name' => array('en-gb' => 'Homepage categories'),
							'setting' => array('status' => '1'),
						),
					),
				),
			),
		),
	);
}

/**
 * Runs the validator over a fixture the closure may mutate.
 *
 * @param callable(array<string, mixed>): array<string, mixed> $mutate
 * @param array<string, mixed>                                  $context
 *
 * @return array{ok: bool, errors: array<int, string>, warnings: array<int, string>, document: array<string, mixed>}
 */
function theme_scheme_validate(callable $mutate, array $context = array()): array {
	return Scheme::validate($mutate(theme_scheme_fixture()), $context);
}

return array(
	'scheme: the minimal document passes and is normalized' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			return $document;
		});

		Assert::same(array(), $result['errors'], 'no errors');
		Assert::true($result['ok'], 'ok');

		$document = $result['document'];

		Assert::same(1, $document['version'], 'version is kept');
		Assert::same('', $document['base'], 'base defaults to none');
		Assert::same(array(), $document['banners'], 'banners default to none');
		Assert::same(array(), $document['zones'], 'zones default to the platform map');
		Assert::same('home', $document['layout'][0]['key'], 'layout key');
		Assert::same(0, $document['layout'][0]['modules'][0]['sort'], 'sort is kept');
		Assert::same(array('status' => '1'), $document['layout'][0]['modules'][0]['instance']['setting'], 'setting is kept');
	},

	'scheme: an unsupported document version is refused' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['version'] = 2;

			return $document;
		});

		Assert::false($result['ok'], 'not ok');
		Assert::contains('unsupported document version', implode("\n", $result['errors']), 'version error');
	},

	'scheme: theme must match the package directory' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['theme'] = 'dallas';

			return $document;
		}, array('theme' => 'boston'));

		Assert::false($result['ok'], 'not ok');
		Assert::contains('does not match the package directory', implode("\n", $result['errors']));
	},

	'scheme: base is one level, known, and never the theme itself' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['base'] = 'boston';

			return $document;
		});

		Assert::false($result['ok'], 'self base refused');
		Assert::contains('base must not be the theme itself', implode("\n", $result['errors']));

		$result = theme_scheme_validate(static function (array $document): array {
			$document['base'] = 'missing';

			return $document;
		}, array('themes' => array('dockercart', 'boston')));

		Assert::false($result['ok'], 'unknown base refused');
		Assert::contains('is not an installed theme directory', implode("\n", $result['errors']));

		$result = theme_scheme_validate(static function (array $document): array {
			$document['base'] = 'dockercart';

			return $document;
		}, array('themes' => array('dockercart', 'boston')));

		Assert::true($result['ok'], 'known base accepted');
		Assert::same('dockercart', $result['document']['base']);
	},

	'scheme: only the four canonical zones exist' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['zones'] = array(
				'common/home' => array('positions' => array('content_top', 'hero')),
			);

			return $document;
		});

		Assert::false($result['ok'], 'an invented zone is refused');
		Assert::contains('entries must be one of content_top, column_left, column_right, content_bottom', implode("\n", $result['errors']));
	},

	'scheme: zones may narrow a route, widening needs the theme template' => static function (): void {
		$narrowed = theme_scheme_validate(static function (array $document): array {
			$document['zones'] = array(
				'common/home' => array('positions' => array('content_top', 'column_left')),
			);

			return $document;
		}, array('templates' => array()));

		Assert::true($narrowed['ok'], 'narrowing is always allowed');

		$widened = static function (array $document): array {
			$document['zones'] = array(
				'product/product' => array('positions' => array('content_top', 'column_left')),
			);

			return $document;
		};

		$without = theme_scheme_validate($widened, array('templates' => array('product/category')));

		Assert::false($without['ok'], 'adding a sidebar the platform does not render needs a template');
		Assert::contains('ship template/product/product.twig', implode("\n", $without['errors']));

		$with = theme_scheme_validate($widened, array('templates' => array('product/product')));

		Assert::true($with['ok'], 'the theme ships the template → allowed');
	},

	'scheme: a zone the theme does not draw only warns about its modules' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['zones'] = array(
				'common/home' => array('positions' => array('content_top')),
			);
			$document['layout'][0]['modules'][0]['position'] = 'column_left';

			return $document;
		});

		Assert::true($result['ok'], 'warning, not an error');
		Assert::contains('is not drawn on common/home', implode("\n", $result['warnings']));
	},

	'scheme: a module that is not installed only warns' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			return $document;
		}, array('modules' => array('category', 'featured', 'slideshow')));

		Assert::true($result['ok'], 'installed code → no warning');
		Assert::same(array(), $result['warnings'], 'no warnings');

		$result = theme_scheme_validate(static function (array $document): array {
			return $document;
		}, array('modules' => array('featured')));

		Assert::true($result['ok'], 'a missing module does not block the apply');
		Assert::contains('is not installed here', implode("\n", $result['warnings']));
	},

	'scheme: banner references must be declared and are reported when unused' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['layout'][0]['modules'][0]['instance']['setting'] = array(
				'banner_id' => '$banner:home-slideshow',
			);

			return $document;
		});

		Assert::false($result['ok'], 'undeclared reference refused');
		Assert::contains('$banner:home-slideshow is not declared under banners', implode("\n", $result['errors']));

		$result = theme_scheme_validate(static function (array $document): array {
			$document['banners'] = array(
				'home-slideshow' => array(
					'name' => array('en-gb' => 'Slideshow on the Homepage'),
					'required' => true,
				),
			);
			$document['layout'][0]['modules'][0]['instance']['setting'] = array(
				'banner_id' => '$banner:home-slideshow',
			);

			return $document;
		});

		Assert::true($result['ok'], 'declared reference accepted');
		Assert::same(true, $result['document']['banners']['home-slideshow']['required'], 'required flag kept');

		$unused = theme_scheme_validate(static function (array $document): array {
			$document['banners'] = array(
				'home-slideshow' => array('name' => array('en-gb' => 'Slideshow')),
			);

			return $document;
		});

		Assert::true($unused['ok'], 'an unused banner is not an error');
		Assert::contains('is declared but no module references it', implode("\n", $unused['warnings']));
	},

	'scheme: an unknown reference prefix is refused' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['layout'][0]['modules'][0]['instance']['setting'] = array(
				'banner_id' => '$product:coffee',
			);

			return $document;
		});

		Assert::false($result['ok'], 'not ok');
		Assert::contains('uses an unknown reference', implode("\n", $result['errors']));
	},

	'scheme: layout, route and instance keys are unique' => static function (): void {
		$duplicate = static function (array $document): array {
			$copy = $document['layout'][0];
			$copy['key'] = 'home';
			$copy['routes'] = array('common/home');
			$document['layout'][] = $copy;

			return $document;
		};

		$result = theme_scheme_validate($duplicate);

		Assert::false($result['ok'], 'not ok');
		Assert::contains('"home" is used twice', implode("\n", $result['errors']), 'layout key');
		Assert::contains('is already covered by layout', implode("\n", $result['errors']), 'route');
		Assert::contains('home-categories" is used twice', implode("\n", $result['errors']), 'instance key');
	},

	'scheme: a layout needs a key, a name and at least one route' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['layout'][0]['key'] = 'Bad Key';
			$document['layout'][0]['name'] = array();
			$document['layout'][0]['routes'] = array();

			return $document;
		});

		Assert::false($result['ok'], 'not ok');
		Assert::contains('key must be [a-z0-9_-]', implode("\n", $result['errors']));
		Assert::contains('has no usable language entry', implode("\n", $result['errors']));
		Assert::contains('routes must be a non-empty list', implode("\n", $result['errors']));
	},

	'scheme: language codes are checked against the store' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['name'] = array('en-gb' => 'Boston default', 'de-de' => 'Boston Standard');

			return $document;
		}, array('languages' => array('en-gb', 'ru-ua', 'uk-ua')));

		Assert::true($result['ok'], 'unknown language only warns');
		Assert::contains('de-de is not a language this store knows', implode("\n", $result['warnings']));
	},

	'scheme: a module without an instance uses its global settings' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			unset($document['layout'][0]['modules'][0]['instance']);

			return $document;
		});

		Assert::true($result['ok'], 'plain module placement accepted');
		Assert::same(null, $result['document']['layout'][0]['modules'][0]['instance'], 'instance stays null');
	},

	'scheme: read() reports a missing file and invalid JSON' => static function (): void {
		$missing = Scheme::read(sys_get_temp_dir() . '/dockercart-scheme-missing.json');

		Assert::false($missing['ok'], 'missing file');
		Assert::contains('scheme file not found', implode("\n", $missing['errors']));

		$file = sys_get_temp_dir() . '/dockercart-scheme-broken.json';

		file_put_contents($file, '{ "version": 1, ');

		$broken = Scheme::read($file);

		Assert::false($broken['ok'], 'broken JSON');
		Assert::contains('invalid JSON', implode("\n", $broken['errors']));

		@unlink($file);
	},

	'scheme: banner declarations accept optional landscape and portrait sizes' => static function (): void {
		$result = theme_scheme_validate(static function (array $document): array {
			$document['banners'] = array(
				'home-slideshow' => array(
					'name' => array('en-gb' => 'Slideshow on the Homepage'),
					'required' => true,
					'width' => 1920,
					'height' => 600,
					'portrait_width' => 1080,
					'portrait_height' => 1350,
				),
			);
			$document['layout'][0]['modules'][0]['instance']['setting'] = array(
				'banner_id' => '$banner:home-slideshow',
			);

			return $document;
		});

		Assert::true($result['ok'], 'sized banner accepted');
		Assert::same(1920, $result['document']['banners']['home-slideshow']['width'], 'width normalized');
		Assert::same(600, $result['document']['banners']['home-slideshow']['height'], 'height normalized');
		Assert::same(1080, $result['document']['banners']['home-slideshow']['portrait_width'], 'portrait width normalized');
		Assert::same(1350, $result['document']['banners']['home-slideshow']['portrait_height'], 'portrait height normalized');

		$without = theme_scheme_validate(static function (array $document): array {
			$document['banners'] = array(
				'home-slideshow' => array('name' => array('en-gb' => 'Slideshow')),
			);

			return $document;
		});

		Assert::true($without['ok'], 'size is optional');
		Assert::same(0, $without['document']['banners']['home-slideshow']['width'], 'absent width defaults to 0');
		Assert::same(0, $without['document']['banners']['home-slideshow']['height'], 'absent height defaults to 0');
		Assert::same(0, $without['document']['banners']['home-slideshow']['portrait_width'], 'absent portrait width defaults to 0');
		Assert::same(0, $without['document']['banners']['home-slideshow']['portrait_height'], 'absent portrait height defaults to 0');

		$half = theme_scheme_validate(static function (array $document): array {
			$document['banners'] = array(
				'home-slideshow' => array(
					'name' => array('en-gb' => 'Slideshow'),
					'width' => 1920,
				),
			);

			return $document;
		});

		Assert::false($half['ok'], 'half a size pair is refused');
		Assert::contains('must declare both width and height', implode("\n", $half['errors']));

		$half_portrait = theme_scheme_validate(static function (array $document): array {
			$document['banners'] = array(
				'home-slideshow' => array(
					'name' => array('en-gb' => 'Slideshow'),
					'width' => 1920,
					'height' => 600,
					'portrait_width' => 1080,
				),
			);

			return $document;
		});

		Assert::false($half_portrait['ok'], 'half a portrait pair is refused');
		Assert::contains('must declare both portrait_width and portrait_height', implode("\n", $half_portrait['errors']));

		$portrait_only = theme_scheme_validate(static function (array $document): array {
			$document['banners'] = array(
				'home-slideshow' => array(
					'name' => array('en-gb' => 'Slideshow'),
					'portrait_width' => 1080,
					'portrait_height' => 1350,
				),
			);

			return $document;
		});

		Assert::false($portrait_only['ok'], 'portrait pair requires the landscape pair');
		Assert::contains('must declare width and height together with portrait_width and portrait_height', implode("\n", $portrait_only['errors']));

		foreach (array(0, -10, '1920', 100001) as $invalid) {
			$bad = theme_scheme_validate(static function (array $document) use ($invalid): array {
				$document['banners'] = array(
					'home-slideshow' => array(
						'name' => array('en-gb' => 'Slideshow'),
						'width' => $invalid,
						'height' => 600,
					),
				);

				return $document;
			});

			Assert::false($bad['ok'], 'invalid width refused: ' . var_export($invalid, true));
			Assert::contains('must be a positive integer', implode("\n", $bad['errors']));

			$bad_portrait = theme_scheme_validate(static function (array $document) use ($invalid): array {
				$document['banners'] = array(
					'home-slideshow' => array(
						'name' => array('en-gb' => 'Slideshow'),
						'width' => 1920,
						'height' => 600,
						'portrait_width' => 600,
						'portrait_height' => $invalid,
					),
				);

				return $document;
			});

			Assert::false($bad_portrait['ok'], 'invalid portrait height refused: ' . var_export($invalid, true));
			Assert::contains('must be a positive integer', implode("\n", $bad_portrait['errors']));
		}
	},
);
