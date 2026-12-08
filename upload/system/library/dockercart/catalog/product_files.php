<?php
/**
 * Where the product file attachment payloads live on disk.
 *
 * `ModelCatalogProductFile` exists twice - the admin writer
 * (`admin/model/catalog/product_file.php`) and the storefront reader
 * (`catalog/model/catalog/product_file.php`) - and the reader has no
 * `STORAGE_DIR` at all. PHPStan sees two declarations of that class name and
 * resolves it through whichever one it registered last, so a reference like
 * `ModelCatalogProductFile::STORAGE_DIR` blows up with
 * `classConstant.notFound` depending on the scan order.
 *
 * The directory therefore lives here: one namespaced class, one literal. The
 * admin model keeps `STORAGE_DIR` as an alias for its existing callers, the
 * storefront download controller and the recycle bin read it from here.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class ProductFiles {
	/** Payload directory, relative to DIR_STORAGE (outside the webroot). */
	public const STORAGE_DIR = 'documents/product/';
}
