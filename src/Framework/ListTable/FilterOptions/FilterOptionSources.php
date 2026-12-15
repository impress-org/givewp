<?php

namespace Give\Framework\ListTable\FilterOptions;

/**
 * The closed list of option sources, and the list table screens that offer each one.
 *
 * @since 4.21.0
 */
final class FilterOptionSources
{
    /**
     * @since 4.21.0
     */
    public function has(string $source): bool
    {
        return array_key_exists($source, $this->screens());
    }

    /**
     * @since 4.21.0
     */
    public function get(string $source): FilterOptionSource
    {
        switch ($source) {
            case 'campaign':
                return new CampaignFilterOptions();
            case 'form':
                return new FormFilterOptions();
            case 'donor':
                return new DonorFilterOptions();
        }

        throw new \InvalidArgumentException(sprintf('Unknown filter option source: %s', esc_html($source)));
    }

    /**
     * @since 4.21.0
     */
    public function isOfferedOn(string $source, string $screen): bool
    {
        return in_array($screen, $this->screens()[$source] ?? [], true);
    }

    /**
     * @since 4.21.0
     *
     * @return string[]
     */
    public function screensFor(string $source): array
    {
        return $this->screens()[$source] ?? [];
    }

    /**
     * @since 4.21.0
     *
     * @return array<string, string[]>
     */
    private function screens(): array
    {
        return [
            'campaign' => ['donation-forms', 'donations', 'donors', 'subscriptions'],
            'form' => ['donations'],
            'donor' => ['donations'],
        ];
    }
}
