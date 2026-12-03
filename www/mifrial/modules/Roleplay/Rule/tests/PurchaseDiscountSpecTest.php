<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\PurchaseDiscountGrant;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Spec\AbilityGrants;
use PHPUnit\Framework\TestCase;

/**
 * Грант purchase_discount: форма скидки на карточки выбранных групп.
 */
final class PurchaseDiscountSpecTest extends TestCase
{
    /**
     * Все поля читаются.
     *
     * @return void
     */
    public function testPurchaseDiscountIsParsed(): void
    {
        $grants = AbilityGrants::flat([
            'grants' => [[
                'type' => 'purchase_discount',
                'group_codes' => ['weapons', 'armor'],
                'positive_only' => true,
                'fraction' => 0.5,
                'permanent' => false,
            ]],
        ]);

        self::assertInstanceOf(PurchaseDiscountGrant::class, $grants[0]);
        self::assertSame('purchase_discount', $grants[0]->getType());
        self::assertSame(['weapons', 'armor'], $grants[0]->getGroupCodes());
        self::assertTrue($grants[0]->isPositiveOnly());
        self::assertSame(0.5, $grants[0]->getFraction());
        self::assertFalse($grants[0]->isPermanent());
    }

    /**
     * Нет permanent — постоянный.
     *
     * @return void
     */
    public function testPermanentDefaultsToTrue(): void
    {
        $grants = AbilityGrants::flat([
            'grants' => [[
                'type' => 'purchase_discount',
                'group_codes' => ['weapons'],
                'positive_only' => false,
                'fraction' => 1,
            ]],
        ]);

        self::assertInstanceOf(PurchaseDiscountGrant::class, $grants[0]);
        self::assertTrue($grants[0]->isPermanent());
        self::assertFalse($grants[0]->isPositiveOnly());
        self::assertSame(1, $grants[0]->getFraction());
    }

    /**
     * Нет positive_only — отказ, поле обязательное.
     *
     * @return void
     */
    public function testMissingPositiveOnlyIsRejected(): void
    {
        $this->assertShapeKey('positive_only', [
            'type' => 'purchase_discount',
            'group_codes' => ['weapons'],
            'fraction' => 0.5,
        ]);
    }

    /**
     * Нет fraction — отказ, поле обязательное.
     *
     * @return void
     */
    public function testMissingFractionIsRejected(): void
    {
        $this->assertShapeKey('fraction', [
            'type' => 'purchase_discount',
            'group_codes' => ['weapons'],
            'positive_only' => true,
        ]);
    }

    /**
     * Пустой список group_codes — отказ.
     *
     * @return void
     */
    public function testEmptyGroupCodesIsRejected(): void
    {
        $this->assertShapeKey('group_codes', [
            'type' => 'purchase_discount',
            'group_codes' => [],
            'positive_only' => true,
            'fraction' => 0.5,
        ]);
    }

    /**
     * Нет group_codes — отказ.
     *
     * @return void
     */
    public function testMissingGroupCodesIsRejected(): void
    {
        $this->assertShapeKey('group_codes', [
            'type' => 'purchase_discount',
            'positive_only' => true,
            'fraction' => 0.5,
        ]);
    }

    /**
     * Пустой код группы — отказ.
     *
     * @return void
     */
    public function testEmptyGroupCodeIsRejected(): void
    {
        $this->assertShapeKey('group_codes', [
            'type' => 'purchase_discount',
            'group_codes' => [''],
            'positive_only' => true,
            'fraction' => 0.5,
        ]);
    }

    /**
     * Повтор кода группы — отказ.
     *
     * @return void
     */
    public function testDuplicateGroupCodeIsRejected(): void
    {
        $this->assertShapeKey('group_codes', [
            'type' => 'purchase_discount',
            'group_codes' => ['weapons', 'weapons'],
            'positive_only' => true,
            'fraction' => 0.5,
        ]);
    }

    /**
     * Доля меньше нуля — отказ.
     *
     * @return void
     */
    public function testNegativeFractionIsRejected(): void
    {
        $this->assertShapeKey('purchase_discount', [
            'type' => 'purchase_discount',
            'group_codes' => ['weapons'],
            'positive_only' => true,
            'fraction' => -0.1,
        ]);
    }

    /**
     * Нулевая доля — отказ, допустимый интервал (0, 1].
     *
     * @return void
     */
    public function testZeroFractionIsRejected(): void
    {
        $this->assertShapeKey('purchase_discount', [
            'type' => 'purchase_discount',
            'group_codes' => ['weapons'],
            'positive_only' => true,
            'fraction' => 0,
        ]);
    }

    /**
     * Доля больше единицы — отказ.
     *
     * @return void
     */
    public function testFractionAboveOneIsRejected(): void
    {
        $this->assertShapeKey('purchase_discount', [
            'type' => 'purchase_discount',
            'group_codes' => ['weapons'],
            'positive_only' => true,
            'fraction' => 1.5,
        ]);
    }

    /**
     * positive_only не bool — отказ.
     *
     * @return void
     */
    public function testNonBoolPositiveOnlyIsRejected(): void
    {
        $this->assertShapeKey('positive_only', [
            'type' => 'purchase_discount',
            'group_codes' => ['weapons'],
            'positive_only' => 'yes',
            'fraction' => 0.5,
        ]);
    }

    /**
     * Разбор одного гранта обязан упасть с ожидаемым ключом.
     *
     * @param string $key Ожидаемый ключ ошибки.
     * @param array<string, mixed> $grant Грант.
     *
     * @return void
     */
    private function assertShapeKey(string $key, array $grant): void
    {
        try {
            AbilityGrants::flat(['grants' => [$grant]]);
        } catch (RuleSpecShapeException $exception) {
            self::assertSame($key, $exception->getMessage());

            return;
        }

        self::fail('Ожидался отказ формы с ключом ' . $key);
    }
}
