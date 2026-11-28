<?php

namespace Give\PaymentGateways\PayPalCommerce\Repositories;

use Give\Framework\Exceptions\Primitives\Exception;
use Give\Log\Log;
use Give\PaymentGateways\PayPalCommerce\DataTransferObjects\PayPalWebhookHeaders;
use Give\PaymentGateways\PayPalCommerce\Models\WebhookConfig;
use Give\PaymentGateways\PayPalCommerce\PayPalCheckoutSdk\Requests\CreateWebhook;
use Give\PaymentGateways\PayPalCommerce\PayPalCheckoutSdk\Requests\DeleteWebhook;
use Give\PaymentGateways\PayPalCommerce\PayPalCheckoutSdk\Requests\UpdateWebhook;
use Give\PaymentGateways\PayPalCommerce\PayPalCheckoutSdk\Requests\VerifyWebhookSignature;
use Give\PaymentGateways\PayPalCommerce\PayPalClient;
use Give\PaymentGateways\PayPalCommerce\Repositories\Traits\HasMode;
use Give\PaymentGateways\PayPalCommerce\Utils;
use Give\PaymentGateways\PayPalCommerce\Webhooks\WebhookRegister;
use Give\Route\PayPalWebhooks as WebhooksRoute;
use PayPalCheckoutSdk\Core\PayPalHttpClient;
use PayPalHttp\HttpException;

class Webhooks
{
    use HasMode;

    /**
     * @since 2.9.0
     *
     * @var WebhooksRoute
     */
    private $webhookRoute;

    /**
     * @var WebhookRegister
     */
    private $webhooksRegister;

    /**
     * @var PayPalClient
     */
    private $payPalClient;

    /**
     * Webhooks constructor.
     *
     * @since 2.9.0
     *
     * @param WebhooksRoute   $webhookRoute
     * @param PayPalClient    $payPalClient
     * @param WebhookRegister $webhooksRegister
     */
    public function __construct(
        WebhooksRoute $webhookRoute,
        PayPalClient $payPalClient,
        WebhookRegister $webhooksRegister
    ) {
        $this->webhookRoute = $webhookRoute;
        $this->payPalClient = $payPalClient;
        $this->webhooksRegister = $webhooksRegister;
    }

    /**
     * Verifies with PayPal that the given event is securely from PayPal and not some sneaking sneaker
     *
     * @see https://developer.paypal.com/docs/api/webhooks/v1/#verify-webhook-signature
     *
     * @since TBD Also accept events of earlier webhooks, which serve subscriptions made before a reconnect.
     * @since 2.32.0 Use PayPal client for rest api calls.
     * @since 2.9.0
     *
     * @param object               $event The event to verify
     * @param PayPalWebhookHeaders $payPalHeaders The PayPal headers from the request
     *
     * @return bool
     * @throws \PayPalHttp\IOException When PayPal cannot be asked, so that the event is retried.
     */
    public function verifyEventSignature($event, $payPalHeaders)
    {
        if (! Utils::isPayPalUrl((string)$payPalHeaders->certUrl)) {
            return false;
        }

        $httpClient = $this->payPalClient->getHttpClient();
        $results = [];

        foreach ($this->getVerificationWebhookIds() as $webhookId) {
            $request = $this->verificationRequest($webhookId, $event, $payPalHeaders);
            $results[$webhookId] = $this->getVerificationStatus($httpClient, $request);

            if ($results[$webhookId] === 'SUCCESS') {
                $this->previous()->recordEvent($webhookId);

                return true;
            }
        }

        Log::http(
            'Webhook signature failure response',
            [
                'category' => 'PayPal Commerce Webhook',
                'event id' => $event->id ?? null,
                'event type' => $event->event_type ?? null,
                'results' => $results,
            ]
        );

        return false;
    }

    /**
     * The current webhook first, so the usual event costs one API call.
     *
     * @since TBD
     *
     * @return string[]
     */
    private function getVerificationWebhookIds(): array
    {
        $current = $this->getWebhookConfig();

        /**
         * Earlier PayPal webhook IDs to accept events from, for sites that reconnected before Give
         * remembered them. Only add IDs of webhooks you control: their events are trusted.
         *
         * @since TBD
         *
         * @param string[] $webhookIds Remembered IDs, newest first.
         * @param string   $mode       'live' or 'sandbox'.
         */
        $previous = (array)apply_filters(
            'give_paypal_commerce_previous_webhook_ids',
            $this->previous()->ids(),
            $this->mode
        );

        $ids = array_filter(
            array_merge($current ? [$current->id] : [], $previous),
            static function ($id) {
                return is_string($id) && $id !== '';
            }
        );

        return array_values(array_unique($ids));
    }

    /**
     * @since TBD
     */
    private function verificationRequest(
        string $webhookId,
        $event,
        PayPalWebhookHeaders $payPalHeaders
    ): VerifyWebhookSignature {
        return new VerifyWebhookSignature([
            'transmission_id' => $payPalHeaders->transmissionId,
            'transmission_time' => $payPalHeaders->transmissionTime,
            'transmission_sig' => $payPalHeaders->transmissionSig,
            'cert_url' => $payPalHeaders->certUrl,
            'auth_algo' => $payPalHeaders->authAlgo,
            'webhook_id' => $webhookId,
            'webhook_event' => $event,
        ]);
    }

    /**
     * PayPal's verdict for one webhook ID, or the HTTP status when it refuses to check that ID (a
     * deleted webhook, for one). Bad credentials, rate limits and server errors are not about the ID
     * and are thrown, so that the event is retried.
     *
     * @since TBD
     *
     * @return string|int
     * @throws \PayPalHttp\IOException
     */
    private function getVerificationStatus(PayPalHttpClient $httpClient, VerifyWebhookSignature $request)
    {
        try {
            $response = $httpClient->execute($request);
        } catch (HttpException $exception) {
            $status = $exception->statusCode;

            if ($status >= 500 || in_array($status, [401, 429], true)) {
                throw $exception;
            }

            return $exception->statusCode;
        }

        if ($response->statusCode !== 200) {
            return $response->statusCode;
        }

        return $response->result->verification_status ?? $response->statusCode;
    }

    /**
     * Creates a webhook with the given event types registered.
     *
     * @see https://developer.paypal.com/docs/api/webhooks/v1/#webhooks_post
     *
     * @since 4.19.1 Escape exception message.
     * @since 4.1.0 Add PayPal-Partner-Attribution-Id header
     * @since 2.32.0 Use PayPal client for rest api calls.
     * @since 2.9.0
     *
     * @return WebhookConfig
     * @throws Exception
     */
    public function createWebhook(): WebhookConfig
    {
        $events = $this->webhooksRegister->getRegisteredEvents();
        $webhookUrl = $this->webhookRoute->getRouteUrl();

        $request = new CreateWebhook([
            'url' => $webhookUrl,
            'event_types' => array_map(
                static function ($eventType) {
                    return [
                        'name' => $eventType,
                    ];
                },
                $events
            ),
        ]);

        $request->headers["PayPal-Partner-Attribution-Id"] = give('PAYPAL_COMMERCE_ATTRIBUTION_ID');

        try {
            $response = $this->payPalClient
                ->getHttpClient()
                ->execute($request);

            if (201 !== $response->statusCode || ! property_exists($response->result, 'id')) {
                Log::error(
                    'Create PayPal Commerce Webhook Failure',
                    [
                        'category' => 'PayPal Commerce Webhook',
                        'Response' => $response
                    ]
                );

                throw new Exception('Failed to create webhook');
            }

            return new WebhookConfig($response->result->id, $webhookUrl, $events);
        } catch (\Exception $exception) {
            throw new Exception($exception->getMessage()); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the only caller (onBoardingRedirectHandler::setUpWebhook) catches this and never reads getMessage(); it pushes a constant string into the account errors instead, so this message is discarded, not output.
        }
    }

    /**
     * Updates the webhook url and events
     *
     * @since 2.32.0 Use PayPal client for rest api calls.
     * @since 2.9.0
     *
     * @param string $webhookId
     *
     * @throws Exception
     */
    public function updateWebhook($webhookId)
    {
        $webhookUrl = $this->webhookRoute->getRouteUrl();
        $requestBody = [
            [
                'op' => 'replace',
                'path' => '/url',
                'value' => $webhookUrl,
            ],
            [
                'op' => 'replace',
                'path' => '/event_types',
                'value' => array_map(
                    static function ($eventType) {
                        return [
                            'name' => $eventType,
                        ];
                    },
                    $this->webhooksRegister->getRegisteredEvents()
                ),
            ],
        ];

        $response = $this->payPalClient
            ->getHttpClient()
            ->execute(new UpdateWebhook($webhookId, $requestBody));

        if (200 !== $response->statusCode || ! property_exists($response->result, 'id')) {
            Log::error(
                'Failed to update PayPal Commerce webhook',
                [
                    'category' => 'PayPal Commerce Webhook',
                    'Webhook ID' => $webhookId,
                    'Response' => $response
                ]
            );

            throw new Exception('Failed to update PayPal Commerce webhook');
        }
    }

    /**
     * Deletes the webhook with the given id.
     *
     * @since 2.32.0 Use PayPal client for rest api calls.
     * @since 2.9.0
     *
     * @param string $token
     * @param string $webhookId
     *
     * @return bool Whether or not the deletion was successful
     */
    public function deleteWebhook($token, $webhookId)
    {
        $response = $this->payPalClient
            ->getHttpClient()
            ->execute(new DeleteWebhook($webhookId));

        $code = $response->statusCode;
        $isDeleted = $code >= 200 && $code < 300;

        if (! $isDeleted) {
            Log::error(
                'Failed to delete PayPal Commerce webhook',
                [
                    'category' => 'PayPal Commerce Webhook',
                    'Webhook ID' => $webhookId,
                    'Response' => $response
                ]
            );
        }

        return $isDeleted;
    }

    /**
     * Saves the webhook config in the database
     *
     * @since TBD Keep a stored webhook that is being replaced.
     * @since 2.9.0
     *
     * @param WebhookConfig $config
     */
    public function saveWebhookConfig(WebhookConfig $config)
    {
        $this->keepReplacedWebhook($config->id);

        update_option($this->getOptionKey(), $config->toArray(), false);
    }

    /**
     * Retrieves the WebhookConfig from the database
     *
     * @since 2.9.0
     *
     * @return WebhookConfig|null
     */
    public function getWebhookConfig()
    {
        $data = get_option($this->getOptionKey(), null);

        return $data ? WebhookConfig::fromArray($data) : null;
    }

    /**
     * Deletes the stored webhook config
     *
     * @since 2.9.0
     */
    public function deleteWebhookConfig()
    {
        delete_option($this->getOptionKey());
    }

    /**
     * A stored webhook that another one replaces is still registered in PayPal. This covers sites
     * that disconnected before earlier webhooks were remembered; their account email is not known.
     *
     * @since TBD
     */
    private function keepReplacedWebhook(string $newWebhookId): void
    {
        $current = $this->getWebhookConfig();

        if (! $current || $current->id === $newWebhookId || in_array($current->id, $this->previous()->ids(), true)) {
            return;
        }

        $this->previous()->add($current->id, '');
    }

    /**
     * @since TBD
     */
    public function previous(): PreviousWebhooks
    {
        return new PreviousWebhooks($this->mode);
    }

    /**
     * Whether PayPal still has a webhook whose events the admin wants, connected or not.
     *
     * @since TBD
     */
    public function hasKeptWebhooks(): bool
    {
        return $this->getWebhookConfig() !== null || $this->previous()->ids() !== [];
    }

    /**
     * Drops an earlier webhook. While disconnected the stored webhook can be that same one, and
     * keeping its config would keep accepting its events.
     *
     * @since TBD
     */
    public function stopAccepting(string $webhookId, bool $isConnected): void
    {
        $this->previous()->remove($webhookId);
        $current = $this->getWebhookConfig();

        if (! $isConnected && $current && $current->id === $webhookId) {
            $this->deleteWebhookConfig();
        }
    }

    /**
     * Returns the option key for the given mode
     *
     * @return string
     */
    private function getOptionKey()
    {
        return "give_paypal_commerce_{$this->mode}_webhook_config";
    }
}
