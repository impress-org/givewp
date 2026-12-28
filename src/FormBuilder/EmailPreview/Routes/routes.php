<?php

use Give\FormBuilder\EmailPreview\Controllers\SendEmailPreview;
use Give\FormBuilder\EmailPreview\Controllers\ShowEmailPreview;
use Give\Framework\Permissions\Facades\UserPermissions;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The previews show sample data or the current user's own data. Email tag callbacks, in GiveWP and its add-ons,
 * read these URL arguments to choose whose data to fill in, so the preview routes do not accept them.
 *
 * @since 4.21.1.1
 */
$giveCanPreviewEmail = static function (): bool {
    $recordArguments = ['preview_id', 'user_id', 'new_fundraiser_joined_user_id'];

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks which arguments the URL names.
    return UserPermissions::donationForms()->canEdit() && !array_intersect_key($_GET, array_flip($recordArguments));
};

return [

    /*
    |--------------------------------------------------------------------------
    | Show the HTML of the email preview
    |--------------------------------------------------------------------------
    |
    */

    'show' => [
        'methods' => WP_REST_Server::CREATABLE,
        'callback' => [give(ShowEmailPreview::class), '__invoke'],
        'permission_callback' => $giveCanPreviewEmail,
        'args' => [
            'email_type' => [
                'required' => true,
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'form_id' => [
                'required' => true,
                'type' => 'string',
                'sanitize_callback' => 'absint',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Send the email preview to a specified address
    |--------------------------------------------------------------------------
    |
    */

    'send' => [
        'methods' => WP_REST_Server::CREATABLE,
        'callback' => [give(SendEmailPreview::class), '__invoke'],
        'permission_callback' => $giveCanPreviewEmail,
        'args' => [
            'email_type' => [
                'required' => true,
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'email_address' => [
                'required' => true,
                'type' => 'string',
                'sanitize_callback' => 'sanitize_email',
            ],
        ],
    ],
];
