<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\CharacterSheetEngine;
use Mifrial\Roleplay\Character\Service\Save\CharacterSaveAssembly;
use Mifrial\Roleplay\Character\Service\Save\CharacterShopBalance;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDonorGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterSpecReader;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Remap берёт исходный срез из другого пространства, целевой — из основного.
 */
final class CharacterSheetEngineCrossSpaceTest extends TestCase
{
    /**
     * Новый аргумент меняет только загрузку источника.
     *
     * @return void
     */
    public function testSourceSpaceOverridesTargetSpace(): void
    {
        $loaded = [];
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturnCallback(
            static function (int $spaceId, int $revision) use (&$loaded): CharacterRuleSlice {
                $loaded[] = [$spaceId, $revision];

                return self::slice($spaceId, $revision);
            },
        );

        $engine = new CharacterSheetEngine($slices, new CharacterSaveAssembly(
            $slices,
            $this->cleanSheets(),
            new CharacterShopBalance(new CharacterSpecReader(), new CharacterDonorGrants()),
        ));
        $report = $engine->remap(['raceCode' => 'human'], 3, 1, 2, null, 7);

        self::assertSame([[7, 1], [3, 2]], array_slice($loaded, 0, 2));
        self::assertSame('ok', $report['kind']);
        self::assertSame(2, $report['revision']);
    }

    /**
     * Старый вызов без шестого аргумента не ломается.
     *
     * @return void
     */
    public function testLegacyCallUsesSingleSpace(): void
    {
        $loaded = [];
        $slices = $this->createMock(ICharacterRuleSlices::class);
        $slices->method('get')->willReturnCallback(
            static function (int $spaceId, int $revision) use (&$loaded): CharacterRuleSlice {
                $loaded[] = [$spaceId, $revision];

                return self::slice($spaceId, $revision);
            },
        );

        $engine = new CharacterSheetEngine($slices, new CharacterSaveAssembly(
            $slices,
            $this->cleanSheets(),
            new CharacterShopBalance(new CharacterSpecReader(), new CharacterDonorGrants()),
        ));
        $engine->remap(['raceCode' => 'human'], 3, 1, 2);

        self::assertSame([[3, 1], [3, 2]], array_slice($loaded, 0, 2));
    }

    /**
     * Срез с одной расой.
     *
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return CharacterRuleSlice Срез.
     */
    private static function slice(int $spaceId, int $revision): CharacterRuleSlice
    {
        return new CharacterRuleSlice($spaceId, $revision, 'world-' . $spaceId, [
            new CharacterResolvedRule(
                new RuleVersionRecord(10, 1, 'human', true, 'race', 'Human', '', [], [], [], 'needs_work', '', DateTime::now()),
                [],
            ),
        ], []);
    }

    /**
     * Валидатор без замечаний.
     *
     * @return ICharacterSheets Порт.
     */
    private function cleanSheets(): ICharacterSheets
    {
        $sheets = $this->createMock(ICharacterSheets::class);
        $sheets->method('validate')->willReturnCallback(
            static fn (CharacterRuleSlice $slice, CharacterChoices $choices): CharacterValidation =>
                new CharacterValidation([], [], [], 0, [], [], [], true),
        );

        return $sheets;
    }
}
