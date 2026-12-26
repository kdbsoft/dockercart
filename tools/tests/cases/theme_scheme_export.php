<?php
/**
 * Theme page scheme — exporter rules.
 *
 * `Dockercart\Theme\Exporter` is pure: plain store arrays in, a validated
 * portable document out (no ids, language codes, `$banner:<key>` references).
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\Exporter;
use Dockercart\Theme\Scheme;

/**
 * @return array<string, mixed>
 */
function theme_scheme_export_input(): array {
	return array(
		'theme' => 'boston',
		'languages' => array('en-gb' => 1, 'uk-ua' => 2, 'ru-ua' => 3),
		'installed' => array('slideshow', 'featured', 'category'),
		'layouts' => array(
			array(
				'layout_id' => 10,
				'scheme_key' => 'home',
				'names' => array(1 => 'Homepage', 2 => 'Головна', 3 => 'Главная'),
				'routes' => array('common/home'),
				'modules' => array(
					array(
						'code' => 'slideshow',
						'module_id' => 27,
						'position' => 'content_top',
						'sort' => 0,
						'names' => array(1 => 'Home slideshow', 3 => 'Слайд-шоу главной'),
						'setting' => array(
							'name' => 'Home slideshow',
							'name_translation' => array(1 => 'Home slideshow', 3 => 'Слайд-шоу главной'),
							'banner_id' => '7',
							'title' => array(1 => 'Welcome', 3 => 'Добро пожаловать'),
							'status' => '1',
						),
						'scheme_key' => 'home-hero',
					),
					array(
						'code' => 'category',
						'module_id' => null,
						'position' => 'column_left',
						'sort' => 2,
					),
				),
			),
			array(
				'layout_id' => 11,
				'scheme_key' => '',
				'names' => array(1 => 'Category list'),
				'routes' => array('product/category'),
				'modules' => array(),
			),
		),
		'banners' => array(
			7 => array(
				'name' => 'Slideshow on the Homepage',
				'descriptions' => array(
					1 => array('name' => 'Slideshow on the Homepage'),
					3 => array('name' => 'Слайд-шоу на главной странице'),
				),
			),
		),
	);
}

return array(
	'scheme export: layouts, instances and settings are portable' => static function (): void {
		$result = Exporter::build(theme_scheme_export_input());

		Assert::true($result['ok'], 'export ok: ' . implode(', ', $result['errors']));
		$document = $result['document'];

		Assert::same(1, $document['version'], 'format version');
		Assert::same('boston', $document['theme'], 'theme directory');
		Assert::same('', $document['base'], 'new file has no base');
		Assert::same(array('en-gb' => 'Boston'), $document['name'], 'name falls back to the directory');
		Assert::same(false, isset($document['zones']), 'new file gets no zones');

		Assert::same(2, count($document['layout']), 'two layouts');
		$home = $document['layout'][0];

		Assert::same('home', $home['key'], 'scheme_key wins');
		Assert::same(array('en-gb' => 'Homepage', 'uk-ua' => 'Головна', 'ru-ua' => 'Главная'), $home['name'], 'names keyed by language code in store order');
		Assert::same(array('common/home'), $home['routes'], 'routes kept');

		$hero = $home['modules'][0]['instance'];

		Assert::same('home-hero', $hero['key'], 'instance key from oc_module.scheme_key');
		Assert::same(array('en-gb' => 'Home slideshow', 'ru-ua' => 'Слайд-шоу главной'), $hero['name'], 'instance names keyed by language code');
		Assert::same('$banner:slideshow-on-the-homepage', $hero['setting']['banner_id'], 'numeric banner id becomes a key reference');
		Assert::same(array('en-gb' => 'Welcome', 'ru-ua' => 'Добро пожаловать'), $hero['setting']['title'], 'localized setting values mapped back to language codes');
		Assert::same('1', $hero['setting']['status'], 'plain setting kept');
		Assert::same(false, isset($hero['setting']['name']), 'name stripped');
		Assert::same(false, isset($hero['setting']['name_translation']), 'name_translation stripped');

		Assert::same('category', $home['modules'][1]['code'], 'plain module placement');
		Assert::same(false, isset($home['modules'][1]['instance']), 'plain module has no instance');
		Assert::same(2, $home['modules'][1]['sort'], 'sort kept');

		$category = $document['layout'][1];
		Assert::same('category-list', $category['key'], 'layout without scheme_key uses a slug of its name');

		$banners = $document['banners'];
		Assert::same(array('slideshow-on-the-homepage'), array_keys($banners), 'used banner declared under a slug key');
		Assert::same(array('en-gb' => 'Slideshow on the Homepage', 'ru-ua' => 'Слайд-шоу на главной странице'), $banners['slideshow-on-the-homepage']['name'], 'banner names use descriptions');
		Assert::same(false, $banners['slideshow-on-the-homepage']['required'], 'required is false when there is no existing file');
		Assert::false(isset($banners['slideshow-on-the-homepage']['width']), 'new file omits width');
		Assert::false(isset($banners['slideshow-on-the-homepage']['height']), 'new file omits height');
		Assert::false(isset($banners['slideshow-on-the-homepage']['portrait_width']), 'new file omits portrait width');
		Assert::false(isset($banners['slideshow-on-the-homepage']['portrait_height']), 'new file omits portrait height');
	},

	'scheme export: the document validates and round-trips' => static function (): void {
		$result = Exporter::build(theme_scheme_export_input());
		$context = array(
			'theme' => 'boston',
			'languages' => array('en-gb', 'uk-ua', 'ru-ua'),
			'modules' => array('slideshow', 'featured', 'category'),
		);

		$validated = Scheme::validate($result['document'], $context);

		Assert::true($validated['ok'], 'valid: ' . implode(' | ', $validated['errors']));
		Assert::same(array(), $validated['warnings'], 'no warnings: ' . implode(' | ', $validated['warnings']));

		$encoded = Exporter::encode($result['document']);

		Assert::true(str_ends_with($encoded, "\n"), 'trailing newline');
		Assert::contains("\n  \"version\": 1,", $encoded, '2-space indent');
		Assert::notContains("\n    \"version\": 1,", $encoded, 'not 4-space indent');
		Assert::same(json_decode($encoded, true), $result['document'], 'encoding round-trips');
	},

	'scheme export: existing file keeps name, base, zones and required banners' => static function (): void {
		$input = theme_scheme_export_input();
		$input['existing'] = array(
			'version' => 1,
			'theme' => 'boston',
			'base' => 'dockercart',
			'name' => array('en-gb' => 'Boston default', 'ru-ua' => 'Boston — по умолчанию'),
			'zones' => array(
				'common/home' => array('positions' => array('content_top')),
			),
			'banners' => array(
				'slideshow-on-the-homepage' => array(
					'name' => array('en-gb' => 'Old name'),
					'required' => true,
					'width' => 1920,
					'height' => 600,
					'portrait_width' => 1080,
					'portrait_height' => 1350,
				),
			),
			'layout' => array(),
		);

		$result = Exporter::build($input);

		Assert::true($result['ok'], 'export ok');
		$document = $result['document'];

		Assert::same('dockercart', $document['base'], 'base kept');
		Assert::same($input['existing']['name'], $document['name'], 'name kept');
		Assert::same($input['existing']['zones'], $document['zones'], 'zones kept');
		Assert::same(true, $document['banners']['slideshow-on-the-homepage']['required'], 'required preserved from the file');
		Assert::same(1920, $document['banners']['slideshow-on-the-homepage']['width'], 'width preserved from the file');
		Assert::same(600, $document['banners']['slideshow-on-the-homepage']['height'], 'height preserved from the file');
		Assert::same(1080, $document['banners']['slideshow-on-the-homepage']['portrait_width'], 'portrait width preserved from the file');
		Assert::same(1350, $document['banners']['slideshow-on-the-homepage']['portrait_height'], 'portrait height preserved from the file');
	},

	'scheme export: the previous snapshot key wins over the name slug' => static function (): void {
		$input = theme_scheme_export_input();
		$input['applied'] = array('home-slideshow' => 7);

		$result = Exporter::build($input);

		Assert::true($result['ok'], 'export ok');
		$setting = $result['document']['layout'][0]['modules'][0]['instance']['setting'];

		Assert::same('$banner:home-slideshow', $setting['banner_id'], 'snapshot key reused');
		Assert::same(array('home-slideshow'), array_keys($result['document']['banners']), 'declared under the snapshot key');
	},

	'scheme export: a missing banner description still produces a key, never an id' => static function (): void {
		$input = theme_scheme_export_input();
		unset($input['banners'][7]);

		$result = Exporter::build($input);

		Assert::true($result['ok'], 'export still ok');
		$setting = $result['document']['layout'][0]['modules'][0]['instance']['setting'];

		Assert::same('$banner:banner-7', $setting['banner_id'], 'generic key, not the numeric id');
		Assert::true($result['warnings'] !== array(), 'a warning is reported');
		Assert::contains('has no descriptions', implode("\n", $result['warnings']));
	},

	'scheme export: duplicate routes are an error and block writing' => static function (): void {
		$input = theme_scheme_export_input();
		$input['layouts'][1]['routes'] = array('common/home');

		$result = Exporter::build($input);

		Assert::false($result['ok'], 'not ok');
		Assert::contains('is covered by more than one layout', implode("\n", $result['errors']));
	},

	'scheme export: missing modules, missing oc_module rows and routeless layouts are skipped with warnings' => static function (): void {
		$input = theme_scheme_export_input();
		$input['installed'] = array('category');
		$input['layouts'][0]['modules'][] = array(
			'code' => 'featured',
			'module_id' => 55,
			'position' => 'content_bottom',
			'sort' => 3,
			'found' => false,
		);
		$input['layouts'][] = array(
			'layout_id' => 12,
			'scheme_key' => 'empty',
			'names' => array(1 => 'Empty'),
			'routes' => array(),
			'modules' => array(),
		);

		$result = Exporter::build($input);

		Assert::true($result['ok'], 'skips are not errors');
		$warnings = implode("\n", $result['warnings']);

		Assert::contains('module "slideshow" is not installed', $warnings);
		Assert::contains('module instance 55 has no oc_module row', $warnings);
		Assert::contains('layout empty has no routes', $warnings);
		Assert::same(2, count($result['document']['layout']), 'home and category remain; the routeless layout is dropped');
		Assert::same(array('home', 'category-list'), array_column($result['document']['layout'], 'key'), 'keys preserved');
		Assert::same(1, count($result['document']['layout'][0]['modules']), 'only the plain category module remains');
	},

	'scheme export: generated keys are unique and invalid keys are slugged' => static function (): void {
		$input = theme_scheme_export_input();
		$input['layouts'][] = array(
			'layout_id' => 20,
			'scheme_key' => 'home',
			'names' => array(1 => 'Other home'),
			'routes' => array('product/search'),
			'modules' => array(
				array(
					'code' => 'featured',
					'module_id' => 28,
					'position' => 'content_top',
					'sort' => 0,
					'names' => array(),
					'setting' => array(),
					'scheme_key' => 'home-hero',
				),
			),
		);

		$result = Exporter::build($input);

		Assert::true($result['ok'], 'export ok: ' . implode(', ', $result['errors']));
		$layouts = $result['document']['layout'];

		Assert::same('home-2', $layouts[2]['key'], 'duplicate layout key suffixed');
		$instance = $layouts[2]['modules'][0]['instance'];

		Assert::same('home-hero-2', $instance['key'], 'duplicate instance key suffixed');
		Assert::true($instance['name'] !== array(), 'missing instance name generated');
		Assert::contains('has no name', implode("\n", $result['warnings']));
	},

	'scheme export: keys derived from names include the module code' => static function (): void {
		$input = theme_scheme_export_input();
		$input['layouts'][0]['modules'][] = array(
			'code' => 'slideshow',
			'module_id' => 27,
			'position' => 'content_top',
			'sort' => 3,
			'names' => array(1 => 'Homepage'),
			'setting' => array('name' => 'Homepage'),
			'scheme_key' => '',
		);
		$input['layouts'][0]['modules'][] = array(
			'code' => 'featured',
			'module_id' => 28,
			'position' => 'content_top',
			'sort' => 4,
			'names' => array(1 => 'Homepage'),
			'setting' => array('name' => 'Homepage'),
			'scheme_key' => '',
		);
		$input['layouts'][0]['modules'][] = array(
			'code' => 'category',
			'module_id' => 55,
			'position' => 'content_top',
			'sort' => 5,
			'names' => array(),
			'setting' => array(),
			'scheme_key' => '',
		);

		$result = Exporter::build($input);

		Assert::true($result['ok'], 'export ok: ' . implode(', ', $result['errors']));
		$modules = $result['document']['layout'][0]['modules'];

		Assert::same('slideshow-homepage', $modules[2]['instance']['key'], 'derived key carries the module code');
		Assert::same('featured-homepage', $modules[3]['instance']['key'], 'same name on another module does not collide');
		Assert::same('category-55', $modules[4]['instance']['key'], 'unnamed instance falls back to code and id');
		Assert::notContains('is used twice', implode("\n", $result['warnings']), 'no collision warning');
	},

	'scheme export: source auto prefers theme layouts and falls back to the store composition' => static function (): void {
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/design/theme_scheme.php');

		Assert::contains('themeExportLayouts($directory, $store_id)', $model, 'theme layouts are read first');
		Assert::contains('effectiveStoreLayouts($store_id)', $model, 'falls back to the effective store composition');
		Assert::contains('ORDER BY lr.route DESC, l.layout_id ASC', $model, 'the storefront tie-break orders the fallback');
		Assert::contains("return !empty(\$query->row['total']) ? 'theme' : 'store';", $model, 'exportSource reports theme vs store');
		Assert::contains("AND l.theme = '", $model, 'the effective composition is the active theme only');
		Assert::notContains("l.theme = ''", $model, 'no shared rows join the composition');
		Assert::contains('product/category/information layout assignments cannot be represented', $model, 'unrepresentable bindings warn');
	},

	'scheme export: no layouts with routes is an error' => static function (): void {
		$input = theme_scheme_export_input();
		$input['layouts'] = array();

		$result = Exporter::build($input);

		Assert::false($result['ok'], 'not ok');
		Assert::contains('no layouts with routes', implode("\n", $result['errors']));
	},
);
