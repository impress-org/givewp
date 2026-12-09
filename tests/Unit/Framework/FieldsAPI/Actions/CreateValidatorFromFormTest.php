<?php

declare(strict_types=1);

namespace Give\Tests\Unit\Framework\FieldsAPI\Actions;

use Give\Framework\FieldsAPI\Actions\CreateValidatorFromForm;
use Give\Framework\FieldsAPI\Section;
use Give\Tests\TestCase;
use Give\Framework\FieldsAPI\Form;

/**
 * @covers CreateValidatorFromForm
 */
class CreateValidatorFromFormTest extends TestCase
{
    /**
     * @since 2.25.0
     */
    public function testShouldCreateValidatorFromForm()
    {
        // create a basic Form
        $form = new Form('Test Form');
        $section = new Section('Test Section');

        $section->append(
            give_field('text', 'testField')
                ->label('Test Field')
                ->required()
        );

        $form->append($section);

        // create a validator from the form
        $validator = (new CreateValidatorFromForm())($form, [
            'testField' => 'testValue',
        ]);

        self::assertTrue($validator->passes());
    }

    /**
     * @since TBD
     *
     * @dataProvider hiddenRequiredFieldProvider
     */
    public function testShouldNotRequireAFieldHiddenByVisibilityConditions(string $boolean, array $values, bool $passes)
    {
        $form = new Form('Test Form');
        $section = new Section('Test Section');

        $section->append(give_field('text', 'optIn')->label('Opt in'));
        $section->append(
            give_field('text', 'termsField')
                ->label('Terms')
                ->required()
                ->showIf('optIn', '=', 'on', $boolean)
        );

        $form->append($section);

        $validator = (new CreateValidatorFromForm())($form, $values);

        self::assertSame($passes, $validator->passes());
    }

    /**
     * @since TBD
     */
    public function hiddenRequiredFieldProvider(): array
    {
        return [
            'and: hidden, field omitted' => ['and', ['optIn' => ''], true],
            'or: hidden, field omitted' => ['or', ['optIn' => ''], true],
            'and: visible, field omitted' => ['and', ['optIn' => 'on'], false],
            'or: visible, field omitted' => ['or', ['optIn' => 'on'], false],
            'or: visible, field filled' => ['or', ['optIn' => 'on', 'termsField' => 'yes'], true],
        ];
    }
}
