<?php

namespace Give\PaymentGateways\PayPalCommerce\Models;

/**
 * A webhook of an earlier connection that is still registered in PayPal.
 *
 * @since TBD
 */
class PreviousWebhook
{
    /**
     * @since TBD
     *
     * @var string
     */
    public $id;

    /**
     * @since TBD
     *
     * @var string
     */
    public $accountEmail;

    /**
     * @since TBD
     *
     * @var int
     */
    public $disconnectedAt;

    /**
     * When it last sent a verified event, or null when none was seen since the disconnect.
     *
     * @since TBD
     *
     * @var int|null
     */
    public $lastEventAt;

    /**
     * @since TBD
     */
    public function __construct(string $id, string $accountEmail, int $disconnectedAt, ?int $lastEventAt = null)
    {
        $this->id = $id;
        $this->accountEmail = $accountEmail;
        $this->disconnectedAt = $disconnectedAt;
        $this->lastEventAt = $lastEventAt;
    }

    /**
     * @since TBD
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'],
            (string)($data['accountEmail'] ?? ''),
            (int)($data['disconnectedAt'] ?? 0),
            isset($data['lastEventAt']) ? (int)$data['lastEventAt'] : null
        );
    }

    /**
     * @since TBD
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'accountEmail' => $this->accountEmail,
            'disconnectedAt' => $this->disconnectedAt,
            'lastEventAt' => $this->lastEventAt,
        ];
    }

    /**
     * Enough of the ID to tell webhooks apart on screen.
     *
     * @since TBD
     */
    public function getShortId(): string
    {
        return '…' . substr($this->id, -6);
    }
}
