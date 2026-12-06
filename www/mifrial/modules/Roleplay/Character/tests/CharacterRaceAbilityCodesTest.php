<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Ссылки расы и вида: раса побеждает вид, дубли кодов схлопываются.
 */
final class CharacterRaceAbilityCodesTest extends TestCase
{
    /**
     * Аргхат: своя ссылка dragon-blood x=2 перекрывает видовую x=1.
     *
     * @return void
     */
    public function testRaceReferenceOverridesSpeciesAndCollapsesDuplicates(): void
    {
        $slice = new CharacterRuleSlice(1, 1, 'world', [
            $this->rule(1, 'draconids', 'species', [
                'parent_race_code' => null,
                'abilities' => [
                    [
                        'ability_code' => 'dragon-blood',
                        'automatic' => true,
                        'parameters' => ['x' => ['base' => 1, 'size' => 0]],
                    ],
                ],
            ]),
            $this->rule(2, 'groghaar-arghat', 'race', [
                'parent_race_code' => 'draconids',
                'abilities' => [
                    [
                        'ability_code' => 'dragon-blood',
                        'automatic' => true,
                        'parameters' => ['x' => ['base' => 2, 'size' => 0]],
                    ],
                    ['ability_code' => 'magic-core-capacity', 'automatic' => true],
                    ['ability_code' => 'magic-core-capacity', 'automatic' => false],
                ],
            ]),
        ], []);

        $codes = new CharacterRaceAbilityCodes();

        self::assertSame(['x' => 2], $codes->getParameters($slice, 'groghaar-arghat', 'dragon-blood'));
        self::assertSame(
            ['dragon-blood', 'magic-core-capacity'],
            $codes->getAutomaticCodes($slice, 'groghaar-arghat'),
        );
        self::assertSame(
            ['dragon-blood', 'magic-core-capacity'],
            $codes->getCodes($slice, 'groghaar-arghat'),
        );
    }

    /**
     * Правило среза.
     *
     * @param int $id Id версии.
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Спека.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(int $id, string $code, string $type, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(
                $id,
                $id,
                $code,
                true,
                $type,
                $code,
                '',
                $spec,
                [],
                [],
                'needs_work',
                '',
                DateTime::now(),
            ),
            [],
        );
    }
}
