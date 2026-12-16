<?php

namespace Give\Tests\Unit\DonationForms\V2\Actions;

use Give\DonationForms\Models\DonationForm;
use Give\DonationForms\V2\Actions\ConvertV2FormToV3Form;
use Give\DonationForms\V2\ValueObjects\DonationFormStatus as V2DonationFormStatus;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\DonationForms\TestTraits\LegacyDonationFormAdapter;

/**
 * @since 4.2.0
 * @coversDefaultClass \Give\DonationForms\V2\Actions\ConvertV2FormToV3Form
 */
class TestConvertV2FormToV3Form extends TestCase
{
    use RefreshDatabase;
    use LegacyDonationFormAdapter;

    /**
     * @since 4.2.0
     */
    public function testConvertV2FormToV3Form()
    {
        $v2Form = $this->createSimpleDonationForm();

        $v3Form = (new ConvertV2FormToV3Form($v2Form))();

        $this->assertInstanceOf(DonationForm::class, $v3Form);
    }

    /**
     * @since 4.21.1
     *
     * @dataProvider v2FormStatusProvider
     */
    public function testConvertStatusMapsEveryV2Status(string $status)
    {
        $v2Form = $this->createSimpleDonationForm();
        $v2Form->status = new V2DonationFormStatus($status);

        $v3Form = (new ConvertV2FormToV3Form($v2Form))();

        $this->assertSame($status, $v3Form->status->getValue());
    }

    /**
     * @since 4.21.1
     *
     * @return array<string, array{string}>
     */
    public function v2FormStatusProvider(): array
    {
        return [
            'draft' => [V2DonationFormStatus::DRAFT],
            'publish' => [V2DonationFormStatus::PUBLISHED],
            'pending' => [V2DonationFormStatus::PENDING],
            'private' => [V2DonationFormStatus::PRIVATE],
            'trash' => [V2DonationFormStatus::TRASH],
        ];
    }
}
