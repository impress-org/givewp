<?php

namespace Give\Controller;

use Give\Framework\Exceptions\Primitives\Exception;
use Give\Framework\Exceptions\Primitives\HttpHeaderException;
use Give\Log\Log;
use Give\PaymentGateways\PayPalCommerce\DataTransferObjects\PayPalWebhookHeaders;
use Give\PaymentGateways\PayPalCommerce\Repositories\MerchantDetails;
use Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks;
use Give\PaymentGateways\PayPalCommerce\Webhooks\WebhookRegister;
use Throwable;

class PayPalWebhooks
{
    /**
     * @since 2.8.0
     *
     * @var MerchantDetails
     */
    private $merchantRepository;

    /**
     * @var Webhooks
     */
    private $webhookRepository;

    /**
     * @since 2.9.0
     *
     * @var WebhookRegister
     */
    private $webhookRegister;

    /**
     * PayPalWebhooks constructor.
     *
     * @since 2.8.0
     *
     * @param MerchantDetails $merchantRepository
     * @param WebhookRegister $register
     * @param Webhooks        $webhookRepository
     */
    public function __construct(
        MerchantDetails $merchantRepository,
        WebhookRegister $register,
        Webhooks $webhookRepository
    ) {
        $this->merchantRepository = $merchantRepository;
        $this->webhookRegister = $register;
        $this->webhookRepository = $webhookRepository;
    }

    /**
     * Handles all webhook event requests. First it verifies that authenticity of the event with
     * PayPal, and then it passes the event along to the appropriate listener to finish.
     *
     * @since TBD Fail kept events while disconnected, so PayPal retries them. Log every failure once.
     * @since 2.8.0
     *
     * @throws Throwable
     */
    public function handle()
    {
        $event = json_decode($this->getRequestBody(), false);

        try {
            $this->processRequest($event);
        } catch (HttpHeaderException $exception) {
            // PayPalWebhookHeaders has already logged it
            throw $exception;
        } catch (Throwable $throwable) {
            $this->logFailure($event, $throwable);

            throw $throwable;
        }
    }

    /**
     * @since TBD
     */
    protected function getRequestBody(): string
    {
        return (string)file_get_contents('php://input');
    }

    /**
     * @since TBD
     */
    protected function getRequestHeaders(): array
    {
        return getallheaders();
    }

    /**
     * @since TBD
     *
     * @param mixed $event The decoded request body, which is only an event when it is an object
     *
     * @throws Exception
     */
    private function processRequest($event): void
    {
        if ( ! $this->merchantRepository->accountIsConnected()) {
            // Events were kept after a disconnect. Failing makes PayPal send this one again.
            if ($this->webhookRepository->hasKeptWebhooks()) {
                throw new Exception('PayPal account is not connected; the event cannot be verified yet');
            }

            return;
        }

        // If we receive an event that we're not expecting, just ignore it
        if ( ! is_object($event) || ! $this->webhookRegister->hasEventRegistered($event->event_type ?? null)) {
            return;
        }

        $payPalHeaders = PayPalWebhookHeaders::fromHeaders($this->getRequestHeaders());

        if (! $this->webhookRepository->verifyEventSignature($event, $payPalHeaders)) {
            throw new Exception('Failed event verification');
        }

        $this->webhookRegister
            ->getEventHandler($event->event_type)
            ->processEvent($event);
    }

    /**
     * The error names the event and the subscription, never the donor, and is written even without
     * debug logging. The full payload is only kept in debug mode.
     *
     * @since TBD
     *
     * @param mixed $event
     */
    private function logFailure($event, Throwable $throwable): void
    {
        $eventType = $event->event_type ?? null;
        $resourceId = $event->resource->id ?? null;
        $isSubscriptionEvent = is_string($eventType) && strpos($eventType, 'BILLING.SUBSCRIPTION.') === 0;
        $headers = $this->getRequestHeaders();

        Log::error('PayPal webhook event was not processed', [
            'category' => 'PayPal Commerce Webhook',
            'reason' => $throwable->getMessage(),
            'event type' => $eventType,
            'event id' => $event->id ?? null,
            'resource id' => $resourceId,
            'subscription id' => $isSubscriptionEvent ? $resourceId : ($event->resource->billing_agreement_id ?? null),
            'transmission id' => PayPalWebhookHeaders::getTransmissionId($headers),
            'file' => basename($throwable->getFile()),
            'line' => $throwable->getLine(),
        ]);

        Log::debug('PayPal webhook event payload', [
            'category' => 'PayPal Commerce Webhook',
            'event' => $event,
            'headers' => $headers,
        ]);
    }
}
