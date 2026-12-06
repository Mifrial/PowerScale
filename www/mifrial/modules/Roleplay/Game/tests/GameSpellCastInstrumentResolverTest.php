<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterAbilityChoice;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameSpellCastInstrumentResolver;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Инструмент каста: строка инвентаря, признак предмета и эффективные эффекты.
 */
final class GameSpellCastInstrumentResolverTest extends TestCase
{
    /**
     * Купленная черта даёт рогам фиксированное пробитие.
     *
     * @return void
     */
    public function testResolvesPurchasedModifier(): void
    {
        $instrument = (new GameSpellCastInstrumentResolver())->resolve(
            $this->slice(),
            $this->choicesDocument(true),
            $this->model(),
            5,
        );

        self::assertNotNull($instrument);
        self::assertSame(5, $instrument->getInventoryId());
        self::assertSame('horns', $instrument->getCode());
        self::assertCount(1, $instrument->getEffects());
        self::assertSame('resistance_penetration', $instrument->getEffects()[0]->getType());
        self::assertSame(4, $instrument->getEffects()[0]->getValue());
    }

    /**
     * Чужой id отвергается.
     *
     * @return void
     */
    public function testRejectsUnknownRow(): void
    {
        $this->expectException(GameInvalidException::class);
        (new GameSpellCastInstrumentResolver())->resolve(
            $this->slice(),
            $this->choicesDocument(true),
            $this->model(),
            99,
        );
    }

    /**
     * Неэкипированный неврождённый предмет отвергается.
     *
     * @return void
     */
    public function testRejectsUnequippedItem(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolver()->resolve(
            $this->slice(false),
            $this->choicesDocument(false),
            $this->model(),
            5,
        );
    }

    /**
     * Без модификатора эффектов нет, но инструмент допустим.
     *
     * @return void
     */
    public function testInstrumentWithoutModifierHasNoEffects(): void
    {
        $instrument = $this->resolver()->resolve(
            $this->slice(),
            $this->choicesDocument(true),
            $this->model(false),
            5,
        );

        self::assertNotNull($instrument);
        self::assertSame([], $instrument->getEffects());
    }

    private function resolver(): GameSpellCastInstrumentResolver
    {
        return new GameSpellCastInstrumentResolver();
    }

    private function slice(bool $innate = true): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', [
            $this->rule('horns', 'item', [
                'category' => 'equipment',
                'innate' => $innate,
            ], ['spell-instrument', 'horns']),
            $this->rule('groghaar-horns-power-upgrade', 'item_modifier', [
                'type_code' => 'racial',
                'applies' => ['keyword_all' => ['horns'], 'keyword_any' => [], 'keyword_none' => []],
                'price' => [],
                'effects' => [],
                'operations' => [
                    [
                        'type' => 'spell_effect',
                        'effect' => ['type' => 'resistance_penetration', 'value' => 4],
                    ],
                ],
            ]),
            $this->rule('groghaar-horns-power', 'ability', [
                'type' => 'trait',
                'zones' => [],
                'grants' => [
                    [
                        'level' => 1,
                        'grants' => [
                            [
                                'type' => 'item_modification',
                                'item_code' => 'horns',
                                'modifier_code' => 'groghaar-horns-power-upgrade',
                            ],
                        ],
                    ],
                ],
                'parent_ability_code' => null,
            ]),
        ], []);
    }

    /**
     * @param array<string, mixed> $spec Spec.
     * @param array<int, string> $keywords Признаки.
     */
    private function rule(string $code, string $type, array $spec, array $keywords = []): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(
                1,
                1,
                $code,
                true,
                $type,
                $code,
                '',
                $spec,
                [],
                [],
                'ready',
                '',
                DateTime::now(),
            ),
            $keywords,
        );
    }

    private function model(bool $withTrait = true): CharacterChoices
    {
        return new CharacterChoices(
            'Caster',
            'groghaar',
            $withTrait ? [new CharacterAbilityChoice('groghaar-horns-power', 1, 'magic', 'magic', null, null, null)] : [],
            [],
            [],
            [],
            null,
        );
    }

    /**
     * @return array<string, mixed> Документ выборов.
     */
    private function choicesDocument(bool $equipped): array
    {
        return [
            'inventory' => [
                [
                    'id' => 5,
                    'ruleCode' => 'horns',
                    'equipped' => $equipped,
                    'modifiers' => [],
                ],
            ],
        ];
    }
}
