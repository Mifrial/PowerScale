<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterAbilityChoice;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Dto\GameSpellCastInstrument;
use Mifrial\Roleplay\Game\Dto\GameSpellCastUpgradeResolution;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameSpellCastUpgrades;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет применимость и расчёт улучшений каста.
 */
final class GameSpellCastUpgradesTest extends TestCase
{
    /**
     * Улучшение пути даёт ОД и преимущество.
     *
     * @return void
     */
    public function testAppliesPathUpgrade(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('careful', $this->pathUpgrade())],
            [$this->ability('careful', 'arcanist')],
            'arcanist',
            [['code' => 'careful', 'value' => null]],
        );

        self::assertFalse($resolution->isEmpty());
        self::assertSame(1, $resolution->getActionPointDelta());
        self::assertSame(0, $resolution->getRequiredPowerDelta());
        self::assertSame(0, $resolution->getResistancePenetration());
        self::assertCount(1, $resolution->getApplied());
        self::assertSame('careful', $resolution->getApplied()[0]->getRuleCode());
        self::assertSame('Name', $resolution->getApplied()[0]->getName());
        self::assertCount(1, $resolution->getAdvantages());
        self::assertSame('careful', $resolution->getAdvantages()[0]->getSourceCode());
        self::assertSame(1, $resolution->getAdvantages()[0]->getDelta());
    }

    /**
     * Улучшение чужого пути отклоняется.
     *
     * @return void
     */
    public function testRejectsAnotherPath(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('careful', $this->pathUpgrade())],
            [$this->ability('careful', 'arcanist')],
            'psionics',
            [['code' => 'careful', 'value' => null]],
        );
    }

    /**
     * any_path снимает совпадение пути.
     *
     * @return void
     */
    public function testAllowsAnyPath(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('piercing', $this->anyPathUpgrade())],
            [$this->ability('piercing', 'arcanist')],
            'psionics',
            [['code' => 'piercing', 'value' => 2]],
        );

        self::assertSame(2, $resolution->getRequiredPowerDelta());
        self::assertSame(4, $resolution->getResistancePenetration());
    }

    /**
     * Родитель улучшения совпал с заклинанием.
     *
     * @return void
     */
    public function testAppliesParentUpgrade(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('parent', $this->parentUpgrade('lightning-strike'))],
            [$this->ability('parent', 'arcanist')],
            'arcanist',
            [['code' => 'parent', 'value' => null]],
            'lightning-strike',
        );

        self::assertSame(1, $resolution->getActionPointDelta());
    }

    /**
     * Чужое заклинание отклоняется.
     *
     * @return void
     */
    public function testRejectsParentOfAnotherSpell(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('parent', $this->parentUpgrade('ice-lance'))],
            [$this->ability('parent', 'arcanist')],
            'arcanist',
            [['code' => 'parent', 'value' => null]],
            'lightning-strike',
        );
    }

    /**
     * Родитель улучшения чужого пути отклоняется.
     *
     * @return void
     */
    public function testRejectsParentUpgradeOfAnotherPath(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('parent', $this->parentUpgrade('lightning-strike'))],
            [$this->ability('parent', 'arcanist')],
            'psionics',
            [['code' => 'parent', 'value' => null]],
            'lightning-strike',
        );
    }

    /**
     * Родитель улучшения с кодом пути каста разрешён.
     *
     * @return void
     */
    public function testAllowsParentUpgradeOnCastPath(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('parent', $this->parentUpgrade('lightning-strike'))],
            [$this->ability('parent', 'psionics')],
            'psionics',
            [['code' => 'parent', 'value' => null]],
            'lightning-strike',
        );

        self::assertSame(1, $resolution->getActionPointDelta());
    }

    /**
     * Улучшение без родителя и без домена отклоняется даже при any_path.
     *
     * @return void
     */
    /**
     * Любой путь не требует домена экземпляра.
     *
     * @return void
     */
    public function testAllowsDomainlessUpgradeWithAnyPath(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('piercing', $this->anyPathUpgrade())],
            [$this->ability('piercing', '')],
            'arcanist',
            [['code' => 'piercing', 'value' => 1]],
        );

        self::assertSame(2, $resolution->getResistancePenetration());
    }

    /**
     * Неизученный код отклоняется.
     *
     * @return void
     */
    public function testRejectsUnknownCode(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve([], [], 'arcanist', [['code' => 'unknown', 'value' => null]]);
    }

    /**
     * Повтор кода отклоняется.
     *
     * @return void
     */
    public function testRejectsDuplicate(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('careful', $this->pathUpgrade())],
            [$this->ability('careful', 'arcanist')],
            'arcanist',
            [['code' => 'careful', 'value' => null], ['code' => 'careful', 'value' => null]],
        );
    }

    /**
     * Значение шага считается по формуле.
     *
     * @param int|null $value Значение.
     * @param int $requiredPowerDelta Добавка мощи.
     * @param int $penetration Пробитие.
     *
     * @return void
     */
    #[DataProvider('valueProvider')]
    public function testComputesPenetrationValue(
        ?int $value,
        int $requiredPowerDelta,
        int $penetration,
    ): void {
        $resolution = $this->resolve(
            [$this->upgradeRule('piercing', $this->anyPathUpgrade())],
            [$this->ability('piercing', 'arcanist')],
            'arcanist',
            [['code' => 'piercing', 'value' => $value]],
        );

        self::assertSame($requiredPowerDelta, $resolution->getRequiredPowerDelta());
        self::assertSame($penetration, $resolution->getResistancePenetration());
    }

    /**
     * Значения шага.
     *
     * @return iterable<string, array{int|null, int, int}> Наборы.
     */
    public static function valueProvider(): iterable
    {
        yield 'default' => [null, 1, 2];
        yield 'zero' => [0, 0, 0];
        yield 'one' => [1, 1, 2];
        yield 'two' => [2, 2, 4];
    }

    /**
     * Неподдержанные примитивы отклоняются по форме.
     *
     * @param array<string, mixed> $upgrade Улучшение.
     *
     * @return void
     */
    #[DataProvider('unsupportedProvider')]
    public function testRejectsUnsupportedPrimitives(array $upgrade): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('synthetic', $this->skill(['spell_upgrade' => $upgrade]))],
            [$this->ability('synthetic', 'arcanist')],
            'arcanist',
            [['code' => 'synthetic', 'value' => null]],
        );
    }

    /**
     * Неподдержанные примитивы.
     *
     * @return iterable<string, array{array<string, mixed>}> Наборы.
     */
    public static function unsupportedProvider(): iterable
    {
        yield 'charge cap' => [[
            'action_point_delta' => 0,
            'charge_cap' => ['base' => 1, 'experience_keyword_code' => 'magic'],
        ]];
    }

    /**
     * Цепь применяется и отдаётся из разрешения.
     *
     * @return void
     */
    public function testAppliesChainUpgrade(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('chain', $this->chainUpgrade())],
            [$this->ability('chain', 'psionics')],
            'psionics',
            [['code' => 'chain', 'value' => null]],
        );

        self::assertSame(1, $resolution->getActionPointDelta());
        self::assertNotNull($resolution->getChain());
        self::assertSame(1, $resolution->getChain()?->getDamageSizePerHop());
    }

    /**
     * Цепь из записи источника применяется без изученного уровня.
     *
     * @return void
     */
    public function testRecordedChainUpgradeApplies(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('chain', $this->chainUpgrade())],
            [],
            'simple-magic',
            [['code' => 'chain', 'value' => null]],
            'lightning-strike',
            ['chain'],
        );

        self::assertSame(1, $resolution->getActionPointDelta());
        self::assertSame('chain', $resolution->getChainRuleCode());
        self::assertNotNull($resolution->getChain());
    }

    /**
     * Неизвестное значение формы цепи отклоняется при касте.
     *
     * @param string $key Поле формы.
     * @param string $value Значение.
     *
     * @return void
     */
    #[DataProvider('unknownChainProvider')]
    public function testRejectsUnknownChainForm(string $key, string $value): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('chain', $this->chainUpgrade([$key => $value]))],
            [$this->ability('chain', 'psionics')],
            'psionics',
            [['code' => 'chain', 'value' => null]],
        );
    }

    /**
     * Неизвестные значения формы цепи.
     *
     * @return iterable<string, array{string, string}> Наборы.
     */
    public static function unknownChainProvider(): iterable
    {
        yield 'retarget' => ['retarget', 'nearest'];
        yield 'same target' => ['same_target', 'forbidden'];
    }

    /**
     * Цепь любого пути.
     *
     * @param array<string, mixed> $extra Поля цепи.
     *
     * @return array<string, mixed> Spec.
     */
    private function chainUpgrade(array $extra = []): array
    {
        return $this->skill([
            'parent_ability_code' => 'lightning-strike',
            'spell_upgrade' => [
                'action_point_delta' => 1,
                'chain' => array_merge([
                    'damage_size_per_hop' => 1,
                    'min' => ['base' => 3, 'size' => -1],
                    'retarget' => 'from_last_hit',
                    'same_target' => 'via_other',
                ], $extra),
            ],
        ]);
    }

    /**
     * any_spell снимает требование родителя и домена.
     *
     * @return void
     */
    public function testAllowsAnySpellWithoutParentOrDomain(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('magic-skin', $this->anySpellUpgrade())],
            [$this->ability('magic-skin', '')],
            'arcanist',
            [['code' => 'magic-skin', 'value' => 1, 'sourceKey' => 'inventory:5']],
            'lightning-strike',
        );

        self::assertCount(1, $resolution->getApplied());
        self::assertSame(2, $resolution->getUsedPowerDelta());
        self::assertSame(-1, $resolution->getAvailableControlDelta());
        self::assertCount(1, $resolution->getResourceSpends());
        self::assertSame('inventory:5', $resolution->getResourceSpends()[0]->getSourceKey());
        self::assertSame(1, $resolution->getResourceSpends()[0]->getValue());
    }

    /**
     * Заём без sourceKey отклоняется.
     *
     * @return void
     */
    public function testRejectsBorrowWithoutSource(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('magic-skin', $this->anySpellUpgrade())],
            [$this->ability('magic-skin', '')],
            'arcanist',
            [['code' => 'magic-skin', 'value' => 1]],
            'lightning-strike',
        );
    }

    /**
     * sourceKey у улучшения без заёма отклоняется.
     *
     * @return void
     */
    public function testRejectsSourceOnNonBorrowUpgrade(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('careful', $this->pathUpgrade())],
            [$this->ability('careful', 'arcanist')],
            'arcanist',
            [['code' => 'careful', 'sourceKey' => 'inventory:5']],
        );
    }

    /**
     * Значение заёма по умолчанию — один шаг.
     *
     * @return void
     */
    public function testBorrowDefaultsToOneStep(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('magic-skin', $this->anySpellUpgrade())],
            [$this->ability('magic-skin', '')],
            'arcanist',
            [['code' => 'magic-skin', 'sourceKey' => 'inventory:5']],
            'lightning-strike',
        );

        self::assertSame(1, $resolution->getResourceSpends()[0]->getValue());
    }

    /**
     * Карточка заёма.
     *
     * @param array<string, mixed> $extra Дополнительные поля формы.
     *
     * @return array<string, mixed> Spec.
     */
    private function anySpellUpgrade(array $extra = []): array
    {
        return $this->skill([
            'spell_upgrade' => array_merge([
                'action_point_delta' => 0,
                'any_spell' => true,
                'any_path' => false,
                'keyword_codes' => [],
                'state_permanence' => false,
                'resource_spend' => [
                    'resource_kind' => 'item_mana',
                    'power_per_spend' => 2,
                    'control_per_spend' => -1,
                ],
            ], $extra),
        ]);
    }

    /**
     * Права даёт только экземпляр нужного пути.
     *
     * @return void
     */
    public function testUsesOnlyMatchingDomainInstance(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('careful', $this->pathUpgrade())],
            [$this->ability('careful', 'arcanist'), $this->ability('careful', 'psionics')],
            'psionics',
            [['code' => 'careful', 'value' => null]],
        );

        self::assertSame(1, $resolution->getActionPointDelta());
    }

    /**
     * Значение у улучшения без пробития отклоняется.
     *
     * @return void
     */
    public function testRejectsValueForNonPenetration(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('careful', $this->pathUpgrade())],
            [$this->ability('careful', 'arcanist')],
            'arcanist',
            [['code' => 'careful', 'value' => 1]],
        );
    }

    /**
     * Код карточки и domain_ref ни на что не влияют.
     *
     * @return void
     */
    public function testIgnoresCardCodeAndDomainRef(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('arbitrary-code', $this->pathUpgrade(['domain_ref' => 'weapon-family']))],
            [$this->ability('arbitrary-code', 'arcanist')],
            'arcanist',
            [['code' => 'arbitrary-code', 'value' => null]],
        );

        self::assertSame(1, $resolution->getActionPointDelta());
    }

    /**
     * Карточка с «контентным» кодом без формы улучшения отклоняется.
     *
     * @return void
     */
    public function testRejectsKnownCodeWithoutForm(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('careful', $this->skill(['type' => 'skill']))],
            [$this->ability('careful', 'arcanist')],
            'arcanist',
            [['code' => 'careful', 'value' => null]],
        );
    }

    /**
     * Записанное улучшение применяется без изученного уровня: источник даёт его из записи.
     *
     * @return void
     */
    public function testRecordedUpgradeAppliesWithoutLearnedLevel(): void
    {
        $resolution = $this->resolve(
            [$this->upgradeRule('careful', $this->parentUpgrade('lightning-strike'))],
            [],
            'simple-magic',
            [['code' => 'careful', 'value' => null]],
            'lightning-strike',
            ['careful'],
        );

        self::assertSame(1, $resolution->getActionPointDelta());
        self::assertCount(1, $resolution->getApplied());
    }

    /**
     * Улучшение, которого нет в записи источника, отклоняется.
     *
     * @return void
     */
    public function testRecordedUpgradeMustBeRecorded(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('careful', $this->parentUpgrade('lightning-strike'))],
            [$this->ability('careful', 'simple-magic')],
            'simple-magic',
            [['code' => 'careful', 'value' => null]],
            'lightning-strike',
            [],
        );
    }

    /**
     * Записанное улучшение чужого заклинания отклоняется.
     *
     * @return void
     */
    public function testRecordedUpgradeMustBelongToSpell(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$this->upgradeRule('careful', $this->parentUpgrade('other-spell'))],
            [],
            'simple-magic',
            [['code' => 'careful', 'value' => null]],
            'lightning-strike',
            ['careful'],
        );
    }

    /**
     * Пустой выбор — пустое разрешение.
     *
     * @return void
     */
    public function testEmptySelection(): void
    {
        $resolution = $this->resolve([], [], 'arcanist', []);

        self::assertTrue($resolution->isEmpty());
        self::assertSame(0, $resolution->getActionPointDelta());
        self::assertSame([], $resolution->getAdvantages());
    }

    /**
     * Разрешает выбор.
     *
     * @param array<int, CharacterResolvedRule> $rules Карточки.
     * @param array<int, CharacterAbilityChoice> $abilities Экземпляры.
     * @param string $pathCode Путь каста.
     * @param array<int, array{code: string, value: int|null, sourceKey?: string|null}> $selected Выбор.
     * @param string $spellCode Заклинание.
     * @param array<int, string>|null $recordedCodes Улучшения записи источника или null.
     *
     * @return GameSpellCastUpgradeResolution Разрешение.
     */
    private function resolve(
        array $rules,
        array $abilities,
        string $pathCode,
        array $selected,
        string $spellCode = 'lightning-strike',
        ?array $recordedCodes = null,
        ?GameSpellCastInstrument $instrument = null,
    ): GameSpellCastUpgradeResolution {
        $slice = new CharacterRuleSlice(1, 1, 'world', $rules, []);
        $model = new CharacterChoices('Caster', null, $abilities, [], [], [], null);
        $levels = [];
        foreach ($abilities as $ability) {
            $levels[$ability->getRuleCode()] = $ability->getLevel();
        }

        return (new GameSpellCastUpgrades())->resolve(
            $slice,
            $model,
            $levels,
            $spellCode,
            $pathCode,
            $selected,
            $recordedCodes,
            $instrument,
        );
    }

    /**
     * Улучшение на включённом пути применяется через включающий путь.
     *
     * @return void
     */
    public function testIncludedPathUpgradeIsApplied(): void
    {
        $resolution = $this->resolve(
            [
                $this->pathRule('shaman', ['psionic']),
                $this->upgradeRule('careful', $this->pathUpgrade()),
            ],
            [$this->ability('careful', 'psionic')],
            'shaman',
            [['code' => 'careful', 'value' => null]],
        );

        self::assertFalse($resolution->isEmpty());
    }

    /**
     * Включение одностороннее: псионик не кастует улучшение шаманского пути.
     *
     * @return void
     */
    public function testIncludedPathIsNotSymmetric(): void
    {
        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [
                $this->pathRule('shaman', ['psionic']),
                $this->upgradeRule('careful', $this->pathUpgrade()),
            ],
            [$this->ability('careful', 'shaman')],
            'psionic',
            [['code' => 'careful', 'value' => null]],
        );
    }

    /**
     * Карточка улучшения.
     *
     * @param string $code Код.
     * @param array<string, mixed> $spec Spec.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function upgradeRule(string $code, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(
                1,
                1,
                $code,
                true,
                'ability',
                'Name',
                '',
                $spec,
                [],
                [],
                'ready',
                '',
                DateTime::now(),
            ),
            [],
        );
    }

    /**
     * Карточка пути с включениями.
     *
     * @param string $code Путь.
     * @param array<int, string> $includes Включённые пути.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function pathRule(string $code, array $includes): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(
                1,
                1,
                $code,
                true,
                'magic_path',
                'Name',
                '',
                ['type' => 'magic_path', 'includes_path_codes' => $includes],
                [],
                [],
                'ready',
                '',
                DateTime::now(),
            ),
            [],
        );
    }

    /**
     * Форма навыка.
     *
     * @param array<string, mixed> $extra Поля.
     *
     * @return array<string, mixed> Spec.
     */
    private function skill(array $extra): array
    {
        return array_merge(['type' => 'skill'], $extra);
    }

    /**
     * Пакет даёт несколько эффектов одной карточкой.
     *
     * @return void
     */
    public function testPackageAppliesSeveralEffects(): void
    {
        $resolution = $this->resolve(
            [
                $this->upgradeRule('careful', $this->skill([
                    'spell_upgrade' => [
                        'activation' => 'cast',
                        'effects' => [
                            ['type' => 'action_points', 'value' => 1],
                            ['type' => 'check_advantage', 'value' => 1],
                        ],
                        'scope' => ['spell' => 'any', 'path' => 'any'],
                    ],
                ])),
            ],
            [$this->ability('careful', 'arcanist')],
            'arcanist',
            [['code' => 'careful', 'value' => null]],
        );

        self::assertSame(1, $resolution->getActionPointDelta());
        self::assertCount(1, $resolution->getAdvantages());
        self::assertSame(1, $resolution->getAdvantages()[0]->getDelta());
    }

    /**
     * Инструмент даёт фиксированные эффекты, но не попадает в applied.
     *
     * @return void
     */
    public function testInstrumentEffectsAreSeparate(): void
    {
        $instrument = new GameSpellCastInstrument(7, 'horns', 'Рога', [
            new SpellCastEffect('resistance_penetration', 4),
            new SpellCastEffect('check_advantage', 2, false, 'groghaar-horns'),
        ]);
        $resolution = $this->resolve([], [], 'arcanist', [], 'lightning-strike', null, $instrument);

        self::assertFalse($resolution->isEmpty());
        self::assertSame([], $resolution->getApplied());
        self::assertNotNull($resolution->getInstrument());
        self::assertSame(4, $resolution->getResistancePenetration());
        self::assertSame(0, $resolution->getRequiredPowerDelta());
        self::assertCount(1, $resolution->getAdvantages());
        self::assertSame(2, $resolution->getAdvantages()[0]->getDelta());
        self::assertSame('groghaar-horns', $resolution->getAdvantages()[0]->getSourceCode());
    }

    /**
     * Улучшение пути.
     *
     * @param array<string, mixed> $extra Поля.
     *
     * @return array<string, mixed> Spec.
     */
    private function pathUpgrade(array $extra = []): array
    {
        return $this->skill(array_merge([
            'spell_upgrade' => ['action_point_delta' => 1, 'check_advantage' => 1],
        ], $extra));
    }

    /**
     * Улучшение любого пути.
     *
     * @return array<string, mixed> Spec.
     */
    private function anyPathUpgrade(): array
    {
        return $this->skill([
            'spell_upgrade' => [
                'action_point_delta' => 0,
                'any_path' => true,
                'resistance_penetration_per_step' => 2,
            ],
        ]);
    }

    /**
     * Улучшение конкретного заклинания.
     *
     * @param string $parent Код заклинания.
     *
     * @return array<string, mixed> Spec.
     */
    private function parentUpgrade(string $parent): array
    {
        return $this->skill([
            'parent_ability_code' => $parent,
            'spell_upgrade' => ['action_point_delta' => 1],
        ]);
    }

    /**
     * Экземпляр способности.
     *
     * @param string $code Код.
     * @param string $domainCode Путь.
     *
     * @return CharacterAbilityChoice Экземпляр.
     */
    private function ability(string $code, string $domainCode): CharacterAbilityChoice
    {
        return new CharacterAbilityChoice($code, 1, $domainCode, $domainCode, null, null, null);
    }

    /**
     * Улучшение с признаками применяется только к заклинанию со всеми ими.
     *
     * @return void
     */
    public function testUpgradeKeywordFilter(): void
    {
        $upgrade = $this->upgradeRule('strong', $this->skill([
            'spell_upgrade' => ['action_point_delta' => 0, 'keyword_codes' => ['nolomancy']],
        ]));
        $nolomancySpell = $this->spellRule('living-blindness', ['nolomancy']);
        $foreignSpell = $this->spellRule('discharge', ['electromancy']);

        $resolution = $this->resolve(
            [$upgrade, $nolomancySpell],
            [$this->ability('strong', 'arcanist')],
            'arcanist',
            [['code' => 'strong', 'value' => null]],
            'living-blindness',
        );
        self::assertCount(1, $resolution->getApplied());

        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$upgrade, $foreignSpell],
            [$this->ability('strong', 'arcanist')],
            'arcanist',
            [['code' => 'strong', 'value' => null]],
            'discharge',
        );
    }

    /**
     * Одинаковый источник преимущества остаётся одним источником.
     *
     * @return void
     */
    public function testAdvantageSourceIsShared(): void
    {
        $first = $this->upgradeRule('experienced', $this->skill([
            'spell_upgrade' => [
                'action_point_delta' => 0,
                'check_advantage' => 1,
                'check_advantage_source' => 'mastery',
            ],
        ]));
        $second = $this->upgradeRule('control', $this->skill([
            'spell_upgrade' => [
                'action_point_delta' => 0,
                'check_advantage' => 2,
                'check_advantage_source' => 'mastery',
            ],
        ]));

        $resolution = $this->resolve(
            [$first, $second],
            [$this->ability('experienced', 'arcanist'), $this->ability('control', 'arcanist')],
            'arcanist',
            [['code' => 'experienced', 'value' => null], ['code' => 'control', 'value' => null]],
        );

        self::assertCount(2, $resolution->getAdvantages());
        self::assertSame('mastery', $resolution->getAdvantages()[0]->getSourceCode());
        self::assertSame('mastery', $resolution->getAdvantages()[1]->getSourceCode());
        self::assertSame(1, $resolution->getAdvantages()[0]->getDelta());
        self::assertSame(2, $resolution->getAdvantages()[1]->getDelta());
    }

    /**
     * Дальность меняет касание: мощь растёт размерами, контроль — на 2.
     *
     * @return void
     */
    public function testRangeUpgrade(): void
    {
        $upgrade = $this->upgradeRule('gaze-curse', $this->skill([
            'spell_upgrade' => [
                'action_point_delta' => 0,
                'keyword_codes' => ['nolomancy'],
                'range' => ['power_per_step' => 1, 'control_base' => 2],
            ],
        ]));

        $resolution = $this->resolve(
            [$upgrade, $this->spellRule('living-blindness', ['nolomancy'], true)],
            [$this->ability('gaze-curse', 'arcanist')],
            'arcanist',
            [['code' => 'gaze-curse', 'value' => 3]],
            'living-blindness',
        );

        self::assertTrue($resolution->isRange());
        self::assertSame(3, $resolution->getRangeLimit());
        self::assertSame(3, $resolution->getRequiredPowerDelta());
        self::assertSame(2, $resolution->getRequiredControlDelta());
        self::assertFalse($resolution->hasStatePermanence());
    }

    /**
     * Дальность применима только к заклинанию с компонентом касания.
     *
     * @return void
     */
    public function testRangeRequiresTouchSpell(): void
    {
        $upgrade = $this->upgradeRule('gaze-curse', $this->skill([
            'spell_upgrade' => [
                'action_point_delta' => 0,
                'range' => ['power_per_step' => 1, 'control_base' => 2],
            ],
        ]));

        $this->expectException(GameInvalidException::class);
        $this->resolve(
            [$upgrade, $this->spellRule('discharge', [], false)],
            [$this->ability('gaze-curse', 'arcanist')],
            'arcanist',
            [['code' => 'gaze-curse', 'value' => 1]],
            'discharge',
        );
    }

    /**
     * Постоянное состояние помечается в разрешении.
     *
     * @return void
     */
    public function testStatePermanence(): void
    {
        $upgrade = $this->upgradeRule('nerve-decay', $this->skill([
            'spell_upgrade' => ['action_point_delta' => 0, 'state_permanence' => true],
        ]));

        $resolution = $this->resolve(
            [$upgrade],
            [$this->ability('nerve-decay', 'arcanist')],
            'arcanist',
            [['code' => 'nerve-decay', 'value' => null]],
        );

        self::assertTrue($resolution->hasStatePermanence());
    }

    /**
     * Карточка заклинания с признаками.
     *
     * @param string $code Код.
     * @param array<int, string> $keywords Признаки.
     *
     * @return CharacterResolvedRule Карточка.
     */
    private function spellRule(string $code, array $keywords, bool $touch = false): CharacterResolvedRule
    {
        $spec = ['type' => 'spell', 'spell' => ['targeting' => 'none']];
        if ($touch) {
            $spec['hit_resolution'] = ['type' => 'attack'];
        }

        return new CharacterResolvedRule(
            new RuleVersionRecord(
                1,
                1,
                $code,
                true,
                'ability',
                'Spell',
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

}
