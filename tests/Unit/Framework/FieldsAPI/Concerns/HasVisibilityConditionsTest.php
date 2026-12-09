<?php

namespace Give\Tests\Unit\Framework\FieldsAPI\Concerns;

use Give\Framework\FieldsAPI\Concerns\HasVisibilityConditions;
use Give\Vendors\StellarWP\FieldConditions\FieldCondition;
use PHPUnit\Framework\TestCase;

final class HasVisibilityConditionsTest extends TestCase
{

    public function testCanAccessVisibilityConditions()
    {
        /** @var HasVisibilityConditions $mock */
        $mock = $this->getMockForTrait(HasVisibilityConditions::class);

        $this->assertEquals([], $mock->getVisibilityConditions());
    }

    /**
     * @since 2.27.3
     */
    public function testCanCheckIfHasVisibilityConditions()
    {
        /** @var HasVisibilityConditions $mock */
        $mock = $this->getMockForTrait(HasVisibilityConditions::class);
        $this->assertFalse($mock->hasVisibilityConditions());

        $mock->showIf('foo', '=', 'bar');
        $this->assertTrue($mock->hasVisibilityConditions());
    }

    public function testCanSetVisibilityCondition()
    {
        /** @var HasVisibilityConditions $mock */
        $mock = $this->getMockForTrait(HasVisibilityConditions::class);

        $mock->showIf('foo', '=', 'bar')
            ->andShowIf('biz', '!=', 'baz')
            ->orShowIf('baz', '!=', 'foo');

        $this->assertCount(3, $mock->getVisibilityConditions());
    }

    public function testCanSetMultipleVisibilityConditions()
    {
        /** @var HasVisibilityConditions $mock */
        $mock = $this->getMockForTrait(HasVisibilityConditions::class);

        $mock->showWhen(
            new FieldCondition('foo', '=', 'bar'),
            ['baz', '!=', 'foo']
        );

        $this->assertCount(2, $mock->getVisibilityConditions());
    }

    /**
     * @since TBD
     *
     * @dataProvider visibilityConditionsProvider
     */
    public function testPassesVisibilityConditionsEvaluatesTheFirstConditionByItsOwnResult(
        array $conditions,
        array $values,
        bool $expected
    ) {
        /** @var HasVisibilityConditions $mock */
        $mock = $this->getMockForTrait(HasVisibilityConditions::class);

        foreach ($conditions as [$field, $operator, $value, $boolean]) {
            $mock->showIf($field, $operator, $value, $boolean);
        }

        $this->assertSame($expected, $mock->passesVisibilityConditions($values));
        $this->assertSame(!$expected, $mock->failsVisibilityConditions($values));
    }

    /**
     * @since TBD
     */
    public function visibilityConditionsProvider(): array
    {
        $checked = ['optIn' => 'on', 'other' => 'on'];
        $unchecked = ['optIn' => '', 'other' => ''];

        return [
            'no conditions are always visible' => [[], $unchecked, true],
            'and: single rule met' => [[['optIn', '=', 'on', 'and']], $checked, true],
            'and: single rule not met' => [[['optIn', '=', 'on', 'and']], $unchecked, false],
            'or: single rule met' => [[['optIn', '=', 'on', 'or']], $checked, true],
            'or: single rule not met' => [[['optIn', '=', 'on', 'or']], $unchecked, false],
            'or: two rules, none met' => [
                [['optIn', '=', 'on', 'or'], ['other', '=', 'on', 'or']],
                $unchecked,
                false,
            ],
            'or: two rules, second met' => [
                [['optIn', '=', 'on', 'or'], ['other', '=', 'on', 'or']],
                ['optIn' => '', 'other' => 'on'],
                true,
            ],
            'or: two rules, first met' => [
                [['optIn', '=', 'on', 'or'], ['other', '=', 'on', 'or']],
                ['optIn' => 'on', 'other' => ''],
                true,
            ],
            'and: two rules, one met' => [
                [['optIn', '=', 'on', 'and'], ['other', '=', 'on', 'and']],
                ['optIn' => 'on', 'other' => ''],
                false,
            ],
            'and then or: first rule fails, or rule met' => [
                [['optIn', '=', 'on', 'and'], ['other', '=', 'on', 'or']],
                ['optIn' => '', 'other' => 'on'],
                true,
            ],
            'or then and: first rule fails, and rule met' => [
                [['optIn', '=', 'on', 'or'], ['other', '=', 'on', 'and']],
                ['optIn' => '', 'other' => 'on'],
                false,
            ],
        ];
    }
}
