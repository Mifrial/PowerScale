<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Service\CharacterActualStateRows;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Параметры экземпляра состояния: схема, дефолты, слияние, границы.
 */
final class CharacterStateParametersTest extends TestCase
{
    /**
     * Схема добавляет дефолты, входящее важнее.
     *
     * @return void
     */
    public function testDefaultsAndIncoming(): void
    {
        $sheet = $this->append(
            [$this->stateRule('wound', [
                ['code' => 'bandage', 'type' => 'int', 'default' => 0],
                ['code' => 'clotting', 'type' => 'int', 'default' => 0],
                ['code' => 'heldBy', 'type' => 'holder', 'default' => null],
            ], ['value_type' => 'number'])],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'wound', 'value' => 2, 'parameters' => ['clotting' => 3]]],
        );

        self::assertSame(
            ['clotting' => 3, 'bandage' => 0, 'heldBy' => null],
            $sheet['states'][0]['parameters'],
        );
    }

    /**
     * Обязательный параметр без дефолта запрещает создание.
     *
     * @return void
     */
    public function testRequiredParameterIsMandatory(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->append(
            [$this->stateRule('poisoning', [['code' => 'strength', 'type' => 'int', 'required' => true]])],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'poisoning']],
        );
    }

    /**
     * Чужой код параметра отклоняется.
     *
     * @return void
     */
    public function testUnknownParameterIsRejected(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->append(
            [$this->stateRule('wound', [['code' => 'bandage', 'type' => 'int']])],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'wound', 'value' => 1, 'parameters' => ['other' => 1]]],
        );
    }

    /**
     * Выход за границы int отклоняется.
     *
     * @return void
     */
    public function testParameterBounds(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->append(
            [$this->stateRule('wound', [['code' => 'bandage', 'type' => 'int', 'min' => 0, 'max' => 2]])],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'wound', 'value' => 1, 'parameters' => ['bandage' => 3]]],
        );
    }

    /**
     * duration при создании — null или >= 1.
     *
     * @return void
     */
    public function testDurationAtCreation(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->append(
            [$this->stateRule('poisoning', [['code' => 'duration', 'type' => 'duration']])],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'poisoning', 'parameters' => ['duration' => 0]]],
        );
    }

    /**
     * period_left допустим только у DOT-состояния.
     *
     * @return void
     */
    public function testPeriodLeftRequiresDot(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->append(
            [$this->stateRule('poisoning', [])],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'poisoning', 'parameters' => ['period_left' => 2]]],
        );
    }

    /**
     * patchState сливает параметры по ключам.
     *
     * @return void
     */
    public function testPatchMergesParameters(): void
    {
        $sheet = $this->append(
            [$this->stateRule('wound', [
                ['code' => 'bandage', 'type' => 'int'],
                ['code' => 'clotting', 'type' => 'int'],
            ])],
            ['states' => [['stateRuleCode' => 'wound', 'value' => 2, 'id' => 1, 'parameters' => ['bandage' => 1, 'clotting' => 0]]]],
            [['kind' => 'patchState', 'id' => 1, 'parameters' => ['clotting' => 2]]],
        );

        self::assertSame(['bandage' => 1, 'clotting' => 2], $sheet['states'][0]['parameters']);
    }

    /**
     * sum сливает параметры входящего поверх лежащего.
     *
     * @return void
     */
    public function testSumMergesParameters(): void
    {
        $sheet = $this->append(
            [$this->stateRule('blood-loss', [
                ['code' => 'a', 'type' => 'int'],
                ['code' => 'b', 'type' => 'int'],
            ], ['aggregation' => 'sum', 'value_type' => 'number'])],
            ['states' => [['stateRuleCode' => 'blood-loss', 'value' => 1, 'id' => 1, 'parameters' => ['a' => 1]]]],
            [['kind' => 'putState', 'stateRuleCode' => 'blood-loss', 'value' => 2, 'parameters' => ['b' => 2]]],
        );

        self::assertSame(3, $sheet['states'][0]['value']);
        self::assertSame(['a' => 1, 'b' => 2], $sheet['states'][0]['parameters']);
    }

    /**
     * value_min/max клампят одиночную запись и слияние.
     *
     * @return void
     */
    public function testValueClampOnWriteAndMerge(): void
    {
        $rule = $this->stateRule('wound', [], [
            'value_type' => 'number',
            'aggregation' => 'sum',
            'value_min' => 1,
            'value_max' => 4,
        ]);
        $rows = new CharacterActualStateRows();

        $sheet = $rows->append(['states' => []], [
            ['kind' => 'putState', 'stateRuleCode' => 'wound', 'value' => 9],
        ], new CharacterRuleSlice(1, 1, 'world', [$rule], []));
        self::assertSame(4, $sheet['states'][0]['value']);

        $sheet = $rows->append($sheet, [
            ['kind' => 'putState', 'stateRuleCode' => 'wound', 'value' => 3],
        ], new CharacterRuleSlice(1, 1, 'world', [$rule], []));
        self::assertSame(4, $sheet['states'][0]['value']);
    }

    /**
     * Коды каталога принимаются в пределах max_choices.
     *
     * @return void
     */
    public function testCodeParameterAcceptsCatalogCodes(): void
    {
        $sheet = $this->append(
            [$this->lineageRule()],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'lineage',
                'parameters' => ['codes' => ['lineage-strength', 'lineage-dexterity']]]],
        );

        self::assertSame(
            ['lineage-strength', 'lineage-dexterity'],
            $sheet['states'][0]['parameters']['codes'],
        );
    }

    /**
     * Пустой выбор кодов допустим.
     *
     * @return void
     */
    public function testEmptyCodeSelectionIsAllowed(): void
    {
        $sheet = $this->append(
            [$this->lineageRule()],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'lineage']],
        );

        self::assertSame([], $sheet['states'][0]['parameters']['codes']);
    }

    /**
     * Код вне каталога отклоняется.
     *
     * @return void
     */
    public function testUnknownCodeIsRejected(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->append(
            [$this->lineageRule()],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'lineage',
                'parameters' => ['codes' => ['lineage-missing']]]],
        );
    }

    /**
     * Превышение max_choices отклоняется.
     *
     * @return void
     */
    public function testCodeOverMaxChoicesIsRejected(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->append(
            [$this->lineageRule()],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'lineage',
                'parameters' => ['codes' => ['lineage-strength', 'lineage-dexterity', 'lineage-magic']]]],
        );
    }

    /**
     * Повтор кода отклоняется.
     *
     * @return void
     */
    public function testDuplicateCodeIsRejected(): void
    {
        $this->expectException(CharacterInvalidException::class);

        $this->append(
            [$this->lineageRule()],
            ['states' => []],
            [['kind' => 'putState', 'stateRuleCode' => 'lineage',
                'parameters' => ['codes' => ['lineage-strength', 'lineage-strength']]]],
        );
    }

    /**
     * Карточка lineage: каталог из трёх кодов и code-параметр.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function lineageRule(): CharacterResolvedRule
    {
        $catalog = [];
        foreach (['lineage-strength', 'lineage-dexterity', 'lineage-magic'] as $effectCode) {
            $catalog[$effectCode] = [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'strength',
                'amount' => 3,
            ]];
        }

        return $this->stateRule(
            'lineage',
            [['code' => 'codes', 'type' => 'code', 'max_choices' => 2, 'default' => []]],
            ['aggregation' => 'max', 'effects_by_code' => $catalog],
        );
    }

    /**
     * Строка состояния.
     *
     * @param string $code Код.
     * @param array<int, array<string, mixed>> $parameters Параметры.
     * @param array<string, mixed> $extra Дополнительные поля.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function stateRule(string $code, array $parameters, array $extra = []): CharacterResolvedRule
    {
        $document = ['value_type' => 'flag', 'aggregation' => 'sum', ...$extra];
        if ($parameters !== []) {
            $document['parameters'] = $parameters;
        }

        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, 'state', 'Name', '', $document, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Применяет операции.
     *
     * @param array<int, CharacterResolvedRule> $rules Правила.
     * @param array<string, mixed> $sheet Лист.
     * @param array<int, array<string, mixed>> $operations Операции.
     *
     * @return array<string, mixed> Лист.
     */
    private function append(array $rules, array $sheet, array $operations): array
    {
        return (new CharacterActualStateRows())->append(
            $sheet,
            $operations,
            new CharacterRuleSlice(1, 1, 'world', $rules, []),
        );
    }
}
