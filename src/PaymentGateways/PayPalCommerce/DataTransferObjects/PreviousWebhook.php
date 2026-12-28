<?php

namespace Give\PaymentGateways\PayPalCommerce\DataTransferObjects;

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
     * Details that are not what was stored are read as empty.
     *
     * @since TBD
     */
    public static function fromArray(array $data): self
    {
        $accountEmail = $data['accountEmail'] ?? '';
        $disconnectedAt = $data['disconnectedAt'] ?? 0;
        $lastEventAt = $data['lastEventAt'] ?? null;

        return new self(
            $data['id'],
            is_string($accountEmail) ? $accountEmail : '',
            is_numeric($disconnectedAt) ? (int)$disconnectedAt : 0,
            is_numeric($lastEventAt) ? (int)$lastEventAt : null
        );
    }

    /**
     * The entry of the kept list. The last event is stored apart, see PreviousWebhooks.
     *
     * @since TBD
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'accountEmail' => $this->accountEmail,
            'disconnectedAt' => $this->disconnectedAt,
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
