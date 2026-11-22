<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureNew;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryDeniedException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Bestiary\Service\BestiaryAccess;
use Mifrial\Roleplay\Bestiary\Service\BestiaryCopier;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use PHPUnit\Framework\TestCase;

/**
 * Перенос существа: remap между мирами, права, конфликты и lineage.
 */
final class BestiaryCopierTest extends TestCase
{
    /**
     * Remap идёт с мира и ревизии исходника на явно заданные метки цели.
     *
     * @return void
     */
    public function testCopyToAnotherSpaceAndRevision(): void
    {
        $written = [];
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->expects(self::once())->method('remap')->with(
            ['abilities' => ['bite']],
            9,
            2,
            5,
            null,
            3,
        )->willReturn(self::report(['abilities' => ['bite', 'howl']]));
        $copier = $this->copier($written, $sheets);

        $result = $copier->copyTo(21, 'personal', self::actor(), null, 9, 5);

        self::assertFalse($result->isConflicted());
        self::assertSame(7, $result->creature?->getId());
        self::assertSame('personal', $written['scope']);
        self::assertSame(5, $written['ownerId']);
        self::assertSame(21, $written['sourceCreatureId']);
        self::assertSame('wolf', $written['baseRaceCode']);
        self::assertSame(['abilities' => ['bite', 'howl']], $written['choices']);
        self::assertSame(9, $written['spaceId']);
        self::assertSame(5, $written['revision']);
        self::assertSame('world', $written['spaceCode']);
    }

    /**
     * Для игровой области метки берутся из порта, ревизия/мир входа игнорируются.
     *
     * @return void
     */
    public function testGameScopeUsesGameRules(): void
    {
        $written = [];
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('remap')->with(
            self::anything(),
            3,
            2,
            2,
            null,
            3,
        )->willReturn(self::report());
        $copier = $this->copier($written, $sheets);

        $copier->copyTo(21, 'game', self::actor(), 7, 999, 999);

        self::assertSame('game', $written['scope']);
        self::assertSame(7, $written['gameId']);
        self::assertNull($written['ownerId']);
        self::assertSame(3, $written['spaceId']);
    }

    /**
     * Конфликты remap'а не создают запись и отдают перемапленные choices.
     *
     * @return void
     */
    public function testConflictsDoNotWrite(): void
    {
        $written = [];
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('remap')->willReturn(self::report(['abilities' => []], [[
            'code' => 'RULE_GONE',
            'message' => 'Ability was removed',
            'stage' => 'rules',
            'path' => 'abilities[0].code',
        ]]));
        $creatures = $this->creatures($written);
        $creatures->expects(self::never())->method('create');
        $copier = $this->copier($written, $sheets, $creatures);

        $result = $copier->copyTo(21, 'personal', self::actor(), null, 9, 5);

        self::assertTrue($result->isConflicted());
        self::assertNull($result->creature);
        self::assertSame([], $written);
        self::assertSame(['abilities' => []], $result->choices);
        self::assertCount(1, $result->conflicts);
        self::assertSame('RULE_GONE', $result->conflicts[0]->code);
        self::assertSame('abilities[0].code', $result->conflicts[0]->path);
    }

    /**
     * Исправленные после конфликта choices имеет приоритет над сохранёнными.
     *
     * @return void
     */
    public function testExplicitChoicesWinOnRetry(): void
    {
        $written = [];
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->expects(self::once())->method('remap')->with(
            ['abilities' => ['fixed']],
            9,
            2,
            5,
            null,
            3,
        )->willReturn(self::report(['abilities' => ['fixed']]));
        $copier = $this->copier($written, $sheets);

        $copier->copyTo(21, 'personal', self::actor(), null, 9, 5, ['abilities' => ['fixed']]);

        self::assertSame(['abilities' => ['fixed']], $written['choices']);
    }

    /**
     * Нет права на создание в цели — записи нет.
     *
     * @return void
     */
    public function testTargetWriteRightsAreChecked(): void
    {
        $written = [];
        $creatures = $this->creatures($written);
        $creatures->expects(self::never())->method('create');
        $copier = $this->copier($written, $this->createMock(ICharacterSheetEngines::class), $creatures);

        $this->expectException(BestiaryDeniedException::class);
        $copier->copyTo(21, 'shared', new RequestActor(5, [], false));
    }

    /**
     * Сборщик сценария с фиктивными портами.
     *
     * @param array<string, mixed> $written Перехват создаваемых полей.
     * @param ICharacterSheetEngines $sheets Сборка листа.
     * @param IBestiaryCreatures|null $creatures Хранение.
     *
     * @return BestiaryCopier Сценарий.
     */
    private function copier(
        array &$written,
        ICharacterSheetEngines $sheets,
        ?IBestiaryCreatures $creatures = null,
    ): BestiaryCopier {
        $gameScope = $this->createMock(IBestiaryGameScope::class);
        $gameScope->method('isGameEditor')->willReturn(true);
        $gameScope->method('isGameOpen')->willReturn(true);
        $gameScope->method('gameRules')->willReturn([
            'spaceId' => 3,
            'spaceCode' => 'world',
            'revision' => 2,
        ]);
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturnCallback(
            static fn (int $spaceId, int $revision): CharacterRuleSlice => new CharacterRuleSlice(
                $spaceId,
                $revision,
                'world',
                [],
                [],
            ),
        );

        return new BestiaryCopier(
            $creatures ?? $this->creatures($written),
            new BestiaryAccess($gameScope),
            $sheets,
            $slices,
            $gameScope,
        );
    }

    /**
     * Хранение с перехватом новых полей.
     *
     * @param array<string, mixed> $written Перехват.
     *
     * @return IBestiaryCreatures Порт.
     */
    private function creatures(array &$written): IBestiaryCreatures
    {
        $creatures = $this->createMock(IBestiaryCreatures::class);
        $creatures->method('getForActor')->willReturn(self::source());
        $creatures->method('create')->willReturnCallback(
            static function (BestiaryCreatureNew $new) use (&$written): BestiaryCreatureRecord {
                $written = $new->fields();

                return self::record(['id' => 7]);
            },
        );

        return $creatures;
    }

    /**
     * Отчёт remap'а.
     *
     * @param array<string, mixed> $choices Choices.
     * @param array<mixed> $problems Проблемы.
     *
     * @return array<string, mixed> Отчёт.
     */
    private static function report(array $choices = ['abilities' => ['bite']], array $problems = []): array
    {
        return [
            'kind' => $problems === [] ? 'ok' : 'conflicts',
            'problems' => $problems,
            'choices' => $choices,
            'sheet' => [],
            'name' => 'Волк',
        ];
    }

    /**
     * Исходное существо.
     *
     * @return BestiaryCreatureRecord Строка.
     */
    private static function source(): BestiaryCreatureRecord
    {
        return self::record(['id' => 21]);
    }

    /**
     * Строка существа.
     *
     * @param array<string, mixed> $overrides Замены.
     *
     * @return BestiaryCreatureRecord Строка.
     */
    private static function record(array $overrides = []): BestiaryCreatureRecord
    {
        return BestiaryCreatureRecord::fromNormalized(array_merge([
            'id' => 21,
            'name' => 'Волк',
            'scope' => 'personal',
            'owner_id' => 5,
            'game_id' => null,
            'base_race_code' => 'wolf',
            'source_creature_id' => null,
            'version' => [
                'choices' => ['abilities' => ['bite']],
                'sheet' => [],
                'spaceId' => 3,
                'spaceCode' => 'world',
                'rulesRevision' => 2,
            ],
            'actual_version' => 1,
        ], $overrides));
    }

    /**
     * Актор.
     *
     * @return RequestActor Актор.
     */
    private static function actor(): RequestActor
    {
        return new RequestActor(5, [], false);
    }
}
