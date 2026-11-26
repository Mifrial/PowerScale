<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedTable;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackVariationRecord;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Service\GameBestiaryPackCompatibility;
use Mifrial\Roleplay\Game\Service\GameBestiaryRuleCompatibility;
use Mifrial\Roleplay\Game\Service\GameBestiaryScope;
use Mifrial\Roleplay\Game\Service\GameNpcDocument;
use Mifrial\Roleplay\Game\Service\GameNpcTranslate;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Отчёт совместимости вариации бестиария и игры без записи в БД.
 */
final class GameBestiaryPackCompatibilityTest extends TestCase
{
    /**
     * Совпадающие метки дают 100% без remap.
     *
     * @return void
     */
    public function testSameLabelsDoNotRemap(): void
    {
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->expects(self::never())->method('remap');
        $service = $this->service($sheets, 7, 4, [self::creature(21, 7, 4)]);

        $report = $service->check(7, 50, new RequestActor(5, [], false), []);

        self::assertSame(100, $report->matchPercent);
        self::assertSame(1, $report->total);
        self::assertSame(1, $report->unchanged);
        self::assertSame([], $report->items[0]->changes);
    }

    /**
     * Чужая ревизия считает изменившихся существ и режет список.
     *
     * @return void
     */
    public function testDifferentRevisionReportsChangedCreatures(): void
    {
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('remap')->willReturnCallback(
            static fn (array $choices): array => [
                'kind' => 'ok',
                'problems' => [],
                'choices' => ['name' => $choices['name'] ?? ''],
                'sheet' => [],
            ],
        );
        $service = $this->service($sheets, 3, 2, [self::creature(21, 3, 2), self::creature(22, 3, 2)]);

        $report = $service->check(7, 50, new RequestActor(5, [], false), []);

        self::assertSame(2, $report->total);
        self::assertSame(2, $report->changed);
        self::assertSame(0, $report->conflicted);
        self::assertNotEmpty($report->items[0]->changes);
        self::assertSame(2, count($report->items));
        self::assertFalse($report->truncated);
    }

    /**
     * Отбор существ пересекается с вариацией; неизвестный id игнорируется.
     *
     * @return void
     */
    public function testCreatureIdsAreIntersected(): void
    {
        $sheets = $this->createMock(ICharacterSheetEngines::class);
        $sheets->method('remap')->willReturnCallback(
            static fn (array $choices): array => [
                'kind' => 'ok', 'problems' => [], 'choices' => $choices, 'sheet' => [],
            ],
        );
        $service = $this->service($sheets, 3, 2, [self::creature(21, 3, 2), self::creature(22, 3, 2)]);

        $report = $service->check(7, 50, new RequestActor(5, [], false), [22, 999]);

        self::assertSame(1, $report->total);
        self::assertSame(22, $report->items[0]->creatureId);
    }

    /**
     * Не ведущий не получает отчёт.
     *
     * @return void
     */
    public function testNonEditorIsDenied(): void
    {
        $service = $this->service($this->createMock(ICharacterSheetEngines::class), 7, 4);

        $this->expectException(GameNotFoundException::class);
        $service->check(7, 50, new RequestActor(6, [], false), []);
    }

    /**
     * Собирает сценарий отчёта.
     *
     * @param ICharacterSheetEngines $sheets Сборка листа.
     * @param int $variationSpaceId Мир вариации.
     * @param int $variationRevision Ревизия вариации.
     * @param array<int, BestiaryCreatureRecord> $creatures Существа.
     *
     * @return GameBestiaryPackCompatibility Сценарий.
     */
    private function service(
        ICharacterSheetEngines $sheets,
        int $variationSpaceId,
        int $variationRevision,
        array $creatures = [],
    ): GameBestiaryPackCompatibility {
        $games = $this->createMock(IGames::class);
        $games->method('get')->willReturn(self::game());
        $records = $this->createMock(IOpenedRecords::class);
        $records->method('getUnique')->willReturn(null);
        $memberTable = $this->createMock(IOpenedTable::class);
        $memberTable->method('records')->willReturn($records);
        $gateway = $this->createMock(ISmartTableGateway::class);
        $gateway->method('open')->willReturn($memberTable);
        $scope = new GameBestiaryScope($games, new GameMemberRepository($gateway));

        $packs = $this->createMock(IBestiaryPacks::class);
        $packs->method('getVariationForActor')->willReturn(self::variation($variationSpaceId, $variationRevision));
        $packs->method('creatureIdsForVariation')->willReturn(array_map(
            static fn (BestiaryCreatureRecord $creature): int => $creature->getId(),
            $creatures,
        ));

        $bestiaryCreatures = $this->createMock(IBestiaryCreatures::class);
        $bestiaryCreatures->method('getForActor')->willReturnCallback(
            static function (int $creatureId) use ($creatures): BestiaryCreatureRecord {
                foreach ($creatures as $creature) {
                    if ($creature->getId() === $creatureId) {
                        return $creature;
                    }
                }

                return $creatures[0];
            },
        );

        $ruleSlices = $this->createMock(ICharacterRuleSlices::class);
        $ruleSlices->method('get')->willReturnCallback(
            static fn (int $spaceId, int $revision): CharacterRuleSlice => new CharacterRuleSlice(
                $spaceId,
                $revision,
                'world',
                [new CharacterResolvedRule(
                    new RuleVersionRecord(
                        1,
                        1,
                        'swing',
                        true,
                        'ability',
                        'Swing',
                        '',
                        [],
                        [],
                        [],
                        'needs_work',
                        '',
                        DateTime::now(),
                    ),
                    [],
                )],
                [],
            ),
        );
        $npcRepository = new GameNpcRepository($gateway);
        $translator = new GameNpcTranslate($sheets, new GameNpcDocument(), $npcRepository, $ruleSlices);

        return new GameBestiaryPackCompatibility(
            $games,
            $scope,
            $packs,
            $bestiaryCreatures,
            $translator,
            new GameBestiaryRuleCompatibility($ruleSlices),
        );
    }

    /**
     * Существо.
     *
     * @param int $id Id.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return BestiaryCreatureRecord Существо.
     */
    private static function creature(int $id, int $spaceId, int $revision): BestiaryCreatureRecord
    {
        return BestiaryCreatureRecord::fromNormalized([
            'id' => $id,
            'name' => 'Волк #' . $id,
            'scope' => 'shared',
            'owner_id' => 5,
            'game_id' => null,
            'base_race_code' => null,
            'source_creature_id' => null,
            'version' => [
                'choices' => ['name' => 'Волк #' . $id, 'raceCode' => ''],
                'sheet' => [],
                'spaceId' => $spaceId,
                'spaceCode' => 'world',
                'rulesRevision' => $revision,
            ],
            'actual_version' => 1,
        ]);
    }

    /**
     * Вариация.
     *
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return BestiaryPackVariationRecord Вариация.
     */
    private static function variation(int $spaceId, int $revision): BestiaryPackVariationRecord
    {
        return BestiaryPackVariationRecord::fromNormalized([
            'id' => 50,
            'pack_id' => 12,
            'pack_code' => 'bandits',
            'pack_name' => 'Разбойники',
            'pack_scope' => 'shared',
            'pack_active' => true,
            'space_id' => $spaceId,
            'space_code' => 'world',
            'space_name' => 'Мир',
            'revision' => $revision,
            'source_variation_id' => null,
            'active' => true,
            'can_write' => true,
        ]);
    }

    /**
     * Игра.
     *
     * @return GameRecord Игра.
     */
    private static function game(): GameRecord
    {
        return GameRecord::fromNormalized([
            'id' => 7,
            'owner_id' => 5,
            'name' => 'Tale',
            'short_description' => '',
            'description' => '',
            'status' => 'draft',
            'visibility' => 'all',
            'join_policy' => 'anyone',
            'space_id' => 7,
            'space_code' => 'world',
            'rules_revision' => 4,
            'os_points_limit' => null,
            'ol_points_limit' => null,
            'or_points_limit' => null,
            'money_limit' => null,
            'whitelist' => [],
            'created_at' => DateTime::now(),
            'updated_at' => DateTime::now(),
        ]);
    }
}
