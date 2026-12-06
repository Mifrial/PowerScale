<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterDonorGrant;
use Mifrial\Roleplay\Character\Dto\CharacterLineageAccess;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterAbilityGrantReader;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDonorGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterLineageGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\LineageAccessGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\LineageModifyGrant;
use PHPUnit\Framework\TestCase;

/**
 * Резолвер доступа к родословной: объединение кодов и правки x/n/t.
 */
final class CharacterLineageGrantsTest extends TestCase
{
    /**
     * Без грантов доступен весь каталог, правок нет.
     *
     * @return void
     */
    public function testNoGrantsMeansFullCatalog(): void
    {
        $access = (new CharacterLineageGrants())->resolve([]);

        self::assertNull($access->getCodes());
        self::assertNull($access->getX());
        self::assertNull($access->getN());
        self::assertNull($access->getT());
    }

    /**
     * Коды нескольких грантов доступа объединяются, коды правки добавляются.
     *
     * @return void
     */
    public function testAccessGrantsAreMerged(): void
    {
        $access = (new CharacterLineageGrants())->resolve([
            new CharacterDonorGrant('first', new LineageAccessGrant(['lineage-strength', 'lineage-magic'], false)),
            new CharacterDonorGrant('second', new LineageAccessGrant(['lineage-magic', 'lineage-defense'], false)),
            new CharacterDonorGrant(
                'third',
                new LineageModifyGrant(2, 2, 6000, ['lineage-resistance'], false),
            ),
        ]);

        self::assertSame([
            'lineage-strength',
            'lineage-magic',
            'lineage-defense',
            'lineage-resistance',
        ], $access->getCodes());
        self::assertSame(2, $access->getX());
        self::assertSame(2, $access->getN());
        self::assertSame(6000, $access->getT());
    }

    /**
     * Пустой грант доступа запрещает каталог целиком.
     *
     * @return void
     */
    public function testEmptyAccessGrantAllowsNothing(): void
    {
        $access = (new CharacterLineageGrants())->resolve([
            new CharacterDonorGrant('empty', new LineageAccessGrant([], false)),
        ]);

        self::assertSame([], $access->getCodes());
    }

    /**
     * Побеждает последнее непустое значение; null не стирает прежнее.
     *
     * @return void
     */
    public function testLastModifyValueWins(): void
    {
        $access = (new CharacterLineageGrants())->resolve([
            new CharacterDonorGrant('first', new LineageModifyGrant(1, 2, 600, [], false)),
            new CharacterDonorGrant('second', new LineageModifyGrant(2, null, null, [], false)),
        ]);

        self::assertSame(2, $access->getX());
        self::assertSame(2, $access->getN());
        self::assertSame(600, $access->getT());
    }

    /**
     * Относительные правки: x_add суммируется, n_factor перемножается.
     *
     * @return void
     */
    public function testRelativeEditsAccumulate(): void
    {
        $access = (new CharacterLineageGrants())->resolve([
            new CharacterDonorGrant('full', new LineageModifyGrant(null, null, null, [], false, 1)),
            new CharacterDonorGrant('full-again', new LineageModifyGrant(null, null, null, [], false, 1)),
            new CharacterDonorGrant('strong', new LineageModifyGrant(null, null, null, [], false, null, 2)),
            new CharacterDonorGrant('strong-again', new LineageModifyGrant(null, null, null, [], false, null, 2)),
        ]);

        self::assertSame(2, $access->getXAdd());
        self::assertSame(4, $access->getNFactor());
    }

    /**
     * Прибавка и множитель ложатся поверх базы из ссылки расы.
     *
     * @return void
     */
    public function testApplyRelativeEditsAfterBase(): void
    {
        $service = new CharacterLineageGrants();
        $access = new CharacterLineageAccess(null, null, null, null, 1, 2);

        self::assertSame(
            ['x' => 3, 'n' => 4, 't' => 6000],
            $service->apply(['x' => 2, 'n' => 2, 't' => 6000], $access),
        );
    }

    /**
     * Переопределение применяется до относительной правки.
     *
     * @return void
     */
    public function testOverrideThenRelativeEdit(): void
    {
        $service = new CharacterLineageGrants();
        $access = new CharacterLineageAccess(null, 1, 2, null, 1, 2);

        self::assertSame(
            ['x' => 2, 'n' => 4],
            $service->apply(['x' => 2, 'n' => 2], $access),
        );
    }

    /**
     * Правки накладываются поверх параметров ссылки расы и дефолтов.
     *
     * @return void
     */
    public function testApplyOverridesOnlyGivenValues(): void
    {
        $service = new CharacterLineageGrants();
        $access = new CharacterLineageAccess(null, 2, null, 0);

        self::assertSame(
            ['x' => 2, 'n' => 2, 't' => 0, 'other' => 5],
            $service->apply(['x' => 1, 'n' => 2, 't' => 6000, 'other' => 5], $access),
        );
    }

    /**
     * Автоматическая расовая обёртка даёт доступ и правки без выбранных способностей.
     *
     * @return void
     */
    public function testRaceWrapperGrantsAreRead(): void
    {
        $slice = $this->slice();
        $choices = new CharacterChoices('Имя', 'test-race', [], [], [], [], true);
        $grants = (new CharacterAbilityGrantReader(
            new CharacterDonorGrants(),
            new CharacterRaceAbilityCodes(),
        ))->grants($slice, $choices, []);

        $access = (new CharacterLineageGrants())->resolve($grants);

        self::assertSame([
            'lineage-resistance',
            'lineage-defense',
            'lineage-dexterity',
            'lineage-perception',
            'lineage-strength',
            'lineage-endurance',
            'lineage-magic',
        ], $access->getCodes());
        self::assertSame(2, $access->getX());
        self::assertSame(2, $access->getN());
        self::assertSame(6000, $access->getT());
    }

    /**
     * Срез с расой и её автоматической обёрткой.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    20,
                    1,
                    'test-race',
                    true,
                    'race',
                    'Раса',
                    '',
                    [
                        'parent_race_code' => null,
                        'abilities' => [['ability_code' => 'dragon-blood-arghat', 'automatic' => true]],
                    ],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
            new CharacterResolvedRule(
                new RuleVersionRecord(
                    21,
                    2,
                    'dragon-blood-arghat',
                    true,
                    'ability',
                    'Даргран Блют: аргхат',
                    '',
                    [
                        'type' => 'trait',
                        'zones' => [],
                        'requirements' => [],
                        'grants' => [[
                            'level' => 1,
                            'grants' => [[
                                'type' => 'lineage_access',
                                'codes' => [
                                    'lineage-resistance',
                                    'lineage-defense',
                                    'lineage-dexterity',
                                    'lineage-perception',
                                    'lineage-strength',
                                    'lineage-endurance',
                                    'lineage-magic',
                                ],
                                'permanent' => true,
                            ], [
                                'type' => 'lineage_modify',
                                'x' => 2,
                                'n' => 2,
                                't' => 6000,
                                'permanent' => true,
                            ]],
                        ]],
                        'parent_ability_code' => null,
                    ],
                    [],
                    [],
                    'needs_work',
                    '',
                    DateTime::now(),
                ),
                [],
            ),
        ], []);
    }
}
