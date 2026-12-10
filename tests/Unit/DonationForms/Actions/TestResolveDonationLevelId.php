<?php

namespace Give\Tests\Unit\DonationForms\Actions;

use Give\DonationForms\Actions\ResolveDonationLevelId;
use Give\Framework\FieldsAPI\Amount;
use Give\Framework\FieldsAPI\DonationForm as DonationFormNode;
use Give\Framework\FieldsAPI\Properties\DonationForm\CurrencySwitcherSetting;
use Give\Tests\TestCase;

/**
 * @covers \Give\DonationForms\Actions\ResolveDonationLevelId
 *
 * @since 4.21.0
 */
class TestResolveDonationLevelId extends TestCase
{
    /**
     * @since 4.21.0
     *
     * @dataProvider levelIdProvider
     *
     * @param float|string $amount
     * @param mixed $submittedLevelId
     */
    public function testResolvesLevelIdFromAmount($amount, string $currency, $submittedLevelId, string $expected): void
    {
        $form = $this->form([10, 25, 100, 25]);
        $form->currencySwitcherSettings(
            new CurrencySwitcherSetting('USD', 0),
            new CurrencySwitcherSetting('EUR', 0.9137),
            new CurrencySwitcherSetting('JPY', 151.37)
        );

        $this->assertSame($expected, (new ResolveDonationLevelId())($form, $amount, $currency, $submittedLevelId));
    }

    /**
     * @since 4.21.0
     */
    public function levelIdProvider(): array
    {
        return [
            'top level submitted, lowest price paid' => ['10', 'USD', '2', '0'],
            'top level submitted, no level price paid' => ['10.01', 'USD', '2', 'custom'],
            'honest level' => ['100', 'USD', '2', '2'],
            'display position sent instead of level position' => ['100', 'USD', '0', '2'],
            'duplicate price keeps the submitted level' => ['25', 'USD', '3', '3'],
            'duplicate price falls back to the first level' => ['25', 'USD', 'custom', '1'],
            'custom amount' => ['37', 'USD', 'custom', 'custom'],
            'level id that is not a level' => ['100', 'USD', '99', '2'],
            'no level id' => ['100', 'USD', null, '2'],
            'level id sent as a list' => ['100', 'USD', ['2'], '2'],
            'amount as a number' => [100.0, 'USD', '0', '2'],
            'three decimal currency' => ['25.000', 'KWD', '0', '1'],
            'converted price' => ['91.37', 'EUR', '2', '2'],
            'converted price sent unrounded' => ['22.8425', 'EUR', '1', '1'],
            'converted price off by one minor unit' => ['91.36', 'EUR', '2', '2'],
            'converted currency, paid the base price number' => ['100', 'JPY', '2', 'custom'],
            'converted zero decimal currency' => ['15137', 'JPY', '2', '2'],
        ];
    }

    /**
     * The form shows unconverted prices when it offers a single currency, whatever rate that currency has.
     *
     * @since 4.21.0
     */
    public function testSingleCurrencyIsNotConverted(): void
    {
        $form = $this->form([10, 100]);
        $form->currencySwitcherSettings(new CurrencySwitcherSetting('USD', 2));

        $this->assertSame('1', (new ResolveDonationLevelId())($form, '100', 'USD', '0'));
        $this->assertSame('custom', (new ResolveDonationLevelId())($form, '200', 'USD', '1'));
    }

    /**
     * @since 4.21.0
     */
    public function testFixedAmountPaidHasNoLevelId(): void
    {
        $form = $this->formWithAmount(Amount::make('amount')->fixedAmountValue(50));

        $this->assertSame('', (new ResolveDonationLevelId())($form, '50', 'USD', '4'));
    }

    /**
     * @since 4.21.0
     */
    public function testOtherAmountOnFixedAmountFormIsCustom(): void
    {
        $form = $this->formWithAmount(Amount::make('amount')->fixedAmountValue(50));

        $this->assertSame('custom', (new ResolveDonationLevelId())($form, '75', 'USD', ''));
    }

    /**
     * @since 4.21.0
     */
    public function testFormWithoutAmountFieldKeepsSubmittedValue(): void
    {
        $form = $this->getMockBuilder(DonationFormNode::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getNodeByName'])
            ->getMock();
        $form->method('getNodeByName')->willReturn(null);

        $this->assertSame('4', (new ResolveDonationLevelId())($form, '50', 'USD', '4'));
    }

    /**
     * @since 4.21.0
     *
     * @param float[] $prices
     */
    private function form(array $prices): DonationFormNode
    {
        $levels = array_map(static function ($price) {
            return ['value' => $price, 'label' => ''];
        }, $prices);

        return $this->formWithAmount(Amount::make('amount')->levels(...$levels));
    }

    /**
     * @since 4.21.0
     */
    private function formWithAmount(Amount $amount): DonationFormNode
    {
        $form = $this->getMockBuilder(DonationFormNode::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getNodeByName'])
            ->getMock();
        $form->method('getNodeByName')->with('amount')->willReturn($amount);

        return $form;
    }
}
