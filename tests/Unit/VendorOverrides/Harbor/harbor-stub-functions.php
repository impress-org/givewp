<?php

declare(strict_types=1);

use Give\Tests\Unit\VendorOverrides\Harbor\HarborStubs;

/**
 * Global Harbor function stubs for tests. Required eagerly from
 * tests/bootstrap.php so these declarations win Harbor's function_exists guard
 * in vendor-prefixed/stellarwp/harbor/src/Harbor/global-functions.php.
 *
 * Per-test return values are controlled via HarborStubs.
 */

/**
 * @since 4.19.1.1 also true for the slugs in HarborStubs::$activeProducts
 */
function lw_harbor_is_product_license_active(string $product): bool
{
    return HarborStubs::$productActive || in_array($product, HarborStubs::$activeProducts, true);
}

/**
 * @since 4.21.1 counts its calls in HarborStubs::$featureChecks
 */
function lw_harbor_is_feature_available(string $slug): bool
{
    HarborStubs::$featureChecks++;

    return in_array($slug, HarborStubs::$availableFeatures, true);
}
