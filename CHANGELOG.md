## [3.85.0](https://github.com/kdbsoft/dockercart/compare/v3.84.5...v3.85.0) (2026-12-26)

### Features

* **theme:** add optional text next to the logo ([80576d8](https://github.com/kdbsoft/dockercart/commit/80576d8618a8d54ba31fa8216b7ae4b207a6dd55))

## [3.84.5](https://github.com/kdbsoft/dockercart/compare/v3.84.4...v3.84.5) (2026-12-26)

### Bug Fixes

* **checkout:** skip shipping steps for digital-only carts ([0ca592f](https://github.com/kdbsoft/dockercart/commit/0ca592fe3e782dd794548251bb6d4d8d5ac754f7))

## [3.84.4](https://github.com/kdbsoft/dockercart/compare/v3.84.3...v3.84.4) (2026-12-26)

### Bug Fixes

* **schema:** align installer tables and drop dead table queries ([7e3c53a](https://github.com/kdbsoft/dockercart/commit/7e3c53adfbda70c2e91f24b74ac72359aa256d0b))

## [3.84.3](https://github.com/kdbsoft/dockercart/compare/v3.84.2...v3.84.3) (2026-12-26)

### Bug Fixes

* derive main store URL from config.php instead of oc_setting ([681e1ba](https://github.com/kdbsoft/dockercart/commit/681e1ba32e49e6f000449f9a58893f40fc71a05f))

## [3.84.2](https://github.com/kdbsoft/dockercart/compare/v3.84.1...v3.84.2) (2026-12-26)

### Bug Fixes

* mirror the effective store URL in HTTP_* constants ([205027c](https://github.com/kdbsoft/dockercart/commit/205027c3dc86c1ed5bfb7338c552b4db3f02b666))

## [3.84.1](https://github.com/kdbsoft/dockercart/compare/v3.84.0...v3.84.1) (2026-12-26)

### Bug Fixes

* **catalog:** update latest section label in ru and uk ([959da63](https://github.com/kdbsoft/dockercart/commit/959da6367291b79979ed03b1ad888426f713ca97))
* **theme:** render portrait banners at natural height on phones ([8471739](https://github.com/kdbsoft/dockercart/commit/84717396901a504f6af60d7a93fcf2e743fdacb9))

## [3.84.0](https://github.com/kdbsoft/dockercart/compare/v3.83.2...v3.84.0) (2026-12-26)

### Features

* **admin:** link slideshow module to banner editor ([08f3bac](https://github.com/kdbsoft/dockercart/commit/08f3bac0999d1d443f252790aee082d8d3592361))
* **theme:** support explicit portrait banner sizes ([c3b4e12](https://github.com/kdbsoft/dockercart/commit/c3b4e12e5041c2d0b1dfd75de309ea080ed01307))

### Bug Fixes

* **admin:** preserve saved banner content position in form ([d971979](https://github.com/kdbsoft/dockercart/commit/d9719798e5b20f8e59b4b66512d4330919ff5b4e))
* **catalog:** keep category tree tile images uncropped ([c232c89](https://github.com/kdbsoft/dockercart/commit/c232c896c3fdffa8ecb9c7dd36d93f8583590784))

## [3.83.2](https://github.com/kdbsoft/dockercart/compare/v3.83.1...v3.83.2) (2026-12-26)

### Bug Fixes

* **licensing:** resolve store domain for CLI license checks ([8bfb02c](https://github.com/kdbsoft/dockercart/commit/8bfb02c1a95956b8f4e53e4c6268faac50c146ba))

## [3.83.1](https://github.com/kdbsoft/dockercart/compare/v3.83.0...v3.83.1) (2026-12-26)

### Bug Fixes

* **admin:** cache-bust admin tinymce init with dockercart_version ([0ff1768](https://github.com/kdbsoft/dockercart/commit/0ff1768a52cb5e036b5c6670203ad57301a07725))
* **admin:** treat theme settings as system settings, not a module ([cacc3d7](https://github.com/kdbsoft/dockercart/commit/cacc3d7601a198c2003220e13b879a24973aa656))

## [3.83.0](https://github.com/kdbsoft/dockercart/compare/v3.82.0...v3.83.0) (2026-12-26)

### Features

* **admin:** prefill language locale from the language code ([4c619ac](https://github.com/kdbsoft/dockercart/commit/4c619ac81cb1d4640d0fb25e5d4c4ec007452ad4))
* **catalog:** fall back to first product image in menu thumbnails ([2dde523](https://github.com/kdbsoft/dockercart/commit/2dde523d64071282c84dc14be5d4bd261245b141))

### Bug Fixes

* **admin:** resolve relative editor media against storefront root ([e9556e4](https://github.com/kdbsoft/dockercart/commit/e9556e415b8cd9a96e2b8507959e50073ec7c057))
* **storefront:** build URLs from the request scheme ([6e815df](https://github.com/kdbsoft/dockercart/commit/6e815dff51d72b543b4ee9c527233ad51586b07a))

### Performance Improvements

* **catalog:** reuse loaded row for product cache stamp ([287c1da](https://github.com/kdbsoft/dockercart/commit/287c1dacadf8f335f555ae2e99b7feb32c6e7e89))
* **image:** probe PNG transparency from headers and reuse hashes ([d460cfb](https://github.com/kdbsoft/dockercart/commit/d460cfb8ebf9bc652fb834a3d325d8fda836f138))
* **pricing:** batch-load pricing rows for bulk calculations ([ea4ee4e](https://github.com/kdbsoft/dockercart/commit/ea4ee4e13fe6cc369c03092ac7d8ae70b0b66a8c))
* **settings:** index setting key and stop repeated scans ([c744337](https://github.com/kdbsoft/dockercart/commit/c7443379d512705659e6e8e738c4e655ee610e91))

## [3.82.0](https://github.com/kdbsoft/dockercart/compare/v3.81.4...v3.82.0) (2026-12-25)

### Features

* **deploy:** redirect www to the apex host ([cbc7a86](https://github.com/kdbsoft/dockercart/commit/cbc7a864a7de6e4b4c8f116c789dab9b74f9edcf))

## [3.81.4](https://github.com/kdbsoft/dockercart/compare/v3.81.3...v3.81.4) (2026-12-24)

### Bug Fixes

* **catalog:** format variant special_from in the display currency ([139c2a4](https://github.com/kdbsoft/dockercart/commit/139c2a44f63362120eeba41998beedcca2c85f85))

## [3.81.3](https://github.com/kdbsoft/dockercart/compare/v3.81.2...v3.81.3) (2026-12-24)

### Bug Fixes

* **admin:** clear information cache when builder mode changes ([0291d32](https://github.com/kdbsoft/dockercart/commit/0291d32fb5626423847f7a3203318e692a1c2bee))
* **cli:** bootstrap license check worker with OpenCart startup ([2d1acab](https://github.com/kdbsoft/dockercart/commit/2d1acab04d48d5f3d4cf05804a9ebdbe03d27c78))
* **filesystem:** make sitemap and cache writes cross-user safe ([4ad3c88](https://github.com/kdbsoft/dockercart/commit/4ad3c88a6372d1d977522225fb1a85456d6a1b86))
* **search:** harden search requests and escape mapping output ([f14739d](https://github.com/kdbsoft/dockercart/commit/f14739d23f17da2a3b11430d65ed62b0d6c8d265))
* **search:** repair Manticore indexing and live event sync ([e651956](https://github.com/kdbsoft/dockercart/commit/e651956cd31711dcb62a48c2588a9216d873e65e))
* **sitemap:** harden sitemap generation and admin settings ([28768b7](https://github.com/kdbsoft/dockercart/commit/28768b7f6ed5976a32c1f802262fb681df6b0cea))

## [3.81.2](https://github.com/kdbsoft/dockercart/compare/v3.81.1...v3.81.2) (2026-12-23)

### Bug Fixes

* **startup:** heal legacy DB aliases and Compose project names ([1969d00](https://github.com/kdbsoft/dockercart/commit/1969d001b2247c3de066209e8543ef056595ead0))
* **transfer:** copy files and dump without starting target ([ba6766a](https://github.com/kdbsoft/dockercart/commit/ba6766a56af27bd3a3956b75bca3755fcbe033f0))

## [3.81.1](https://github.com/kdbsoft/dockercart/compare/v3.81.0...v3.81.1) (2026-12-23)

### Bug Fixes

* **transfer:** exclude nginx cache from copied tree ([5e8c68f](https://github.com/kdbsoft/dockercart/commit/5e8c68f0723952907c242bcd741ff1b0109fa647))

## [3.81.0](https://github.com/kdbsoft/dockercart/compare/v3.80.0...v3.81.0) (2026-12-23)

### Features

* **transfer:** accept positional destination in make transfer ([0d7481a](https://github.com/kdbsoft/dockercart/commit/0d7481a559563e8b469fd21b71d93f3d2bf2555f))

## [3.80.0](https://github.com/kdbsoft/dockercart/compare/v3.79.0...v3.80.0) (2026-12-23)

### Features

* **transfer:** add server-to-server move command ([08f74df](https://github.com/kdbsoft/dockercart/commit/08f74df4d1eb36a9fef99c0c4062c052e10b9891))

## [3.79.0](https://github.com/kdbsoft/dockercart/compare/v3.78.0...v3.79.0) (2026-12-23)

### Features

* **admin:** add empty-state illustrations for list panels ([6cb4e67](https://github.com/kdbsoft/dockercart/commit/6cb4e675922257b2d064797ca2edcd9d80a7ff0a))
* **admin:** draw custom folder icons in file manager ([a064cb8](https://github.com/kdbsoft/dockercart/commit/a064cb85b982c377a5d56c3f2434df8915d09313))
* **catalog:** show placeholder image for categories without thumbnails ([49b7672](https://github.com/kdbsoft/dockercart/commit/49b7672f36f320c6c0f2ab79cdf8204e4f33356d))

### Bug Fixes

* **admin:** align online payment checkbox with sidebar style ([e83c719](https://github.com/kdbsoft/dockercart/commit/e83c719883614bb74db4a712edf1513d878d734b))
* **sitemap:** make content-type field widths fixed and equal ([4522454](https://github.com/kdbsoft/dockercart/commit/45224543456bdfe7b433f2900cbe87d102f1fedb))

## [3.78.0](https://github.com/kdbsoft/dockercart/compare/v3.77.2...v3.78.0) (2026-12-22)

### Features

* **theme:** show declared banner sizes in admin ([de90334](https://github.com/kdbsoft/dockercart/commit/de903347740262b02e1323734a4dc719ba6d24fb))

## [3.77.2](https://github.com/kdbsoft/dockercart/compare/v3.77.1...v3.77.2) (2026-12-18)

### Bug Fixes

* **theme:** adopt legacy scheme rows instead of duplicating ([956ac22](https://github.com/kdbsoft/dockercart/commit/956ac22f45845e738c19485acd72c4b2ae3dfd3b))

## [3.77.1](https://github.com/kdbsoft/dockercart/compare/v3.77.0...v3.77.1) (2026-12-18)

### Bug Fixes

* **theme:** align store default layout on activation ([cde00d2](https://github.com/kdbsoft/dockercart/commit/cde00d2dd8a0b0233a9833eb632b2084f639bdb7))
* **viewed:** size viewed product thumbnails from theme settings ([775caec](https://github.com/kdbsoft/dockercart/commit/775caeca7a1fa43bd5aa3ebd1f2d92b93b476743))

## [3.77.0](https://github.com/kdbsoft/dockercart/compare/v3.76.0...v3.77.0) (2026-12-18)

### Features

* **theme:** remove shared layouts and scope module instances ([0a023cc](https://github.com/kdbsoft/dockercart/commit/0a023cc2f6598a4ff521e02f1e27a9bf2086666a))

### Bug Fixes

* **seed:** keep payment and shipping methods in clean mode ([52eb6be](https://github.com/kdbsoft/dockercart/commit/52eb6be62a3e8cb8e53aca24e51d228693e3aae1))

## [3.76.0](https://github.com/kdbsoft/dockercart/compare/v3.75.0...v3.76.0) (2026-12-17)

### Features

* **admin:** add theme settings shortcut to system menu ([8f63f36](https://github.com/kdbsoft/dockercart/commit/8f63f364b78464fad56298061aeba4f17ebb340f))
* **admin:** scope layout selectors to the store theme ([18e8b86](https://github.com/kdbsoft/dockercart/commit/18e8b86f1b6f6140510ec4c1c6a4b0a7193b92f5))
* **image:** add smart hybrid resize and theme-scoped settings ([68c25ee](https://github.com/kdbsoft/dockercart/commit/68c25eed3e6a69bd6f590ad90e12cf61cafa0fad))

## [3.75.0](https://github.com/kdbsoft/dockercart/compare/v3.74.4...v3.75.0) (2026-12-16)

### Features

* **design:** pick a theme when creating a layout ([fecdef3](https://github.com/kdbsoft/dockercart/commit/fecdef3bee55d9305547dab180cdeb7bf4fd333d))

## [3.74.4](https://github.com/kdbsoft/dockercart/compare/v3.74.3...v3.74.4) (2026-12-16)

### Bug Fixes

* **extension:** normalize localized module setting values ([248b0b1](https://github.com/kdbsoft/dockercart/commit/248b0b1963f83ae946dfb5ca0275e5838b3fdbd5))

## [3.74.3](https://github.com/kdbsoft/dockercart/compare/v3.74.2...v3.74.3) (2026-12-16)

### Bug Fixes

* **seed:** remove demo information pages in clean mode ([6116917](https://github.com/kdbsoft/dockercart/commit/61169176cc4b288f7605665b433897cdd1b59867))

## [3.74.2](https://github.com/kdbsoft/dockercart/compare/v3.74.1...v3.74.2) (2026-12-16)

### Bug Fixes

* **security:** use strict-origin-when-cross-origin referrer policy ([de63221](https://github.com/kdbsoft/dockercart/commit/de632210825ee587e6a131355eea65ea8087e6e3))

## [3.74.1](https://github.com/kdbsoft/dockercart/compare/v3.74.0...v3.74.1) (2026-12-15)

### Bug Fixes

* **theme:** include module code in exported instance keys ([1c8f20f](https://github.com/kdbsoft/dockercart/commit/1c8f20fc6e66b034e9783cb1c566d6331772aaf1))

## [3.74.0](https://github.com/kdbsoft/dockercart/compare/v3.73.0...v3.74.0) (2026-12-15)

### Features

* **admin:** add shared language tabs for admin forms ([7ffa27d](https://github.com/kdbsoft/dockercart/commit/7ffa27d0670fbc292ec4272e7c6f35bd917fc7e1))

### Bug Fixes

* **admin:** polish product promo and rewards controls ([c1acbc6](https://github.com/kdbsoft/dockercart/commit/c1acbc664c71d180003247495ca1d78769a7999f))
* **admin:** simplify option value card layout ([dc3f8ee](https://github.com/kdbsoft/dockercart/commit/dc3f8ee2f5ca3c4a4089e5132a466cd8d4d4e6b0))
* **catalog:** strike out of stock options diagonally ([8a4e72f](https://github.com/kdbsoft/dockercart/commit/8a4e72fba77e5e38422d9fd6b0523ad0e0303395))

### Reverts

* drop dockercart_excel from standard role templates ([c705e77](https://github.com/kdbsoft/dockercart/commit/c705e77af07f5d1867dc43b26e46116aba06014e))

## [3.73.0](https://github.com/kdbsoft/dockercart/compare/v3.72.1...v3.73.0) (2026-12-15)

### Features

* **roles:** include dockercart_excel in standard role templates ([a98b802](https://github.com/kdbsoft/dockercart/commit/a98b802c041cc3089d3c320489dc52386f3f2331))

### Bug Fixes

* **blog:** build recommended cards via ProductCards ([d3aa188](https://github.com/kdbsoft/dockercart/commit/d3aa188adda14645575b15d37c700c43c2e95879))
* **sitemap:** add missing shopping heading label ([0f174c1](https://github.com/kdbsoft/dockercart/commit/0f174c103a15e6a134e935193100e04735bbb6f4))

## [3.72.1](https://github.com/kdbsoft/dockercart/compare/v3.72.0...v3.72.1) (2026-12-15)

### Bug Fixes

* **theme:** keep scroll position across scheme panel actions and unclip banner selects ([62f31cd](https://github.com/kdbsoft/dockercart/commit/62f31cd34658b8f99eafd6dd9700ab08ebc4c67f))

## [3.72.0](https://github.com/kdbsoft/dockercart/compare/v3.71.1...v3.72.0) (2026-12-14)

### Features

* **theme:** manage page schemes from theme settings and auto-apply on activation ([882e3df](https://github.com/kdbsoft/dockercart/commit/882e3dff6260d5554c9da22c492dd0389dd36d24))

### Bug Fixes

* **admin:** tighten the theme settings image size fields ([c3bf2ee](https://github.com/kdbsoft/dockercart/commit/c3bf2ee0d3b5eef246def729107fbabab3fd4237))
* **theme:** hide the widget card compare button until hover ([1c2c5e5](https://github.com/kdbsoft/dockercart/commit/1c2c5e5bceb23cadc2f9996215fd1f92cc2ec801))

## [3.71.1](https://github.com/kdbsoft/dockercart/compare/v3.71.0...v3.71.1) (2026-12-14)

### Bug Fixes

* **theme:** read the catalog startup constants instead of DIR_CATALOG ([e17f828](https://github.com/kdbsoft/dockercart/commit/e17f8284ef10891e6c99c6a22e0ac3bc2308fc11))

## [3.71.0](https://github.com/kdbsoft/dockercart/compare/v3.70.1...v3.71.0) (2026-12-14)

### Features

* **design:** theme page schemes admin page ([fa9ba07](https://github.com/kdbsoft/dockercart/commit/fa9ba07791e8afc72acc66cee173e5001e39047a))
* **layout:** resolve storefront layouts per theme ([e977f00](https://github.com/kdbsoft/dockercart/commit/e977f003dc8fb365be98adfd71105b765537582d))
* **theme:** add brand colour setting for paid themes ([9baff63](https://github.com/kdbsoft/dockercart/commit/9baff63835fb8e3612d39d1d6b880437b994ff10))
* **theme:** add category images to the storefront menus ([8dd5568](https://github.com/kdbsoft/dockercart/commit/8dd5568ccd73156b39670fd9074ae72c60204fc3))
* **theme:** import a theme's page scheme with a 3-way merge ([fa03faa](https://github.com/kdbsoft/dockercart/commit/fa03faaf99fa39938e87bc9fb057d485e52f4e1e))
* **theme:** let a theme render from a base layer ([fe13a0c](https://github.com/kdbsoft/dockercart/commit/fe13a0c46c1b991f00db6d9692aa207bc8c3b4b7))
* **theme:** validate a theme's scheme.json document ([bfec057](https://github.com/kdbsoft/dockercart/commit/bfec05794d01530f30cbe9bfd20591f4c5d0ac7b))

### Bug Fixes

* **admin:** reword the shop features module in ru-ua ([26a24ca](https://github.com/kdbsoft/dockercart/commit/26a24cade612bb8bf6eed0d46efaf842db94510c))
* **admin:** show each logo preview on its own background ([a4c388c](https://github.com/kdbsoft/dockercart/commit/a4c388c159eceae36090748e384b76be4cb2b594))

## [3.70.1](https://github.com/kdbsoft/dockercart/compare/v3.70.0...v3.70.1) (2026-12-12)

### Bug Fixes

* **marketing:** pass listing toolbar labels to holiday sale page ([2691a2f](https://github.com/kdbsoft/dockercart/commit/2691a2fdee1afeffa58f83e4f5b38f9749ccab08))

## [3.70.0](https://github.com/kdbsoft/dockercart/compare/v3.69.2...v3.70.0) (2026-12-12)

### Features

* **banner:** rename subtitle to text and add accent line ([4095099](https://github.com/kdbsoft/dockercart/commit/409509922224058ec28c09c28cd07ca8411a54cf))
* **marketing:** add holiday sale campaigns ([b37b173](https://github.com/kdbsoft/dockercart/commit/b37b1732d99537f6054e4b8ef385a419aa604aa5))

### Bug Fixes

* **admin:** let lone store settings fields span full width ([fc1f2d4](https://github.com/kdbsoft/dockercart/commit/fc1f2d4baffb7fec971d0b4dc3f958235688e6a6))
* **marketing:** correct tracking link examples and add copy buttons ([6d34ac3](https://github.com/kdbsoft/dockercart/commit/6d34ac3639d11f5270bd47ac27dcbd1582639914))
* **marketing:** resolve order attribution from tracking code ([67134a1](https://github.com/kdbsoft/dockercart/commit/67134a18a8b80416510d6025bb6d6572660a6d37))

## [3.69.2](https://github.com/kdbsoft/dockercart/compare/v3.69.1...v3.69.2) (2026-12-11)

### Bug Fixes

* **nginx:** keep log directory traversable after restart ([be03c2c](https://github.com/kdbsoft/dockercart/commit/be03c2c1cccf4d1a7adf67f27dd56f6fbd073067))

## [3.69.1](https://github.com/kdbsoft/dockercart/compare/v3.69.0...v3.69.1) (2026-12-11)

### Bug Fixes

* **landing:** resolve validation errors through the loaded language ([edd79b5](https://github.com/kdbsoft/dockercart/commit/edd79b5b328ecba047b775547c58b456289ceeb4))

## [3.69.0](https://github.com/kdbsoft/dockercart/compare/v3.68.1...v3.69.0) (2026-12-11)

### Features

* **catalog:** show the store e-mail on the contact page ([6b4d8b6](https://github.com/kdbsoft/dockercart/commit/6b4d8b607dc630bbbc6f3a553b27312426a9fea4))
* **settings:** add wishlist, compare, brands and returns toggles ([6bbda78](https://github.com/kdbsoft/dockercart/commit/6bbda78643fdf9a8fce9cb78037b68e619d4d8d0))

### Bug Fixes

* **admin:** render untranslated language pane blocks once ([da28f51](https://github.com/kdbsoft/dockercart/commit/da28f51d380c398a682b54b588ccf34101dda667))

## [3.68.1](https://github.com/kdbsoft/dockercart/compare/v3.68.0...v3.68.1) (2026-12-11)

### Bug Fixes

* **admin:** restore language tabs for banner slides ([9bc0b7a](https://github.com/kdbsoft/dockercart/commit/9bc0b7a2ea834cec4c3f7c6d4945e69e29fb3be8))
* **extension-store:** exclude store installs from installer history ([1f44f04](https://github.com/kdbsoft/dockercart/commit/1f44f0498d89ca3d6f4b4b9f88552a293611177a))

## [3.68.0](https://github.com/kdbsoft/dockercart/compare/v3.67.2...v3.68.0) (2026-12-09)

### Features

* **lint:** mirror every CI gate locally via make lint ([0dc5c6c](https://github.com/kdbsoft/dockercart/commit/0dc5c6cf5d1bf16327225657771adbb3e00be968))

### Bug Fixes

* **extension-store:** drop redundant empty check in expectedCodes ([6f8579a](https://github.com/kdbsoft/dockercart/commit/6f8579a332db4be56981b1bb998b9037e78ebed1))

## [3.67.2](https://github.com/kdbsoft/dockercart/compare/v3.67.1...v3.67.2) (2026-12-09)

### Bug Fixes

* **admin:** make theme custom css/js a superuser capability ([b8a329c](https://github.com/kdbsoft/dockercart/commit/b8a329cae456fdc61be3184edc1088f29b1e6c9f))
* **admin:** neutralise spreadsheet formulas in csv exports ([3e38eb3](https://github.com/kdbsoft/dockercart/commit/3e38eb322edb81ce537c61f29bec8c4f72990395))
* **admin:** require modify permission for customer impersonation ([4f40a65](https://github.com/kdbsoft/dockercart/commit/4f40a655f3858cb5717a8a5a1f0e5c6943f6bf32))
* **admin:** write customer passwords with argon2id ([1242031](https://github.com/kdbsoft/dockercart/commit/1242031e46573636bed7029ac723f932e18b708d))
* **api:** escape free-text identifiers written through the rest api ([80ca176](https://github.com/kdbsoft/dockercart/commit/80ca176addfbd219cb22706443f7bb8130034715))
* **cfp:** require post, csrf token and a rate limit for price requests ([cde87dc](https://github.com/kdbsoft/dockercart/commit/cde87dc9c05d208d1622a5c582504f173c3b64a5))
* **checkout:** require a csrf token on every state-changing action ([93bc7b5](https://github.com/kdbsoft/dockercart/commit/93bc7b509f7730531407f08b202ac721aad2f0f4))
* **deploy:** bound the compose up call so a hung start repairs itself ([b4144cf](https://github.com/kdbsoft/dockercart/commit/b4144cf85c7c56824574629cfb410b5cdafff027))
* **deploy:** warn before seeding demo data on a public domain ([ea6e6c0](https://github.com/kdbsoft/dockercart/commit/ea6e6c0387758678595117dbe391b0cd92e5fe47))
* **extension-store:** install a theme package by its own code ([fe6dfef](https://github.com/kdbsoft/dockercart/commit/fe6dfef526895f518b24633f4bf470ec38cc8a91))
* **i18n:** translate the Builder label to Ukrainian and Russian ([566e650](https://github.com/kdbsoft/dockercart/commit/566e65001879919b125e7c2fa8698372681a9510))
* **nginx:** resolve the real client ip and redact admin tokens ([611ca49](https://github.com/kdbsoft/dockercart/commit/611ca49e40763b8150e48a8ff343d53d241b5bb0))
* **security:** decide cookie secure flags from the request scheme ([8043b59](https://github.com/kdbsoft/dockercart/commit/8043b590139d542d7576e78d0319673daa54b636))
* **security:** issue a random guest cart token instead of the session id ([d3770ca](https://github.com/kdbsoft/dockercart/commit/d3770ca5a39fbcd793e8575c5c3c3baefab0d17b))
* **security:** stop exposing logs and database dumps to other users ([78ed0af](https://github.com/kdbsoft/dockercart/commit/78ed0af69c2fd07e8adcc0d7939ba3e878c4d886))

## [3.67.1](https://github.com/kdbsoft/dockercart/compare/v3.67.0...v3.67.1) (2026-12-08)

### Bug Fixes

* **extension-store:** drop redundant default for catalog min_version ([013a4d8](https://github.com/kdbsoft/dockercart/commit/013a4d87f566f87735a272e1328ffcb1edba07c1))

## [3.67.0](https://github.com/kdbsoft/dockercart/compare/v3.66.0...v3.67.0) (2026-12-08)

### Features

* **extension-store:** enforce the catalog's minimum platform version ([27a2bc2](https://github.com/kdbsoft/dockercart/commit/27a2bc223e279e15475f195cbca066f4e6a8a866))
* **extension-store:** re-arm add-ons after an update ([4c56680](https://github.com/kdbsoft/dockercart/commit/4c566801e41fb4d9da9ccb353e2176ef45d98e9a))

### Bug Fixes

* **cache:** finish the SCAN walk on an empty batch ([dd513f9](https://github.com/kdbsoft/dockercart/commit/dd513f9fd0d3d154cd1755c766f3784d53bb26a6))
* **catalog:** decode HTML-escaped search terms ([5892211](https://github.com/kdbsoft/dockercart/commit/58922117131b9f722dd3e5169c90f3778ce4fb12))
* **catalog:** deep-link a searched variant label to its variant ([2fd5b50](https://github.com/kdbsoft/dockercart/commit/2fd5b50d24dee0ba69dd3e6be7ec6dd71e4c169f))
* **catalog:** hide the 3D viewer when the model file is missing ([5acfe15](https://github.com/kdbsoft/dockercart/commit/5acfe155f531e7abc6ae2ee41165c2982c7cd58e))
* **checkout:** drop the dead progress-step connector ([3d90a06](https://github.com/kdbsoft/dockercart/commit/3d90a060e77da26a08f385c679edbbc5f4014c70))
* **checkout:** read the order summary toggle labels from the locale ([6831fa9](https://github.com/kdbsoft/dockercart/commit/6831fa938a8144a063f13ed67647fabfbefb4449))
* **extension-store:** localize the store changelogs by admin language ([41260f0](https://github.com/kdbsoft/dockercart/commit/41260f050680fba2bb9937669ae2fadc6c6eb37d))

## [3.66.0](https://github.com/kdbsoft/dockercart/compare/v3.65.0...v3.66.0) (2026-12-07)

### Features

* **recycle-bin:** restore deleted products under their original id ([f1ab67a](https://github.com/kdbsoft/dockercart/commit/f1ab67ada54130f30ab0ac44e14da38d98ad486c))
* **warehouse:** add an absolute per-warehouse quantity writer ([6718427](https://github.com/kdbsoft/dockercart/commit/67184272747aceb5b562869289d35401c76ac974))

### Bug Fixes

* **catalog:** play the product video in its own modal ([aefd3ee](https://github.com/kdbsoft/dockercart/commit/aefd3ee8223a1e5a61d027af162c78e44f46022d))
* **catalog:** purge variant promo and stock rows on product delete ([33790b9](https://github.com/kdbsoft/dockercart/commit/33790b97a10919303ea476d483b62327842b7d26))
* **extension-store:** list only releases the update installs ([b7a0b4d](https://github.com/kdbsoft/dockercart/commit/b7a0b4d91d46593e638ea9fa8fa40ab58c47f2b4))

## [3.65.0](https://github.com/kdbsoft/dockercart/compare/v3.64.2...v3.65.0) (2026-12-07)

### Features

* **cart:** update the cart page without a page reload ([7b88079](https://github.com/kdbsoft/dockercart/commit/7b8807941ad10cbe1cc73c644feaf33fdcfe3efd))

### Bug Fixes

* **admin:** collapse the classic description language group ([e7a08dc](https://github.com/kdbsoft/dockercart/commit/e7a08dcfded122a0f321b1b12f30c6a205f36b9f))

## [3.64.2](https://github.com/kdbsoft/dockercart/compare/v3.64.1...v3.64.2) (2026-12-07)

### Bug Fixes

* **seo-url:** only redirect generated routes with a controller file ([7420b09](https://github.com/kdbsoft/dockercart/commit/7420b09000244969f5097490ba8171d4a7642633))

## [3.64.1](https://github.com/kdbsoft/dockercart/compare/v3.64.0...v3.64.1) (2026-12-06)

### Bug Fixes

* **compare:** opaque first column and unpinned product block ([350fda3](https://github.com/kdbsoft/dockercart/commit/350fda371f4ab29f358f6d98e8b783def97d036e))
* **extension-store:** render plain-text changelogs as paragraphs and lists ([1032d86](https://github.com/kdbsoft/dockercart/commit/1032d86de0972f82131d7a578a96107837699261))

## [3.64.0](https://github.com/kdbsoft/dockercart/compare/v3.63.0...v3.64.0) (2026-12-06)

### Features

* **order:** localize order snapshots across all display surfaces ([120de54](https://github.com/kdbsoft/dockercart/commit/120de54042a42b75b4ae83023165b71863aed3de))

### Bug Fixes

* **cache:** forward the TTL passed to Cache::set() ([7050e76](https://github.com/kdbsoft/dockercart/commit/7050e760524702b894aaa3788f36c4465f65cb95))

### Performance Improvements

* **cache:** cache storefront reference data and bust it on writes ([d89b85a](https://github.com/kdbsoft/dockercart/commit/d89b85a13765a7f47bfb9bbddf59e641a816967a))
* **cart:** move guest cart cleanup to an hourly scheduler task ([b35b28d](https://github.com/kdbsoft/dockercart/commit/b35b28d92c45621386f0578a6c39a74c66a6fbdf))
* **pricing:** price variants and lines with one bulk pass ([1d7aeb3](https://github.com/kdbsoft/dockercart/commit/1d7aeb3f5eaf7a88deb91020a8475a3efb5ab2df))
* **startup:** drop the per-request markup_percent column probe ([2544e35](https://github.com/kdbsoft/dockercart/commit/2544e35ec31909062d2b05c14932f189778d1961))

## [3.63.0](https://github.com/kdbsoft/dockercart/compare/v3.62.3...v3.63.0) (2026-12-05)

### Features

* **admin:** show all language fields inline without tabs ([bf98929](https://github.com/kdbsoft/dockercart/commit/bf98929ceb1f428569296f03402a0995f45a02af))
* **setting:** one switch for meta title same as store name ([32e201f](https://github.com/kdbsoft/dockercart/commit/32e201f862d30fe44b8c92b1494c009c6c424369))

## [3.62.3](https://github.com/kdbsoft/dockercart/compare/v3.62.2...v3.62.3) (2026-12-05)

### Bug Fixes

* **order:** localize pseudo payment method titles in admin ([1943ec0](https://github.com/kdbsoft/dockercart/commit/1943ec0df4263b9799a5f66d47436bd7d9367055))

## [3.62.2](https://github.com/kdbsoft/dockercart/compare/v3.62.1...v3.62.2) (2026-12-05)

### Bug Fixes

* **blog:** price recommendations with catalogue pricing rules ([dc6a07b](https://github.com/kdbsoft/dockercart/commit/dc6a07b4ece6f1c7d123f95ae547000b3a7812ed))

## [3.62.1](https://github.com/kdbsoft/dockercart/compare/v3.62.0...v3.62.1) (2026-12-05)

## [3.62.0](https://github.com/kdbsoft/dockercart/compare/v3.61.2...v3.62.0) (2026-12-05)

### Features

* **checkout:** support grouped payment and shipping methods ([61ec264](https://github.com/kdbsoft/dockercart/commit/61ec264c635031b1660a3baa1ffca062d8934adc))

## [3.61.2](https://github.com/kdbsoft/dockercart/compare/v3.61.1...v3.61.2) (2026-12-03)

### Bug Fixes

* **compare:** correct similarity sweep progress reporting ([9850318](https://github.com/kdbsoft/dockercart/commit/98503185494318dacd830a2a2bf31fab14f76a01))

## [3.61.1](https://github.com/kdbsoft/dockercart/compare/v3.61.0...v3.61.1) (2026-12-03)

### Bug Fixes

* **admin:** hide warehouse stock hint for unlinked products ([4eadd24](https://github.com/kdbsoft/dockercart/commit/4eadd249b77ed96705012cc915d117ce4de6f61a))
* **compare:** stabilize similarity rebuilds on large catalogues ([73d8dab](https://github.com/kdbsoft/dockercart/commit/73d8dabfb04d654f95fd3fed94394038bc6c4b05))

## [3.61.0](https://github.com/kdbsoft/dockercart/compare/v3.60.1...v3.61.0) (2026-12-03)

### Features

* **catalog:** replace shipping flag with digital product flag ([f2d7268](https://github.com/kdbsoft/dockercart/commit/f2d726886c3933b5f8100021293faa4c3577587a))

### Bug Fixes

* **catalog:** initialize selected variant for plain products ([b9bb297](https://github.com/kdbsoft/dockercart/commit/b9bb297c96a56471e17013c212f1df5b0188eac1))

### Performance Improvements

* **compare:** scale similarity index rebuilds to large catalogues ([33c806a](https://github.com/kdbsoft/dockercart/commit/33c806a5745e6c75c2807a74e1888dd5ae8e4250))

## [3.60.1](https://github.com/kdbsoft/dockercart/compare/v3.60.0...v3.60.1) (2026-12-03)

### Bug Fixes

* **checkout:** apply custom method names on product pages ([4c716e6](https://github.com/kdbsoft/dockercart/commit/4c716e682c6d83cf574467c81535de50987501f2))

## [3.60.0](https://github.com/kdbsoft/dockercart/compare/v3.59.1...v3.60.0) (2026-12-03)

### Features

* **catalog:** render theme feature cards below product methods ([c49e421](https://github.com/kdbsoft/dockercart/commit/c49e4210e17d46157b53e86e379625554af4a508))

## [3.59.1](https://github.com/kdbsoft/dockercart/compare/v3.59.0...v3.59.1) (2026-12-03)

### Bug Fixes

* **ci:** keep strict PHPStan gate clean ([f7bde31](https://github.com/kdbsoft/dockercart/commit/f7bde31f15ba914d699d2bf04afa6a5a692b4edf))
* **db:** use utf8mb4_unicode_ci in migrations ([e96fa1a](https://github.com/kdbsoft/dockercart/commit/e96fa1a7c9864e5526451d0b31e6c522f4621ce7))

## [3.59.0](https://github.com/kdbsoft/dockercart/compare/v3.58.0...v3.59.0) (2026-12-03)

### Features

* **api:** report call_for_price in customer catalogue payloads ([287cb77](https://github.com/kdbsoft/dockercart/commit/287cb7750dfc1d52916f0cbf6ebc3044f989c0f6))
* **catalog:** add per-attribute compare rules and category visibility ([dbdc9e9](https://github.com/kdbsoft/dockercart/commit/dbdc9e9b9925b2dafbb56adb172bf130730fc434))
* **catalog:** centralise price, stock and quantity rules ([22ffb19](https://github.com/kdbsoft/dockercart/commit/22ffb1942b3e3bd837090e2e243098f089ce29a5))
* **catalog:** precompute similar products and ship the compare module ([5cb80dc](https://github.com/kdbsoft/dockercart/commit/5cb80dc59eea0cd7418fecb290efaff7d5bcf73a))
* **catalog:** rebuild the product comparison page ([d19e7fa](https://github.com/kdbsoft/dockercart/commit/d19e7fafdc4fbf7d750667567b80c755edfe9c04))
* **catalog:** rebuild the product page around shared methods and variants ([8ec9fa9](https://github.com/kdbsoft/dockercart/commit/8ec9fa9b9ce7a607a6518cced9177257bd1fe80a))
* **catalog:** show a price request instead of totals for a bundle member ([8a53b97](https://github.com/kdbsoft/dockercart/commit/8a53b972709ed7778262ee880385ebbd691f34bb))
* **cfp:** request prices for bundles in one order ([3dafae1](https://github.com/kdbsoft/dockercart/commit/3dafae1ebd1fe317388e1abbcff1e56bf4bbdecf))
* **compare:** add CSV import and export for comparison rules ([b50854c](https://github.com/kdbsoft/dockercart/commit/b50854cb81464251ce260e236b27bd18ca5166f1))
* **compare:** use fixed count in comparison hero badge ([aaaf9da](https://github.com/kdbsoft/dockercart/commit/aaaf9da0cabb45b4abf16672881d77884a89f2f9))
* **payment:** let a universal method declare online settlement ([abffa75](https://github.com/kdbsoft/dockercart/commit/abffa75e9c1703721a43dd87ed3d1ba5bc1f3b2c))
* **product:** add the comparison block to the sticky tabs ([4d56d58](https://github.com/kdbsoft/dockercart/commit/4d56d583304702ddab34e705fa28c4edd66a21b8))
* **scheduler:** source schedule presets from one library list ([1f193db](https://github.com/kdbsoft/dockercart/commit/1f193db7b205291439db06953da4d0012c147dda))

### Bug Fixes

* **compare:** decline counted labels and turn the corner into a toolbar ([2f10407](https://github.com/kdbsoft/dockercart/commit/2f10407d79315fb4c3bfc111f7b97f4c024c97d4))
* **deploy:** never echo the database password in the start summary ([d9f4516](https://github.com/kdbsoft/dockercart/commit/d9f4516a6b81dd4278abd49c95c474f2078f6c95))
* **deploy:** repair a half-recreated stack after up ([4b717f8](https://github.com/kdbsoft/dockercart/commit/4b717f89892cbd47526f267323f978560a7db9a9))
* **encryption:** reject legacy ciphertexts that do not round-trip ([4dd5aab](https://github.com/kdbsoft/dockercart/commit/4dd5aabbb4864f993aedb2695fac0ccad908a34c))
* **landing:** drop blank blocks instead of leaving their padding gap ([f8cf6c4](https://github.com/kdbsoft/dockercart/commit/f8cf6c4a993ef78c43b0cd326ba2679991017adb))
* **pricing:** resolve the deepest satisfied quantity tier ([f2e1f8b](https://github.com/kdbsoft/dockercart/commit/f2e1f8bd702571701efdab7e5e30de2f907b3a26))
* **theme:** align full-width banner copy with the store grid ([d670e5f](https://github.com/kdbsoft/dockercart/commit/d670e5fddc89766c4fb2b22fd28c40102639cb1c))

## [3.58.0](https://github.com/kdbsoft/dockercart/compare/v3.57.0...v3.58.0) (2026-12-01)

### Features

* **invoice:** version invoice documents and add revision archive ([f699ef2](https://github.com/kdbsoft/dockercart/commit/f699ef267375be5078248775115e3617874c83cb))
* **order:** show payment method hint in payments panel ([7cf1d9c](https://github.com/kdbsoft/dockercart/commit/7cf1d9cbf2c80a10a7a14e4849a57e74c29892e4))
* **settings:** translate seller tax number types ([642e374](https://github.com/kdbsoft/dockercart/commit/642e374f63b3031a086d8ceb76ab0620adbafdda))

### Bug Fixes

* **i18n:** point invalid transition errors at override controls ([c1cb11e](https://github.com/kdbsoft/dockercart/commit/c1cb11ef61e48c171df498b48b608d690a6b7c53))

## [3.57.0](https://github.com/kdbsoft/dockercart/compare/v3.56.0...v3.57.0) (2026-11-29)

### Features

* **catalog:** fall back to messengers for call-for-price ([918066a](https://github.com/kdbsoft/dockercart/commit/918066ae94afbc611b41035067ecbf6ad4b72346))

### Bug Fixes

* **catalog:** exclude review replies from product ratings ([c39c84e](https://github.com/kdbsoft/dockercart/commit/c39c84e0a59c41f2748318ec1cae1fcf4a58e5ea))

## [3.56.0](https://github.com/kdbsoft/dockercart/compare/v3.55.2...v3.56.0) (2026-11-28)

### Features

* **setting:** align store form with settings reference ([a928477](https://github.com/kdbsoft/dockercart/commit/a9284772f9cb3a4035f3025437031b078b516856))

### Bug Fixes

* **i18n:** correct russian settings tab labels ([e9ec4cd](https://github.com/kdbsoft/dockercart/commit/e9ec4cd23dc03b36e17236d39ef251644337cba1))
* **update:** pin gui updater to official source ([f1ce6c9](https://github.com/kdbsoft/dockercart/commit/f1ce6c9b68c49f82423eba78c4e11c6aded8a029))

## [3.55.2](https://github.com/kdbsoft/dockercart/compare/v3.55.1...v3.55.2) (2026-11-28)

### Bug Fixes

* **currency:** force manual rate refresh and report failures ([529ebfd](https://github.com/kdbsoft/dockercart/commit/529ebfd411c77fd0b4b074b3da0f2f471d6f763d))
* **currency:** recalculate rates when saving a currency ([ce3e546](https://github.com/kdbsoft/dockercart/commit/ce3e546520f7a05e736f2d1c1e338cf24b8e5d3d))
* **extension:** enforce unique type and code ([78da97c](https://github.com/kdbsoft/dockercart/commit/78da97ce1c1c7b3363ab32b35f353ad68c712105))
* **localisation:** point currency help to ISO 4217 reference ([803d395](https://github.com/kdbsoft/dockercart/commit/803d3956fc4a946417849bcb845017f9600638b5))
* **setting:** make store address optional ([ad0cb43](https://github.com/kdbsoft/dockercart/commit/ad0cb43ad7659757ccc467ed5c8013e1cb28d1d1))

## [3.55.1](https://github.com/kdbsoft/dockercart/compare/v3.55.0...v3.55.1) (2026-11-28)

### Bug Fixes

* **seo:** normalize the shared store base url ([f5300bd](https://github.com/kdbsoft/dockercart/commit/f5300bdd79a688833b105bcf3edee7471cea70e5))

## [3.55.0](https://github.com/kdbsoft/dockercart/compare/v3.54.1...v3.55.0) (2026-11-28)

### Features

* **deploy:** add a read-only domain-move audit ([58d3b0c](https://github.com/kdbsoft/dockercart/commit/58d3b0c12a21d9e11ed88707b24f41e2f9d8c3e0))

### Bug Fixes

* **seo:** use the effective store URL in sitemap directives ([5518273](https://github.com/kdbsoft/dockercart/commit/5518273e721c0af854d380a9cbe59987d314b933))

## [3.54.1](https://github.com/kdbsoft/dockercart/compare/v3.54.0...v3.54.1) (2026-11-28)

### Bug Fixes

* **ci:** resolve shellcheck source path for entrypoint ([845c2b2](https://github.com/kdbsoft/dockercart/commit/845c2b2d3c62853bf2739fbdd5ed9ef893f63925))

## [3.54.0](https://github.com/kdbsoft/dockercart/compare/v3.53.1...v3.54.0) (2026-11-28)

### Features

* **install:** ask the seed mode on install and print admin credentials once ([d3f151d](https://github.com/kdbsoft/dockercart/commit/d3f151d5637fb384773bac8edaca0c6be9bea0c2))

### Bug Fixes

* **seo:** repair robots.txt sitemap pointing at the placeholder host ([9a8f2e3](https://github.com/kdbsoft/dockercart/commit/9a8f2e3d0e54efa1abad490aac3c07e77ef96e59))

## [3.53.1](https://github.com/kdbsoft/dockercart/compare/v3.53.0...v3.53.1) (2026-11-28)

### Bug Fixes

* **deploy:** derive the store URL and SSL flag from the domain ([d6813a5](https://github.com/kdbsoft/dockercart/commit/d6813a598fb0b94fe9f708b2ecee213a8c9bf831))

## [3.53.0](https://github.com/kdbsoft/dockercart/compare/v3.52.2...v3.53.0) (2026-11-28)

### Features

* **deploy:** fail fast on a missing Traefik resolver and verify the edge cert ([926691c](https://github.com/kdbsoft/dockercart/commit/926691c8df135bc1d1bc1112ecbd3aba8f6ab10d))

### Bug Fixes

* **compose:** repair the nginx log dir ownership on start ([cbe07ec](https://github.com/kdbsoft/dockercart/commit/cbe07ec56bf8f409289ad053c995c23b5acad1a1))
* **deploy:** default the Traefik ACME resolver to letsencrypt ([91b7654](https://github.com/kdbsoft/dockercart/commit/91b7654d763bacf3e571a4c565377b63b230dbc5))

## [3.52.2](https://github.com/kdbsoft/dockercart/compare/v3.52.1...v3.52.2) (2026-11-28)

### Bug Fixes

* **compose:** never pull the locally built apache image ([c361a61](https://github.com/kdbsoft/dockercart/commit/c361a6116f8cca6a64a415228b52d25e7ae5381e))
* **traefik:** make the ACME certresolver name configurable ([cb1b8ea](https://github.com/kdbsoft/dockercart/commit/cb1b8ea48dd60501bde6fc3dca8f2acf826c8ec6))

## [3.52.1](https://github.com/kdbsoft/dockercart/compare/v3.52.0...v3.52.1) (2026-11-28)

### Bug Fixes

* **admin:** move batch update button into the licenses panel ([f80adf5](https://github.com/kdbsoft/dockercart/commit/f80adf5a11baaa277071ec39b05805dff3806e05))
* **start:** derive the Let's Encrypt domain from the store domain ([3945b15](https://github.com/kdbsoft/dockercart/commit/3945b152dbfb6b6642d8ff888a9b03015ba90a66))

## [3.52.0](https://github.com/kdbsoft/dockercart/compare/v3.51.1...v3.52.0) (2026-11-26)

### Features

* **make:** rotate local database backups ([1fb28dc](https://github.com/kdbsoft/dockercart/commit/1fb28dcf052e4f1d6de5d4b160f883228e1f76b5))
* **nginx:** persist and rotate access logs on the host ([4e71f62](https://github.com/kdbsoft/dockercart/commit/4e71f620a85d8121e2f94a282c3c041079a4ce43))

### Bug Fixes

* **session:** shard session files into 256 directories ([0938ff5](https://github.com/kdbsoft/dockercart/commit/0938ff55d252f8d6d02e52b816aa75e4895913e7))

## [3.51.1](https://github.com/kdbsoft/dockercart/compare/v3.51.0...v3.51.1) (2026-11-25)

### Bug Fixes

* **session:** move session GC out of requests and harden file sessions ([5ff7fbc](https://github.com/kdbsoft/dockercart/commit/5ff7fbcaef402539f2736163574ce7af6d5f0694))

## [3.51.0](https://github.com/kdbsoft/dockercart/compare/v3.50.0...v3.51.0) (2026-11-25)

### Features

* **theme:** expose named logo variants in header and footer ([ee1db15](https://github.com/kdbsoft/dockercart/commit/ee1db15c18918e75fa9bc5ccd3351ef1b976c42c))

## [3.50.0](https://github.com/kdbsoft/dockercart/compare/v3.49.0...v3.50.0) (2026-11-25)

### Features

* **admin:** replace layout form with responsive builder ([17e40a2](https://github.com/kdbsoft/dockercart/commit/17e40a220b0d68b7224e424a9cdf2e5050bef470))
* **blog:** compose articles with the landing builder ([94a8115](https://github.com/kdbsoft/dockercart/commit/94a811567fd561c98300bb29884c042386e3e1d6))
* **blog:** replace page builder with advanced description ([02138c6](https://github.com/kdbsoft/dockercart/commit/02138c60cca0468c718d9337376c206cef1410bd))
* **catalog:** add advanced description sections ([c6fa48a](https://github.com/kdbsoft/dockercart/commit/c6fa48a9907ef9c7b1014be2e23e872e41cd0a7d))
* **catalog:** require variants in product bundles ([3ebf8c3](https://github.com/kdbsoft/dockercart/commit/3ebf8c3f8ade94e1003650de4e5e6b8a019dab26))
* **db:** run companion php data migrations ([6d54f59](https://github.com/kdbsoft/dockercart/commit/6d54f59899fbab6c714c2a07dd7708c5b1e2bc35))
* **landing:** add a contact page link type ([ad3aa14](https://github.com/kdbsoft/dockercart/commit/ad3aa14e0b27e039c17e5291b296aec3d3c9620f))
* **landing:** add sections and information page builder ([fc3b53d](https://github.com/kdbsoft/dockercart/commit/fc3b53dfcf0e9501807a4412e3e52b829f6b2478))
* **landing:** compose backgrounds and improve builder feedback ([035239b](https://github.com/kdbsoft/dockercart/commit/035239bca38af96f01ebba30dfa227904c4eb7f3))
* **landing:** expand sections and builder controls ([25b0ed0](https://github.com/kdbsoft/dockercart/commit/25b0ed06a99ec708847737dc08cfbe0cf14f8909))
* **theme:** add dual-background logo previews in theme settings ([7169d50](https://github.com/kdbsoft/dockercart/commit/7169d50c957d6eaa0796650eab3d549bd0922507))

### Bug Fixes

* **admin:** restore report card top margin ([da5ed24](https://github.com/kdbsoft/dockercart/commit/da5ed247f63b0c99b037773a5be1da25a68dfac5))
* **blog:** page archive and author listings with the blog setting ([c4cbcba](https://github.com/kdbsoft/dockercart/commit/c4cbcba0214c7eb98fec857eb762fcc23826ac46))
* **blog:** read blog_author_id on the author listing ([d72e20e](https://github.com/kdbsoft/dockercart/commit/d72e20eaabce3837528d91c70efa47ebc81ec76a))
* **catalog:** tolerate missing theme image sizes instead of crashing ([e34898d](https://github.com/kdbsoft/dockercart/commit/e34898d6152f516176fa686fd3712ca9bc1ebda3))
* **checkout:** remove stray argument from cart add call ([b03084c](https://github.com/kdbsoft/dockercart/commit/b03084cc23127f31de537cf98dd4c579498f214a))
* **layout:** render brand info pages with the manufacturer layout ([352b8c8](https://github.com/kdbsoft/dockercart/commit/352b8c8ce9004003ce9b228e7ca5a977c4509d9d))

## [3.49.0](https://github.com/kdbsoft/dockercart/compare/v3.48.0...v3.49.0) (2026-11-16)

### Features

* **admin:** add a spreadsheet empty-state icon ([f8112d8](https://github.com/kdbsoft/dockercart/commit/f8112d8dca4852ea9e8f03e22f6aa427d2ba5b27))

## [3.48.0](https://github.com/kdbsoft/dockercart/compare/v3.47.0...v3.48.0) (2026-11-16)

### Features

* **admin:** add the missing empty-state icons and guard them ([c4e488c](https://github.com/kdbsoft/dockercart/commit/c4e488c8cfd5baaec0263b1cc6040e5e64771bf6))
* **sale:** add an image lightbox to order product cards ([74454cd](https://github.com/kdbsoft/dockercart/commit/74454cd54a2de90e13aeedfd52462f83f6b1978f))
* **sale:** inline-edit order status, payment and shipping in the sidebar ([fda178e](https://github.com/kdbsoft/dockercart/commit/fda178e5116a5495bf20ca8b0315754a551ba150))
* **store:** add update-all batch update ([13684a4](https://github.com/kdbsoft/dockercart/commit/13684a4c774c859eb1990cfacb20e58081d1d2de))

### Bug Fixes

* **store:** render catalog changelogs as sanitized html ([2476c1c](https://github.com/kdbsoft/dockercart/commit/2476c1c4a89e39cf1a175e7ab86d72156d5f8c19))
* **store:** reset the add-on gallery carousel on every opening ([ad64071](https://github.com/kdbsoft/dockercart/commit/ad64071683dad58ffaa1e987fced61515847fb9e))
* **template:** log twig render failures before exiting ([68be3c9](https://github.com/kdbsoft/dockercart/commit/68be3c9c294736ed5893bf574fcbfffc1ed0cc71))

## [3.47.0](https://github.com/kdbsoft/dockercart/compare/v3.46.0...v3.47.0) (2026-11-11)

### Features

* add blog post autosave to the post form ([9c8a386](https://github.com/kdbsoft/dockercart/commit/9c8a386b65615fba8d5d92a4994670a9747047b2))

## [3.46.0](https://github.com/kdbsoft/dockercart/compare/v3.45.0...v3.46.0) (2026-11-04)

### Features

* add landing page builder with drag-and-drop sections ([f4388d0](https://github.com/kdbsoft/dockercart/commit/f4388d08d02ed82e3807201d7d5934b91daf7bb9))

## [3.45.0](https://github.com/kdbsoft/dockercart/compare/v3.44.1...v3.45.0) (2026-10-30)

### Features

* **api:** add storefront (customer) REST API application ([a91c32e](https://github.com/kdbsoft/dockercart/commit/a91c32ee0dee16aeccf10cd889a99f6dde963358))

## [3.44.1](https://github.com/kdbsoft/dockercart/compare/v3.44.0...v3.44.1) (2026-10-27)

### Bug Fixes

* **update:** handle rewritten upstream history without crashing ([15c71f1](https://github.com/kdbsoft/dockercart/commit/15c71f19196fe9a64beb15f0415e77362fdd3069))
* **update:** pass db password to mariadb client via env var ([c9ad73c](https://github.com/kdbsoft/dockercart/commit/c9ad73ce84e5071eb6ac26f6c81587b146091a9a))

## [3.44.0](https://github.com/kdbsoft/dockercart/compare/v3.43.0...v3.44.0) (2026-10-27)

### Features

* **admin:** highlight checked tree-select checkboxes ([9842706](https://github.com/kdbsoft/dockercart/commit/9842706e0820c8e270e70a899e30f7cdbad6d0ba))
* **scheduler:** add hourly extension store cache warm task ([18a2764](https://github.com/kdbsoft/dockercart/commit/18a2764efd02ca5d81033b600ded90a405d1a2f8))

## [3.43.0](https://github.com/kdbsoft/dockercart/compare/v3.42.0...v3.43.0) (2026-10-25)

### Features

* **catalog:** render brand descriptions as prose and clarify product file limits ([f0ceb9e](https://github.com/kdbsoft/dockercart/commit/f0ceb9ed6c05178dea21fd8367a412e74800cf50))

### Bug Fixes

* **admin:** keep option-set selector inline in product form toolbar ([e6b17e4](https://github.com/kdbsoft/dockercart/commit/e6b17e4cd2b77bf907af9091f88d0e3fe69fc279))
* **manticore:** tolerate mysqli exceptions and normalize RT table ids ([69b6ecf](https://github.com/kdbsoft/dockercart/commit/69b6ecfd5477865452f17b54097f2cba2a6e97dd))

## [3.42.0](https://github.com/kdbsoft/dockercart/compare/v3.41.0...v3.42.0) (2026-10-25)

### Features

* **catalog:** add no_online_payment product flag ([95aa7c4](https://github.com/kdbsoft/dockercart/commit/95aa7c41cb2ba39df6ff29c052454e1529d039cc))

### Bug Fixes

* **admin:** group discontinued and no_online_payment checkboxes in product form ([4af1574](https://github.com/kdbsoft/dockercart/commit/4af1574c8449e9be8810800be50ab17b3a297f7f))

## [3.41.0](https://github.com/kdbsoft/dockercart/compare/v3.40.0...v3.41.0) (2026-10-25)

### Features

* **admin:** inline price editing on product list ([5fbffb8](https://github.com/kdbsoft/dockercart/commit/5fbffb87e8de03b37b77319d5372c311592451bd))
* **admin:** reflect toolbar search in list filters ([f91e0e7](https://github.com/kdbsoft/dockercart/commit/f91e0e7195e03b41dffa9f7e534f3d222e62620e))
* **admin:** rework product form promotions, rewards and option card UI ([b9c5a44](https://github.com/kdbsoft/dockercart/commit/b9c5a44749f03dd1daf57fcc5f764abc90c8a33c))
* **search:** index blog posts in Manticore admin search ([d553b05](https://github.com/kdbsoft/dockercart/commit/d553b05e70e0ecec749f46be9104289a5b383e31))

### Bug Fixes

* **catalog:** correct empty-state and description layout on manufacturer page ([9185eec](https://github.com/kdbsoft/dockercart/commit/9185eec73b926d53a42d66f6da7ca817babb5656))
* **filemanager:** move pagination into main content column ([9eb8023](https://github.com/kdbsoft/dockercart/commit/9eb80237708bb78cc3c4bd8006f6d9d24834771f))

## [3.40.0](https://github.com/kdbsoft/dockercart/compare/v3.39.1...v3.40.0) (2026-10-24)

### Features

* add ImageContrast helper for hero text color ([572fb29](https://github.com/kdbsoft/dockercart/commit/572fb29e8f506f5b760e3c01b3e9d101775f45ad))
* render blog post preview image at natural aspect ratio and auto hero text color ([8003190](https://github.com/kdbsoft/dockercart/commit/800319065ccf9ae0f900cfe1b4d5e2de4c99cd99))

### Bug Fixes

* decode file manager directory paths with plus as space ([ff7e695](https://github.com/kdbsoft/dockercart/commit/ff7e695b79b427857fe8acf1ada7f2aecd597385))

## [3.39.1](https://github.com/kdbsoft/dockercart/compare/v3.39.0...v3.39.1) (2026-10-24)

### Bug Fixes

* **filemanager:** keep pagination clickable after main content reload ([75bc84c](https://github.com/kdbsoft/dockercart/commit/75bc84c0c5c4079ab02fd03552f67438887065a1))

## [3.39.0](https://github.com/kdbsoft/dockercart/compare/v3.38.1...v3.39.0) (2026-10-24)

### Features

* **api:** expose currency_id on product and variant resources ([029d65e](https://github.com/kdbsoft/dockercart/commit/029d65e6e54832f64ac6f2cba62fd483a8dd7933))

## [3.38.1](https://github.com/kdbsoft/dockercart/compare/v3.38.0...v3.38.1) (2026-10-24)

## [3.38.0](https://github.com/kdbsoft/dockercart/compare/v3.37.1...v3.38.0) (2026-10-24)

### Features

* **localisation:** display currency exchange rate as default currency per unit ([418a103](https://github.com/kdbsoft/dockercart/commit/418a1034d5f3a7036e43b530adca539c1e2fccc9))

### Bug Fixes

* **sale:** format voucher amounts in store base currency ([28685d0](https://github.com/kdbsoft/dockercart/commit/28685d0c47864b6692bb9ed92b06f18d81ab4a2a))
* **sale:** store and display order amounts in store base currency ([f0a406d](https://github.com/kdbsoft/dockercart/commit/f0a406d5778158734fb36858fae9c27600ba0d9a))

## [3.37.1](https://github.com/kdbsoft/dockercart/compare/v3.37.0...v3.37.1) (2026-10-24)

### Bug Fixes

* **sale:** sort returns by status column alias ([30e0722](https://github.com/kdbsoft/dockercart/commit/30e07229c2b258e137c6b9533dbed723b9907dab))

## [3.37.0](https://github.com/kdbsoft/dockercart/compare/v3.36.0...v3.37.0) (2026-10-23)

### Features

* **update:** record deployment provenance for gui and git updates ([3b63435](https://github.com/kdbsoft/dockercart/commit/3b63435ca3f769a3c94dee1a26e2d4cb92edf537))

## [3.36.0](https://github.com/kdbsoft/dockercart/compare/v3.35.2...v3.36.0) (2026-10-23)

### Features

* **catalog:** add product files (public downloads) ([b4c02f6](https://github.com/kdbsoft/dockercart/commit/b4c02f6d5823f8ef93a99ccfadcca9e45d75034b))

## [3.35.2](https://github.com/kdbsoft/dockercart/compare/v3.35.1...v3.35.2) (2026-10-23)

### Bug Fixes

* **api:** disable REST API by default ([88bdfac](https://github.com/kdbsoft/dockercart/commit/88bdfac082e391b4dbfa28ff92dd796500cca742))

## [3.35.1](https://github.com/kdbsoft/dockercart/compare/v3.35.0...v3.35.1) (2026-10-22)

### Bug Fixes

* emit offers in schema item list json-ld for products with visible price ([3207947](https://github.com/kdbsoft/dockercart/commit/320794754d8af41e4dac022085782af859008e76))

## [3.35.0](https://github.com/kdbsoft/dockercart/compare/v3.34.0...v3.35.0) (2026-10-21)

### Features

* **api:** expose webhook subscriptions over the REST API ([09cd44c](https://github.com/kdbsoft/dockercart/commit/09cd44c5a0588f6d1f020b052189c5e843d07806))
* **webhooks:** add event library, outbox tables and delivery worker ([beaa03f](https://github.com/kdbsoft/dockercart/commit/beaa03f57ef30b86fd212cedb36929071a6dc36a))
* **webhooks:** add panel pages for subscriptions and deliveries ([981d978](https://github.com/kdbsoft/dockercart/commit/981d978180b65232f9abe5772e9878d3fc2cdd39))
* **webhooks:** emit order and stock events from the business flow ([1bc91a2](https://github.com/kdbsoft/dockercart/commit/1bc91a27a748945791be5d2d73ab5c4da08f32e5))

## [3.34.0](https://github.com/kdbsoft/dockercart/compare/v3.33.1...v3.34.0) (2026-10-21)

### Features

* **admin:** add API key, request log and documentation pages ([57d10ed](https://github.com/kdbsoft/dockercart/commit/57d10ed74502b1689bbb7be7363519ba65e0e905))
* **admin:** add role templates and action-level permissions ([5c554cb](https://github.com/kdbsoft/dockercart/commit/5c554cb863620a4ed2245fabaa4d491881fd39b8))
* **api:** add the admin REST API v1 ([101063c](https://github.com/kdbsoft/dockercart/commit/101063c4a4b6cab965e253ce3baa5b9b13ef1b49))
* **checkout:** pre-check the terms agreement checkbox ([ed2de69](https://github.com/kdbsoft/dockercart/commit/ed2de690378b6b393e5c5195fffc41ab86ebaa80))
* **customer:** add order aggregates and date range filters ([bc05aaa](https://github.com/kdbsoft/dockercart/commit/bc05aaa7f58ceef0e8a3f39c3ec109eb4a240c3d))
* **warehouse:** add batch stock adjustments and reserved lookups ([6e0c191](https://github.com/kdbsoft/dockercart/commit/6e0c191d72f88feefd8b762dd52f51778e546a86))

## [3.33.1](https://github.com/kdbsoft/dockercart/compare/v3.33.0...v3.33.1) (2026-10-19)

### Bug Fixes

* **nginx:** render template before starting reload loop ([db48c8f](https://github.com/kdbsoft/dockercart/commit/db48c8ffdf82e650a85efb95a5017e69495ff802))

## [3.33.0](https://github.com/kdbsoft/dockercart/compare/v3.32.2...v3.33.0) (2026-10-17)

### Features

* **store:** validate package manifest and honor extension type ([026c05b](https://github.com/kdbsoft/dockercart/commit/026c05b0c5d0a6afc025394a32065f3832d4c658))

### Bug Fixes

* **security:** mirror CLI-path denies in the self-signed nginx vhost ([292bf6c](https://github.com/kdbsoft/dockercart/commit/292bf6ca0494bfc3af5795d0feaf35837d6e7007))
* **store:** roll back files and DB state when an install fails ([11a77f3](https://github.com/kdbsoft/dockercart/commit/11a77f3877f475581db8590cf13a7c8783c8d303))
* **store:** support bin/cron dirs and unify installed-path resolution ([d30b465](https://github.com/kdbsoft/dockercart/commit/d30b465516e419f883e577280e21674d0a0eb29e))

## [3.32.2](https://github.com/kdbsoft/dockercart/compare/v3.32.1...v3.32.2) (2026-10-17)

### Bug Fixes

* **marketplace:** allow bin/ and cron/ directories in the extension installer ([1ebe207](https://github.com/kdbsoft/dockercart/commit/1ebe2077e42c244e58a9b164be228a57441813e4))
* **security:** deny web access to cron scripts and align the SSL vhost ([537ffb8](https://github.com/kdbsoft/dockercart/commit/537ffb80bd86e596228a5d41efdef5b9fa89e642))

## [3.32.1](https://github.com/kdbsoft/dockercart/compare/v3.32.0...v3.32.1) (2026-10-16)

### Bug Fixes

* **admin:** hide sidebar language labels in single-language mode ([b507f57](https://github.com/kdbsoft/dockercart/commit/b507f5716a93721f128298e6d0b3c12e329dbe7c))

## [3.32.0](https://github.com/kdbsoft/dockercart/compare/v3.31.1...v3.32.0) (2026-10-16)

### Features

* **admin:** add quick-edit modals to order header badges ([bcac72d](https://github.com/kdbsoft/dockercart/commit/bcac72d4eea883782fb035a5d731e1770463ed84))

## [3.31.1](https://github.com/kdbsoft/dockercart/compare/v3.31.0...v3.31.1) (2026-10-16)

### Bug Fixes

* **catalog:** replace bad Russian translation on contact page ([c6e4d49](https://github.com/kdbsoft/dockercart/commit/c6e4d497c168d9a323fb606e7526b27f4365a813))

## [3.31.0](https://github.com/kdbsoft/dockercart/compare/v3.30.1...v3.31.0) (2026-10-16)

### Features

* **admin:** add green sidebar badge with add-on update count ([b90ea40](https://github.com/kdbsoft/dockercart/commit/b90ea401406bec6041c5baa5c41835b9b7d8b78c))

## [3.30.1](https://github.com/kdbsoft/dockercart/compare/v3.30.0...v3.30.1) (2026-10-15)

### Bug Fixes

* quickfix in user groups ([dc79424](https://github.com/kdbsoft/dockercart/commit/dc79424a12082a03ab37d8adfc85c40b0a4a5e81))

## [3.30.0](https://github.com/kdbsoft/dockercart/compare/v3.29.4...v3.30.0) (2026-10-15)

### Features

* **admin:** hide language switcher in single-language installs ([3d3a292](https://github.com/kdbsoft/dockercart/commit/3d3a292aac8b25e4fa9e7778496a12809ede8361))

### Bug Fixes

* **admin:** stack stock checkboxes on product form ([db58be6](https://github.com/kdbsoft/dockercart/commit/db58be605aeda2eb2b0607de8a70bbca37773246))
* **nginx:** render nginx.conf from template with runtime resolvers ([231f6ab](https://github.com/kdbsoft/dockercart/commit/231f6ab2a483d271f1ee991355fbb8286b1a3697))
* **search:** preserve module settings when saving the search form ([23d3d5c](https://github.com/kdbsoft/dockercart/commit/23d3d5ccc41a797c86a8b141d2087c12a0839d1e))

## [3.29.4](https://github.com/kdbsoft/dockercart/compare/v3.29.3...v3.29.4) (2026-10-14)

### Bug Fixes

* **nginx:** re-resolve apache upstream after container recreate ([1d16d85](https://github.com/kdbsoft/dockercart/commit/1d16d8562e54b0d53f5c4243b1d5e848662938ec))

## [3.29.3](https://github.com/kdbsoft/dockercart/compare/v3.29.2...v3.29.3) (2026-10-14)

### Bug Fixes

* **admin:** escape inline JS strings in order detail template ([8f0359b](https://github.com/kdbsoft/dockercart/commit/8f0359b5e18159fad558d35c02e983e29336d915))

## [3.29.2](https://github.com/kdbsoft/dockercart/compare/v3.29.1...v3.29.2) (2026-10-14)

### Bug Fixes

* **backup:** use safe env loader and validate cron schedule ([4b63227](https://github.com/kdbsoft/dockercart/commit/4b63227d88c8573417264cd68a4f6d1f5fb5cbaa))

## [3.29.1](https://github.com/kdbsoft/dockercart/compare/v3.29.0...v3.29.1) (2026-10-14)

### Bug Fixes

* **product:** normalize attribute entities on read and write ([8b15167](https://github.com/kdbsoft/dockercart/commit/8b15167e79863fcff759ed0090580f121d0b7009))

## [3.29.0](https://github.com/kdbsoft/dockercart/compare/v3.28.0...v3.29.0) (2026-10-14)

### Features

* **product:** adapt attribute grid to number of groups ([ad38ae7](https://github.com/kdbsoft/dockercart/commit/ad38ae7838a76e94077af61f91c78b7731426857))

## [3.28.0](https://github.com/kdbsoft/dockercart/compare/v3.27.4...v3.28.0) (2026-10-13)

### Features

* **setting:** add admin indexing page to manage robots.txt ([3e31e37](https://github.com/kdbsoft/dockercart/commit/3e31e37fb8e45ea0351c9cb8d23194c2326e9c30))

### Bug Fixes

* **admin:** standardize alert markup in admin list templates ([a1a79f5](https://github.com/kdbsoft/dockercart/commit/a1a79f54e1f85025e67dde8eda59fde90ae7981a))
* **search:** load currency settings and catch throwable in reindex ([2a4d98e](https://github.com/kdbsoft/dockercart/commit/2a4d98e3843c3ef259dce73c042e07c49c458d2c))

## [3.27.4](https://github.com/kdbsoft/dockercart/compare/v3.27.3...v3.27.4) (2026-10-13)

### Bug Fixes

* fix bug in start.sh with LE cert ([1b980b2](https://github.com/kdbsoft/dockercart/commit/1b980b2402d86a85505abd0d6b50c0f18c39f533))

## [3.27.3](https://github.com/kdbsoft/dockercart/compare/v3.27.2...v3.27.3) (2026-10-13)

### Bug Fixes

* migration issue ([e57ffcd](https://github.com/kdbsoft/dockercart/commit/e57ffcd8c8e0fec62f225411ccb88e8f1c68c633))

## [3.27.2](https://github.com/kdbsoft/dockercart/compare/v3.27.1...v3.27.2) (2026-10-07)

### Bug Fixes

* **scripts:** restore exec bit on scripts/*.sh for entrypoint migrations ([7ed70b1](https://github.com/kdbsoft/dockercart/commit/7ed70b16ff06343d7d4469425ccc0ec9cb55d690))

## [3.27.1](https://github.com/kdbsoft/dockercart/compare/v3.27.0...v3.27.1) (2026-10-07)

### Bug Fixes

* **sale:** stripe shipment progress bar for partial quantities ([2db0047](https://github.com/kdbsoft/dockercart/commit/2db004796187db18d047638afa322dc2e8c531b2))
* **session:** serialize file and redis writes and guard cookie race ([9f2e573](https://github.com/kdbsoft/dockercart/commit/9f2e5731d600a7cd47b2733ebc54ff137a9d540c))

## [3.27.0](https://github.com/kdbsoft/dockercart/compare/v3.26.1...v3.27.0) (2026-10-05)

### Features

* **admin:** move status and settings fields into sidebar cards on form pages ([baafad6](https://github.com/kdbsoft/dockercart/commit/baafad682ed3d5086418b5274849ba69c9e3811a))
* **db:** add country phone/address formats and ru/uk localisation translations ([dca4b1d](https://github.com/kdbsoft/dockercart/commit/dca4b1d2777815090cb8bae2a24751034a0ec68b))

## [3.26.1](https://github.com/kdbsoft/dockercart/compare/v3.26.0...v3.26.1) (2026-10-05)

### Bug Fixes

* **session:** serialize concurrent same-session DB writes with named locks ([c8d5a80](https://github.com/kdbsoft/dockercart/commit/c8d5a805198e6bd7376104c6b865ca9f0dff37f1))

## [3.26.0](https://github.com/kdbsoft/dockercart/compare/v3.25.1...v3.26.0) (2026-10-05)

### Features

* **nginx:** block cold catalog-filter bot hits ([3541ce9](https://github.com/kdbsoft/dockercart/commit/3541ce991ecb06dc430711973e3944a20f2df681))

## [3.25.1](https://github.com/kdbsoft/dockercart/compare/v3.25.0...v3.25.1) (2026-10-05)

### Bug Fixes

* **checkout:** stop double shipping-methods render after reload ([d5e52ae](https://github.com/kdbsoft/dockercart/commit/d5e52ae99beac35f1b37338bbc899f9e3088feac))

## [3.25.0](https://github.com/kdbsoft/dockercart/compare/v3.24.1...v3.25.0) (2026-10-04)

### Features

* **catalog:** add classic and modern banner button styles ([220721e](https://github.com/kdbsoft/dockercart/commit/220721ec519d28e20a339dc46de595fcf2b757fc))
* **checkout:** show skeleton preloaders while methods load ([aa3d541](https://github.com/kdbsoft/dockercart/commit/aa3d5417593330afd9126baac1ab8f350311eec4))

## [3.24.1](https://github.com/kdbsoft/dockercart/compare/v3.24.0...v3.24.1) (2026-10-02)

### Bug Fixes

* **admin:** hide promo add button on grouped variant tabs ([840de5c](https://github.com/kdbsoft/dockercart/commit/840de5cdca54773cdca5987aae5d1b366a334b55))

## [3.24.0](https://github.com/kdbsoft/dockercart/compare/v3.23.0...v3.24.0) (2026-09-30)

### Features

* **admin:** style radio groups as segmented controls ([f7a91e8](https://github.com/kdbsoft/dockercart/commit/f7a91e8ffbdd3ec44d67b3207cc6fe8a06820ac5))
* **sale:** move voucher status into a sidebar card ([32beca4](https://github.com/kdbsoft/dockercart/commit/32beca4c740f4f81ff665766421f7bfc72405b93))

### Bug Fixes

* **admin:** align form alerts with the page grid ([de1abbf](https://github.com/kdbsoft/dockercart/commit/de1abbf5d94298204f66a63d51aa0f0494121d7c))
* **admin:** scroll to the top of the page when an alert appears ([0b8f1b4](https://github.com/kdbsoft/dockercart/commit/0b8f1b4b707c3997d95f50b5ecc2eed05515c697))

## [3.23.0](https://github.com/kdbsoft/dockercart/compare/v3.22.0...v3.23.0) (2026-09-29)

### Features

* **design:** add per-slide action button color and style ([467a337](https://github.com/kdbsoft/dockercart/commit/467a337e885ee580e66362b27511ef6e139953f9))

### Bug Fixes

* **admin:** give link and remove action buttons proper states ([5579a3d](https://github.com/kdbsoft/dockercart/commit/5579a3d73c47c214580fb9749c81667bfc5eaf69))
* **checkout:** restore session data and methods on page reload ([6609fab](https://github.com/kdbsoft/dockercart/commit/6609fab467ae0e098bf511d90ab5ab5e5d4a7e62))
* **sale:** clarify registered customer label in order details ([f9cdf3b](https://github.com/kdbsoft/dockercart/commit/f9cdf3bd4bdf717aef7be92e1ac15676ff809328))

## [3.22.0](https://github.com/kdbsoft/dockercart/compare/v3.21.1...v3.22.0) (2026-09-19)

### Features

* **sale:** add inline status, payment, and shipment modals to order list ([458b768](https://github.com/kdbsoft/dockercart/commit/458b768d5b098c908d4acc6cfb9d74d9581ed3bc))

## [3.21.1](https://github.com/kdbsoft/dockercart/compare/v3.21.0...v3.21.1) (2026-09-13)

### Bug Fixes

* **admin:** use clearer sidebar icons for warehouse, store and localisation ([9e8e8f6](https://github.com/kdbsoft/dockercart/commit/9e8e8f657df0a5b9a0b8c5325b73be402c75a5e0))

## [3.21.0](https://github.com/kdbsoft/dockercart/compare/v3.20.0...v3.21.0) (2026-09-13)

### Features

* **admin:** add search-only mode to user filter toolbar ([fd0f140](https://github.com/kdbsoft/dockercart/commit/fd0f140fd993a2aa8af36fe9f3ee72e6a529a25c))
* **localisation:** search zones by country with autocomplete ([429e2ac](https://github.com/kdbsoft/dockercart/commit/429e2acfcdbc65a4bb504efd5c86118c2cd25362))

### Bug Fixes

* **admin:** restore scroll lock for nested Bootstrap modals ([104e73f](https://github.com/kdbsoft/dockercart/commit/104e73fbf2ed7d7358e429b3353fd37756683181))
* **localisation:** update SEO URL edit subtitle translations ([fa24f2f](https://github.com/kdbsoft/dockercart/commit/fa24f2fedc83493693047dd7d55e7e7c75f79f14))

## [3.20.0](https://github.com/kdbsoft/dockercart/compare/v3.19.0...v3.20.0) (2026-09-13)

### Features

* **viewed:** add configurable product limit for viewed products module ([ed0bbf8](https://github.com/kdbsoft/dockercart/commit/ed0bbf80fd75e1331dac038620d026f19e58fdb8))

## [3.19.0](https://github.com/kdbsoft/dockercart/compare/v3.18.1...v3.19.0) (2026-09-12)

### Features

* **admin:** add sticky right sidebar column ([312e89d](https://github.com/kdbsoft/dockercart/commit/312e89de47aad1fc17ef21e6e248b9ba3484526c))
* **admin:** improve pagination styling and behavior ([feac3ea](https://github.com/kdbsoft/dockercart/commit/feac3ea76db66156e54bea6e0d1a90d25cc9dd1c))

## [3.18.1](https://github.com/kdbsoft/dockercart/compare/v3.18.0...v3.18.1) (2026-09-11)

### Bug Fixes

* **migrations:** handle object-form permission JSON in account/store removal ([d6edab2](https://github.com/kdbsoft/dockercart/commit/d6edab29dee8cc8eaa63351bdc39675b5345cdf7))
* **migrations:** repair user group permissions corrupted by REPLACE-based migrations ([08553cb](https://github.com/kdbsoft/dockercart/commit/08553cb984fc3b65823b1db46581eecacb1ed6fc))

## [3.18.0](https://github.com/kdbsoft/dockercart/compare/v3.17.0...v3.18.0) (2026-09-11)

### Features

* **admin:** hide Account and Store modules from extension lists ([82c59a4](https://github.com/kdbsoft/dockercart/commit/82c59a4e584158902733ff8a4c4c2935ec7cf0c5))
* **shipping:** remove NovaPost integration and SDK dependency ([d3221de](https://github.com/kdbsoft/dockercart/commit/d3221de7e133dbd9d6a98beb812217e14a6ab47e))

## [3.17.0](https://github.com/kdbsoft/dockercart/compare/v3.16.0...v3.17.0) (2026-09-10)

### Features

* **admin:** add per-widget permission checks to dashboard controllers ([bebd189](https://github.com/kdbsoft/dockercart/commit/bebd1890df7b0e72ec383dcc6b5100667e501a6b))
* **auth:** add expiry to password reset codes ([43a3292](https://github.com/kdbsoft/dockercart/commit/43a3292536bfcd615673b6dcdd6956c00ac3a693))
* **catalog:** add CSRF protection to storefront forms and AJAX endpoints ([220821c](https://github.com/kdbsoft/dockercart/commit/220821c5db65917b86f6eb0dcb877128e0125ff5))
* **nginx:** add conditional HSTS header for HTTPS-only traffic ([bdcdc9d](https://github.com/kdbsoft/dockercart/commit/bdcdc9dc706c5bc9869771cb50c78cca4a3b4a2c))

### Bug Fixes

* **security:** harden token comparison, session handling, and input validation ([baa609e](https://github.com/kdbsoft/dockercart/commit/baa609e63c006f85083dff7901ebc7680b3056f0))

## [3.16.0](https://github.com/kdbsoft/dockercart/compare/v3.15.1...v3.16.0) (2026-09-10)

### Features

* **checkout:** move order totals management to dockercart checkout page ([489a95f](https://github.com/kdbsoft/dockercart/commit/489a95f3165a7fb74d7b465fd9b72a60cc7c206b))

### Bug Fixes

* **extension:** hide blog management pages from modules and add-ons lists ([3b55464](https://github.com/kdbsoft/dockercart/commit/3b554645bc06dae40218cf535163a9a4796fe2a2))

## [3.15.1](https://github.com/kdbsoft/dockercart/compare/v3.15.0...v3.15.1) (2026-09-09)

### Bug Fixes

* **admin:** tighten help-block spacing and font size ([3e60e37](https://github.com/kdbsoft/dockercart/commit/3e60e374cf94103b39f37114f19ae36f6dd91bd5))

## [3.15.0](https://github.com/kdbsoft/dockercart/compare/v3.14.0...v3.15.0) (2026-09-08)

### Features

* **admin:** inject extension type badge into edit page headers ([5fdb0a9](https://github.com/kdbsoft/dockercart/commit/5fdb0a9ea176f765fb6cfc74a9aab2c09987d10e))

### Bug Fixes

* **admin:** use substring selectors for status/sort_order field widths ([6d0c3de](https://github.com/kdbsoft/dockercart/commit/6d0c3de6aa004ac4df8722410bf5c2b831835254))

## [3.14.0](https://github.com/kdbsoft/dockercart/compare/v3.13.3...v3.14.0) (2026-09-08)

### Features

* **theme:** add toggle to show open hours in header ([7e01a99](https://github.com/kdbsoft/dockercart/commit/7e01a99288e98b9b858df44169f117c98c34ebaf))

## [3.13.3](https://github.com/kdbsoft/dockercart/compare/v3.13.2...v3.13.3) (2026-09-08)

### Bug Fixes

* **ssl:** pick up renewed certs without restart and serve HTTP-01 over HTTPS ([623293d](https://github.com/kdbsoft/dockercart/commit/623293d9428423fcf0272f9cf56451474aa02a8e))

## [3.13.2](https://github.com/kdbsoft/dockercart/compare/v3.13.1...v3.13.2) (2026-09-07)

## [3.13.1](https://github.com/kdbsoft/dockercart/compare/v3.13.0...v3.13.1) (2026-09-07)

## [3.13.0](https://github.com/kdbsoft/dockercart/compare/v3.12.1...v3.13.0) (2026-09-02)

### Features

* **admin:** add order localization and variant labels ([edf430a](https://github.com/kdbsoft/dockercart/commit/edf430a43e81edf80f165469e0200d658a7f888e))
* **checkout:** check for recurring products in payment ([6916eff](https://github.com/kdbsoft/dockercart/commit/6916eff000719a996d16dabd860f131b782a4bac))

## [3.12.1](https://github.com/kdbsoft/dockercart/compare/v3.12.0...v3.12.1) (2026-08-30)

### Bug Fixes

* **db:** order warehouse migrations and guard configurable stock cleanup ([aff7595](https://github.com/kdbsoft/dockercart/commit/aff759591edf8e444c0722395705cb34536441fc))

## [3.12.0](https://github.com/kdbsoft/dockercart/compare/v3.11.1...v3.12.0) (2026-08-30)

### Features

* **checkout:** add toggles for warehouse and product code in order summary ([504b5d9](https://github.com/kdbsoft/dockercart/commit/504b5d93144cebd98dddf6452132df4c84b7ba8d))
* **product:** add related categories and variant promo grouping ([6e500a5](https://github.com/kdbsoft/dockercart/commit/6e500a562fa6ab564860a5035c6501ff057c1a3a))

### Bug Fixes

* **checkout:** prevent redirect loop when checkout status is missing ([3f450e7](https://github.com/kdbsoft/dockercart/commit/3f450e766d88cf1fc453646fe38ad3f6da092dcb))

## [3.11.1](https://github.com/kdbsoft/dockercart/compare/v3.11.0...v3.11.1) (2026-08-28)

### Bug Fixes

* **warehouse:** enforce stock checks and guard warehouse transactions ([527185e](https://github.com/kdbsoft/dockercart/commit/527185e984c7e06cde45d151f1f3c81b4f81e39f))

### Performance Improvements

* eliminate N+1 queries across admin and catalog ([a1152f4](https://github.com/kdbsoft/dockercart/commit/a1152f4f44795fe2b95bf68f05a26d8abfe5c3a5))

## [3.11.0](https://github.com/kdbsoft/dockercart/compare/v3.10.0...v3.11.0) (2026-08-25)

### Features

* **admin:** add SEO URL CSV import and export ([b8c2d39](https://github.com/kdbsoft/dockercart/commit/b8c2d39535bf88509ab860582baca160044b131c))
* **admin:** enhance common DCX UI and banner form ([27a4457](https://github.com/kdbsoft/dockercart/commit/27a4457edf8cad89025af7f30fc964bf2e951b84))
* **admin:** redesign return history into a timeline card in sidebar ([22b9f14](https://github.com/kdbsoft/dockercart/commit/22b9f145acc1dd1b48f2ffca3e0ebe10d69a311c))
* **analytics:** add tiktok analytics extension ([fffef4f](https://github.com/kdbsoft/dockercart/commit/fffef4f4c65dd387a1afba90c69dc031c4338684))
* **dashboard:** localize chart axis month and day names ([2fd7cde](https://github.com/kdbsoft/dockercart/commit/2fd7cdeeae099e814da0fb64c92e3e83163a6917))
* **i18n:** localize admin date and time formatting ([61d2e40](https://github.com/kdbsoft/dockercart/commit/61d2e4015a0f75aa91fc2647323fdd1f2debd6e5))
* **product:** variant dimensions, promotions and supplier profit report ([8549086](https://github.com/kdbsoft/dockercart/commit/85490868157357b34e944dab68ab53c455729740))
* **sale:** add shipping status to orders, dashboard and account ([369d68a](https://github.com/kdbsoft/dockercart/commit/369d68a1381c11709894da79ebaa468d7d392b85))
* show invoice number on order list rows ([09b12e9](https://github.com/kdbsoft/dockercart/commit/09b12e9770bff974aeb35700b3d8e3864ae48548))
* **stock:** show reserved and available quantities across admin and storefront ([308bc47](https://github.com/kdbsoft/dockercart/commit/308bc477109e4cac9a1307f645bb15cd7d109e97))
* **warehouse:** add multilingual address and holiday translations ([670d968](https://github.com/kdbsoft/dockercart/commit/670d9686062f9ca7859271dd836baf1d99231a11))
* **warehouse:** add warehouse management, stock reservations and pickup shipping ([3d9bf18](https://github.com/kdbsoft/dockercart/commit/3d9bf1874d0aa9ae8a57c6968d4290ba9d4e2c8b))
* **warehouse:** backfill order lines when warehouse tracking is enabled ([7f299b7](https://github.com/kdbsoft/dockercart/commit/7f299b72d710e38961db184149a6291cdf1f09d5))
* **warehouse:** enhance supplier orders list with KPIs, filters and search ([e55ba99](https://github.com/kdbsoft/dockercart/commit/e55ba991ebe6c6f5a0649cad9aac18693411adb9))
* **warehouse:** improve movement and stock list UI ([1fcf01f](https://github.com/kdbsoft/dockercart/commit/1fcf01f26d90cc540947a5b909820233d09612e6))
* **warehouse:** mask dropship warehouse names in storefront and emails ([9710380](https://github.com/kdbsoft/dockercart/commit/9710380c7042bdf0e52f512882ca48944ae79a0f))
* **warehouse:** overhaul transfer list with modal, quick status and details ([eefe88b](https://github.com/kdbsoft/dockercart/commit/eefe88b8331744c3b381334ef2d910245fe7d288))
* **warehouse:** route catalog quantity edits through warehouse layer ([0a573ee](https://github.com/kdbsoft/dockercart/commit/0a573ee6c33eda980113e4db516323741b28186e))

### Bug Fixes

* **admin:** add names to return item inputs and color-code status timeline ([fa1c3e0](https://github.com/kdbsoft/dockercart/commit/fa1c3e0a1747a9d61c5ba02b9642850285344db2))
* **admin:** handle user filter save redirect via url ([dde1206](https://github.com/kdbsoft/dockercart/commit/dde1206edb6226c4e1370722f0b0c7c72d7f10fd))
* **admin:** make quantity readonly for computed-range products ([4dcdab4](https://github.com/kdbsoft/dockercart/commit/4dcdab40e195b78fc553124a43176a1c0c3228d8))
* **admin:** rename settings menu entry to stores ([95d3cc6](https://github.com/kdbsoft/dockercart/commit/95d3cc6c120101624c238d366e9db1c04a71e8a1))
* **admin:** stop bundle language strings overriding product form labels ([0eba9f6](https://github.com/kdbsoft/dockercart/commit/0eba9f6538a47c3f7f81f71fa0965087ffb4abba))
* **catalog:** avoid double currency-rate on variant prices ([5a4fda1](https://github.com/kdbsoft/dockercart/commit/5a4fda199d6e75f55ee5b9180624e32ef471d65b))
* **db:** repair admin user-group permissions and grant new extensions ([a95cd4d](https://github.com/kdbsoft/dockercart/commit/a95cd4da99991912df9169ac7a8b92fae3ce36c5))
* **lang:** correct upsell label translations in ru-ua and uk-ua ([cd955e1](https://github.com/kdbsoft/dockercart/commit/cd955e1ab1a6cb744106eb82ce40246a0af0b756))
* **sale:** correct order status filters and configurable variant resolution ([d40790b](https://github.com/kdbsoft/dockercart/commit/d40790bde3e5022e00dc21dd53a1ee0d1cc8d21c))
* **sale:** correct return full-refund quantity handling ([b30c090](https://github.com/kdbsoft/dockercart/commit/b30c090d9350ca68fdedf29758d561fe042a3f30))
* **theme:** rename call-for-price labels to price-on-request ([5bdb141](https://github.com/kdbsoft/dockercart/commit/5bdb141869dd76b40e75e3cecb96a00da24213ee))
* **warehouse:** correct allocation and lead-time logic in warehouse library ([08f42cb](https://github.com/kdbsoft/dockercart/commit/08f42cbdd4a8c610b911ff2e9f4aed6090423713))

### Performance Improvements

* bump date_modified only when quantities actually change in\n       warehouse recompute ([d946318](https://github.com/kdbsoft/dockercart/commit/d94631879fd01b8855f9f812965b7a95cb644b0a))

## [3.10.0](https://github.com/kdbsoft/dockercart/compare/v3.9.0...v3.10.0) (2026-08-22)

### Features

* **stock:** add stale-days release for bound order holds ([91a8bdb](https://github.com/kdbsoft/dockercart/commit/91a8bdb787ba5b7b07353b664ebb63f0b0a04b8a))

## [3.9.0](https://github.com/kdbsoft/dockercart/compare/v3.8.0...v3.9.0) (2026-08-22)

### Features

* **analytics:** persist session_id on order for traffic conversion joins ([2c55179](https://github.com/kdbsoft/dockercart/commit/2c551797c74d416b90f2bf2d21cc5890bc0099cd))

### Bug Fixes

* **analytics:** filter bots and normalize own-host in traffic tracking ([f24adf9](https://github.com/kdbsoft/dockercart/commit/f24adf9e731a7d063d8e2b13f3447883d86e0573))

## [3.8.0](https://github.com/kdbsoft/dockercart/compare/v3.7.2...v3.8.0) (2026-08-22)

### Features

* **sale:** add customer card modal and buyer order count to order detail ([6f73f10](https://github.com/kdbsoft/dockercart/commit/6f73f1035d5ad3b2507345c264a70e8b5a208bb9))

## [3.7.2](https://github.com/kdbsoft/dockercart/compare/v3.7.1...v3.7.2) (2026-08-21)

### Bug Fixes

* **admin:** capitalize default label in category language file ([664d08b](https://github.com/kdbsoft/dockercart/commit/664d08b390e4fff68336c93b0ceb2be654e7d84e))
* **admin:** pin header, refine sidebar scrolling and mobile layout ([2530a6a](https://github.com/kdbsoft/dockercart/commit/2530a6a0f4901b153cbf0185c10fc48f05c7787c))

## [3.7.1](https://github.com/kdbsoft/dockercart/compare/v3.7.0...v3.7.1) (2026-08-20)

### Bug Fixes

* **admin:** convert product picker prices to selected currency ([c862875](https://github.com/kdbsoft/dockercart/commit/c862875721ff0943a48a0f8bcccd0f669067c73f))
* **admin:** move currency help tooltip inside form label ([e54ce11](https://github.com/kdbsoft/dockercart/commit/e54ce11a591e5abc403b2a093ffe06f991f3978f))

## [3.7.0](https://github.com/kdbsoft/dockercart/compare/v3.6.2...v3.7.0) (2026-08-20)

### Features

* add currency_id column to oc_product table ([0f799a6](https://github.com/kdbsoft/dockercart/commit/0f799a68584eb67660b9b8e8d217780be1319f2c))
* **currency:** convert per-product prices to store base currency ([3476a49](https://github.com/kdbsoft/dockercart/commit/3476a4972183bb9eb068e63edb2b52e1dfba28fc))

## [3.6.2](https://github.com/kdbsoft/dockercart/compare/v3.6.1...v3.6.2) (2026-08-18)

### Bug Fixes

* **scripts:** reject nested ${VAR} refs in .env database secrets ([5d90ed3](https://github.com/kdbsoft/dockercart/commit/5d90ed30874d76bdc1af78e3876aa8b5c8ff525e))

## [3.6.1](https://github.com/kdbsoft/dockercart/compare/v3.6.0...v3.6.1) (2026-08-18)

### Bug Fixes

* **start:** keep explicitly set DOCKERCART_URL instead of overwriting it ([20d7352](https://github.com/kdbsoft/dockercart/commit/20d7352060c578622d001d061035190bb49ce99d))

## [3.6.0](https://github.com/kdbsoft/dockercart/compare/v3.5.5...v3.6.0) (2026-08-18)

### Features

* **admin:** add recycle bin for soft-deleted entities ([f329715](https://github.com/kdbsoft/dockercart/commit/f329715d56a97fac28c834814215cd163d81cbc9))
* **admin:** cache update check via scheduled worker ([23ec1f6](https://github.com/kdbsoft/dockercart/commit/23ec1f60372470fc2c97e2ea8b18c6d5ecd492de))
* **admin:** preserve extension type filter on settings back navigation ([25b5cce](https://github.com/kdbsoft/dockercart/commit/25b5cceda1443ed2a73b37db3bff4e6da20a2e35))
* **admin:** redesign dockercart checkout settings with sidebar layout ([ca2b3cf](https://github.com/kdbsoft/dockercart/commit/ca2b3cf13244082659bdb0458403de5ffb6358c9))
* **admin:** redesign sitemap feed settings with stacked subsections ([640cbf3](https://github.com/kdbsoft/dockercart/commit/640cbf3a5145b1b4bf911abf3905c37612dd9518))

### Bug Fixes

* **cart:** include csrf token in ajax cart and quick-view requests ([c7ee885](https://github.com/kdbsoft/dockercart/commit/c7ee885545537e0122a1c430c66e88e51d1b7475))

## [3.5.5](https://github.com/kdbsoft/dockercart/compare/v3.5.4...v3.5.5) (2026-08-17)

### Bug Fixes

* **mysql:** drop unused source_table from manticore reindex migration ([ccac689](https://github.com/kdbsoft/dockercart/commit/ccac689415b9617de70a1b0f31b8702400e205cb))

## [3.5.4](https://github.com/kdbsoft/dockercart/compare/v3.5.3...v3.5.4) (2026-08-17)

### Bug Fixes

* **migrations:** correct user group permission array handling ([998c6e9](https://github.com/kdbsoft/dockercart/commit/998c6e9f6152e5a51d9e5d7407ada4efa80d6a3b))
* **migrations:** repair corrupted user group permission arrays ([5282b49](https://github.com/kdbsoft/dockercart/commit/5282b49c83936f7c004fb9807c72b6287c521cc9))

## [3.5.3](https://github.com/kdbsoft/dockercart/compare/v3.5.2...v3.5.3) (2026-08-17)

### Bug Fixes

* **db:** ensure oc_order_document exists in invoice migrations ([5bc2525](https://github.com/kdbsoft/dockercart/commit/5bc2525b36165e760054306bb85108b736278d6c))

## [3.5.2](https://github.com/kdbsoft/dockercart/compare/v3.5.1...v3.5.2) (2026-08-17)

### Bug Fixes

* **migration:** create abandoned cart table if missing before alters ([34088fd](https://github.com/kdbsoft/dockercart/commit/34088fda7bffa335b870a03e997f6820de48dd9c))

## [3.5.1](https://github.com/kdbsoft/dockercart/compare/v3.5.0...v3.5.1) (2026-08-17)

### Bug Fixes

* **update:** close flock fd in compose/docker children to avoid podman lock leak ([d5b4822](https://github.com/kdbsoft/dockercart/commit/d5b48221e500cf850eeaccf2292375805a143b67))

## [3.5.0](https://github.com/kdbsoft/dockercart/compare/v3.4.2...v3.5.0) (2026-08-17)

### Features

* **security:** add CSRF checks to catalog actions and harden uploads ([930968e](https://github.com/kdbsoft/dockercart/commit/930968ea19fe07fff0a37fbea7c2ffa811df6f8c))
* **security:** auto-generate healthcheck token when left empty ([7082c80](https://github.com/kdbsoft/dockercart/commit/7082c807babf3b176a0fa2bfe747b7839d8b63d2))
* **security:** bootstrap admin password from ADMIN_PASSWORD on boot ([f532f1c](https://github.com/kdbsoft/dockercart/commit/f532f1c6dce8ec708c8e2bf7d47024eb28f4acb0))

### Bug Fixes

* **security:** deny web access to cli/mock scripts and drop svg uploads ([05e572b](https://github.com/kdbsoft/dockercart/commit/05e572bf7007594fe257a7475c0f8b6c6ec42e70))
* **security:** rotate session id on login and harden cookie flags ([9253196](https://github.com/kdbsoft/dockercart/commit/92531968a6cb9bfd41f7ce17692996262b89a1e0))

## [3.4.2](https://github.com/kdbsoft/dockercart/compare/v3.4.1...v3.4.2) (2026-08-17)

### Bug Fixes

* **make:** re-run setup wizard with seed prompt after make clean ([c98bcfe](https://github.com/kdbsoft/dockercart/commit/c98bcfebfe1e88ecfa00da0c19ef9cc14fce6fed))

## [3.4.1](https://github.com/kdbsoft/dockercart/compare/v3.4.0...v3.4.1) (2026-08-16)

### Bug Fixes

* **scripts:** sanitize and derive compose project name from directory basename ([cdd8d1f](https://github.com/kdbsoft/dockercart/commit/cdd8d1fa72c88b35d8817d95ccc6e659072d7150))

## [3.4.0](https://github.com/kdbsoft/dockercart/compare/v3.3.0...v3.4.0) (2026-08-16)

### Features

* **admin:** add empty states to list pages ([ca09478](https://github.com/kdbsoft/dockercart/commit/ca09478c541066670c69eab48e394e005d54b126))
* **theme:** redesign maintenance page with tailwind utilities ([03a6f82](https://github.com/kdbsoft/dockercart/commit/03a6f82a3a8a1175e80846403c4eb5548429edd7))

### Bug Fixes

* **dashboard:** detect configured store via seeded email ([b93e2bc](https://github.com/kdbsoft/dockercart/commit/b93e2bc978a06365a56ea4af4c4bd8cf0de3acaa))
* **docker:** keep .env flat and harden mariadb healthcheck ([4775595](https://github.com/kdbsoft/dockercart/commit/4775595256fc46c8bb5db0e4ecd7c0b29ed9c472))
* **review:** shard media into per-1000 subdirectories ([949ca33](https://github.com/kdbsoft/dockercart/commit/949ca33cb5bf69de52903285f7751671020157f4))
* **scheduler:** treat SIGWINCH as graceful shutdown signal ([5f9c354](https://github.com/kdbsoft/dockercart/commit/5f9c3546370c19ecad7f6a6b82bad09e90c4b36d))

## [3.3.0](https://github.com/kdbsoft/dockercart/compare/v3.2.0...v3.3.0) (2026-08-15)

### Features

* **catalog:** redesign maintenance page with status and contact info ([14411d3](https://github.com/kdbsoft/dockercart/commit/14411d312f9ebe36b11f41f735696dbf18ef5d77))

### Bug Fixes

* **docker:** chown webroot to root:staff for rootless podman ([7580c4e](https://github.com/kdbsoft/dockercart/commit/7580c4edd981be5ffb46821207f93fbc2b78988b))

## [3.2.0](https://github.com/kdbsoft/dockercart/compare/v3.1.2...v3.2.0) (2026-08-15)

### Features

* **tool/update:** add db backup, atomic writes, warnings and reconnect handling to gui updater ([7b7eff8](https://github.com/kdbsoft/dockercart/commit/7b7eff853bb054bdfea58e79f0bd08183670df4a))

### Bug Fixes

* apply migrations from apache entrypoint after base schema ([ffa7e83](https://github.com/kdbsoft/dockercart/commit/ffa7e83600389d52e1b9a5588fb8febb331982db))
* derive store url from domain and listen port for consistent links ([9bd88a6](https://github.com/kdbsoft/dockercart/commit/9bd88a65fb238aedc3821ac403866a8a05345902))

## [3.1.2](https://github.com/kdbsoft/dockercart/compare/v3.1.1...v3.1.2) (2026-08-15)

### Bug Fixes

* **docker:** make VERSION bind mount writable for GUI update worker ([ae4eb1b](https://github.com/kdbsoft/dockercart/commit/ae4eb1b193f968c95ce5c5de183780f29b444e70))
* **entrypoint:** ensure writable storage subdirs exist and re-own after OCMOD refresh ([3f956f6](https://github.com/kdbsoft/dockercart/commit/3f956f6ef095b8835f5a9e60ff5160cb4b5cd451))

## [3.1.1](https://github.com/kdbsoft/dockercart/compare/v3.1.0...v3.1.1) (2026-08-15)

### Bug Fixes

* **admin:** only show update bell when an update is available ([4b41ed5](https://github.com/kdbsoft/dockercart/commit/4b41ed58a8060034d55a45880ba3c7244049f565))

## [3.1.0](https://github.com/kdbsoft/dockercart/compare/v3.0.2...v3.1.0) (2026-08-15)

### Features

* **docker:** namespace containers and network by COMPOSE_PROJECT_NAME ([e18f08f](https://github.com/kdbsoft/dockercart/commit/e18f08fc76d5979d0bc9361b02aa8cd53772cc82))

## [3.0.2](https://github.com/kdbsoft/dockercart/compare/v3.0.1...v3.0.2) (2026-08-15)

### Bug Fixes

* **scripts:** move shellcheck disable to the line it applies to ([249c30c](https://github.com/kdbsoft/dockercart/commit/249c30c001033261e45251dbf1be789512d55464))

## [3.0.1](https://github.com/kdbsoft/dockercart/compare/v3.0.0...v3.0.1) (2026-08-15)

### Bug Fixes

* **infra:** harden letsencrypt cert handling in start.sh ([35231f0](https://github.com/kdbsoft/dockercart/commit/35231f08ef8793acb5c8ee9d3a882558c79e97b7))
* **infra:** quote CDPATH and simplify compose file selection ([fb014c2](https://github.com/kdbsoft/dockercart/commit/fb014c2a60e8d08ea8ab03fead41634840385bac))

## [3.0.0](https://github.com/kdbsoft/dockercart/compare/v2.5.0...v3.0.0) (2026-08-15)

### ⚠ BREAKING CHANGES

* update to v3.0

### Features

* **abandoned-cart:** add abandoned cart recovery with reminder waves ([147ffc6](https://github.com/kdbsoft/dockercart/commit/147ffc6da389fdad69d737ba7bf2a386980767fc))
* **account:** show gift badge on order product lines ([9842bf8](https://github.com/kdbsoft/dockercart/commit/9842bf852be76f5e8c7384bb97466e44465b094a))
* **account:** show product thumbnails in order pages ([0a7d3a3](https://github.com/kdbsoft/dockercart/commit/0a7d3a3f6914c8db5ab6e2b932f1ac2ccee92cfc))
* **account:** show returns on customer order list and detail ([259880b](https://github.com/kdbsoft/dockercart/commit/259880b949c2973f1477147b8f56c19d061cdba2))
* add attribute sets and option sets ([8bc8647](https://github.com/kdbsoft/dockercart/commit/8bc8647f10bbde20ea519ad144bdbbb06c073ee9))
* add browse-by label and update categories page copy ([f7b7bdd](https://github.com/kdbsoft/dockercart/commit/f7b7bddbff096eebf19813d560557907410a288d))
* add guest register prompt and restyle account menu ([5c47a94](https://github.com/kdbsoft/dockercart/commit/5c47a9464f4fc0396af4426fd0ddb92e93973bee))
* add interactive .env setup wizard on first start ([0963b78](https://github.com/kdbsoft/dockercart/commit/0963b7840a328d28418afb06a95a45a5916ff6a3))
* add interactive start mode menu and stop target ([cea2cf1](https://github.com/kdbsoft/dockercart/commit/cea2cf1fc4b32691cd9420ead60306738e695dc8))
* add Manticore search to admin autocompletes with SQL fallback ([8d42e92](https://github.com/kdbsoft/dockercart/commit/8d42e928879874a141d4b75f43d7b835cb43b108))
* add mock media assignment script ([706527b](https://github.com/kdbsoft/dockercart/commit/706527bf9364773a6453f355e0e15cc5db0f7ee4))
* add mock product variant generator ([4372436](https://github.com/kdbsoft/dockercart/commit/43724369391316c3a0c9d5bf29249a8f534d4bea))
* add quantity stepper to call-for-price request ([ef17704](https://github.com/kdbsoft/dockercart/commit/ef177040b2397179e55c2977d454a1a8e68cef36))
* adjust category banner preview to 2:3 ratio ([5f4578a](https://github.com/kdbsoft/dockercart/commit/5f4578ab62394aee6c23abcb88e26ed4132acb8f))
* **admin:** add GUI system update tool ([a40433e](https://github.com/kdbsoft/dockercart/commit/a40433e08b076a678fcce94cab18a3cead113f63))
* **admin:** add module add/edit page headers ([b4ae4db](https://github.com/kdbsoft/dockercart/commit/b4ae4db58920ff16d5007e7a1b95a5aac8c1080a))
* **admin:** add onboarding checklist to dashboard ([cd01f52](https://github.com/kdbsoft/dockercart/commit/cd01f52ef2430ce1c52e451c10f8bc158c09433a))
* **admin:** add quick product search to list toolbar ([78e2321](https://github.com/kdbsoft/dockercart/commit/78e232166e82bb1951b444a78686a326e1e113a1))
* **admin:** add reusable user_filter component with Shopify-style tabs ([23c325c](https://github.com/kdbsoft/dockercart/commit/23c325c0d8c9a5e271625070c5d16c1f4a192197))
* **admin:** add settings tab labels and image dimension entries ([3afe699](https://github.com/kdbsoft/dockercart/commit/3afe699e1e50210b7911a50db15dad211c8d89a4))
* **admin:** annotate configurable product form and rework rewards table ([81a1719](https://github.com/kdbsoft/dockercart/commit/81a1719b9cccfb038f5aa04b656ed3110370ab32))
* **admin:** choose customer group when creating an order ([067ca6a](https://github.com/kdbsoft/dockercart/commit/067ca6ac4a6444390b665643905b3e7066988b3c))
* **admin:** localize sitemap generation status messages ([58dd034](https://github.com/kdbsoft/dockercart/commit/58dd0348055bef16a1c322e8ededed06c31b7b2b))
* **admin:** masonry extensions grid with multi-instance add ([1d48265](https://github.com/kdbsoft/dockercart/commit/1d48265cb465e27aa9c0fd24fdc32898c9e3b165))
* **admin:** show manufacturer and store count in product list ([635bcc7](https://github.com/kdbsoft/dockercart/commit/635bcc76748657028b4835059bc3b4c146d71577))
* **admin:** show reserved stock in order and product views ([721179f](https://github.com/kdbsoft/dockercart/commit/721179f09480a65f0cd800499ccaf0c3ed5370e2))
* **admin:** validate default variant for configurable products ([7e9c525](https://github.com/kdbsoft/dockercart/commit/7e9c525c1cb26e0e125231f70faf67f3619a1174))
* **analytics:** overhaul analytics report with KPI cards, charts, and masonry layout ([3c52f5a](https://github.com/kdbsoft/dockercart/commit/3c52f5ae992e1cead8c1e64a13059e6626baeb03))
* **blog:** show call-for-price buttons on recommended products ([33e888c](https://github.com/kdbsoft/dockercart/commit/33e888c57cb1c5f249656e06db85f6e135ba43bb))
* **blog:** update blog image sizes and form layouts ([bd5dbee](https://github.com/kdbsoft/dockercart/commit/bd5dbeee23f60e1bc34c583778c9252e05d74edd))
* **cart:** honour variant-level customer group price in cart ([15d212c](https://github.com/kdbsoft/dockercart/commit/15d212ca400a7c89d0c7b04748ca8159fadcd456))
* **catalog/reviews:** add modal dialog for writing reviews and refine review UI ([4a5e96e](https://github.com/kdbsoft/dockercart/commit/4a5e96e8bc9b963d4f195c8396ea9000a4f4fc83))
* **catalog:** add "request" mode to call-for-price with one-click order ([00c8a06](https://github.com/kdbsoft/dockercart/commit/00c8a061feee80dbea1a05d4bf623c97e4832625))
* **catalog:** hide disabled variant values and show out-of-stock state ([0091782](https://github.com/kdbsoft/dockercart/commit/0091782b6068116fad2eebdb54ad5529c3d093f0))
* **catalog:** make category listing banner multilingual ([763a139](https://github.com/kdbsoft/dockercart/commit/763a139fe7bcc024dd7ab300a90ac8acf236f918))
* **catalog:** snap variants to nearest in-stock combo ([37c08ad](https://github.com/kdbsoft/dockercart/commit/37c08ad4675d83188730b6c94a5258ccc871d5db))
* **catalog:** sort out-of-stock last and deep-link searched variants ([a069546](https://github.com/kdbsoft/dockercart/commit/a069546273dd683f9248b4d1711374ae49b6e511))
* **category:** select a banner instead of per-language upload ([076f274](https://github.com/kdbsoft/dockercart/commit/076f274e153b6c22c53a55cae5750aa7eeee101f))
* **cfp:** validate phone against country mask on client and server ([a56b3a9](https://github.com/kdbsoft/dockercart/commit/a56b3a9c8715183c027a9119bceed47cf922717d))
* **chart:** add returns data to dashboard chart widget ([90387ee](https://github.com/kdbsoft/dockercart/commit/90387ee95cb4cde8603238fe5d348becc27e6b6f))
* **checkout:** add reward points earn and spend UI ([ab557dc](https://github.com/kdbsoft/dockercart/commit/ab557dc0f1fec8d6a5daf5f95b5d281fafb530c7))
* **checkout:** price bxgy rewards and product gifts at order creation ([659c897](https://github.com/kdbsoft/dockercart/commit/659c897ac631cb4dfe730ed1e6b82fd46ed3c339))
* **checkout:** support variants in BXGY rewards and gifts ([c775c40](https://github.com/kdbsoft/dockercart/commit/c775c4070443e8d668d46deabbd86343a6700788))
* **compare:** allow comparing product variants ([e0c046a](https://github.com/kdbsoft/dockercart/commit/e0c046a6531712ff85ed4e90fda502a74bbce869))
* **controller:** add previewProduct endpoint, line discounts, and autocomplete enhancements ([c6d46bf](https://github.com/kdbsoft/dockercart/commit/c6d46bfb4f9da26483ab365febdce47b3e6c6233))
* **coupon:** add multilingual coupon names with coupon_description table ([770a74a](https://github.com/kdbsoft/dockercart/commit/770a74a5a05af3efa935f6d35675424fac51d07d))
* **customer:** add addresses section with card-based layout ([89138b0](https://github.com/kdbsoft/dockercart/commit/89138b04e8d6f7bab89007c93ef037156a1f5ec2))
* **customer:** add admin customer detail workspace ([c2858b9](https://github.com/kdbsoft/dockercart/commit/c2858b9529bed821eba258a0a4f73435e449f178))
* **customer:** redesign ip list as card-based layout ([38cb262](https://github.com/kdbsoft/dockercart/commit/38cb262640048c41b04f4df123a4e361d6be0694))
* **dashboard:** add category revenue and top products widgets ([948a153](https://github.com/kdbsoft/dockercart/commit/948a1531e02da7df13d1d966016f10faa498484f))
* **dashboard:** add period filter and clickable order cards ([cba4523](https://github.com/kdbsoft/dockercart/commit/cba45231f747b224bcb787795dc67d2d4398ee9a))
* **dashboard:** add view more footer to category revenue and top products widgets ([7ea6e0d](https://github.com/kdbsoft/dockercart/commit/7ea6e0d1886e3d38a56c9e7bec27a7b866182707))
* **dashboard:** link widgets to analytics report with anchor fragments ([559a2f7](https://github.com/kdbsoft/dockercart/commit/559a2f7669686aaabe9b950bf12e0149877689fd))
* **design/seo_url:** group SEO URLs by query+store and add inline keyword editing ([6257b86](https://github.com/kdbsoft/dockercart/commit/6257b86898917c42db322342df3d3e4bc319cb5d))
* **design:** show routes column in layout list ([1569f3d](https://github.com/kdbsoft/dockercart/commit/1569f3dd5b96fde936712cde4d8e4e923ba00486))
* **docker:** add demo/clean seed mode for fresh installs ([c1d970d](https://github.com/kdbsoft/dockercart/commit/c1d970db723c2caa3222d15e0035c3b29d0fd030))
* **filemanager:** mark protected directories with lock icon ([603ca46](https://github.com/kdbsoft/dockercart/commit/603ca46f1d80a6eaab355c9da06711872d90b6c3))
* hide disabled variants from storefront at data source ([3603327](https://github.com/kdbsoft/dockercart/commit/3603327d11df2e2b158cb7aeabfb2ed84a9a615a))
* **invoice:** add invoice language switching and payment order section ([00cd3ca](https://github.com/kdbsoft/dockercart/commit/00cd3cabeb47650b3bf99e218c81439edf97e130))
* **invoice:** add invoice settings and order invoice ([85cda43](https://github.com/kdbsoft/dockercart/commit/85cda436fc0d3129a962c75316c9f00b86a86dd1))
* **invoice:** add seller signature and stamp images ([5d46847](https://github.com/kdbsoft/dockercart/commit/5d46847e77eaa6e545a9b12cfc81491f619aa95b))
* **language:** add new order detail UI strings across locales ([8ae9379](https://github.com/kdbsoft/dockercart/commit/8ae9379337e1fb97c9c696575b33c79b4971e4bb))
* **language:** add text_copy string for copy-to-clipboard ([7e55deb](https://github.com/kdbsoft/dockercart/commit/7e55debc34a6d92a26e2ca08dc8bfd16209c19fd))
* **mail:** add admin order mail notification controller and templates ([27344b1](https://github.com/kdbsoft/dockercart/commit/27344b1d75c5f42d605d8d535c77ac720a861467))
* **manticore:** add order_number field to orders index ([bed43b0](https://github.com/kdbsoft/dockercart/commit/bed43b0286479ad82c15e23dc719b808791da918))
* **manufacturer:** add brand page with quality and support sections ([ba1c7d5](https://github.com/kdbsoft/dockercart/commit/ba1c7d5cff380f18ad6833be0d23c8bc98cee4fe))
* **marketplace:** redesign system events page with bulk actions and improved UX ([db24bfe](https://github.com/kdbsoft/dockercart/commit/db24bfe0a2a4f063ae79b187fb8e11ec6727c49c))
* **menu:** restructure order menu items under 'Orders' parent ([1abf89d](https://github.com/kdbsoft/dockercart/commit/1abf89dbc485f39b573258baf74f9108107a1351))
* **migrations:** add database migrations for variants, mail, search, shipments, returns ([b9f610f](https://github.com/kdbsoft/dockercart/commit/b9f610fb90259f074911ad5abd738afc11ab3b9d))
* **model:** extract calculateProductPricing and add stock/configurable support ([802a4aa](https://github.com/kdbsoft/dockercart/commit/802a4aaeed823ac4f1b9266778797c35d02cbb70))
* **option:** add show option price toggle ([18c7611](https://github.com/kdbsoft/dockercart/commit/18c76114b396c369881549fb654ee89f45f707ae))
* **order-claim:** add exactly-once guard against duplicate orders ([602d6d1](https://github.com/kdbsoft/dockercart/commit/602d6d151c3b614c9a9c3871dae4a0d33e43e698))
* **order-detail:** attach buyer and refine reward and commission actions ([72a47e5](https://github.com/kdbsoft/dockercart/commit/72a47e585c4ef98f9abbcadd6a06d82f56ef0016))
* **order-documents:** add invoice generation and redesign ([52d31c6](https://github.com/kdbsoft/dockercart/commit/52d31c67061c365792889ea80fccaec4a9a95b23))
* **order-flow:** add multilingual language strings ([cd7b223](https://github.com/kdbsoft/dockercart/commit/cd7b2237f608cc35f135779581973fb0fdb386bc))
* **order-flow:** add order flow configurator page ([0b9aa0e](https://github.com/kdbsoft/dockercart/commit/0b9aa0e9686e5f8aec54d3305017a544fd554606))
* **order-flow:** add order flow library and database migration ([cb6c3c5](https://github.com/kdbsoft/dockercart/commit/cb6c3c52ca55eef336a9c0bbda103ce9261a0967))
* **order-flow:** add order flow to admin navigation ([a4b2e36](https://github.com/kdbsoft/dockercart/commit/a4b2e369f24ac403fac393c8775e4fa41bf7d648))
* **order-flow:** add order flow UI to order detail page ([8dc87c9](https://github.com/kdbsoft/dockercart/commit/8dc87c9bc6372f0cdef204fdfd11496b5eec6f9d))
* **order-flow:** enforce order flow on order status changes ([cf0b4d6](https://github.com/kdbsoft/dockercart/commit/cf0b4d6d08eea7154cddaa623f111f33bc91a8bf))
* **order:** add configurable product variant support to orders ([71e340b](https://github.com/kdbsoft/dockercart/commit/71e340b414c85b7e4844ba553e1202619799a5cc))
* **order:** add order status flow stepper ([da7be34](https://github.com/kdbsoft/dockercart/commit/da7be344de391319ef85b23979eeda472ee56930))
* **order:** add OrderLocalizer infrastructure and i18n order history ([27eec13](https://github.com/kdbsoft/dockercart/commit/27eec133268e49a677c25f5466748032ac371ca5))
* **order:** add shipments panel and enhance order management UI ([2997d19](https://github.com/kdbsoft/dockercart/commit/2997d19eeec8f5d92b2942e83792c4ae820ef398))
* **order:** add UTM traffic attribution to orders ([0a30e2d](https://github.com/kdbsoft/dockercart/commit/0a30e2d21046e5865f720a605e8e0477f566e529))
* **order:** apply catalog pricing, gifts and manual overrides when editing ([863924b](https://github.com/kdbsoft/dockercart/commit/863924b944f76e6a2715191d81bc604a9b727f0f))
* **order:** integrate multilingual display in admin order management ([10c008d](https://github.com/kdbsoft/dockercart/commit/10c008dc1888ce16041be47ea3988d15f068c8ed))
* **order:** integrate OrderLocalizer into catalog and dashboard ([22e2acd](https://github.com/kdbsoft/dockercart/commit/22e2acdb81d3d074baaf937159116587841f3bbe))
* pre-hide unavailable axis values to prevent render flash ([c875062](https://github.com/kdbsoft/dockercart/commit/c8750624e81655ff712c04df870f1b116aa72275))
* **product:** add 360° product image viewer ([936fcd2](https://github.com/kdbsoft/dockercart/commit/936fcd20be4cd58411345db3c56116886275ba2d))
* **product:** add bundle carousel with horizontal scroll ([cf0cedc](https://github.com/kdbsoft/dockercart/commit/cf0cedc243b843e51a41c0406ad393b009c3ab6e))
* **product:** add bundle numbering with index ([5232ed6](https://github.com/kdbsoft/dockercart/commit/5232ed66788622e70f89b4a558ee49e6990f73a6))
* **product:** add fbt picker to admin product form ([0047429](https://github.com/kdbsoft/dockercart/commit/00474297ad7a111657d1da162f96d46136834f28))
* **product:** add frequently-bought-together database schema and models ([548b7a9](https://github.com/kdbsoft/dockercart/commit/548b7a91d9110a9f1f62222704180eefd06f9943))
* **product:** add jan and isbn fields to product variants ([7b9f76a](https://github.com/kdbsoft/dockercart/commit/7b9f76a017280d53d44d2ebd2cc1b961c366e0f4))
* **product:** add no-reviews state and variant price preservation ([c4fa079](https://github.com/kdbsoft/dockercart/commit/c4fa0799e023b4a71281c575aef0e3cfba202900))
* **product:** add sale timer countdown for active special prices ([37f1095](https://github.com/kdbsoft/dockercart/commit/37f10953e37c39660772b25cd8b495a17719bb90))
* **product:** add shop-by and listing labels to product pages ([e9a50a5](https://github.com/kdbsoft/dockercart/commit/e9a50a55f20ff2ed3e7016d64b38d5671c9a99fd))
* **product:** add similar products and discontinued product features ([d6ec29a](https://github.com/kdbsoft/dockercart/commit/d6ec29afb09515ccf09e904b4964d443e82b9da6))
* **product:** add variant quantity discounts to storefront and cart ([415c5b2](https://github.com/kdbsoft/dockercart/commit/415c5b2c76dedb779de57ef33fcc1564a9dea0ae))
* **product:** add vote endpoint, upgrade section, and viewed page redesign ([3ddf4b1](https://github.com/kdbsoft/dockercart/commit/3ddf4b1376a99f84a00ab1c86af4ba9d632b1822))
* **product:** increase stock badge font size for better readability ([fc6ac7d](https://github.com/kdbsoft/dockercart/commit/fc6ac7d6fab1e91aa457e49c2d3063d884baebc9))
* **product:** prefer variant model over sku for display ([f76877f](https://github.com/kdbsoft/dockercart/commit/f76877f89e45137037bd543314c609801f030c30))
* **product:** redesign product page with stock badge and brand block ([bac0671](https://github.com/kdbsoft/dockercart/commit/bac067139564ffff354e1b96ef7cf27e7b545f69))
* **product:** show fbt carousel on product page ([d108752](https://github.com/kdbsoft/dockercart/commit/d10875271a9fef73a84ad192fb80a8dca32e7c5b))
* **product:** show option price on product page ([5953614](https://github.com/kdbsoft/dockercart/commit/5953614c584b751a4ac089ba0678d5c7f9462e29))
* **product:** update listing templates with shop-by and all-labels ([1723be8](https://github.com/kdbsoft/dockercart/commit/1723be81a3266d72242a349e9c40cb24bb66bff7))
* **product:** variant-aware wishlist/compare state and richer product cards ([7b9cfa6](https://github.com/kdbsoft/dockercart/commit/7b9cfa6ea83a7a0aa4912cc8795c55b15c7748d8))
* redesign customer records and add summary cards ([96cf6ce](https://github.com/kdbsoft/dockercart/commit/96cf6cea161d8605e175c4f661def85d51c73ab9))
* redesign listing toolbar with grouped controls ([6986b8f](https://github.com/kdbsoft/dockercart/commit/6986b8f6957d727d34d6cccb80217ab6089d11ea))
* **report:** add anchor ids to analytics sections for deep linking ([80396bb](https://github.com/kdbsoft/dockercart/commit/80396bb677f35348cb96b874fdfe99e260fd009e))
* **return:** add multi-item return support with refund and exchange ([fff5fce](https://github.com/kdbsoft/dockercart/commit/fff5fced8393c05c3626d46cda0519b4a797ce34))
* **review:** add admin review detail expansion and pending reviews menu ([23f44a8](https://github.com/kdbsoft/dockercart/commit/23f44a8a7cc495e409e896e36ec76ad270eb68cf))
* **review:** add extended review system with criteria, media, and rating cache ([cdcbc9d](https://github.com/kdbsoft/dockercart/commit/cdcbc9d97836a2dad515ec6b505c73e99569fdbf))
* **review:** add language-aware review count labels and author initials ([2a89332](https://github.com/kdbsoft/dockercart/commit/2a89332badf171ca847936a95b745aee7c58f62c))
* **review:** add review settings and criteria group management ([55d2b5f](https://github.com/kdbsoft/dockercart/commit/55d2b5fb7e7ca603337b7a5a7d238633f5b7b8a2))
* **review:** add review settings link and improve review messages ([aaf78fa](https://github.com/kdbsoft/dockercart/commit/aaf78faa97750a03547ad2bb43d55690cd8879bb))
* **review:** add review settings link and simplify column menu ([13c92bc](https://github.com/kdbsoft/dockercart/commit/13c92bc5f3173b31d547b2812db5c23a73e39931))
* **review:** add review votes with likes and dislikes ([2175549](https://github.com/kdbsoft/dockercart/commit/21755492e32d630e57f65b38b603683ee4024b63))
* **review:** add reviews page and product review integration ([8424c56](https://github.com/kdbsoft/dockercart/commit/8424c56bdefe54b5e6421b494559dd1dd665d109))
* **review:** drop trailing .0 from rating format ([3a948ac](https://github.com/kdbsoft/dockercart/commit/3a948ac51c5ac7fd08fdc24c4d57f56ba59dec78))
* **review:** overhaul review UI templates ([9bb56d3](https://github.com/kdbsoft/dockercart/commit/9bb56d3ddfb022d5a2b34a6fe2b564f70c978f88))
* **review:** redesign review system with improved layout and date formatting ([cf3acb7](https://github.com/kdbsoft/dockercart/commit/cf3acb7beb7f385ba252023bd5fce2301190112d))
* **review:** replace pagination with show-more loading ([e515d6a](https://github.com/kdbsoft/dockercart/commit/e515d6afe9ac1798bf9a9b8f07ed7da2de015c6b))
* **reviews:** add one-level review replies for admins and customers ([f485aad](https://github.com/kdbsoft/dockercart/commit/f485aad5ed239150b7351be97d1454c1dd23fc6b))
* **reviews:** show write-review cta and login prompt in review block ([3a196a5](https://github.com/kdbsoft/dockercart/commit/3a196a5d2cc447c5b054fdd803d8ea27ff8582c8))
* **review:** update sale timer and special page styling ([56c02fc](https://github.com/kdbsoft/dockercart/commit/56c02fcadd6a69f0ade250584c6ab5fdde701a84))
* **review:** upgrade media gallery with navigable lightbox ([932c518](https://github.com/kdbsoft/dockercart/commit/932c5181b17a5f9457c28568350010f933fc50da))
* **reward:** add auto-award and auto-revoke of reward points ([8bb1581](https://github.com/kdbsoft/dockercart/commit/8bb158170d5432899a9ee84b2ebc988f7df56972))
* **reward:** add operation type to reward ledger ([c31d4e5](https://github.com/kdbsoft/dockercart/commit/c31d4e5fe626dfa3cf0c8114da87bcae2a99d8d1))
* **sale-timer:** add labelled countdown timer with days, hours, minutes, seconds ([8e909df](https://github.com/kdbsoft/dockercart/commit/8e909dfb94f5b3a64b4c76a1da527d76d90ab203))
* **sale:** process refunds and returns from order detail ([af8296f](https://github.com/kdbsoft/dockercart/commit/af8296fc390adc105d742d594d694d862da68041))
* **scheduler:** add daily promo auto-renew worker ([409d3c5](https://github.com/kdbsoft/dockercart/commit/409d3c53e17b154836f3487be137a252503c5e06))
* **scheduler:** add multilingual task names and weekly/monthly presets ([7eb3ade](https://github.com/kdbsoft/dockercart/commit/7eb3adee11e6e5a2c23ece34d3e757feb6dc0a9d))
* search configurable products by variant option-value labels ([957eed3](https://github.com/kdbsoft/dockercart/commit/957eed32e3641f948d0e0bf302674071f1b4d859))
* **search:** add category-scoped search with scope indicator ([e57f1dd](https://github.com/kdbsoft/dockercart/commit/e57f1dd12281eeedd87d146f237ec34ec19593eb))
* **search:** add keyboard layout correction for did-you-mean suggestions ([e48089d](https://github.com/kdbsoft/dockercart/commit/e48089d17688eebd41da56d74ae6d363f6b31a90))
* **search:** add query mapping management with CSV import/export ([7de94eb](https://github.com/kdbsoft/dockercart/commit/7de94eb6f432a9d0c56c192d17e7a387ea9b6dbd))
* **search:** add spell correction (did you mean) ([6d4db7e](https://github.com/kdbsoft/dockercart/commit/6d4db7e9358b56a751df337b7617b9f9d7b179bc))
* **search:** add voice search admin configuration and language ([c42c3e4](https://github.com/kdbsoft/dockercart/commit/c42c3e485652c2b769020934cd4b0f687b76c972))
* **search:** add voice search button to catalog search views ([6b401d1](https://github.com/kdbsoft/dockercart/commit/6b401d152507c7cf90bada04604fce4c8484e7a0))
* **search:** add voice search JavaScript and controller injection ([1fb9ddb](https://github.com/kdbsoft/dockercart/commit/1fb9ddbe92e3a8ea1fad3ef239e322466bc3cf2b))
* **search:** persist manticore index across restarts ([d3e90c1](https://github.com/kdbsoft/dockercart/commit/d3e90c1b439672b3068db7797c82515ce9680c61))
* **search:** preserve category_id in SEO URLs for scoped search ([f7948e0](https://github.com/kdbsoft/dockercart/commit/f7948e06259b7dcdec60287e7b45ed5778d2dace))
* **search:** remove status gate from dockercart search module ([494ee8e](https://github.com/kdbsoft/dockercart/commit/494ee8e4a744bd96db3ae68ee5df41c8c719854c))
* **search:** update search module with variant indexing and min chars ([e3cd5b9](https://github.com/kdbsoft/dockercart/commit/e3cd5b9c0efed2a6d9158bb37ad917ed8c1271bb))
* **security:** harden web configs and add app health checks ([41cc328](https://github.com/kdbsoft/dockercart/commit/41cc328a9e780f4f274e0cb64385d06c70b90b1d))
* **seo-url:** add store filter to seo url form ([5650008](https://github.com/kdbsoft/dockercart/commit/56500088d3629636587b41e2d35c4ad4a83ee489))
* **shipping:** add getQuoteForOrder to dockercart_universal shipping model ([646ba79](https://github.com/kdbsoft/dockercart/commit/646ba7974da7c82b1c7e623aa0ee9f88462cc828))
* **sitemap:** add reviews support to dockercart sitemap feed ([5d4dc56](https://github.com/kdbsoft/dockercart/commit/5d4dc56ab44bcfd8fb6f5bbff294d471b9b4690d))
* **slideshow:** pause autoplay on hover ([367d501](https://github.com/kdbsoft/dockercart/commit/367d50185b070c76c4f83ad2cbba9b494a9f9b10))
* **stock-reservation:** add global reserve settings in admin ([b64d6a8](https://github.com/kdbsoft/dockercart/commit/b64d6a8d7a8bc1643912f075017938aa49f41a05))
* **stock-reservation:** add per-payment-method reserve override ([dfc3fda](https://github.com/kdbsoft/dockercart/commit/dfc3fdac7e9ac5a3826ec288f86bef50bb2ff07b))
* **stock-reservation:** add reservation library, migration, and cleanup script ([02b9244](https://github.com/kdbsoft/dockercart/commit/02b924438ea95e27fe1c6c3fe52806214079f549))
* **stock-reservation:** integrate holds into checkout flow and cart ([d7a20fa](https://github.com/kdbsoft/dockercart/commit/d7a20fad154ff699f173e97468f16b1a3a246d6e))
* **stock-reservation:** release holds when orders are processed or cancelled ([f4c7752](https://github.com/kdbsoft/dockercart/commit/f4c7752a5b3504d4323081cb4f1e125577ab7f5d))
* **storefront:** expose review id in review list data ([3e5b84a](https://github.com/kdbsoft/dockercart/commit/3e5b84a1e0fa65e3f8d1617aec7785a6022f58c6))
* **storefront:** pulse stock status dot ([0245071](https://github.com/kdbsoft/dockercart/commit/0245071ae62e50586f2432a33960d5a56de994ee))
* **storefront:** restyle product buy box and call-for-price ([a5a2332](https://github.com/kdbsoft/dockercart/commit/a5a23325780233cf1fd27b3c815d76ce120772a0))
* **storefront:** restyle quantity discount blocks ([521dc35](https://github.com/kdbsoft/dockercart/commit/521dc35f7a3a6b9b074e4f037a860442dfc6a504))
* **storefront:** rework variant price, sale and stock UI ([ae09ffb](https://github.com/kdbsoft/dockercart/commit/ae09ffb0166d68a81ce14c633e216d3ea7a1eb5b))
* **storefront:** show partial stars for fractional ratings ([0e08faa](https://github.com/kdbsoft/dockercart/commit/0e08faa8a680ef0010c90c42d80a06c9991913a3))
* **storefront:** show rating distribution popover on product cards ([e60a3b1](https://github.com/kdbsoft/dockercart/commit/e60a3b11db4b3afb5d6e46c176ededcc09a4d9c4))
* **system:** make dockercart_theme and dockercart_checkout system extensions ([8a4ab34](https://github.com/kdbsoft/dockercart/commit/8a4ab34ac1db9694a241ce15c0bbcc69309ac3e7))
* **template:** add accent bar headings across storefront templates ([9f8bf87](https://github.com/kdbsoft/dockercart/commit/9f8bf87008500986e25f08ba564e34436d9cb5e8))
* **template:** add product picker with search, stock badges, line discounts, and preview ([f64318f](https://github.com/kdbsoft/dockercart/commit/f64318fdd65d1907452bb54ca029de134b939ebe))
* **ui:** add data-toggle tooltips and copy-to-clipboard buttons ([d52b267](https://github.com/kdbsoft/dockercart/commit/d52b267aca808a7c843cf9fe959b84efc29d1a84))
* **ui:** add drag/swipe support and responsive track to carousel and slideshow ([34f4ccf](https://github.com/kdbsoft/dockercart/commit/34f4ccf382f57f6760917d09b429a51a990ca1c6))
* **ui:** improve error summary and dcx-field validation ([e67dd49](https://github.com/kdbsoft/dockercart/commit/e67dd4943aa7f93a9107037c4108dfaacf4d30dc))
* update to v3.0 ([c5098dc](https://github.com/kdbsoft/dockercart/commit/c5098dc8c94d70d65c28e3a330206bec08370920))
* **update:** reconcile gui-synced files before fast-forward pull ([724dfd3](https://github.com/kdbsoft/dockercart/commit/724dfd3561c7f3aaac16240a1bc89345fa482208))
* **wishlist:** support per-variant wishlist items ([dfac345](https://github.com/kdbsoft/dockercart/commit/dfac3453ca04d8e2b018fae041f831813790ac6a))

### Bug Fixes

* add login icon to review reply prompt ([9d7eec2](https://github.com/kdbsoft/dockercart/commit/9d7eec22058664e4554496bc2f436344c86ac82c))
* **admin:** default review verified flag when not provided ([7ffa8c6](https://github.com/kdbsoft/dockercart/commit/7ffa8c6dcf67dba5e98f8899f60b2950eb0ac8dd))
* **admin:** disable reward buttons when order has no points ([786a860](https://github.com/kdbsoft/dockercart/commit/786a86064da67ace19d76700877c41c9742962e9))
* **admin:** ignore required-field asterisk in validation errors ([ab2bcd8](https://github.com/kdbsoft/dockercart/commit/ab2bcd850dd31ce1feb41dfe6afc80b67bff264d))
* allow header phone row to wrap on small screens ([fb1e128](https://github.com/kdbsoft/dockercart/commit/fb1e128b71eb684949d2b5449f884fe8cd018376))
* apply group discount/markup to configurable variants ([ec352ab](https://github.com/kdbsoft/dockercart/commit/ec352ab7f368956d51c7c9126f9c0173b3856bb3))
* base option price adjustments on sale price for configurable variants ([7674a3a](https://github.com/kdbsoft/dockercart/commit/7674a3aa6e7725271d37cb556553a9623f27d63c))
* **blog:** update blog post hero image dimensions ([a0e084c](https://github.com/kdbsoft/dockercart/commit/a0e084c7651335c1d1f409183db3ed429f53f53a))
* **checkout:** add transaction safety and fraud detection to catalog models ([8c38510](https://github.com/kdbsoft/dockercart/commit/8c38510cf0ebdd4d6cdc344067927739712df7fc))
* **checkout:** allow re-recovering an abandoned cart in one session ([1093cc5](https://github.com/kdbsoft/dockercart/commit/1093cc5ca54b88a90e7601152cb37318e83abdfd))
* **checkout:** release holds when orders are cancelled or deleted ([41bc703](https://github.com/kdbsoft/dockercart/commit/41bc703d71f705ee59429bfff746a4c57d40df59))
* **checkout:** use session id in duplicate-order claim guard ([1d0a10f](https://github.com/kdbsoft/dockercart/commit/1d0a10fedd7b5b85f8e25c1fe0cc788b90eaa3f2))
* correct form grid column offsets and migrate banner link field ([440e4c9](https://github.com/kdbsoft/dockercart/commit/440e4c991dc05fdd2c8bff87cacc107bae2a98a0))
* **currency:** always render space before right currency symbol ([70a49c2](https://github.com/kdbsoft/dockercart/commit/70a49c2948958979b8d4f7b2ccb8f1d8c72b167d))
* **customer:** consume token atomically and upsert login attempts ([bf326a8](https://github.com/kdbsoft/dockercart/commit/bf326a8690ee3ae85dfdfc964e5bcc57631a76c9))
* **db:** remove mysqli error-report exceptions on connect ([de6a0d8](https://github.com/kdbsoft/dockercart/commit/de6a0d8695a73d7471ccf2f481301974e9429007))
* **demo:** apply vat 5 to taxable goods ([5dc6727](https://github.com/kdbsoft/dockercart/commit/5dc6727cf1686385953d0e6e6d2f72f7a5c8ae50))
* **demo:** link vat geo zone to ukraine zones ([79a2726](https://github.com/kdbsoft/dockercart/commit/79a2726507978d116caaeab685489aeb0560e547))
* detect mariadb-dump failure in dump-init ([4e7bf99](https://github.com/kdbsoft/dockercart/commit/4e7bf99e8ab0236ad74534db7c9e2620f9f03be1))
* drive sale timer by active variant special for configurable products ([fd2b7b3](https://github.com/kdbsoft/dockercart/commit/fd2b7b30fd4f0dc5f149bf2ef8b1ead80241a452))
* enforce whole-number ratings from 1 to 5 ([3a8e80e](https://github.com/kdbsoft/dockercart/commit/3a8e80ed3b897aa721347a6b1c6e42012cbd5c12))
* **frontend:** keep wishlist/compare badges and state in sync ([a12ec24](https://github.com/kdbsoft/dockercart/commit/a12ec246379b38fac0d0b4fc3b7940d320549a7e))
* hide price in search dropdown for call-for-price products ([21c567c](https://github.com/kdbsoft/dockercart/commit/21c567cc6fcf3cb4622747b1a6ffee290df85c41))
* **i18n:** shorten coupon apply button label ([96a0da2](https://github.com/kdbsoft/dockercart/commit/96a0da2cb0018621bad8e766e3113f3491971863))
* **i18n:** translate date_added labels to creation date terminology ([e3baa16](https://github.com/kdbsoft/dockercart/commit/e3baa165ffe6f88049a55d8e436bd9370eda9a3d))
* **i18n:** unify weight class terminology in ru/uk admin ([3fe6474](https://github.com/kdbsoft/dockercart/commit/3fe6474756ebf8fb1573bdbe91e472bdb228a158))
* improve review modal scrolling and alert layout ([62fcb01](https://github.com/kdbsoft/dockercart/commit/62fcb01232f2adf93da9717c8949d419b9e4cf06))
* **install:** restore 20% VAT for taxable goods ([ff6a82a](https://github.com/kdbsoft/dockercart/commit/ff6a82a0e5c4c3969701936c5537a7004d5e5d2c))
* **language:** minor language string corrections ([c6b49b0](https://github.com/kdbsoft/dockercart/commit/c6b49b05cc73fb5789e53ea2f9f68943b755a2db))
* localize sale badge and category labels ([4223ecd](https://github.com/kdbsoft/dockercart/commit/4223ecd5939c5da6f96b1c66a891a18062e03cda))
* narrow review rating to whole-number tinyint ([444721f](https://github.com/kdbsoft/dockercart/commit/444721fb89708d587640266ac9d1a4554d77d6b4))
* open cfp request modal before card navigation ([0a8df82](https://github.com/kdbsoft/dockercart/commit/0a8df82ea6bc889b825cbbfcb8cb39376a2a3db5))
* **product:** align fbt admin label wording in ru/uk locales ([261f359](https://github.com/kdbsoft/dockercart/commit/261f3590f5402a61e4ac4cc51d7870eda49b70b6))
* **product:** display formatted price on gift cards ([08657dc](https://github.com/kdbsoft/dockercart/commit/08657dc0b49f8c40863d10b44a12b64a75aa7f26))
* **product:** hide quantity discount tiers not cheaper than special ([e4ea8de](https://github.com/kdbsoft/dockercart/commit/e4ea8deb6fd2fe16518cf33189e9c9ca15740fa3))
* **product:** keep attribute show-more within columns ([d697480](https://github.com/kdbsoft/dockercart/commit/d697480a6a3b09ea328b54e44b82c3a604ad4533))
* **product:** render configurable variant oos state server side ([778db96](https://github.com/kdbsoft/dockercart/commit/778db96389443120e8b98cb73e9f3718948c159f))
* **product:** round rating to one decimal place ([e468c27](https://github.com/kdbsoft/dockercart/commit/e468c272c4d54cebf5f93cd547e808e6d9fe4517))
* **product:** use variant own special as full price base ([0a929f0](https://github.com/kdbsoft/dockercart/commit/0a929f0665696c420e2d14efa6bd1970bd3c77d7))
* refine order detail and flow stage templates ([2a1ce04](https://github.com/kdbsoft/dockercart/commit/2a1ce04a5b7cc1fb15bf9838a5b7c1021c9ac6d4))
* render lucide icons in dynamically loaded checkout content ([0b08e60](https://github.com/kdbsoft/dockercart/commit/0b08e60d2f74c9b575e80ff07df54308bcd73cd8))
* **reservation:** skip unholdable lines instead of failing batch ([3c54db1](https://github.com/kdbsoft/dockercart/commit/3c54db17fdd655364bf0f4362dbd1527d591b2ff))
* **review:** add missing language strings for review setting and reviews page ([27ccc8e](https://github.com/kdbsoft/dockercart/commit/27ccc8edb807efa667e083fe11d6e14a3a98d793))
* **review:** polish admin review status labels and quick edits ([4fd82bd](https://github.com/kdbsoft/dockercart/commit/4fd82bd65879c7cfc7707626eba25049c1deff5b))
* **reviews:** include product_id in review reply url ([accb4c1](https://github.com/kdbsoft/dockercart/commit/accb4c1408ada957388c9a4f42a8689b33120f05))
* **sale:** compare payment sums at currency precision ([216b9bd](https://github.com/kdbsoft/dockercart/commit/216b9bdc3f052a715f64f2a2ed2c4f4ad5d77427))
* **sale:** exclude refunded orders from pending count ([de9daee](https://github.com/kdbsoft/dockercart/commit/de9daeebc829fe2a3834b328a73c3c83b48355ee))
* **sale:** load catalog total models when confirming orders ([ee173ad](https://github.com/kdbsoft/dockercart/commit/ee173ad9087747c7f1d60d9263ef00e76df9fb82))
* **storefront:** align variant pricing and preorder stock UI ([b4dc8bc](https://github.com/kdbsoft/dockercart/commit/b4dc8bc77bc9738f1f6887eefa74b9e6eec5ee88))
* **storefront:** allow clearing a selected optional option ([d0af743](https://github.com/kdbsoft/dockercart/commit/d0af743e53fbb12c0cdd935d028e25408542456f))
* **storefront:** keep mobile menu hidden on desktop ([2a8fa27](https://github.com/kdbsoft/dockercart/commit/2a8fa2721c911d80578305c2425cd1af86927ba7))
* **storefront:** redirect slash-form routes to canonical seo keyword ([e5d4cd3](https://github.com/kdbsoft/dockercart/commit/e5d4cd3e097f03ce322c1039e2aa4853f6a2cc75))
* **storefront:** tint pre-order stock badge dot amber ([c380367](https://github.com/kdbsoft/dockercart/commit/c3803670c9c1b8c837d8d583e061640acf17bbe4))
* **storefront:** use database stock status in product badge ([0cd28bb](https://github.com/kdbsoft/dockercart/commit/0cd28bb05a2d00d6b2ebfeb9c5d3034cf67b6c1d))
* **template:** add store name fallback in footer ([bf604ad](https://github.com/kdbsoft/dockercart/commit/bf604ad60325c7edc6ebed1a67e38233b8ce9543))
* **tooltip:** add data-toggle attribute to option set selector tooltip ([e7ee6af](https://github.com/kdbsoft/dockercart/commit/e7ee6af34d6d5cf1f31016709737bdea7686f095))

### Performance Improvements

* **catalog:** add bulk hydration methods to kill N+1 queries ([7d8c1e6](https://github.com/kdbsoft/dockercart/commit/7d8c1e65a5bd7560c5d3c9266c288156d3411e86))
* **catalog:** consume bulk hydration across listings, cart and checkout ([c2a735d](https://github.com/kdbsoft/dockercart/commit/c2a735dd8d3283b3d66c4a8d182465a8096bb5e9))

## [2.5.0](https://github.com/kdbsoft/dockercart/compare/v2.4.1...v2.5.0) (2026-07-31)

### Features

* **analytics:** add day-of-week labels to analytics report ([01c84b0](https://github.com/kdbsoft/dockercart/commit/01c84b0237f2c4fbba8bfa4270731a9633c76c94))
* **order:** add inline editable panels with payment/shipping ([682e76a](https://github.com/kdbsoft/dockercart/commit/682e76a6bf46b84d237d3729029722984b2388b4))
* **order:** add multiple tracking numbers with modal editor ([96efa01](https://github.com/kdbsoft/dockercart/commit/96efa01fd3f97fa84496747cc14d0d1e7d8bf1ec))
* **order:** add payment tracking with order_payments table ([de5acb3](https://github.com/kdbsoft/dockercart/commit/de5acb35955215c1ecab3a48b85baf34144b4e0f))
* **order:** improve payment reference labeling and add hint ([1a89e9f](https://github.com/kdbsoft/dockercart/commit/1a89e9f0eb46722677cf260a7f85ec613738c0bc))

### Bug Fixes

* **manufacturer:** reposition status field above stores in manufacturer form ([d9d19ce](https://github.com/kdbsoft/dockercart/commit/d9d19ceb6d0f6724ecedbcb923afbbed46b206e4))
* **return:** exclude completed returns from pending count ([71822f4](https://github.com/kdbsoft/dockercart/commit/71822f443f4c0796ac559b7595638ed6ccca2a39))

## [2.4.1](https://github.com/kdbsoft/dockercart/compare/v2.4.0...v2.4.1) (2026-07-30)

### Bug Fixes

* **ci:** correct docker compose health check flag syntax ([1cba1f8](https://github.com/kdbsoft/dockercart/commit/1cba1f87a2bec6f5522900f85cdb1b41a041518f))

## [2.4.0](https://github.com/kdbsoft/dockercart/compare/v2.3.0...v2.4.0) (2026-07-30)

### Features

* **api:** remove old OpenCart API framework ([9cb53e3](https://github.com/kdbsoft/dockercart/commit/9cb53e365e8079b0029c3449c00c1a084c4b5078))
* **dashboard:** enhance recent orders with product info and tracking ([9122b44](https://github.com/kdbsoft/dockercart/commit/9122b445ab889e72da9304325dc3e17addcc6e38))
* **meta:** update meta description dynamically on variant selection ([28b6678](https://github.com/kdbsoft/dockercart/commit/28b667884b92ec1e53bec807eb1b5d54e6659287))
* **migration:** add variant discount and model migrations ([9f0c2d2](https://github.com/kdbsoft/dockercart/commit/9f0c2d2dd1a4760341ae200b1812a9078f708a02))
* **order-detail:** add product card modal, product search, and timeline pagination ([8ec26ba](https://github.com/kdbsoft/dockercart/commit/8ec26ba711b83c1dbaab52c2c69d8c2820040073))
* **order:** add color option type support in order info ([b88ec20](https://github.com/kdbsoft/dockercart/commit/b88ec20cf6bdb92d8fdc58fd5ae7796a46180844))
* **order:** add order detail view with timeline ([37d6466](https://github.com/kdbsoft/dockercart/commit/37d646603499367e099952024a4abe85a7f7391c))
* **order:** improve inline editing with save state and quantity format ([dd60ce9](https://github.com/kdbsoft/dockercart/commit/dd60ce9e85cfe20de8ebfa8ddf14f401bd137d89))
* **order:** sync api cart before saving inline order changes ([89ec34d](https://github.com/kdbsoft/dockercart/commit/89ec34d225afad35d45fbb3462eb10a94f10c80d))
* **product:** add configurable variant stock validation and UI ([ff6ae7d](https://github.com/kdbsoft/dockercart/commit/ff6ae7d55d790b3b28c54ef5aa9d6c51740d5daa))
* **swatch:** render color circle swatches on product cards ([f7da953](https://github.com/kdbsoft/dockercart/commit/f7da953e52ec4623ab379a4f3c76d5955c787324))
* **ui:** add discount tab, model column, max axes limit in product admin ([3e6d7d0](https://github.com/kdbsoft/dockercart/commit/3e6d7d08fcf954a5333dc621be803d32e732f4c2))
* **variant:** add quantity discounts and model field support ([b3da270](https://github.com/kdbsoft/dockercart/commit/b3da270ce278be8017b75bd56b2ff44aa00821cc))
* **variant:** add variant_id and variant_sku to order and cart responses ([c727687](https://github.com/kdbsoft/dockercart/commit/c727687d6a1ffa6311c8e21fca3d0119a4d955e5))
* **variant:** allow configurable products in cart and add variant data to checkout ([aa18a8c](https://github.com/kdbsoft/dockercart/commit/aa18a8caca529455047e771d9a8d2ad97c722215))

### Bug Fixes

* **admin:** add table-bordered class to admin search table ([8993d25](https://github.com/kdbsoft/dockercart/commit/8993d254a18eaa4fb0d106203ae2d6849da2d1be))
* **cart:** remove debug logging from batch add endpoint ([7253d50](https://github.com/kdbsoft/dockercart/commit/7253d5092a9f3abfdec01d3d4d148b6f4a0e639e))
* **cart:** stop clearing shipping/payment methods on add to cart ([8a9a435](https://github.com/kdbsoft/dockercart/commit/8a9a43509d233f8cf40a93f798c02d0a0381fac5))
* **model/sale:** handle null reward value in order product insert ([537993f](https://github.com/kdbsoft/dockercart/commit/537993fa4f4126e8417483d34bdd0274fbffdf55))
* **order-detail:** normalize product description in card modal ([65938fc](https://github.com/kdbsoft/dockercart/commit/65938fc4b005d6b9918e542d28ac6cff556b5015))
* **ru-ua:** correct icon translation and remove trailing blank lines ([1625264](https://github.com/kdbsoft/dockercart/commit/1625264be1ae1a0663da57f40a4dc0f6f2d88105))

## [2.3.0](https://github.com/kdbsoft/dockercart/compare/v2.2.0...v2.3.0) (2026-07-29)

### Features

* add 'All Categories' button to category filter ([54cd4a7](https://github.com/kdbsoft/dockercart/commit/54cd4a77e79ee8e8fc6e70566d96579f8b2f1976))
* add active/inactive translations and update badge ([8a07bf3](https://github.com/kdbsoft/dockercart/commit/8a07bf330328e9ea64520728d15731924b0e6144))
* add background image support for blog posts ([5658d5b](https://github.com/kdbsoft/dockercart/commit/5658d5b1b3f5e01008c09d4a439c209595079942))
* add blog category tree endpoint and refactor CSS ([9b3a5c9](https://github.com/kdbsoft/dockercart/commit/9b3a5c92e838500f826bf0bcffce0ad293e9af6e))
* add Buy X Get Y (BXGY) promotion support ([0d034d9](https://github.com/kdbsoft/dockercart/commit/0d034d9abfe41680add39e3d3d74e7b5320038e0))
* add card titles and refactor templates to DCX UI ([cf8d12c](https://github.com/kdbsoft/dockercart/commit/cf8d12c2f663b053344f3d120c68812e7dcbf9dd))
* add date_added column and update ordering/UI ([72a3a47](https://github.com/kdbsoft/dockercart/commit/72a3a4782a848241ceb76ad0276750cc40d15623))
* add date_added to product promos ([ee723da](https://github.com/kdbsoft/dockercart/commit/ee723da868e763ddab68a86c2abd6cd3feafa2c1))
* add delete button strings to shop features module ([711ea7d](https://github.com/kdbsoft/dockercart/commit/711ea7d16a905666fe3837839ba65b4b9d576fee))
* add full-width option to banner module ([ebe056f](https://github.com/kdbsoft/dockercart/commit/ebe056f0773b3a7dc52179d42e6bb371727b7cd7))
* Add inline editing for manufacturer status ([880f8d8](https://github.com/kdbsoft/dockercart/commit/880f8d8c0bd09243afa3b93f37f413113b41e786))
* add inline editing raw fields and UI updates ([88b8c7d](https://github.com/kdbsoft/dockercart/commit/88b8c7d29eec46e0385c4a9f75e18454a778d2e9))
* add Lucide icons to admin menu sidebar ([18a12d2](https://github.com/kdbsoft/dockercart/commit/18a12d2b6a518f377af86ccb84e57a1bd7c3fef0))
* add new extensions and dashboard widgets ([9f7337e](https://github.com/kdbsoft/dockercart/commit/9f7337ecd4610a68e054dc3d721292bde4975738))
* add settings card and update option form UI ([4f290a2](https://github.com/kdbsoft/dockercart/commit/4f290a255cf64aa65f1ae838fddd71f9fbf6fd55))
* add sidebar cards, i18n, reindex messages ([5aaaf0b](https://github.com/kdbsoft/dockercart/commit/5aaaf0b8fff98521be19b35115573176175d5baf))
* add sort order to product option values ([2048f2c](https://github.com/kdbsoft/dockercart/commit/2048f2c2a33e22a560adddfadaaaad625a098175))
* add status column and inline editing to information ([29435a1](https://github.com/kdbsoft/dockercart/commit/29435a1fadebe22eb5d11342511d7c4b2814f200))
* add status field to download table and UI ([2e199d5](https://github.com/kdbsoft/dockercart/commit/2e199d5e5b5bf188e7fbda6851ae83c6131203fa))
* add status field to manufacturers ([6a6fa2f](https://github.com/kdbsoft/dockercart/commit/6a6fa2f63f9e54b933744dbc6adc073cc4d891fb))
* add status to attributes, groups, options ([fef9778](https://github.com/kdbsoft/dockercart/commit/fef9778494862de1c6bdd5162965a075153f6565))
* add status, links, and about cards to blog module ([f527f45](https://github.com/kdbsoft/dockercart/commit/f527f456daa710f486c08c053331ba9cd29224b8))
* add translations for phone format, category module, and axis lock warning ([9e19273](https://github.com/kdbsoft/dockercart/commit/9e19273c263598256100cc2c86f5fb303f416977))
* Add upsell and accessory products ([c5fef6c](https://github.com/kdbsoft/dockercart/commit/c5fef6c706bee4d95589b935eb823b8cf656aadb))
* add variant hash and FK support for configurable products ([290094a](https://github.com/kdbsoft/dockercart/commit/290094ae6b96400915ba2e0e8019766c3cfc985d))
* add variant special prices ([c01c1b3](https://github.com/kdbsoft/dockercart/commit/c01c1b39a6e0a09883e7c409abe6d056bf72bc09))
* **admin/templates:** add status badges to report forms and common form templates ([59473bd](https://github.com/kdbsoft/dockercart/commit/59473bda4136b6e1c9ad0bc3fb97d26d3cb45ff5)), closes [#XXX](https://github.com/kdbsoft/dockercart/issues/XXX) [#YYY](https://github.com/kdbsoft/dockercart/issues/YYY)
* **admin:** add active/inactive status labels to checkout module ([0a7e033](https://github.com/kdbsoft/dockercart/commit/0a7e0336da70b3cef3f3f25adb4c4569c74753fa))
* **admin:** add collapsible sidebar with flyout navigation ([6ea36f8](https://github.com/kdbsoft/dockercart/commit/6ea36f88b0ad18524e6c2df394a111309f8a9d94))
* **admin:** add pill navigation, status badges, and card list styles ([0c21587](https://github.com/kdbsoft/dockercart/commit/0c2158716cc8ae9c5086ab68b7eaac0f51a43ae4))
* **admin:** add sidebar toggle icon swap on collapse/expand ([f4d744e](https://github.com/kdbsoft/dockercart/commit/f4d744e043e9de1592f818db2e5e726bc0e4a9b1))
* **database:** update init.sql schema and seed data ([8bc56f1](https://github.com/kdbsoft/dockercart/commit/8bc56f134ff812d672b76ff6da8de043cd306a28))
* delete variants on axis removal ([2c7088a](https://github.com/kdbsoft/dockercart/commit/2c7088adcc8ab52de87153765187c1b186b01c60))
* enhance review form UI with sidebar card ([c883059](https://github.com/kdbsoft/dockercart/commit/c883059ada55645aefe13713824222c5fad1d1b9))
* **extension:** blog sub-modules inherit status from main blog module ([1c6db6f](https://github.com/kdbsoft/dockercart/commit/1c6db6fd996526929da76f3365df035acc2a1667))
* **extension:** track enabled module instances for overall extension status ([153c070](https://github.com/kdbsoft/dockercart/commit/153c0702c11a45a23284a091a587116b0400b812))
* **image:** update the no-image placeholder graphic ([216046a](https://github.com/kdbsoft/dockercart/commit/216046a36adc08605292358736804453345eadd5))
* **image:** update the product placeholder graphic ([a659166](https://github.com/kdbsoft/dockercart/commit/a6591661dff6293e7c499795644f42d859e37d6b))
* Improve attribute and attribute group UI ([98b007b](https://github.com/kdbsoft/dockercart/commit/98b007b0e76fb8a152fe3e446f5bb0ee8d9482d2))
* **product:** add variant interaction javascript ([764f78e](https://github.com/kdbsoft/dockercart/commit/764f78e2a5c6605aa4a6923ba57c2f48d3b2d01d))
* **product:** add variant selection and price override from url ([bae62ce](https://github.com/kdbsoft/dockercart/commit/bae62cee142cf93c7a1a5b82975ccb98507cc61e))
* **product:** add variant swatch templates and styles ([3054e09](https://github.com/kdbsoft/dockercart/commit/3054e09805cbc16797c3be6d18bb274194f73b53))
* **product:** add variant swatches and default option data ([9fd4785](https://github.com/kdbsoft/dockercart/commit/9fd478501fa99f3bfc2c57e86d145c11b75b883e))
* **product:** add variant swatches to listing pages ([3c99e8d](https://github.com/kdbsoft/dockercart/commit/3c99e8dcf531813181c90f7beda033d57c39310e))
* remove image from option values ([8a060c9](https://github.com/kdbsoft/dockercart/commit/8a060c9849fd7bbe9c55eb8d85a9a32bf817e766))
* **seo:** add /variant-n suffix support for product variant urls ([e26a2ca](https://github.com/kdbsoft/dockercart/commit/e26a2ca700a6b9b86436977ff889aa1271f51d0a))
* upgrade lucide from 0.577.0 to 1.25.0 ([2a40677](https://github.com/kdbsoft/dockercart/commit/2a40677a7411f1ada4dd98512eb1b2e928c3434b))

### Bug Fixes

* **admin:** adjust form element sizing and alignment ([2ee5b4f](https://github.com/kdbsoft/dockercart/commit/2ee5b4f2a4bc941196c26b0e740f3034b59f3eef))
* **admin:** widen extension store page layout ([c18dd5b](https://github.com/kdbsoft/dockercart/commit/c18dd5b278f7b179706731e50e3f85f812866952))
* **extension:** fallback to code-only status key in resolveStatus ([70931b0](https://github.com/kdbsoft/dockercart/commit/70931b01adc7857d0497aaf36dd19e1f70d206de))
* load DB settings before ECB currency refresh ([e846ae2](https://github.com/kdbsoft/dockercart/commit/e846ae2058c45d4edaba441146538babccca8311))
* remove axis validation and lock options in form ([ec1ad31](https://github.com/kdbsoft/dockercart/commit/ec1ad31dc63974daa578e8a8de0d76f90128352e))
* sort option values by sort order and name ([75a1592](https://github.com/kdbsoft/dockercart/commit/75a15925a7bfbe5ba408f8bf1bb04040895f8896))
* update blog SEO URLs to ru-ua and drop ru-ru ([3ff3cb4](https://github.com/kdbsoft/dockercart/commit/3ff3cb4fb5b95433b8d1b5606ca76262bc286d84))

## [2.2.0](https://github.com/kdbsoft/dockercart/compare/v2.1.1...v2.2.0) (2026-07-19)

### Features

* add link type label and restyle banner form ([d2b31bc](https://github.com/kdbsoft/dockercart/commit/d2b31bc28722029caafb042e8a8e6e59357873a1))
* add multilingual product images, video and 3D model support ([cf85142](https://github.com/kdbsoft/dockercart/commit/cf8514279303b73fca1da0ef88858ebba9a0d3f1))
* add schema variant data for configurable products ([f2bef4a](https://github.com/kdbsoft/dockercart/commit/f2bef4ad8423d511802a624c056b84b1602f051b))

### Bug Fixes

* guard category column against undefined index ([da99f43](https://github.com/kdbsoft/dockercart/commit/da99f43cf11363fd4f332c3857430ad770165a6e))
* **i18n:** update ru-ua and uk-ua admin translations ([728ed15](https://github.com/kdbsoft/dockercart/commit/728ed15f95ebb938db3155c5240b61348fe65ac1))
* use variant data for product option display ([2f09973](https://github.com/kdbsoft/dockercart/commit/2f09973a63e4bfd9d304fcaf7ab648fdb68d68c8))

## [2.1.1](https://github.com/kdbsoft/dockercart/compare/v2.1.0...v2.1.1) (2026-07-18)

### Bug Fixes

* remove unused price_display column migration ([53ca9f6](https://github.com/kdbsoft/dockercart/commit/53ca9f6b68fb9ee74de3c91b0b3a351b713bce3b))

## [2.1.0](https://github.com/kdbsoft/dockercart/compare/v2.0.6...v2.1.0) (2026-07-17)

### Features

* add admin global search ([1f5bc50](https://github.com/kdbsoft/dockercart/commit/1f5bc50b0b5deeeeb3cbcf307c6ef579ba3d74f4))
* add configurable (variant-based) products ([7f0e8cd](https://github.com/kdbsoft/dockercart/commit/7f0e8cddaad25fa77bfd9b5c1dbc37ed1fb427ef))
* add multilingual tax support and fix image popover ([e5fad7c](https://github.com/kdbsoft/dockercart/commit/e5fad7cb29736ec69b5254a94bdead611617f7a7))
* add orders and customers to Manticore search ([0e5c15c](https://github.com/kdbsoft/dockercart/commit/0e5c15c47d56255b93a5b6660e1f38bed11a3c34))
* add status and categories columns to admin lists ([451072d](https://github.com/kdbsoft/dockercart/commit/451072d67d554931f5cfe82aa4cc90ad769d9659))
* allow assigning product images to color option values ([04fa6a4](https://github.com/kdbsoft/dockercart/commit/04fa6a47e3d210547694aec90691d3cbe1ca34e5))
* simplify admin tabs for products and categories ([706b2be](https://github.com/kdbsoft/dockercart/commit/706b2bee4c8418e60927e07263aa6a8cc31d5271))

### Bug Fixes

* add fatal error shutdown handler ([96cdf5a](https://github.com/kdbsoft/dockercart/commit/96cdf5a789f81870efcd013ecf628ff49bb4c40d))
* add IF NOT EXISTS to index creation in migration ([9f691bf](https://github.com/kdbsoft/dockercart/commit/9f691bf463d62b19f49a9578db7dab384a706f5a))
* add text_main_image language string for star button ([786c7b5](https://github.com/kdbsoft/dockercart/commit/786c7b596b9272bccf74b4db7ac0a2d09d3329dd))
* correct ru-UA translations ([e9494f9](https://github.com/kdbsoft/dockercart/commit/e9494f997671b96a7f647df39dd98ce0d6722109))
* fix gift autocomplete behavior and language typo ([f7ff58f](https://github.com/kdbsoft/dockercart/commit/f7ff58f3e5b4090e280fae8dc60af668d8226942))
* make image cards fully draggable ([ba93f26](https://github.com/kdbsoft/dockercart/commit/ba93f26f6289c11fe146b7e0519f9cdeed23221c))
* prioritize dcRecalcOptionPrice for price updates ([4edfa16](https://github.com/kdbsoft/dockercart/commit/4edfa16356eb5305400c490cd612503dd69636a4))

## [2.0.6](https://github.com/kdbsoft/dockercart/compare/v2.0.5...v2.0.6) (2026-07-14)

### Bug Fixes

* fix writability check for nested install paths ([acae9eb](https://github.com/kdbsoft/dockercart/commit/acae9ebef67beb1dbe3599b81f094e5f57cdcbbf))

## [2.0.5](https://github.com/kdbsoft/dockercart/compare/v2.0.4...v2.0.5) (2026-07-14)

### Bug Fixes

* DISALLOW_INDEXING param ([b534712](https://github.com/kdbsoft/dockercart/commit/b53471295c38775da40319ff6e31aab599cb4a32))

## [2.0.4](https://github.com/kdbsoft/dockercart/compare/v2.0.3...v2.0.4) (2026-07-14)

### Bug Fixes

* **ci:** fix RegistryPropertyReflectionExtension bugs and ignore propertyReadOnly ([c6651d1](https://github.com/kdbsoft/dockercart/commit/c6651d1cc8b25de65b5e42f0d8d23f1a18b535ea))

## [2.0.3](https://github.com/kdbsoft/dockercart/compare/v2.0.2...v2.0.3) (2026-07-14)

### Bug Fixes

* **ci:** resolve all PHPStan 2.2.5 errors ([0d7aee3](https://github.com/kdbsoft/dockercart/commit/0d7aee35fba2ee01cb06a9b831e279529687d5d5))

## [2.0.2](https://github.com/kdbsoft/dockercart/compare/v2.0.1...v2.0.2) (2026-07-14)

### Bug Fixes

* **ci:** mark config.php paths as optional in phpstan.neon ([613e371](https://github.com/kdbsoft/dockercart/commit/613e371c0a2c01334f57fbdc7349d10be8e54c6f))
* **ci:** update Lint workflow for php-cs-fixer/shim ([ee79d0f](https://github.com/kdbsoft/dockercart/commit/ee79d0f302d6395de150172bc0889128f9d02617))

## [2.0.1](https://github.com/kdbsoft/dockercart/compare/v2.0.0...v2.0.1) (2026-07-14)

### Bug Fixes

* **deps:** replace php-cs-fixer with shim to resolve phpstan conflict ([c89e149](https://github.com/kdbsoft/dockercart/commit/c89e149af6e86c3f24e93584811bd54ab31d506b))

## [2.0.0](https://github.com/kdbsoft/dockercart/compare/v1.48.0...v2.0.0) (2026-07-14)

### ⚠ BREAKING CHANGES

* switch to 2.0.0 version

### Code Refactoring

* switch to 2.0.0 version ([1e46ab9](https://github.com/kdbsoft/dockercart/commit/1e46ab91bb4130d12a9062433cfa230a303fedee))

## [1.48.0](https://github.com/kdbsoft/dockercart/compare/v1.47.7...v1.48.0) (2026-07-14)

### ⚠ BREAKING CHANGES

* Remove Memcached cache engine support
* switch default deployment mode to standalone

### Features

* add auto sync schedule and refactor sync CLI ([a3297c7](https://github.com/kdbsoft/dockercart/commit/a3297c79f54d9e916bb606bb00f1e52b6d5f9c37))
* add dev tooling, tests, and documentation ([f3a2b41](https://github.com/kdbsoft/dockercart/commit/f3a2b41d828ec8ef9af5080da89aa52f586584a3))
* add directory tree sidebar and thumbnail size controls ([47e11aa](https://github.com/kdbsoft/dockercart/commit/47e11aa5f001921a0e801f4f581b71d7d7c86365))
* add DISALLOW_INDEXING env var to block crawlers ([c6c57a6](https://github.com/kdbsoft/dockercart/commit/c6c57a62c36c32eff34764b6fdb2588fdb7f98cc))
* add Facebook Pixel analytics extension ([16e9723](https://github.com/kdbsoft/dockercart/commit/16e97235915350b3fcd620abb47c028ffaff74b7))
* add GDPR/CCPA privacy consent module ([2b4d8fc](https://github.com/kdbsoft/dockercart/commit/2b4d8fce26554f774359298d2d3ad0e6b9033f83))
* add Import/Feeds submenus to Catalog sidebar ([c5b8048](https://github.com/kdbsoft/dockercart/commit/c5b80482917d40d0b06b24822af71ff7af742487))
* add language switcher to admin header ([4d85fb5](https://github.com/kdbsoft/dockercart/commit/4d85fb5371699fa94793e713f6ba1f09ab37af7f))
* add license verification to extension store ([86245f7](https://github.com/kdbsoft/dockercart/commit/86245f75efb3141382ac4d5d363963f2502fdfb0))
* add licensing framework and migrations ([7fda79a](https://github.com/kdbsoft/dockercart/commit/7fda79ac3ef236499787e2209c209955de95a9c5))
* add log rotation with cron and logrotate ([7c30b97](https://github.com/kdbsoft/dockercart/commit/7c30b97ec8feab3e75bc00e34b4bf7d373aec530))
* add logo support for shipping extensions ([3c48df4](https://github.com/kdbsoft/dockercart/commit/3c48df4be05f6929708a7da73b12ff507bb88628))
* add math slider captcha module ([2c3ab99](https://github.com/kdbsoft/dockercart/commit/2c3ab99d5ca4a386f6760fe3cb0d0685b0bcf5f5))
* add Microsoft Clarity analytics extension ([450cfce](https://github.com/kdbsoft/dockercart/commit/450cfce14bf3054364b3b519507d25af886dbf41))
* add optional S3 backup worker ([ecc7a11](https://github.com/kdbsoft/dockercart/commit/ecc7a116ad14489c1ee2561c8eee365d1b43d733))
* add per-profile cron scheduling to feed modules ([0d65273](https://github.com/kdbsoft/dockercart/commit/0d65273fb94ca4c0cc72210d5b6061261d687b15))
* add reset and view-all for customer activity ([28b4615](https://github.com/kdbsoft/dockercart/commit/28b4615d7cb66df4e2200fb474a98beea961371b))
* add scheduled sitemap generation ([a95de8b](https://github.com/kdbsoft/dockercart/commit/a95de8b7eb8c6084d899cb0183265e04f66b6d50))
* add token authentication to healthcheck ([6514375](https://github.com/kdbsoft/dockercart/commit/6514375c8bf5ee8ecf83b5e9c13b047214b37be7))
* add universal scheduler and admin UI ([5432681](https://github.com/kdbsoft/dockercart/commit/543268187e65762b3ca48a7fe1ba201ef0d48a0b))
* add upload storage dir for backup role ([8b40c1e](https://github.com/kdbsoft/dockercart/commit/8b40c1e809573d05c1c747fc49b34d3a50e142b8))
* add vendor JS/CSS assets for admin and catalog ([0dd2a14](https://github.com/kdbsoft/dockercart/commit/0dd2a14d1a5253110b4dd17280cced6cc706491c))
* Add writability check to extension store installer ([8fc7d28](https://github.com/kdbsoft/dockercart/commit/8fc7d2845e46d902ecf22d17f83cdab04c18e97e))
* **admin:** add extension store ([4ce68d5](https://github.com/kdbsoft/dockercart/commit/4ce68d5b6f7012360777d1b6b36f8fe641315db7))
* allow manual license key entry for store extensions ([e844f97](https://github.com/kdbsoft/dockercart/commit/e844f97d450f5be8973038cb5e39442174a10c4c))
* bundle vendor deps and generate robots.txt ([2d61982](https://github.com/kdbsoft/dockercart/commit/2d61982faa1dbb22b19d512ea618d516f5aed59c))
* check file writability before overwriting ([5c51794](https://github.com/kdbsoft/dockercart/commit/5c517948d427bce822a6aac3d8882f300c979a92))
* convert sitemap feed to CLI and scheduler ([5f6b85c](https://github.com/kdbsoft/dockercart/commit/5f6b85c5351fe07c5659bd52bd0530ad850d3214))
* integrate dockercart_gdpr module ([1090361](https://github.com/kdbsoft/dockercart/commit/10903619db70b263a9dbdfffcaca7fc621bd0151))
* license system WIP ([a3142e6](https://github.com/kdbsoft/dockercart/commit/a3142e60d2c8ac597123e1e167a22d833c2c1df1))
* localize admin menu items ([b9d6bef](https://github.com/kdbsoft/dockercart/commit/b9d6bef942f29aa2e1c76dc65e313458f2e13c49))
* log search queries on autocomplete click ([cc006c9](https://github.com/kdbsoft/dockercart/commit/cc006c92eb1d533026bcd6bff6c121078110d968))
* make license key optional for module install ([ff3c67e](https://github.com/kdbsoft/dockercart/commit/ff3c67e12dd493cc086b75104a66b8523dab7c65))
* make timezone configurable via TZ env var ([9f875d5](https://github.com/kdbsoft/dockercart/commit/9f875d51f6f98c30bbfa11f36a50b2ed24bced9e))
* migrate import/export cron to CLI runner ([478a8a1](https://github.com/kdbsoft/dockercart/commit/478a8a1ae21831e84677b365678d8ed4d0e0a41c))
* remove built-in Google Base feed module ([2832c53](https://github.com/kdbsoft/dockercart/commit/2832c53aab64dec11d4b1724a704b3c651179a77))
* remove Fixer Currency Converter extension ([33e8495](https://github.com/kdbsoft/dockercart/commit/33e8495e5d7e10fdde01ca05cce5dacab59baa6f))
* remove Google Shopping extension ([dd721d8](https://github.com/kdbsoft/dockercart/commit/dd721d850517d8316f0dbe22f24ee3773e952f9a))
* remove license verification from sitemap module ([cfb9e9e](https://github.com/kdbsoft/dockercart/commit/cfb9e9ee7b404890656cc1ec557296f86369706f))
* Remove Memcached cache engine support ([0d0db3a](https://github.com/kdbsoft/dockercart/commit/0d0db3a203703ac53c2e0e9efe5732133f63e7cc))
* **store:** display changelog in extension details modal ([ca55dae](https://github.com/kdbsoft/dockercart/commit/ca55dae9e3485395039d635273c27ede20169ba2))
* Sync store URL from env to database ([ccd8d64](https://github.com/kdbsoft/dockercart/commit/ccd8d64290c9bf615a0bba251d2bc233e7a04e0d))
* use DockercartLicensing, update modules ([ff75429](https://github.com/kdbsoft/dockercart/commit/ff75429bf559c31b00f5672212bd8754b4fccce8))
* use scheduler for YML feed generation ([d154ea6](https://github.com/kdbsoft/dockercart/commit/d154ea6d6ea1970dfc67e1c932b6273701453ad8))

### Bug Fixes

* add approval buttons and messages ([f6c51a3](https://github.com/kdbsoft/dockercart/commit/f6c51a3b9cf6169031d3f5ae645204dcece16613))
* add heading styles for store modal description ([63ac6fb](https://github.com/kdbsoft/dockercart/commit/63ac6fbef377cc712c5a350aab6f4660bac5c7a9))
* banner grid layout and slideshow styles ([c041d02](https://github.com/kdbsoft/dockercart/commit/c041d021067c83a0bb53542b7068c3034883c1c4))
* correct ru-ua translation for 'disabled' ([2490f1b](https://github.com/kdbsoft/dockercart/commit/2490f1be00ba2c6c8fef37e979d1bbdcba50c5e4))
* exclude zero-status orders from chart queries ([939c6f2](https://github.com/kdbsoft/dockercart/commit/939c6f2b8ad3fb83e472774d4ccfbfe6040670ff))
* **export_yml:** remove .htaccess fallback generation ([5a083b1](https://github.com/kdbsoft/dockercart/commit/5a083b183ef6f7ec764b49ac5dbd370c397208c1))
* handle empty currency symbol in chart ([fdc728b](https://github.com/kdbsoft/dockercart/commit/fdc728bee63ed15da40bd35e4b6e64c4c7478b92))
* hide zero-price option values on product page ([0601193](https://github.com/kdbsoft/dockercart/commit/0601193e05d19bee236098af240d30690069305e))
* prevent undefined index in blog comment view ([e835b47](https://github.com/kdbsoft/dockercart/commit/e835b475f2a36540216a117e39057e0371dee17e))
* prevent uninstall of active modules ([a12fefa](https://github.com/kdbsoft/dockercart/commit/a12fefaa37f618b8cc8505eb4710b80531ca01aa))
* purge extension install records and data ([ec4efa5](https://github.com/kdbsoft/dockercart/commit/ec4efa59289689b4a35dc5a104c65bd9d3ae4ef6))
* remove redundant clean dependency on down ([352d5dc](https://github.com/kdbsoft/dockercart/commit/352d5dcf9f13f7039e9808aa39e7c263dee8e39e))
* reorder unignore rules for image files ([4bfa7b6](https://github.com/kdbsoft/dockercart/commit/4bfa7b61596aff246b00b410deefdca1d0d8923f))
* replace rename with copy+unlink in extension install ([b3ddbf6](https://github.com/kdbsoft/dockercart/commit/b3ddbf687d919c014f3e72bd99084421cace0b13))
* reset viewed product cache and detail table ([c66bdd5](https://github.com/kdbsoft/dockercart/commit/c66bdd546621808b43395389575d7ead8cab1a47))
* reverse extension install order and date format ([65e8a57](https://github.com/kdbsoft/dockercart/commit/65e8a57e122cc5d0a831f129912ede20feb0868a))
* revise currency refresh schedule and seed data ([11c0f96](https://github.com/kdbsoft/dockercart/commit/11c0f9623092d9f20ba3063e29fc62585607e951))
* scope curl resolve to developer domain ([a8bf1d4](https://github.com/kdbsoft/dockercart/commit/a8bf1d4ba9b8104f31e7f97b87f201fb08a4a3ba))
* show option price when value is zero ([9d0c6bc](https://github.com/kdbsoft/dockercart/commit/9d0c6bc579edda2eb8b4776b71f98df0cd95897c))
* skip auto-populate for test domains ([57d8bf4](https://github.com/kdbsoft/dockercart/commit/57d8bf43086ca9ef1c446fddc0b999918e4435bb))
* toggle directory tree navigation on row click ([1f0cd59](https://github.com/kdbsoft/dockercart/commit/1f0cd597afacb5bef65ba2ed68047df9e73cf09b))
* use delegated event binding for file manager ([d4dc041](https://github.com/kdbsoft/dockercart/commit/d4dc041804322ba32b5e226e4d6a5acb32b8c052))
* use exact setting code and key in migration ([aa201af](https://github.com/kdbsoft/dockercart/commit/aa201af03bcd59f925db11a299bc97825db41bae))
* use production endpoints for licensing and store ([97ec846](https://github.com/kdbsoft/dockercart/commit/97ec846e8e8f76604d115cbd890aaf70db231852))

### Code Refactoring

* switch default deployment mode to standalone ([b6ae310](https://github.com/kdbsoft/dockercart/commit/b6ae310fb17e90b3fc38eba3394122eaaa37ed67))

## [1.47.7](https://github.com/mathflow-bit/dockercart/compare/v1.47.6...v1.47.7) (2026-06-27)

### Bug Fixes

* tighten config file ownership and permissions ([e989dbd](https://github.com/mathflow-bit/dockercart/commit/e989dbd3eef1fd61fbe69e54d83cd2c02034ff1a))
* tighten Let's Encrypt private key permissions ([f1b46e0](https://github.com/mathflow-bit/dockercart/commit/f1b46e008dea82d9737e0c00f5f723cd5d942e60))

## [1.47.6](https://github.com/mathflow-bit/dockercart/compare/v1.47.5...v1.47.6) (2026-06-24)

### Bug Fixes

* add preorder support to product listings and schema ([31901bf](https://github.com/mathflow-bit/dockercart/commit/31901bf0e1c244120efb3d5d764d3f8d6bcb33e1))

## [1.47.5](https://github.com/mathflow-bit/dockercart/compare/v1.47.4...v1.47.5) (2026-06-24)

### Bug Fixes

* add preorder label for zero-stock products ([f3a6572](https://github.com/mathflow-bit/dockercart/commit/f3a6572e61b88b0a6477c9e5e7864d58430e33c8))

## [1.47.4](https://github.com/mathflow-bit/dockercart/compare/v1.47.3...v1.47.4) (2026-06-24)

### Bug Fixes

* block out-of-stock product additions ([25c4aff](https://github.com/mathflow-bit/dockercart/commit/25c4affbf066bec3482306e93746c99754965f35))
* **filemanager:** refine upload error handling ([956ef75](https://github.com/mathflow-bit/dockercart/commit/956ef75d85ce3e33e6d0332c7cc652d7a5a1732c))

## [1.47.3](https://github.com/mathflow-bit/dockercart/compare/v1.47.2...v1.47.3) (2026-06-22)

### Bug Fixes

* add debug logging to WayforPay callback handler ([6d129e7](https://github.com/mathflow-bit/dockercart/commit/6d129e78b4ecdc9c929bdaab04f34459d50c79ef))

## [1.47.2](https://github.com/mathflow-bit/dockercart/compare/v1.47.1...v1.47.2) (2026-06-22)

### Bug Fixes

* quickfix ([6ca2b1c](https://github.com/mathflow-bit/dockercart/commit/6ca2b1c3cc91722f537165f721f95df8790d2229))
* use number_format for WayForPay amounts ([2bc6ee6](https://github.com/mathflow-bit/dockercart/commit/2bc6ee6b807a14b79637f4ea13f8357a308e373e))

## [1.47.1](https://github.com/mathflow-bit/dockercart/compare/v1.47.0...v1.47.1) (2026-06-22)

### Bug Fixes

* Load payment extension for pre-selected ([2f65516](https://github.com/mathflow-bit/dockercart/commit/2f65516590a66e458c7a6b5bbb8ef39941a86135))

## [1.47.0](https://github.com/mathflow-bit/dockercart/compare/v1.46.0...v1.47.0) (2026-06-22)

### Features

* Add WayForPay payment module ([9de409c](https://github.com/mathflow-bit/dockercart/commit/9de409c9a53f6d46cf39b2a5a9df04bf509f9c69))

### Bug Fixes

* suppress mail() warnings ([238cc9f](https://github.com/mathflow-bit/dockercart/commit/238cc9f7d9d6a949c30d857a3b8339d655ba73b0))

## [1.46.0](https://github.com/mathflow-bit/dockercart/compare/v1.45.12...v1.46.0) (2026-06-20)

### Features

* add modification add/edit form and test ([aa1bfb4](https://github.com/mathflow-bit/dockercart/commit/aa1bfb4d60c8cad3084ee420bd0b381b0b7464a7))

### Bug Fixes

* prevent double conversion in multicurrency ([f242036](https://github.com/mathflow-bit/dockercart/commit/f242036af1781f0e0ee5d1d59a94074eb79d2aac))
* skip currency conversion when formatting special price ([7a199fc](https://github.com/mathflow-bit/dockercart/commit/7a199fccb2f98977a38a0558e7c62a9fc4d268a4))

## [1.45.12](https://github.com/mathflow-bit/dockercart/compare/v1.45.11...v1.45.12) (2026-06-20)

### Bug Fixes

* return formatted price for default currency ([8aa289b](https://github.com/mathflow-bit/dockercart/commit/8aa289b55aff0fbe4b988e70aa8b465371154099))

## [1.45.11](https://github.com/mathflow-bit/dockercart/compare/v1.45.10...v1.45.11) (2026-06-20)

### Bug Fixes

* Use stored currency for price display ([9c8c056](https://github.com/mathflow-bit/dockercart/commit/9c8c056ace4aa839ed1f63d7f029b5244c658aa5))

## [1.45.10](https://github.com/mathflow-bit/dockercart/compare/v1.45.9...v1.45.10) (2026-06-20)

### Bug Fixes

* add pending order status to admin dashboard ([6b5b08d](https://github.com/mathflow-bit/dockercart/commit/6b5b08d38d4fe280d7a7224a461e0beb159ac448))
* correct bot detection logic and indentation ([6289f66](https://github.com/mathflow-bit/dockercart/commit/6289f66803aa9307e2f509b08fda514b55f10d31))
* correct stats sidebar permission check ([61e5ea2](https://github.com/mathflow-bit/dockercart/commit/61e5ea280b71c521593cf7e32de255b8fdcd2ac8))
* restrict API IP check to API ID ([722028e](https://github.com/mathflow-bit/dockercart/commit/722028ed37aea2cd57bce56c3f54ab4b35b15d8c))

## [1.45.9](https://github.com/mathflow-bit/dockercart/compare/v1.45.8...v1.45.9) (2026-06-19)

### Bug Fixes

* standardize dashboard totalValue output formats ([ba944c7](https://github.com/mathflow-bit/dockercart/commit/ba944c760dae8860d428b906839fccbe1ed04691))

## [1.45.8](https://github.com/mathflow-bit/dockercart/compare/v1.45.7...v1.45.8) (2026-06-19)

### Bug Fixes

* ensure images are rebuilt in standalone modes ([0356aae](https://github.com/mathflow-bit/dockercart/commit/0356aae43a59422e773bd5bf54af962b6b04eddb))

## [1.45.7](https://github.com/mathflow-bit/dockercart/compare/v1.45.6...v1.45.7) (2026-06-19)

### Bug Fixes

* add CHOWN capability to service containers ([da0de80](https://github.com/mathflow-bit/dockercart/commit/da0de8066c2ef05410499ab726cd1dd39401c1c5))

## [1.45.6](https://github.com/mathflow-bit/dockercart/compare/v1.45.5...v1.45.6) (2026-06-19)

### Bug Fixes

* use integer abbreviation for dashboard totals ([0e86504](https://github.com/mathflow-bit/dockercart/commit/0e865048c61a63c1cb2c4af7ef265020098ee67c))

## [1.45.5](https://github.com/mathflow-bit/dockercart/compare/v1.45.4...v1.45.5) (2026-06-19)

### Bug Fixes

* add DAC_OVERRIDE capability ([3a83823](https://github.com/mathflow-bit/dockercart/commit/3a838230dcd3eed53a8ce01bc812a07b5595ddd0))

## [1.45.4](https://github.com/mathflow-bit/dockercart/compare/v1.45.3...v1.45.4) (2026-06-19)

### Bug Fixes

* clean up standalone Makefile targets ([c581607](https://github.com/mathflow-bit/dockercart/commit/c58160779b1ca0427ef1a909f62c76815e5774fe))

## [1.45.3](https://github.com/mathflow-bit/dockercart/compare/v1.45.2...v1.45.3) (2026-06-19)

### Bug Fixes

* use nginx -s reload for cert renewal ([98ea90c](https://github.com/mathflow-bit/dockercart/commit/98ea90c2727e0fae63126226345fe70b2313d0d5))

## [1.45.2](https://github.com/mathflow-bit/dockercart/compare/v1.45.1...v1.45.2) (2026-06-17)

### Bug Fixes

* show category description when empty ([34b1ae1](https://github.com/mathflow-bit/dockercart/commit/34b1ae11af639686de262812e976a55154f181cf))

## [1.45.1](https://github.com/mathflow-bit/dockercart/compare/v1.45.0...v1.45.1) (2026-06-17)

### Bug Fixes

* add compose function for standalone mode ([95ae424](https://github.com/mathflow-bit/dockercart/commit/95ae4241ceb83ce3ff53baeb7071c88464415549))

## [1.45.0](https://github.com/mathflow-bit/dockercart/compare/v1.44.5...v1.45.0) (2026-06-17)

### Features

* add Redis session support and harden security ([3e98d81](https://github.com/mathflow-bit/dockercart/commit/3e98d814a95efb6678568918746e50c7f138b736))

## [1.44.5](https://github.com/mathflow-bit/dockercart/compare/v1.44.4...v1.44.5) (2026-06-09)

### Bug Fixes

* add Let's Encrypt compose file to standalone update script ([81386b0](https://github.com/mathflow-bit/dockercart/commit/81386b03c6afc5267baa0afbbf5b39b263cd007f))

## [1.44.4](https://github.com/mathflow-bit/dockercart/compare/v1.44.3...v1.44.4) (2026-06-09)

### Bug Fixes

* return actual affected rows count ([d43ef50](https://github.com/mathflow-bit/dockercart/commit/d43ef507189e1dbd21b2df4a3a72505b38865ed7))

## [1.44.3](https://github.com/mathflow-bit/dockercart/compare/v1.44.2...v1.44.3) (2026-06-09)

### Bug Fixes

* skip unchanged meta updates and correct batch termination ([7e5b4fc](https://github.com/mathflow-bit/dockercart/commit/7e5b4fcabef445796ab0fa93394b75728a75ceba))

## [1.44.2](https://github.com/mathflow-bit/dockercart/compare/v1.44.1...v1.44.2) (2026-06-09)

### Bug Fixes

* add color swatch columns to option value ([2ba7b53](https://github.com/mathflow-bit/dockercart/commit/2ba7b53805381050f5c8463ecb07d7d8bcb53deb))
* increase product image display dimensions ([e4de77a](https://github.com/mathflow-bit/dockercart/commit/e4de77a824d4bb67495c4a56984a084305aec34f))

## [1.44.1](https://github.com/mathflow-bit/dockercart/compare/v1.44.0...v1.44.1) (2026-06-09)

### Bug Fixes

* replace thumb size with orientation-based display ([dc4e236](https://github.com/mathflow-bit/dockercart/commit/dc4e23602fa6acf13a99bd33602521fda77f7ea5))

## [1.44.0](https://github.com/mathflow-bit/dockercart/compare/v1.43.0...v1.44.0) (2026-06-09)

### Features

* add image orientation detection for product gallery ([bae32a7](https://github.com/mathflow-bit/dockercart/commit/bae32a7bb2478c87d5167b416bf8cd40c2c8ec1d))

### Bug Fixes

* extend payment button handler with 3DS and fallback ([e0cfe57](https://github.com/mathflow-bit/dockercart/commit/e0cfe570d968c8e2315db9ac51766eb1659c3a89))

## [1.43.0](https://github.com/mathflow-bit/dockercart/compare/v1.42.6...v1.43.0) (2026-06-08)

### Features

* add back-to-parent link in category & search ([ea799ca](https://github.com/mathflow-bit/dockercart/commit/ea799ca8e0bcdc69642bbfe3c2717a55f1baa5f0))
* add blog post recommendations ([6a2dbb0](https://github.com/mathflow-bit/dockercart/commit/6a2dbb0dde7595d16151871af3d5cb8ab360d172))
* add category icons to navigation menus ([13cf041](https://github.com/mathflow-bit/dockercart/commit/13cf041cb98ad877bc6b4a55d63a7d9e5d7fc299))
* add color option type ([eaa976a](https://github.com/mathflow-bit/dockercart/commit/eaa976ad5030c2a6f91fbcfa7b5da720fd0855f7))
* add content hash to image cache filenames ([41cb6c6](https://github.com/mathflow-bit/dockercart/commit/41cb6c64632fe22ec9989912fd93fb78729883cf))
* add error summary and fix checkbox escape ([12afc1f](https://github.com/mathflow-bit/dockercart/commit/12afc1f15d8e083f81325c50cf12439fabbbf515))
* add icon field to categories ([f5ecf53](https://github.com/mathflow-bit/dockercart/commit/f5ecf53f9a4a5acd24d928f817a7e77b5c621ba7))
* Add is_hit flag to product option values ([dcf7990](https://github.com/mathflow-bit/dockercart/commit/dcf79900d9505a8e2ca130ed570f307acd665fa2))
* add manual product selection and category filter ([126acf7](https://github.com/mathflow-bit/dockercart/commit/126acf7b01a1d27dfb551b9c815263a985e13f4a))
* add multi-language support for module names ([8c3f30f](https://github.com/mathflow-bit/dockercart/commit/8c3f30f82f676184b9080801822a348c62a67990))
* add refine categories to manufacturer page ([ae0ac72](https://github.com/mathflow-bit/dockercart/commit/ae0ac726ed444ec7beab81a2e9e6fbc2aec2c678))
* add SVG support to filemanager and image tools ([5aed217](https://github.com/mathflow-bit/dockercart/commit/5aed217b596f6364977702a2206b022470f81eee))
* replace category dropdown with refine widget ([3ce6690](https://github.com/mathflow-bit/dockercart/commit/3ce6690144c42b74a5812ae9d26a63a723b5b994))

### Bug Fixes

* add coupon, reward, shipping, voucher total templates ([6c06c2d](https://github.com/mathflow-bit/dockercart/commit/6c06c2dc452d4c693cd2db41c85ad15b8280d219))
* correct group ownership from www-data to staff in entrypoint ([56364fb](https://github.com/mathflow-bit/dockercart/commit/56364fb8c0e81a512754628f5928c38ee16e86a5))
* correct RU/UA translations for latest module ([7f62bcd](https://github.com/mathflow-bit/dockercart/commit/7f62bcdd2d40ffd9e7c7be39cbadf2957d8b4ec1))
* **migrations:** add IF NOT EXISTS and remove obsolete ([f3c344a](https://github.com/mathflow-bit/dockercart/commit/f3c344aecc19f2825b2aa923fac0e530870da080))
* remove sticky summary scroll constraints ([7076526](https://github.com/mathflow-bit/dockercart/commit/7076526a0fb772fedfd51fcd1a553018d27efcbc))
* stop toggling maintenance mode on mod refresh ([b0ec8d7](https://github.com/mathflow-bit/dockercart/commit/b0ec8d7d39444b0bd281bf0c8edbd44579eb7956))
* use config_complete_status in sale dashboard ([5e8435f](https://github.com/mathflow-bit/dockercart/commit/5e8435fcd17d3326f1aded6f7403638c599e9229))
* use store base currency in dashboard chart ([55947d3](https://github.com/mathflow-bit/dockercart/commit/55947d3a39c372665c316f0a9ff146fbe865565f))

## [1.42.6](https://github.com/mathflow-bit/dockercart/compare/v1.42.5...v1.42.6) (2026-06-06)

### Bug Fixes

* update modification cache owner after refresh ([d294b7f](https://github.com/mathflow-bit/dockercart/commit/d294b7fae9ee463e41c1f28225d7731c0729b683))

## [1.42.5](https://github.com/mathflow-bit/dockercart/compare/v1.42.4...v1.42.5) (2026-06-06)

### Bug Fixes

* avoid duplicate address in NovaPost division ([c23e961](https://github.com/mathflow-bit/dockercart/commit/c23e96133fb3cff2becbf87b63883811bf5d5c2b))
* update healthcheck URL to /health ([25f26a0](https://github.com/mathflow-bit/dockercart/commit/25f26a0ea6aad797b03b7bb49f66acbb3586aa58))

## [1.42.4](https://github.com/mathflow-bit/dockercart/compare/v1.42.3...v1.42.4) (2026-06-06)

## [1.42.3](https://github.com/mathflow-bit/dockercart/compare/v1.42.2...v1.42.3) (2026-06-04)

### Bug Fixes

* ensure banner link spans full width ([6f41ee1](https://github.com/mathflow-bit/dockercart/commit/6f41ee1497565ecbe3f70ad89c61c735588cf9f5))

## [1.42.2](https://github.com/mathflow-bit/dockercart/compare/v1.42.1...v1.42.2) (2026-06-04)

### Bug Fixes

* **tailwind:** safelist dynamic shop feature palette ([17f877c](https://github.com/mathflow-bit/dockercart/commit/17f877c2b32dee81938369f7bb532adffd739a0c))

## [1.42.1](https://github.com/mathflow-bit/dockercart/compare/v1.42.0...v1.42.1) (2026-06-04)

### Bug Fixes

* add cache-busting to Nova Post assets ([dc3437c](https://github.com/mathflow-bit/dockercart/commit/dc3437c7843257367312d6a4cc180998107f7833))
* use product currency for special and edit ([0351c4b](https://github.com/mathflow-bit/dockercart/commit/0351c4bda5f7d709fa7ecb290da0bdbd227d30c7))

## [1.42.0](https://github.com/mathflow-bit/dockercart/compare/v1.41.0...v1.42.0) (2026-06-04)

### Features

* add SEO Description module ([d5ca1ea](https://github.com/mathflow-bit/dockercart/commit/d5ca1eac0fbf3d6c6773246c5429b5d6c5ff2056))

### Bug Fixes

* add name filter for admin information ([1ada604](https://github.com/mathflow-bit/dockercart/commit/1ada60420aaa425bec85aec2357dd5d55db79523))
* always sync payment address for same-as-shipping ([fb4cde0](https://github.com/mathflow-bit/dockercart/commit/fb4cde06f1db95c91a62571cc724d7f36367c95c))
* expand NP to Nova Poshta in Ukrainian strings ([fae5dcf](https://github.com/mathflow-bit/dockercart/commit/fae5dcffbf39588b9ace39e86c5fdad70a00b9c4))

## [1.41.0](https://github.com/mathflow-bit/dockercart/compare/v1.40.3...v1.41.0) (2026-06-04)

### Features

* add default region mappings and improve city detection to NovaPost ([ec02568](https://github.com/mathflow-bit/dockercart/commit/ec0256898e024ab84d7c680507fcadfb34d1b4b7))

## [1.40.3](https://github.com/mathflow-bit/dockercart/compare/v1.40.2...v1.40.3) (2026-06-04)

### Bug Fixes

* handle zero cart weight in novapost shipping ([6ed5d2a](https://github.com/mathflow-bit/dockercart/commit/6ed5d2a4a7b07f9a9bdf3b8a3dff22ac76d67313))

## [1.40.2](https://github.com/mathflow-bit/dockercart/compare/v1.40.1...v1.40.2) (2026-06-04)

### Bug Fixes

* add deps target and composer.lock hash check ([9a8c2ec](https://github.com/mathflow-bit/dockercart/commit/9a8c2ec7e5cf0da3f07a06bc17a0fc6b6e2d7e6d))

## [1.40.1](https://github.com/mathflow-bit/dockercart/compare/v1.40.0...v1.40.1) (2026-06-03)

### Bug Fixes

* correct banner link parsing and resolution ([dd8433f](https://github.com/mathflow-bit/dockercart/commit/dd8433fd987c3f12da55b94228af4a06a5a72759))

## [1.40.0](https://github.com/mathflow-bit/dockercart/compare/v1.39.0...v1.40.0) (2026-06-03)

### Features

* add layout builder for visual module management ([18abe05](https://github.com/mathflow-bit/dockercart/commit/18abe054309555d4f2bb6ff9188131551070f361))
* add structured link types to banner slides ([67baa76](https://github.com/mathflow-bit/dockercart/commit/67baa76757ec8bb1eacf79ce711e8cb8d9ac5ca7))
* banner & layour localisation id admin ([09741f6](https://github.com/mathflow-bit/dockercart/commit/09741f6f9cb66cbd8db5aacb5662c314291416f0))
* builder improvements ([caafc58](https://github.com/mathflow-bit/dockercart/commit/caafc584597827a8bf39cc7482e7561b97109479))
* display permission titles in user group form ([a27f22b](https://github.com/mathflow-bit/dockercart/commit/a27f22bf3b771371bbdd0ac518a747d84d514a14))
* simplify banner links to one per slide ([87c255c](https://github.com/mathflow-bit/dockercart/commit/87c255c1cf5497899c153ae272ba703780e607bb))
* skip product view tracking for known bots ([d511b5e](https://github.com/mathflow-bit/dockercart/commit/d511b5ea824ad11675cf8cc07ddaafe2879f9bc5))

### Bug Fixes

* add missing input-group wrapper in layout module form ([abf6ceb](https://github.com/mathflow-bit/dockercart/commit/abf6cebb26a71f9b6c7e88f680d5f5769a7ebed3))
* disable collapsed banners drag&drop in admin ([07cdc08](https://github.com/mathflow-bit/dockercart/commit/07cdc088cf13c4f91f7238270b7e91ce894a1a03))

## [1.39.0](https://github.com/mathflow-bit/dockercart/compare/v1.38.1...v1.39.0) (2026-06-02)

### Features

* add product info modal with extended details to order view ([6c4543f](https://github.com/mathflow-bit/dockercart/commit/6c4543f11a61d5390fd47d40e7146ddfc6ebb8b2))

## [1.38.1](https://github.com/mathflow-bit/dockercart/compare/v1.38.0...v1.38.1) (2026-06-02)

### Bug Fixes

* add cascade checking for category checkboxes in product form ([4be6d68](https://github.com/mathflow-bit/dockercart/commit/4be6d6874e680254421b4b5ee06dd7b66ce4d85a))

## [1.38.0](https://github.com/mathflow-bit/dockercart/compare/v1.37.4...v1.38.0) (2026-06-02)

### Features

* add category tree selector for products ([2a5c8f8](https://github.com/mathflow-bit/dockercart/commit/2a5c8f82ce7775f3c9abc0c03e3011e666d18f57))

## [1.37.4](https://github.com/mathflow-bit/dockercart/compare/v1.37.3...v1.37.4) (2026-06-02)

### Bug Fixes

* sanitize extension names in extensions list view ([ff77e21](https://github.com/mathflow-bit/dockercart/commit/ff77e218f157158e582bfb912071d6ca301dbef7))

## [1.37.3](https://github.com/mathflow-bit/dockercart/compare/v1.37.2...v1.37.3) (2026-06-02)

### Bug Fixes

* remove raw filter from custom CSS and JS fields ([531a229](https://github.com/mathflow-bit/dockercart/commit/531a2293141e52086a4f654e34407eede6b25744))

## [1.37.2](https://github.com/mathflow-bit/dockercart/compare/v1.37.1...v1.37.2) (2026-06-02)

### Bug Fixes

* render raw custom CSS and JS in theme settings ([9da6987](https://github.com/mathflow-bit/dockercart/commit/9da69874a00e024e3bf6e3e46578e82c0b8ec0ac))

## [1.37.1](https://github.com/mathflow-bit/dockercart/compare/v1.37.0...v1.37.1) (2026-06-02)

### Bug Fixes

* preserve PNG and WebP transparency when saving and cropping images ([ab9aaa7](https://github.com/mathflow-bit/dockercart/commit/ab9aaa708eeea3527781ff2c65100a0f62bec3cd))

## [1.37.0](https://github.com/mathflow-bit/dockercart/compare/v1.36.0...v1.37.0) (2026-06-02)

### Features

* add custom CSS and JavaScript fields to DockerCart theme ([c457841](https://github.com/mathflow-bit/dockercart/commit/c4578412fd05be1d7b5e7eb697a6a5865c9ed4a4))

### Bug Fixes

* add skip_webp option to image resize and enable it in favicon ([2b8b7f6](https://github.com/mathflow-bit/dockercart/commit/2b8b7f69acdb4a4aa0d7cdedc7848692c982668f))

## [1.36.0](https://github.com/mathflow-bit/dockercart/compare/v1.35.0...v1.36.0) (2026-06-01)

### Features

* add language selector to admin login and support session language ([7998098](https://github.com/mathflow-bit/dockercart/commit/7998098276ba763e4c6420f330fd63581da996bc))

## [1.35.0](https://github.com/mathflow-bit/dockercart/compare/v1.34.5...v1.35.0) (2026-06-01)

### Features

* add copy actions for catalog and blog entities ([206918e](https://github.com/mathflow-bit/dockercart/commit/206918e70a46e51934f088d3ffa5ad36a4ed97f2))

### Bug Fixes

* add multicurrency price fix events for catalog product queries ([3b0aace](https://github.com/mathflow-bit/dockercart/commit/3b0aace5c057e71111aea836ae2ab11385e86da6))
* product copy uniqueness and option handling ([29a93d5](https://github.com/mathflow-bit/dockercart/commit/29a93d560092c78344547872c0f481f8c301fa20))

## [1.34.5](https://github.com/mathflow-bit/dockercart/compare/v1.34.4...v1.34.5) (2026-05-30)

### Bug Fixes

* improve mobile layout of admin login ([d0cd777](https://github.com/mathflow-bit/dockercart/commit/d0cd7770a61ee855116bd9c3750613a8d5ceba97))

## [1.34.4](https://github.com/mathflow-bit/dockercart/compare/v1.34.3...v1.34.4) (2026-05-30)

### Bug Fixes

* add mobile filter button bar for responsive UI ([be68be1](https://github.com/mathflow-bit/dockercart/commit/be68be1d04ffeca659c3e14c5a3fb210646bc40b))

## [1.34.3](https://github.com/mathflow-bit/dockercart/compare/v1.34.2...v1.34.3) (2026-05-30)

### Bug Fixes

* filter dockercart queries by current language ([8292aa1](https://github.com/mathflow-bit/dockercart/commit/8292aa11eb7be19aa0924fcefca5876718d8c4b0))

## [1.34.2](https://github.com/mathflow-bit/dockercart/compare/v1.34.1...v1.34.2) (2026-05-30)

## [1.34.1](https://github.com/mathflow-bit/dockercart/compare/v1.34.0...v1.34.1) (2026-05-30)

### Bug Fixes

* filter active languages and skip hreflang when only one language ([1ab0fa9](https://github.com/mathflow-bit/dockercart/commit/1ab0fa9eaa7d91730e0d7f1f34ddc6853772360e))

## [1.34.0](https://github.com/mathflow-bit/dockercart/compare/v1.33.0...v1.34.0) (2026-05-30)

### Features

* add inline SEO URL generator and refine SEO URL handling ([b747d39](https://github.com/mathflow-bit/dockercart/commit/b747d39cddf4f0200778d69fcad80bcd719f06a1))

### Bug Fixes

* display inline translation errors as admin UI alerts ([2c2168a](https://github.com/mathflow-bit/dockercart/commit/2c2168aec0b631565f9c314e17eb1e621e67f6b4))

## [1.33.0](https://github.com/mathflow-bit/dockercart/compare/v1.32.0...v1.33.0) (2026-05-30)

### Features

* add preorder handling and rename localisation labels ([7b88568](https://github.com/mathflow-bit/dockercart/commit/7b88568d22138701e1609ce663bdb6a5808d2d57))
* add preorder support for products and update related UI and logic ([18eadca](https://github.com/mathflow-bit/dockercart/commit/18eadca90a5c555cff521af255dfcf958d3daa86))
* enhance dashboard periods, add month range and conditional change ([7254707](https://github.com/mathflow-bit/dockercart/commit/7254707581a1da4e7f9213bcd958deeec3927838))

### Bug Fixes

* remove default config_encryption value from DB dump ([12a6db8](https://github.com/mathflow-bit/dockercart/commit/12a6db8f39baf43807774c822dd9665ea8704d20))

## [1.32.0](https://github.com/mathflow-bit/dockercart/compare/v1.31.1...v1.32.0) (2026-05-29)

### Features

* add custom MySQL config to compose files ([ed47f3c](https://github.com/mathflow-bit/dockercart/commit/ed47f3c9d1b92037d336e68251b3fbed1c3a61a6))

## [1.31.1](https://github.com/mathflow-bit/dockercart/compare/v1.31.0...v1.31.1) (2026-05-29)

### Bug Fixes

* add DockerCart version query to admin auth CSS assets ([e88fdb6](https://github.com/mathflow-bit/dockercart/commit/e88fdb66b80deb0704da671f8f21c97f65255017))

## [1.31.0](https://github.com/mathflow-bit/dockercart/compare/v1.30.2...v1.31.0) (2026-05-29)

### Features

* add account dashboard, menu component and related UI updates ([9fdd9cb](https://github.com/mathflow-bit/dockercart/commit/9fdd9cb8a6d410c75454646869a042751e3b2496))
* add view‑full‑product link and href data attributes ([42f9cab](https://github.com/mathflow-bit/dockercart/commit/42f9cab0144e44958b968db734cc3d316ad675a8))
* full admin redesign, overhaul dashboard widgets, add DB indexes, ([834d958](https://github.com/mathflow-bit/dockercart/commit/834d95896537a39e02c6282a97bbcf29ff8b8cb4))
* improve order list UI and add datetime formatting ([4ecbb42](https://github.com/mathflow-bit/dockercart/commit/4ecbb42b3d1970fdc8f419d19cdf2d66a7c96ffd))

### Bug Fixes

* use datetime_format and clean up language strings ([d3ff619](https://github.com/mathflow-bit/dockercart/commit/d3ff6192b472bd55f688955dd5167b5bb84503ab))

## [1.30.2](https://github.com/mathflow-bit/dockercart/compare/v1.30.1...v1.30.2) (2026-05-28)

### Bug Fixes

* quickfix php error ([5ed89ed](https://github.com/mathflow-bit/dockercart/commit/5ed89eda592fc4d6210a70ac1214bd11c92f5ee5))

## [1.30.1](https://github.com/mathflow-bit/dockercart/compare/v1.30.0...v1.30.1) (2026-05-28)

### Bug Fixes

* quickfix ([935f8a3](https://github.com/mathflow-bit/dockercart/commit/935f8a38fef73c18e77637995a3b847e45a31366))

## [1.30.0](https://github.com/mathflow-bit/dockercart/compare/v1.29.3...v1.30.0) (2026-05-28)

### Features

* add background image field for categories ([ac627dd](https://github.com/mathflow-bit/dockercart/commit/ac627dd045df16bef3a66c2d417c13a7fca13343))
* add banner content position option ([106bc21](https://github.com/mathflow-bit/dockercart/commit/106bc211540b326d7e97804f1013185a26e254a8))
* add scheduled publication field to blog posts ([63ef59b](https://github.com/mathflow-bit/dockercart/commit/63ef59bb8dda6a21b1042c9d7831f25bde09ee2b))
* expose raw fields and enable inline editing in catalog lists ([8c9a974](https://github.com/mathflow-bit/dockercart/commit/8c9a97453fd6cc19dc07d004e79fb239e42772ec))
* redesign admin auth pages with custom layout and stylesheet ([f7e3e29](https://github.com/mathflow-bit/dockercart/commit/f7e3e29ff777784a7ee690b80c053ebf17d0531d))

## [1.29.3](https://github.com/mathflow-bit/dockercart/compare/v1.29.2...v1.29.3) (2026-05-27)

### Bug Fixes

* add discount percentage badge to product cards ([58090bc](https://github.com/mathflow-bit/dockercart/commit/58090bce8add9aac51d314e1f242c27411c94c04))
* expose call_for_price flag in module product arrays ([fdc460f](https://github.com/mathflow-bit/dockercart/commit/fdc460f9e46d3ef68f67167125afb02fc187cf93))
* guard latest module settings and add image fallback ([ae50510](https://github.com/mathflow-bit/dockercart/commit/ae505107f1890cee841b468e1b9bd038d3fc1b4e))
* include all descendant categories in search filters using recursive ([f3cad99](https://github.com/mathflow-bit/dockercart/commit/f3cad990285f3bdcaf45db48b673f3ce0a5f8750))
* sort filter attributes/options and respect currency decimal places ([8498543](https://github.com/mathflow-bit/dockercart/commit/849854363ca2409120f5035d1c4be2f8ddfcbc1d))

## [1.29.2](https://github.com/mathflow-bit/dockercart/compare/v1.29.1...v1.29.2) (2026-05-27)

### Bug Fixes

* add standard SEO rewrite rules to feed .htaccess generation ([41d71f5](https://github.com/mathflow-bit/dockercart/commit/41d71f5d8615f1b44ccf3a7bb1c332f65c87dbaa))
* convert product prices to default currency in dockercart filter ([e4f1b84](https://github.com/mathflow-bit/dockercart/commit/e4f1b84e94c62a82b7a982c101cd6f214a4ea857))

## [1.29.1](https://github.com/mathflow-bit/dockercart/compare/v1.29.0...v1.29.1) (2026-05-27)

### Bug Fixes

* multicurrency price conversion to filter module ([88ea4f1](https://github.com/mathflow-bit/dockercart/commit/88ea4f100149db8cd615ad6ca40ed90dcf4f0b12))
* update call‑for‑price translations and show button only for zero or ([d4ee3e0](https://github.com/mathflow-bit/dockercart/commit/d4ee3e0ccb6b626ca8ec6c83833817e26f452642))

## [1.29.0](https://github.com/mathflow-bit/dockercart/compare/v1.28.0...v1.29.0) (2026-05-27)

### Features

* add “You Save” display for discounts across UI ([4641879](https://github.com/mathflow-bit/dockercart/commit/46418796a4d57bc1b14da38f45e9a675b383f2b6))
* add auto_renew flag and auto‑renew logic for promotions ([b034b72](https://github.com/mathflow-bit/dockercart/commit/b034b724321a4b8bce30f5fd3b3f622f973a4665))
* add call‑for‑price support across admin and storefront ([5c723ba](https://github.com/mathflow-bit/dockercart/commit/5c723baf0215333b489ce9f2ad8c6e15e81ef32b))
* add currency conversion and customer‑group pricing to filter ([83276cd](https://github.com/mathflow-bit/dockercart/commit/83276cd2a0ca47aca15b51c887f8b6788dc1fc3f))
* drop popup image settings and add hybrid resize mode with ([a9ac995](https://github.com/mathflow-bit/dockercart/commit/a9ac995f97e86dc9133d0fbba83cbe04b1296d54))

### Bug Fixes

* add plural helper and integrate product count labels across ([71afbd0](https://github.com/mathflow-bit/dockercart/commit/71afbd04d44d97eab52cf3b6c0641d9cd1d29f7e))
* quickfix ([7382797](https://github.com/mathflow-bit/dockercart/commit/7382797f8cc8f6204ed4f2c37708aed8d2280b3b))
* translation ([9db86a6](https://github.com/mathflow-bit/dockercart/commit/9db86a667552f27bb5878fb53eeb2f6abadef046))
* update order date formatting to use datetime format ([dc9cb3f](https://github.com/mathflow-bit/dockercart/commit/dc9cb3f5894d6c55fa105ef55e97261761a29d30))

## [1.28.0](https://github.com/mathflow-bit/dockercart/compare/v1.27.8...v1.28.0) (2026-05-26)

### Features

* protect demo, social and test directories in file manager ([df3fb20](https://github.com/mathflow-bit/dockercart/commit/df3fb2088f4fe8e80dc05391f7d2000767467c98))
* sync .git/info/exclude with installed extensions ([03a508c](https://github.com/mathflow-bit/dockercart/commit/03a508c80541360d90da3a7193dc54480e8d72c3))

## [1.27.8](https://github.com/mathflow-bit/dockercart/compare/v1.27.7...v1.27.8) (2026-05-26)

### Bug Fixes

* add dashboard currency endpoint and cache‑aware refresh logic ([2c3bdd0](https://github.com/mathflow-bit/dockercart/commit/2c3bdd0d8b6dc853af17667590c30140b2708fff))
* prevent duplicate one‑click checkout scripts and modal injection ([61266ef](https://github.com/mathflow-bit/dockercart/commit/61266efb1cfa7fe2a98e9d3882d1115a7b5ca5f3))
* quickfix migration ([af55fea](https://github.com/mathflow-bit/dockercart/commit/af55feab74712a46b767f685dbe841379a370bc5))

## [1.27.7](https://github.com/mathflow-bit/dockercart/compare/v1.27.6...v1.27.7) (2026-05-26)

### Bug Fixes

* add conditional full‑width layout to information page ([9a2b041](https://github.com/mathflow-bit/dockercart/commit/9a2b04190bd631506c19168d49740eb6a0fb7a39))

## [1.27.6](https://github.com/mathflow-bit/dockercart/compare/v1.27.5...v1.27.6) (2026-05-26)

### Bug Fixes

* add multilingual section title and subtitle with backward ([412ac9a](https://github.com/mathflow-bit/dockercart/commit/412ac9ae6db07168d3e6af7fb6b2dc9db2d0711c))

## [1.27.5](https://github.com/mathflow-bit/dockercart/compare/v1.27.4...v1.27.5) (2026-05-26)

### Bug Fixes

* scope banner module CSS to instance ID to prevent global style ([758d53a](https://github.com/mathflow-bit/dockercart/commit/758d53abd8cb88e3871c7e32e94ae3c002487ea6))

## [1.27.4](https://github.com/mathflow-bit/dockercart/compare/v1.27.3...v1.27.4) (2026-05-26)

### Bug Fixes

* banner full-width layout CSS ([2c87942](https://github.com/mathflow-bit/dockercart/commit/2c879429e21457a137835ad64a244429e5ba56e8))

## [1.27.3](https://github.com/mathflow-bit/dockercart/compare/v1.27.2...v1.27.3) (2026-05-26)

### Bug Fixes

* banner width handling in theme ([66a4b98](https://github.com/mathflow-bit/dockercart/commit/66a4b98db25ed02afd4d1769e1ed15a65a2a7967))

## [1.27.2](https://github.com/mathflow-bit/dockercart/compare/v1.27.1...v1.27.2) (2026-05-26)

### Bug Fixes

* add full‑width option to banner module ([859fc8a](https://github.com/mathflow-bit/dockercart/commit/859fc8a8e0031df9aca0a00e59d2abc50f0ea90a))

## [1.27.1](https://github.com/mathflow-bit/dockercart/compare/v1.27.0...v1.27.1) (2026-05-26)

### Bug Fixes

* enhance banner video support and preview UI ([dc78a8d](https://github.com/mathflow-bit/dockercart/commit/dc78a8d45b987ab74b490933dfc626cf6fbc379a))

## [1.27.0](https://github.com/mathflow-bit/dockercart/compare/v1.26.0...v1.27.0) (2026-05-25)

### Features

* add section title and subtitle to shop features module ([af9ebc8](https://github.com/mathflow-bit/dockercart/commit/af9ebc870e3cf0f6e0a4b0397d13e7b0b78d1123))

### Bug Fixes

* enable file manager to show images and videos ([e0a1e17](https://github.com/mathflow-bit/dockercart/commit/e0a1e17d5fe2dceebf8d7cfa4fd0e934dba0c573))

## [1.26.0](https://github.com/mathflow-bit/dockercart/compare/v1.25.1...v1.26.0) (2026-05-25)

### Features

* add video support to file manager and banner ([babd7ab](https://github.com/mathflow-bit/dockercart/commit/babd7ab6762f9568a39dc8584b77a78e0cc4f762))
* expand Lucide icon picker options, add modal UI, and fix Russian ([70e91bb](https://github.com/mathflow-bit/dockercart/commit/70e91bbe17d8c0e64e1366b23ffe1e409533f451))

### Bug Fixes

* banner form CSS selector for image block ([18c01ff](https://github.com/mathflow-bit/dockercart/commit/18c01ff769f91ff473db136e3feb56c2174ca227))

## [1.25.1](https://github.com/mathflow-bit/dockercart/compare/v1.25.0...v1.25.1) (2026-05-25)

### Bug Fixes

* configure banner height ([70062b7](https://github.com/mathflow-bit/dockercart/commit/70062b7baf5b4443161c1254411f1779e36093e6))

## [1.25.0](https://github.com/mathflow-bit/dockercart/compare/v1.24.0...v1.25.0) (2026-05-25)

### Features

* add banner layout option to banner module ([c34c064](https://github.com/mathflow-bit/dockercart/commit/c34c06432d9144fc8e107298c79a3a03cd7e7aa7))
* add image optimisation on upload and config option ([2a2588e](https://github.com/mathflow-bit/dockercart/commit/2a2588ef2d0e97e8b71f2006e41744d5204efac5))

## [1.24.0](https://github.com/mathflow-bit/dockercart/compare/v1.23.0...v1.24.0) (2026-05-25)

### Features

* add video background support to banners ([12522a0](https://github.com/mathflow-bit/dockercart/commit/12522a0e1738a9bae0e81d1c6cfc13d123c1310a))
* replace header and footer link settings with multilingual JSON ([6ef436e](https://github.com/mathflow-bit/dockercart/commit/6ef436e091b9e8f18597aec1a95779a9b07e4b75))

## [1.23.0](https://github.com/mathflow-bit/dockercart/compare/v1.22.0...v1.23.0) (2026-05-23)

### Features

* add configurable header/footer links and UI enhancements ([283aad3](https://github.com/mathflow-bit/dockercart/commit/283aad3a5a409703a4500cea7ed2eda9edb96fc3))

### Bug Fixes

* update init.sql seed data and schema adjustments ([e87c0dd](https://github.com/mathflow-bit/dockercart/commit/e87c0ddc305d0e8b75f988540c07715f5fb72c19))

## [1.22.0](https://github.com/mathflow-bit/dockercart/compare/v1.21.3...v1.22.0) (2026-05-22)

### Features

* add Category Tree module with admin UI and front‑end display ([fff91ac](https://github.com/mathflow-bit/dockercart/commit/fff91ac5021fa043bf3c0f3b0198312d5bc09ea1))
* add configurable messenger icons and FAB widget ([49f2d88](https://github.com/mathflow-bit/dockercart/commit/49f2d886250f6e20073928adb76721fc0e15b1f0))
* add full‑width flag for information pages ([06ddbeb](https://github.com/mathflow-bit/dockercart/commit/06ddbeba4fbf80741bc4390304bd95fc72154719))
* add scroll-to-top button with animation and responsive styling ([413b621](https://github.com/mathflow-bit/dockercart/commit/413b621d6f99ac67456c4d8fb8ec173415be2e00))
* add selectable categories to Category module ([3982afd](https://github.com/mathflow-bit/dockercart/commit/3982afd55e12adca5cff835b99776ff424b2e87d))

### Bug Fixes

* add mobile categories accordion and enable scrolling in header menu ([766ae7d](https://github.com/mathflow-bit/dockercart/commit/766ae7d15bd327bf708287d325eec71c830646d6))
* adjust product page vertical padding ([6d28079](https://github.com/mathflow-bit/dockercart/commit/6d2807940031ed2b633b0a2c95c52fb752910497))
* cache get to return false when key is missing ([2b5678e](https://github.com/mathflow-bit/dockercart/commit/2b5678e825c8a743f58822f1c4f9dd2fe5abf53d))
* disable messenger FAB by default and fix status ([2aa51b2](https://github.com/mathflow-bit/dockercart/commit/2aa51b2e69b613afcd46d3eae0dbe50c4f68f8d8))
* display out‑of‑stock state for product option values ([0b6f6e8](https://github.com/mathflow-bit/dockercart/commit/0b6f6e8d7ab6316f5810f6f126064e2b295f9dbf))
* improve product price layout and responsiveness in product template ([58c48ad](https://github.com/mathflow-bit/dockercart/commit/58c48adffcba8c83c02d3f203809ff7eb58920ec))
* shorten wishlist and compare button labels and make product buttons ([1245e28](https://github.com/mathflow-bit/dockercart/commit/1245e2816317919ba92660c345e89a0bb7855ac2))
* update product bundle template for responsive layout and button ([42a2132](https://github.com/mathflow-bit/dockercart/commit/42a213294d9f2f1c1dd1392f7f91ceac7aa803e7))

## [1.21.3](https://github.com/mathflow-bit/dockercart/compare/v1.21.2...v1.21.3) (2026-05-21)

### Bug Fixes

* clean up stale YML import mappings when product missing ([fb681d8](https://github.com/mathflow-bit/dockercart/commit/fb681d8a01405579758cb8902143d65094096b64))

## [1.21.2](https://github.com/mathflow-bit/dockercart/compare/v1.21.1...v1.21.2) (2026-05-21)

### Bug Fixes

* missing endif in product search template ([0137207](https://github.com/mathflow-bit/dockercart/commit/013720754ed4c9a719ada24ca2c1189aee318b36))

## [1.21.1](https://github.com/mathflow-bit/dockercart/compare/v1.21.0...v1.21.1) (2026-05-21)

### Bug Fixes

* render FAQ answers with line breaks using nl2br ([dd70e49](https://github.com/mathflow-bit/dockercart/commit/dd70e492acbe4f6a7916b22f79e378347180da8d))

## [1.21.0](https://github.com/mathflow-bit/dockercart/compare/v1.20.1...v1.21.0) (2026-05-21)

### Features

* add FAQ caching and cache invalidation ([cd67f05](https://github.com/mathflow-bit/dockercart/commit/cd67f05f74506384a2f14d6b7294fd67fafaa3ef))

## [1.20.1](https://github.com/mathflow-bit/dockercart/compare/v1.20.0...v1.20.1) (2026-05-21)

### Bug Fixes

* enable media plugin in Tinymce ([57a5b69](https://github.com/mathflow-bit/dockercart/commit/57a5b69fe0e95df089042997bc89f74f86e467df))

## [1.20.0](https://github.com/mathflow-bit/dockercart/compare/v1.19.0...v1.20.0) (2026-05-21)

### Features

* add Redis cache support and configuration ([ce3bf39](https://github.com/mathflow-bit/dockercart/commit/ce3bf395d3668cbc43387e6678d002b7a7bb8e8b))

## [1.19.0](https://github.com/mathflow-bit/dockercart/compare/v1.18.1...v1.19.0) (2026-05-21)

### Features

* add product bundle feature with admin UI, DB schema, and cart ([b01b433](https://github.com/mathflow-bit/dockercart/commit/b01b4330356f9768d75deee0534fb15f498cb1aa))

### Bug Fixes

* allow overflow in product form gift tab table responsive div ([ea0dcbb](https://github.com/mathflow-bit/dockercart/commit/ea0dcbb300665094e12111ed243b14d20f808de5))
* improve one‑click checkout layout and product button flex styling ([577e149](https://github.com/mathflow-bit/dockercart/commit/577e149806a0a67da198ee2ecc8df1c843600c71))
* initialize bundles array in product controller ([0ed5269](https://github.com/mathflow-bit/dockercart/commit/0ed5269fef15062e987700c8403c02ed88559eff))
* tidy whitespace and change button margin class to mt-1 ([54085c9](https://github.com/mathflow-bit/dockercart/commit/54085c9da74cbd9181863494c2a3c8fc79290480))
* Ukrainian one‑click text, global phone mask ([7be8d36](https://github.com/mathflow-bit/dockercart/commit/7be8d369405e153f359e32619715f579016a61e8))

## [1.18.1](https://github.com/mathflow-bit/dockercart/compare/v1.18.0...v1.18.1) (2026-05-20)

### Bug Fixes

* rename one‑click button variable, add versioned asset URLs, and ([df90177](https://github.com/mathflow-bit/dockercart/commit/df901771b9a7fa4065897c1fba0efdad3f97424f))

## [1.18.0](https://github.com/mathflow-bit/dockercart/compare/v1.17.2...v1.18.0) (2026-05-20)

### Features

* integrate 1‑click checkout module into cart pages ([f4635d4](https://github.com/mathflow-bit/dockercart/commit/f4635d4749963bab80fb03125ee263325f44d335))

## [1.17.2](https://github.com/mathflow-bit/dockercart/compare/v1.17.1...v1.17.2) (2026-05-20)

### Bug Fixes

* persist product view mode with cookie and sync to localStorage ([eec4603](https://github.com/mathflow-bit/dockercart/commit/eec4603321e0ad5e6838ad35b37ab59fd6e0477b))

## [1.17.1](https://github.com/mathflow-bit/dockercart/compare/v1.17.0...v1.17.1) (2026-05-20)

### Bug Fixes

* view mode handling by removing redundant JS redirects and adding ([7dd056b](https://github.com/mathflow-bit/dockercart/commit/7dd056ba109bc973f0ff678a13b1f5ce539c9b57))

## [1.17.0](https://github.com/mathflow-bit/dockercart/compare/v1.16.0...v1.17.0) (2026-05-20)

### Features

* add grid/list/table view toggle with versioned assets and ([031dd15](https://github.com/mathflow-bit/dockercart/commit/031dd1500a938119a145fdb979343a73782ffb29))

## [1.16.0](https://github.com/mathflow-bit/dockercart/compare/v1.15.1...v1.16.0) (2026-05-20)

### Features

* add gift badge display to product modules ([a6df8a6](https://github.com/mathflow-bit/dockercart/commit/a6df8a60ce65a1ff0301a0e2ae68ee9829832398))
* add product gift with purchase feature ([15ed532](https://github.com/mathflow-bit/dockercart/commit/15ed532d13510fbcd0f86e8c720c6ee03791a051))
* add version query to assets cache busting ([d1fd23e](https://github.com/mathflow-bit/dockercart/commit/d1fd23e5900a5787b8e28a110e30565191cc4ad2))

### Bug Fixes

* prevent phone mask error when event key is undefined ([b169ae1](https://github.com/mathflow-bit/dockercart/commit/b169ae15e3b32f5e7946d80711eea116a6f9da4c))

## [1.15.1](https://github.com/mathflow-bit/dockercart/compare/v1.15.0...v1.15.1) (2026-05-20)

### Bug Fixes

* sort product option values by price then name ([185f13c](https://github.com/mathflow-bit/dockercart/commit/185f13c6e03d9297802690e1f987a8c4e7ef0878))

## [1.15.0](https://github.com/mathflow-bit/dockercart/compare/v1.14.1...v1.15.0) (2026-05-20)

### Features

* add fallback canonical URL generation in header ([53cd889](https://github.com/mathflow-bit/dockercart/commit/53cd889381dc5b874f4775a337ce8ad1db9700eb))
* remove controller SEO management UI and related endpoints ([64c82cb](https://github.com/mathflow-bit/dockercart/commit/64c82cbfd07e94a7a4c3048efc4c5a199c541ab5))
* use slash SEO URLs and redirect dash URLs ([2352484](https://github.com/mathflow-bit/dockercart/commit/2352484ba605ba82b4b20a0e541d166df68f5edc))

## [1.14.1](https://github.com/mathflow-bit/dockercart/compare/v1.14.0...v1.14.1) (2026-05-19)

### Bug Fixes

* align hero sections and simplify category header layout ([361adb6](https://github.com/mathflow-bit/dockercart/commit/361adb6d0c12a59c72b8f5f8d6ea5b62d10c7747))

## [1.14.0](https://github.com/mathflow-bit/dockercart/compare/v1.13.2...v1.14.0) (2026-05-19)

### Features

* manage module instances from extension list ([49c596c](https://github.com/mathflow-bit/dockercart/commit/49c596c7a3249b03057fb37b5e0387a5bb3f254d))

### Bug Fixes

* Add dc-view-all-link CSS class for widgets ([3408ee7](https://github.com/mathflow-bit/dockercart/commit/3408ee7c4a08b0b631a34140c1cf66454d600f5f))

## [1.13.2](https://github.com/mathflow-bit/dockercart/compare/v1.13.1...v1.13.2) (2026-05-19)

### Bug Fixes

* fallback phone mask when country field hidden ([93c1b28](https://github.com/mathflow-bit/dockercart/commit/93c1b28172a327a4bfc19ea5176b3242a2aa4a83))

## [1.13.1](https://github.com/mathflow-bit/dockercart/compare/v1.13.0...v1.13.1) (2026-05-18)

### Bug Fixes

* silence deprecation warnings in error handlers ([a4e3759](https://github.com/mathflow-bit/dockercart/commit/a4e375970475cab9222efaccbc81dae6a86fb083))

## [1.13.0](https://github.com/mathflow-bit/dockercart/compare/v1.12.4...v1.13.0) (2026-05-18)

### Features

* auto-contrast badge text from accent color ([ae3454d](https://github.com/mathflow-bit/dockercart/commit/ae3454d07dd0baf14b4432ac8679691d6a71f6ae))

## [1.12.4](https://github.com/mathflow-bit/dockercart/compare/v1.12.3...v1.12.4) (2026-05-18)

### Bug Fixes

* apply accent background to banner badges ([e649339](https://github.com/mathflow-bit/dockercart/commit/e649339588f65d7e0de8e9863d2b1608c2876021))

## [1.12.3](https://github.com/mathflow-bit/dockercart/compare/v1.12.2...v1.12.3) (2026-05-15)

### Bug Fixes

* tighten error logging and remove debug logs ([05ab6af](https://github.com/mathflow-bit/dockercart/commit/05ab6af0134f4887bf14c8d975687a3b4bd2545a))

## [1.12.2](https://github.com/mathflow-bit/dockercart/compare/v1.12.1...v1.12.2) (2026-05-15)

### Bug Fixes

* suppress low-severity PHP errors from the log ([406b67f](https://github.com/mathflow-bit/dockercart/commit/406b67f42f3404b319df52ef1382c7815cb4fd33))

## [1.12.1](https://github.com/mathflow-bit/dockercart/compare/v1.12.0...v1.12.1) (2026-05-12)

### Bug Fixes

* remove WeChat Pay payment extension ([a5e1ed8](https://github.com/mathflow-bit/dockercart/commit/a5e1ed8ab0fa80003728cb4f1b60c87d452031be))

## [1.12.0](https://github.com/mathflow-bit/dockercart/compare/v1.11.0...v1.12.0) (2026-05-12)

### Features

* add Beta label to NovaPost heading ([9028cb1](https://github.com/mathflow-bit/dockercart/commit/9028cb1ca6018cdd1e60fc76a8b783e523b6f2f2))
* add lock files and runtime dependency install ([b4ada96](https://github.com/mathflow-bit/dockercart/commit/b4ada96e93a8403181f97a091d0eb0ba888022b2))
* add multilingual NovaPost division support ([5423138](https://github.com/mathflow-bit/dockercart/commit/5423138b92348060f7083986b1f9cfa07d8f9a2f))
* Add NovaPost city autocomplete and delivery types ([d806e36](https://github.com/mathflow-bit/dockercart/commit/d806e362212534e3baa25b6a6ebee58e35e40649))
* add NovaPost shipping module ([b188106](https://github.com/mathflow-bit/dockercart/commit/b1881060a1e166c6a79273ed621b4acda9f7d501))
* add UAH rate and adjust price formatting ([13828f8](https://github.com/mathflow-bit/dockercart/commit/13828f8f91652590a92007b379dedebffba3be29))
* convert gallery list to card grid ([83cfe4b](https://github.com/mathflow-bit/dockercart/commit/83cfe4be78bbbbdd800a2a2a9d86b9258439fccf))
* detect .local domains as local development environment ([efd74f8](https://github.com/mathflow-bit/dockercart/commit/efd74f81d365d49801662998b473c1f9f6b7ea06))
* remove OpenCart Marketplace integration ([15c06fc](https://github.com/mathflow-bit/dockercart/commit/15c06fca7065755c11452b1b38c791ef890c9ef5))

### Bug Fixes

* add heading title to product list and form ([b62b2ef](https://github.com/mathflow-bit/dockercart/commit/b62b2ef81944b9a43c0089f91a6fe713e9bfa853))
* add phone format fallback to one-click ([edc0ee5](https://github.com/mathflow-bit/dockercart/commit/edc0ee5cacf1adce1e8ab3af54b85b552fd36b0e))

## [1.11.0](https://github.com/mathflow-bit/dockercart/compare/v1.10.0...v1.11.0) (2026-05-09)

### Features

* add country phone format and enhance product filters ([3cad56b](https://github.com/mathflow-bit/dockercart/commit/3cad56bd75bc061fb07736a0dfa0093ebfd70dca))
* add customer group pricing to option values ([7dca882](https://github.com/mathflow-bit/dockercart/commit/7dca88270470403007fa5bd59d83a71984305946))

## [1.10.0](https://github.com/mathflow-bit/dockercart/compare/v1.9.1...v1.10.0) (2026-05-09)

### Features

* add DockerCart gallery module ([ee91d33](https://github.com/mathflow-bit/dockercart/commit/ee91d335e84b533ac810f9d3b832d3fedf881717))

### Bug Fixes

* use closest() for filemanager input value ([92cfc95](https://github.com/mathflow-bit/dockercart/commit/92cfc95033800e8b7ac73760a7925ee315d05eac))

## [1.9.1](https://github.com/mathflow-bit/dockercart/compare/v1.9.0...v1.9.1) (2026-05-08)

### Bug Fixes

* quickfix migration ([9eec479](https://github.com/mathflow-bit/dockercart/commit/9eec479af566526f4363a29511f7e5aee5b48c41))

## [1.9.0](https://github.com/mathflow-bit/dockercart/compare/v1.8.0...v1.9.0) (2026-05-08)

### Features

* Add brand carousel module ([acaf974](https://github.com/mathflow-bit/dockercart/commit/acaf97432dddc47cc921ab3bc295a55e7e36f2a8))

## [1.8.0](https://github.com/mathflow-bit/dockercart/compare/v1.7.3...v1.8.0) (2026-05-07)

### Features

* add inline product image editing ([691d41b](https://github.com/mathflow-bit/dockercart/commit/691d41bd015c6c49e139f3c0f8a368658b9e6537))

## [1.7.3](https://github.com/mathflow-bit/dockercart/compare/v1.7.2...v1.7.3) (2026-05-07)

### Bug Fixes

* add debug ([d4dada2](https://github.com/mathflow-bit/dockercart/commit/d4dada29c62ec7c12ed97bf5663d7b17fd0b28aa))

## [1.7.2](https://github.com/mathflow-bit/dockercart/compare/v1.7.1...v1.7.2) (2026-05-07)

### Bug Fixes

* tune timeouts and improve YML import ([1a2680d](https://github.com/mathflow-bit/dockercart/commit/1a2680d682638196f2fa99ce741f3d44b10791b3))

## [1.7.1](https://github.com/mathflow-bit/dockercart/compare/v1.7.0...v1.7.1) (2026-05-07)

### Bug Fixes

* retry YML fetch, fix UA text typo ([1ee80cc](https://github.com/mathflow-bit/dockercart/commit/1ee80cc28483045df1047ac9cee9d831919f95cd))

## [1.7.0](https://github.com/mathflow-bit/dockercart/compare/v1.6.1...v1.7.0) (2026-05-07)

### Features

* add currency tag to CG price mapping ([9050a35](https://github.com/mathflow-bit/dockercart/commit/9050a359763f859b967034574cfa38ca3ac94823))

## [1.6.1](https://github.com/mathflow-bit/dockercart/compare/v1.6.0...v1.6.1) (2026-05-07)

### Bug Fixes

* Add main price tag to YML import profile ([6a5c7e4](https://github.com/mathflow-bit/dockercart/commit/6a5c7e4611600db7420387a56979f797a187541d))

## [1.6.0](https://github.com/mathflow-bit/dockercart/compare/v1.5.0...v1.6.0) (2026-05-07)

### Features

* add customer group price mapping to YML import ([ac5f56d](https://github.com/mathflow-bit/dockercart/commit/ac5f56d27db857162e19eb61e36faff435d422a2))
* add per-product customer group prices ([f2a65ac](https://github.com/mathflow-bit/dockercart/commit/f2a65ac748823dcec9c1f0822502c7c85207f93a))

## [1.5.0](https://github.com/mathflow-bit/dockercart/compare/v1.4.12...v1.5.0) (2026-05-06)

### Features

* handle duplicate SEO keywords for categories ([7064ce9](https://github.com/mathflow-bit/dockercart/commit/7064ce97c50aded200253d7fc71c094dc42a7e3d))

### Bug Fixes

* scope SEO URL duplicate check to current language ([b0e776b](https://github.com/mathflow-bit/dockercart/commit/b0e776bd552313c3ddf7e619ac7d059a59f07ca9))

## [1.4.12](https://github.com/mathflow-bit/dockercart/compare/v1.4.11...v1.4.12) (2026-05-05)

### Bug Fixes

* add redirect creation in Journal blog migration ([1561e3b](https://github.com/mathflow-bit/dockercart/commit/1561e3bea1a2fff1b5e734e738545ded1d9ec87a))

## [1.4.11](https://github.com/mathflow-bit/dockercart/compare/v1.4.10...v1.4.11) (2026-05-05)

### Bug Fixes

* group articles by alternate links ([12209a0](https://github.com/mathflow-bit/dockercart/commit/12209a02bb09d86c8399c5aa87e53d13a7197e73))

## [1.4.10](https://github.com/mathflow-bit/dockercart/compare/v1.4.9...v1.4.10) (2026-05-05)

### Bug Fixes

* Scope SEO URL checks by language ([6906f1e](https://github.com/mathflow-bit/dockercart/commit/6906f1eec758a51614c28eed049d52b1205656c6))

## [1.4.9](https://github.com/mathflow-bit/dockercart/compare/v1.4.8...v1.4.9) (2026-05-05)

### Bug Fixes

* preserve blog category SEO URLs during migration ([197295c](https://github.com/mathflow-bit/dockercart/commit/197295c5330008aa2f4e3bf434b926fa9d7527c1))
* remove trailing dots from blog cache keys ([80efd91](https://github.com/mathflow-bit/dockercart/commit/80efd919d14bd03fd1a43a1ca5d70cfb36d0ffd6))

## [1.4.8](https://github.com/mathflow-bit/dockercart/compare/v1.4.7...v1.4.8) (2026-05-05)

### Bug Fixes

* aggregate categories across language versions ([7265307](https://github.com/mathflow-bit/dockercart/commit/72653077727d8337c3c2105d93626d4e1c2f5a56))

## [1.4.7](https://github.com/mathflow-bit/dockercart/compare/v1.4.6...v1.4.7) (2026-05-05)

### Bug Fixes

* group articles by hreflang alternate links ([669e726](https://github.com/mathflow-bit/dockercart/commit/669e726310bdb7a8637e1802727a81bc6e9fc3a4))

## [1.4.6](https://github.com/mathflow-bit/dockercart/compare/v1.4.5...v1.4.6) (2026-05-05)

### Bug Fixes

* cascade blog cache invalidation across entities ([c175cc0](https://github.com/mathflow-bit/dockercart/commit/c175cc08078d1f2d0b357aff80bd300d5ca4cb72))

## [1.4.5](https://github.com/mathflow-bit/dockercart/compare/v1.4.4...v1.4.5) (2026-05-05)

### Bug Fixes

* add pagination and sorting to blog admin lists ([286859a](https://github.com/mathflow-bit/dockercart/commit/286859a49392ef43db1ff933e9d67e1259d4b488))

## [1.4.4](https://github.com/mathflow-bit/dockercart/compare/v1.4.3...v1.4.4) (2026-05-05)

## [1.4.3](https://github.com/mathflow-bit/dockercart/compare/v1.4.2...v1.4.3) (2026-05-05)

### Bug Fixes

* prevent appending port 80/443 behind proxy ([2525c15](https://github.com/mathflow-bit/dockercart/commit/2525c1512a3cae293e60f18fb8650a637962c887))

## [1.4.2](https://github.com/mathflow-bit/dockercart/compare/v1.4.1...v1.4.2) (2026-05-05)

## [1.4.1](https://github.com/mathflow-bit/dockercart/compare/v1.4.0...v1.4.1) (2026-05-04)

## [1.4.0](https://github.com/mathflow-bit/dockercart/compare/v1.3.3...v1.4.0) (2026-05-04)

### Features

* add Journal blog migration tool ([803bbe8](https://github.com/mathflow-bit/dockercart/commit/803bbe8e498a95ba7bc2a929b354b223670ef85e))

## [1.3.3](https://github.com/mathflow-bit/dockercart/compare/v1.3.2...v1.3.3) (2026-05-04)

## [1.3.2](https://github.com/mathflow-bit/dockercart/compare/v1.3.1...v1.3.2) (2026-05-03)

### Bug Fixes

* increase nginx file descriptor limits ([c4120eb](https://github.com/mathflow-bit/dockercart/commit/c4120eb4f8b6a005d9a657c4fe773e7dcee1a0d7))

## [1.3.1](https://github.com/mathflow-bit/dockercart/compare/v1.3.0...v1.3.1) (2026-05-03)

### Bug Fixes

* remove duplicate address fields from checkout form ([7ac0c4d](https://github.com/mathflow-bit/dockercart/commit/7ac0c4da42a12e026c58e92909674443bacc3142))

## [1.3.0](https://github.com/mathflow-bit/dockercart/compare/v1.2.0...v1.3.0) (2026-05-03)

### Features

* Add address field reordering based on country format ([6d60855](https://github.com/mathflow-bit/dockercart/commit/6d6085512152814609c9636d4807da17a5bbdced))
* add default country and zone settings to checkout module ([5db5493](https://github.com/mathflow-bit/dockercart/commit/5db5493ab6a00dbedb5ed100f418fe1ae91b6b6e))
* add default country/zone settings to checkout ([472749a](https://github.com/mathflow-bit/dockercart/commit/472749a2b74cbc7587572a90213ebea033049942))
* add test customer Mykyta to init.sql ([9329e1e](https://github.com/mathflow-bit/dockercart/commit/9329e1e857d2b0c78533e47c866a4137bb9098b4))
* make extension cards clickable to edit ([679915e](https://github.com/mathflow-bit/dockercart/commit/679915e0b423a295fd5b52174043678e47828224))

### Bug Fixes

* double slash in language-prefixed SEO redirect URLs ([35b0adf](https://github.com/mathflow-bit/dockercart/commit/35b0adfb2e0069fa209117141a84da4ce9d10320))
* persist extension type filter across page reloads ([fa62318](https://github.com/mathflow-bit/dockercart/commit/fa62318c59cbfece8db32d227aa0f16e73022ffc))
* preserve non-standard port in SEO URL redirects ([1f79fd4](https://github.com/mathflow-bit/dockercart/commit/1f79fd4f044d39b44a8a68270ba495bdc75c1b92))
* preserve non-standard port in SEO URL redirects ([5bb73a5](https://github.com/mathflow-bit/dockercart/commit/5bb73a58af2a2c149fa34221c28f5065a531dad8))
* preserve port in generated URLs ([2358453](https://github.com/mathflow-bit/dockercart/commit/23584539db4a40a2cdd7552192b5e415d29ac73f))
* selinux resolve problems with rights ([3d7508d](https://github.com/mathflow-bit/dockercart/commit/3d7508d30e7a458a3da7dff80d9854b5189bc64d))
* toggle grid row visibility and handle new address defaults in ([baf669f](https://github.com/mathflow-bit/dockercart/commit/baf669f30006afa1f69e9011abf3ebb0ca6e519d))

## [1.2.0](https://github.com/mathflow-bit/dockercart/compare/v1.1.1...v1.2.0) (2026-04-27)

### Features

* add viewed products module ([71784e2](https://github.com/mathflow-bit/dockercart/commit/71784e2bec13f95f08b470bb14d85cfe2f4c51cb))

## [1.1.1](https://github.com/mathflow-bit/dockercart/compare/v1.1.0...v1.1.1) (2026-04-27)

## [1.1.0](https://github.com/mathflow-bit/dockercart/compare/v1.0.15...v1.1.0) (2026-04-27)

### Features

* add multiple of quantity for the products ([3a7ce89](https://github.com/mathflow-bit/dockercart/commit/3a7ce891494697896f56f79aebe09b5193fe859b))

## [1.0.15](https://github.com/mathflow-bit/dockercart/compare/v1.0.14...v1.0.15) (2026-04-26)

### Bug Fixes

* update.sh ([fe8c7d4](https://github.com/mathflow-bit/dockercart/commit/fe8c7d4abe32fe2eff2197ae628e78c2ee6aaacd))

## [1.0.14](https://github.com/mathflow-bit/dockercart/compare/v1.0.13...v1.0.14) (2026-04-26)

### Bug Fixes

* bug with version in docker container inodes ([4e8ac3a](https://github.com/mathflow-bit/dockercart/commit/4e8ac3a752026547f1c8f2ecfd0437fc7eb082dc))

## [1.0.13](https://github.com/mathflow-bit/dockercart/compare/v1.0.12...v1.0.13) (2026-04-26)

## [1.0.12](https://github.com/mathflow-bit/dockercart/compare/v1.0.11...v1.0.12) (2026-04-26)

## [1.0.11](https://github.com/mathflow-bit/dockercart/compare/v1.0.10...v1.0.11) (2026-04-26)

## [1.0.10](https://github.com/mathflow-bit/dockercart/compare/v1.0.9...v1.0.10) (2026-04-26)

### Bug Fixes

* le ([2834ed5](https://github.com/mathflow-bit/dockercart/commit/2834ed55ae306cb997ea9595f703cb76c8092222))

## [1.0.9](https://github.com/mathflow-bit/dockercart/compare/v1.0.8...v1.0.9) (2026-04-26)

### Bug Fixes

* le fix ([93c4255](https://github.com/mathflow-bit/dockercart/commit/93c425517c8fb3d40c81e3808c287384ec54d0ee))

## [1.0.8](https://github.com/mathflow-bit/dockercart/compare/v1.0.7...v1.0.8) (2026-04-26)

### Bug Fixes

* lets encrypt renewal limits ([ac80e9a](https://github.com/mathflow-bit/dockercart/commit/ac80e9ac1935966e2a06240935d52ca0fdfb0ffc))

## [1.0.7](https://github.com/mathflow-bit/dockercart/compare/v1.0.6...v1.0.7) (2026-04-26)

### Bug Fixes

* version volumes ([4863d43](https://github.com/mathflow-bit/dockercart/commit/4863d43f56f214d0927d39ff58ae60a9c3e10d7a))

## [1.0.6](https://github.com/mathflow-bit/dockercart/compare/v1.0.5...v1.0.6) (2026-04-26)

### Bug Fixes

* yml import switch to http 1.1 ([ac4b53c](https://github.com/mathflow-bit/dockercart/commit/ac4b53c90280033682505599de08771c225e9b00))

## [1.0.5](https://github.com/mathflow-bit/dockercart/compare/v1.0.4...v1.0.5) (2026-04-26)

### Bug Fixes

* fix certbot autorestart container in standalone mode ([19f5684](https://github.com/mathflow-bit/dockercart/commit/19f5684e01fa6801983de5cf234bdffdeefc5562))

## [1.0.4](https://github.com/mathflow-bit/dockercart/compare/v1.0.3...v1.0.4) (2026-04-26)

### Bug Fixes

* add redirect from non-seo url to url with alias ([695f677](https://github.com/mathflow-bit/dockercart/commit/695f677d4cb8758412ab26dfd5ba5e00795f666a))

## [1.0.3](https://github.com/mathflow-bit/dockercart/compare/v1.0.2...v1.0.3) (2026-04-26)

## [1.0.2](https://github.com/mathflow-bit/dockercart/compare/v1.0.1...v1.0.2) (2026-04-26)

## [1.0.1](https://github.com/mathflow-bit/dockercart/compare/v1.0.0...v1.0.1) (2026-04-26)

### Bug Fixes

* Lint.yml php version leave only 8.4 ([e4a0409](https://github.com/mathflow-bit/dockercart/commit/e4a0409bcf4e80ec61d6eba7f86c56576836db65))

## 1.0.0 (2026-04-26)

### Bug Fixes

* correct vsftpd entrypoint script path (/usr/sbin/run-vsftpd.sh) ([cdeb52a](https://github.com/mathflow-bit/dockercart/commit/cdeb52a4ddb949759dd571248a0a1524d2449959))
* restore ftp service in docker-compose ([bad8c9c](https://github.com/mathflow-bit/dockercart/commit/bad8c9cd898300c8f8f56ece7ccc4a659c333c06))
* restore ftp service in docker-compose ([563b645](https://github.com/mathflow-bit/dockercart/commit/563b6459b05fc6030cf67c8ed3118202fa250389))

# Changelog

All notable changes to this project will be documented in this file.

DockerCart release automation is managed by `semantic-release`.
