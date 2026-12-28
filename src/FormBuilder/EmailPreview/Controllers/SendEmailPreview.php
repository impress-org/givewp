<?php

namespace Give\FormBuilder\EmailPreview\Controllers;

use Give\FormBuilder\EmailPreview\Actions\BuildEmailPreview;
use Give\Framework\Permissions\Facades\UserPermissions;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Send email preview.
 *
 * @since 3.0.0
 */
class SendEmailPreview
{
    /**
     * @since 4.21.1.1 Limit the recipient to the current user's address unless they can manage settings, and send from the site's sender.
     * @since 3.0.0
     *
     * @param WP_REST_Request $request
     *
     * @return WP_REST_Response
     */
    public function __invoke(WP_REST_Request $request): WP_REST_Response
    {
        $recipient = $this->getRecipient((string)$request->get_param('email_address'));

        if (null === $recipient) {
            return new WP_REST_Response(
                [
                    'code' => 'givewp_email_preview_recipient_not_allowed',
                    'message' => __('You can only send a test email to the email address on your account.', 'give'),
                ],
                403
            );
        }

        $subject = $request->get_param('email_subject');
        $message = give(BuildEmailPreview::class)->__invoke($request);

        $sent = wp_mail($recipient, $subject, $message, $this->getHeaders());

        ob_clean();

        return new WP_REST_Response($sent, 200);
    }

    /**
     * Users who can manage settings may send to any address. Everyone else may only send to their own.
     *
     * @since 4.21.1.1
     *
     * @return string|null The address to send to, or null when the current user may not send to the requested one.
     */
    protected function getRecipient(string $requestedAddress): ?string
    {
        if (UserPermissions::settings()->canManage()) {
            return $requestedAddress;
        }

        $ownAddress = (string)wp_get_current_user()->user_email;

        if ('' === $ownAddress || 0 !== strcasecmp($ownAddress, $requestedAddress)) {
            return null;
        }

        return $ownAddress;
    }

    /**
     * @since 4.21.1.1
     */
    protected function getHeaders(): string
    {
        $fromName = Give()->emails->get_from_name();
        $fromAddress = Give()->emails->get_from_address();

        return "From: {$fromName} <{$fromAddress}>\r\n" .
               'Content-Type: text/html; charset=UTF-8' . "\r\n";
    }
}
