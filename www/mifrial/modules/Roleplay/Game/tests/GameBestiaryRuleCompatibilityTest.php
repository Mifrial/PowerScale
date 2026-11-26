<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Game\Service\GameBestiaryRuleCompatibility;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Сравнение правил вариации и игры по code и телу.
 */
final class GameBestiaryRuleCompatibilityTest extends TestCase
{
    /**
     * Одинаковые тела дают 100% и пустые отличия.
     *
     * @return void
     */
    public function testIdenticalSlicesMatch(): void
    {
        $service = new GameBestiaryRuleCompatibility($this->createMock(ICharacterRuleSlices::class));
        $report = $service->compare(self::slice([self::rule(1, 'swing', 'Swing')]), self::slice(
            [self::rule(99, 'swing', 'Swing')],
        ));

        self::assertSame(100, $report['matchPercent']);
        self::assertSame(1, $report['sourceCount']);
        self::assertSame(1, $report['commonCount']);
        self::assertSame([], $report['changedCodes']);
        self::assertSame([], $report['addedCodes']);
        self::assertSame([], $report['removedCodes']);
        self::assertSame([], $report['ruleItems']);
    }

    /**
     * Изменённое тело, добавление и томбстон считаются по code.
     *
     * @return void
     */
    public function testChangedAddedAndRemoved(): void
    {
        $service = new GameBestiaryRuleCompatibility($this->createMock(ICharacterRuleSlices::class));
        $source = self::slice([self::rule(1, 'swing', 'Swing'), self::rule(2, 'ap', 'AP')]);
        $target = self::slice([self::rule(3, 'swing', 'Strong swing'), self::rule(4, 'hp', 'HP')], ['ap' => true]);

        $report = $service->compare($source, $target);

        self::assertSame(0, $report['matchPercent']);
        self::assertSame(2, $report['sourceCount']);
        self::assertSame(2, $report['targetCount']);
        self::assertSame(['swing'], $report['changedCodes']);
        self::assertSame(['hp'], $report['addedCodes']);
        self::assertSame(['ap'], $report['removedCodes']);
        self::assertSame(
            [
                ['code' => 'swing', 'name' => 'Strong swing', 'status' => 'changed',
                    'sourceName' => 'Swing', 'targetName' => 'Strong swing'],
                ['code' => 'hp', 'name' => 'HP', 'status' => 'added', 'sourceName' => 'hp', 'targetName' => 'HP'],
                ['code' => 'ap', 'name' => 'AP', 'status' => 'removed', 'sourceName' => 'AP', 'targetName' => 'ap'],
            ],
            $report['ruleItems'],
        );
    }

    /**
     * Пустые срезы совместимы.
     *
     * @return void
     */
    public function testEmptySlicesMatch(): void
    {
        $service = new GameBestiaryRuleCompatibility($this->createMock(ICharacterRuleSlices::class));
        $report = $service->compare(self::slice([]), self::slice([]));

        self::assertSame(100, $report['matchPercent']);
        self::assertSame(0, $report['commonCount']);
    }

    /**
     * Создаёт правило.
     *
     * @param int $versionId Экземпляр.
     * @param string $code Код.
     * @param string $name Подпись.
     *
     * @return CharacterResolvedRule Правило.
     */
    private static function rule(int $versionId, string $code, string $name): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(
                $versionId,
                $versionId,
                $code,
                true,
                'ability',
                $name,
                '',
                [],
                [],
                [],
                'needs_work',
                '',
                DateTime::now(),
            ),
            [],
        );
    }

    /**
     * Создаёт срез.
     *
     * @param array<int, CharacterResolvedRule> $rules Живые правила.
     * @param array<string, true> $tombstones Томбстоны.
     *
     * @return CharacterRuleSlice Срез.
     */
    private static function slice(array $rules, array $tombstones = []): CharacterRuleSlice
    {
        return new CharacterRuleSlice(3, 1, 'world', $rules, $tombstones);
    }
}
