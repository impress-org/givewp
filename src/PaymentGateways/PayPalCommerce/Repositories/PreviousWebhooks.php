<?php

namespace Give\PaymentGateways\PayPalCommerce\Repositories;

use Give\Log\Log;
use Give\PaymentGateways\PayPalCommerce\Models\PreviousWebhook;

/**
 * The webhooks kept after a disconnect, for one mode. Events of subscriptions made with them keep
 * arriving after a reconnect, so this list is what Give still trusts besides the current webhook.
 *
 * @since TBD
 */
class PreviousWebhooks
{
    /**
     * Damaged values already logged during this request.
     *
     * @since TBD
     *
     * @var array<string, true>
     */
    private static $reported = [];

    /**
     * @since TBD
     *
     * @var string 'live' or 'sandbox'
     */
    private $mode;

    /**
     * @since TBD
     */
    public function __construct(string $mode)
    {
        $this->mode = $mode;
    }

    /**
     * @since TBD
     *
     * @return PreviousWebhook[] Newest first. Damaged data is left out: it must not stop the settings page
     *                           or incoming events.
     */
    public function all(): array
    {
        $stored = get_option($this->getOptionKey(), []);
        $rows = is_array($stored) ? $stored : [];
        $readable = array_filter(
            $rows,
            static function ($row) {
                return is_array($row) && ! empty($row['id']) && is_string($row['id']);
            }
        );

        if (! is_array($stored) || count($readable) < count($rows)) {
            $this->reportDamagedValue($stored);
        }

        return array_map([PreviousWebhook::class, 'fromArray'], array_values($readable));
    }

    /**
     * @since TBD
     *
     * @return string[]
     */
    public function ids(): array
    {
        return array_column($this->all(), 'id');
    }

    /**
     * @since TBD
     */
    public function add(string $webhookId, string $accountEmail): void
    {
        $webhooks = $this->allExcept($webhookId);
        array_unshift($webhooks, new PreviousWebhook($webhookId, $accountEmail, time()));

        $this->save($webhooks);
    }

    /**
     * @since TBD
     */
    public function remove(string $webhookId): void
    {
        $this->save($this->allExcept($webhookId));
    }

    /**
     * Notes that a kept webhook is still in use. Does nothing for any other ID.
     *
     * @since TBD
     */
    public function recordEvent(string $webhookId): void
    {
        $webhooks = $this->all();

        foreach ($webhooks as $webhook) {
            if ($webhook->id === $webhookId) {
                $webhook->lastEventAt = time();
                $this->save($webhooks);

                return;
            }
        }
    }

    /**
     * @since TBD
     *
     * @return PreviousWebhook[]
     */
    private function allExcept(string $webhookId): array
    {
        return array_values(
            array_filter(
                $this->all(),
                static function (PreviousWebhook $webhook) use ($webhookId) {
                    return $webhook->id !== $webhookId;
                }
            )
        );
    }

    /**
     * @since TBD
     *
     * @param PreviousWebhook[] $webhooks
     */
    private function save(array $webhooks): void
    {
        $data = array_map(
            static function (PreviousWebhook $webhook) {
                return $webhook->toArray();
            },
            $webhooks
        );

        update_option($this->getOptionKey(), $data, false);
    }

    /**
     * The stored value goes to the log, because the next save drops what could not be read.
     *
     * @since TBD
     *
     * @param mixed $stored
     */
    private function reportDamagedValue($stored): void
    {
        $key = $this->getOptionKey() . md5((string)wp_json_encode($stored));

        if (isset(self::$reported[$key])) {
            return;
        }

        self::$reported[$key] = true;

        Log::warning(
            'Some earlier PayPal webhooks could not be read',
            [
                'category' => 'PayPal Commerce Webhook',
                'option' => $this->getOptionKey(),
                'stored value' => $stored,
            ]
        );
    }

    /**
     * @since TBD
     */
    private function getOptionKey(): string
    {
        return "give_paypal_commerce_{$this->mode}_previous_webhooks";
    }
}
