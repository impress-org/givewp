<?php

use Give\Campaigns\Models\Campaign;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @since 4.21.1.1 Look up the campaign by integer ID, and pass that ID on.
 * @since 4.19.1 Replace short echo tags with escaped echo.
 *
 * @var array    $attributes
 * @var Campaign $campaign
 */

if (
    ! isset($attributes['campaignId'])
    || ! Campaign::find((int) $attributes['campaignId'])
) {
    return;
}

$attributes['campaignId'] = (int) $attributes['campaignId'];

?>
<div data-givewp-campaign-block data-attributes="<?php echo esc_attr(json_encode($attributes)); ?>"></div>
