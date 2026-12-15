<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Core\Kernel\Http\JsonDocuments;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityActionSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityPlainSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilitySpellSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CharacteristicModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Component\TurnAmount;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\ApplyStateEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ItemGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\MoneyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\MovementOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\TurnOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellSourcePower;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Zone\ParameterSumTablesZone;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Zone\ParameterTableZone;
use Mifrial\Roleplay\Rule\Dto\Spec\CheckSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\CharacteristicNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\CurrentMovementStepNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\DimensionalNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\AbilityLevelScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ParameterScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceSpec;
use Mifrial\Roleplay\Rule\Spec\ProcessSpecs;
use PHPUnit\Framework\TestCase;

/**
 * Разбор spec версии: целый документ, битая форма, тип без spec.
 */
final class RuleSpecTest extends TestCase
{
    /**
     * Урезанная раса остаётся целой spec с пустыми недостающими полями.
     *
     * @return void
     */
    public function testPartialRaceSpecIsParsed(): void
    {
        $record = $this->record('race', ['abilities' => [['ability_code' => 'hearing', 'automatic' => false]]]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(RaceSpec::class, $spec);
        self::assertSame(0, $spec->getCostOs());
        self::assertSame('hearing', $spec->getAbilities()[0]->getAbilityCode());
    }

    /**
     * Чужой тип ключа помечает только эту версию.
     *
     * @return void
     */
    public function testWrongKeyShapeMarksOnlyThatVersion(): void
    {
        $broken = $this->record('ability', ['grants' => 'nope']);
        $whole = $this->record('ability', []);

        self::assertTrue($broken->isSpecBroken());
        self::assertNull($broken->getSpec());
        self::assertSame(['grants' => 'nope'], $broken->getSpecDocument());
        self::assertInstanceOf(AbilityPlainSpec::class, $whole->getSpec());
        self::assertFalse($whole->isSpecBroken());
    }

    /**
     * Заряд читает пределы траты из `spend`, как в контенте.
     *
     * @return void
     */
    public function testSpellChargeReadsSpendLimits(): void
    {
        $record = $this->record('ability', [
            'type' => 'spell',
            'spell' => [
                'duration' => ['type' => 'instant'],
                'charge' => [
                    'state_code' => 'electrocharge',
                    'grant' => 1,
                    'default_cap' => 1,
                    'spend' => [
                        'amount' => 1,
                        'action_points' => 2,
                        'keyword_code' => 'electromancy',
                        'creation_max' => 'turn_ap',
                        'exclude_duration_types' => ['sustained'],
                    ],
                ],
            ],
        ]);
        $spec = $record->getSpec();
        self::assertInstanceOf(AbilitySpellSpec::class, $spec);
        $charge = $spec->getSpell()->getCharge();
        self::assertNotNull($charge);
        self::assertSame('turn_ap', $charge->getCreationMax());
        self::assertSame(['sustained'], $charge->getExcludedDurations());
        self::assertSame(2, $charge->getActionPoints());
        self::assertSame('electromancy', $charge->getKeywordCode());
    }

    /**
     * simple не несёт spec и не считается битым.
     *
     * @return void
     */
    public function testSimpleHasNoSpecContract(): void
    {
        $record = $this->record('simple', ['extra' => 1]);

        self::assertFalse($record->isSpecBroken());
        self::assertNull($record->getSpec());
        self::assertSame(['extra' => 1], $record->getSpecDocument());
    }

    /**
     * Лимит «ловкость не выше силы» не делает предмет битым.
     *
     * @return void
     */
    public function testCharacteristicLimitKeepsItemSpec(): void
    {
        $record = $this->record('item', [
            'armor' => [
                'strength_penalty' => -1,
                'characteristic_limits' => [[
                    'characteristic_code' => 'agility',
                    'limit' => ['type' => 'characteristic', 'characteristic_code' => 'strength', 'modifier' => 0],
                ]],
            ],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(ItemSpec::class, $spec);
        $limit = $spec->getArmor()->getCharacteristicLimits()[0]->getLimit();
        self::assertInstanceOf(CharacteristicNode::class, $limit);
    }

    /**
     * Признак снаряда читается из spec предмета.
     *
     * @return void
     */
    public function testProjectileFlagIsParsed(): void
    {
        $record = $this->record('item', [
            'category' => 'equipment',
            'projectile' => true,
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(ItemSpec::class, $spec);
        self::assertTrue($spec->isProjectile());
    }

    /**
     * Оружие читает альтернативные наборы ключевых слов боеприпасов.
     *
     * @return void
     */
    public function testWeaponReadsAmmunitionRequirements(): void
    {
        $record = $this->record('item', [
            'category' => 'weapon',
            'weapon' => [
                'weapon_profiles' => [],
                'ammunition_requirements' => [
                    ['keyword_codes' => ['item', 'projectile', 'arrow']],
                    ['keyword_codes' => ['item', 'bolt']],
                ],
            ],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(ItemSpec::class, $spec);
        self::assertSame(
            [['item', 'projectile', 'arrow'], ['item', 'bolt']],
            $spec->getWeapon()?->getAmmunitionRequirements(),
        );
    }

    /**
     * Пустой набор боеприпасов ломает spec, а не принимает любой боеприпас.
     *
     * @return void
     */
    public function testEmptyAmmunitionRequirementBreaksItemSpec(): void
    {
        $record = $this->record('item', [
            'category' => 'weapon',
            'weapon' => [
                'weapon_profiles' => [],
                'ammunition_requirements' => [['keyword_codes' => []]],
            ],
        ]);

        self::assertTrue($record->isSpecBroken());
        self::assertNull($record->getSpec());
    }

    /**
     * Плоский список grants предмета читается.
     *
     * @return void
     */
    public function testItemGrantsAreFlat(): void
    {
        $record = $this->record('item', [
            'category' => 'equipment',
            'innate' => false,
            'special_rule_codes' => [],
            'grants' => [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'strength',
                'source_code' => 'mail',
                'check_codes' => [],
                'amount' => -1,
                'permanent' => true,
            ]],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(ItemSpec::class, $spec);
        $grant = $spec->getGrants()[0];
        self::assertInstanceOf(CharacteristicModifyGrant::class, $grant);
        self::assertSame('strength', $grant->getCharacteristicCode());
    }

    /**
     * Денежный грант читает fixed, percent и apply.
     *
     * @return void
     */
    public function testMoneyGrantReadsFixed(): void
    {
        $record = $this->record('ability', [
            'grants' => [['level' => 1, 'grants' => [['type' => 'money', 'fixed' => 40, 'percent' => 0, 'apply' => 'max']]]],
        ]);
        $spec = $record->getSpec();

        self::assertInstanceOf(AbilityPlainSpec::class, $spec);
        $grant = $spec->getGrantBlocks()[0]->getGrants()[0];
        self::assertInstanceOf(MoneyGrant::class, $grant);
        self::assertSame(40, $grant->getFixed());
    }

    /**
     * Скалярный amount хранится узлом, не целым.
     *
     * @return void
     */
    public function testScalarAmountStaysANode(): void
    {
        $record = $this->record('ability', [
            'grants' => [[
                'level' => 1,
                'grants' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'strength',
                    'source_code' => 'age',
                    'amount' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 2],
                ]],
            ]],
        ]);
        $spec = $record->getSpec();
        $grant = $spec->getGrantBlocks()[0]->getGrants()[0];

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(CharacteristicModifyGrant::class, $grant);
        self::assertInstanceOf(ParameterScalar::class, $grant->getAmount());
        self::assertSame(2, $grant->getAmount()->getPerUnit());
    }

    /**
     * Нет ключа initiative — проверка без инициативы.
     *
     * @return void
     */
    public function testCheckWithoutInitiativeKeyIsNotInitiative(): void
    {
        $spec = $this->check(['allowed_modes' => 'solo']);

        self::assertFalse($spec->isInitiative());
    }

    /**
     * Явный false не задаёт инициативу.
     *
     * @return void
     */
    public function testCheckInitiativeFalseStaysFalse(): void
    {
        $spec = $this->check(['allowed_modes' => 'solo', 'initiative' => false]);

        self::assertFalse($spec->isInitiative());
    }

    /**
     * initiative true — эта проверка задаёт инициативу.
     *
     * @return void
     */
    public function testCheckInitiativeTrueIsInitiative(): void
    {
        $spec = $this->check(['allowed_modes' => 'solo', 'initiative' => true]);

        self::assertTrue($spec->isInitiative());
    }

    /**
     * Нет ключа failure_rule_codes — последствий провала нет.
     *
     * @return void
     */
    public function testCheckWithoutFailureRuleCodesHasNoConsequences(): void
    {
        $spec = $this->check(['allowed_modes' => 'solo']);

        self::assertNull($spec->getFailureRuleCodes());
    }

    /**
     * Список правил последствий провала разбирается как коды.
     *
     * @return void
     */
    public function testCheckFailureRuleCodesAreParsed(): void
    {
        $spec = $this->check([
            'allowed_modes' => 'solo',
            'failure_rule_codes' => ['spell-deviation'],
        ]);

        self::assertSame(['spell-deviation'], $spec->getFailureRuleCodes());
    }

    /**
     * Пустой список последствий не наследуется и не ломает версию.
     *
     * @return void
     */
    public function testCheckEmptyFailureRuleCodesAreParsed(): void
    {
        $spec = $this->check(['allowed_modes' => 'solo', 'failure_rule_codes' => []]);

        self::assertSame([], $spec->getFailureRuleCodes());
    }

    /**
     * Не строка в списке последствий бьёт только эту версию.
     *
     * @return void
     */
    public function testCheckFailureRuleCodesWrongTypeMarksVersionBroken(): void
    {
        $record = $this->record('check', [
            'allowed_modes' => 'solo',
            'failure_rule_codes' => [5],
        ]);

        self::assertTrue($record->isSpecBroken());
        self::assertNull($record->getSpec());
    }

    /**
     * Не bool в initiative бьёт только эту версию.
     *
     * @return void
     */
    public function testCheckInitiativeWrongTypeMarksVersionBroken(): void
    {
        $document = ['allowed_modes' => 'solo', 'initiative' => 'yes'];
        $record = $this->record('check', $document);

        self::assertTrue($record->isSpecBroken());
        self::assertNull($record->getSpec());
        self::assertSame($document, $record->getSpecDocument());
    }

    /**
     * Шаг процесса принимает цену «N ходов».
     *
     * @return void
     */
    public function testProcessStepAcceptsTurnCost(): void
    {
        $spec = ProcessSpecs::read([
            'process' => [
                'steps' => [[
                    'code' => 'a',
                    'name' => 'A',
                    'costs' => [[
                        'resource_code' => 'action-points',
                        'amount' => ['type' => 'turn', 'count' => 1],
                    ]],
                ]],
            ],
        ]);
        $cost = $spec->getSteps()[0]->getCosts()[0];

        self::assertInstanceOf(TurnAmount::class, $cost->getAmount());
        self::assertSame(1, $cost->getAmount()->getCount());
    }

    /**
     * Карточка действия с kind зон и action_components остаётся целой.
     *
     * @return void
     */
    public function testActionSpecAcceptsKindZonesAndActionComponents(): void
    {
        $record = $this->record('ability', [
            'type' => 'action',
            'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [1]]],
            'requirements' => [],
            'grants' => [],
            'parent_ability_code' => null,
            'action_components' => [[
                'type' => 'resource',
                'resource_code' => 'action-points',
                'amount' => 2,
                'label' => 'Действие',
            ]],
            'action_effects' => [
                [
                    'type' => 'current_action_attack_accuracy',
                    'delta' => -1,
                    'scope' => ['components' => ['strike'], 'hit_count' => 1],
                ],
                [
                    'type' => 'next_action_attack_cost',
                    'resource_code' => 'action-points',
                    'delta' => 1,
                ],
            ],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityActionSpec::class, $spec);
        self::assertCount(1, $spec->getComponents());
    }

    /**
     * Врождённая черта с моков: scalar-параметр парой и таблица costs.
     *
     * @return void
     */
    public function testInnateTraitMockSpecIsParsed(): void
    {
        $record = $this->record('ability', [
            'type' => 'trait',
            'zones' => [
                'os' => [
                    'kind' => 'parameter_table',
                    'parameter_code' => 'x',
                    'costs' => ['-3' => -3, '-2' => -2, '-1' => -1, '1' => 2, '2' => 4, '3' => 8],
                ],
            ],
            'requirements' => [],
            'grants' => [[
                'level' => 1,
                'grants' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'strength',
                    'amount' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1],
                    'source_code' => 'innate',
                ]],
            ]],
            'parent_ability_code' => null,
            'parameters' => [[
                'code' => 'x',
                'label' => 'X',
                'kind' => 'scalar',
                'resolution' => 'purchase',
                'default' => 0,
                'min' => -3,
                'max' => 3,
                'linked' => [
                    'ability_code' => 'innate-endurance',
                    'parameter_code' => 'x',
                    'max_delta' => 3,
                ],
            ]],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityPlainSpec::class, $spec);
        $os = $spec->getBase()->getZones()['os'] ?? null;
        self::assertInstanceOf(ParameterTableZone::class, $os);
        self::assertSame(-3, $os->getTable()['-3']);
        self::assertSame(0, $spec->getBase()->getParameters()[0]->getDefault());
    }

    /**
     * JSON-ключи таблицы costs приходят целыми.
     *
     * @return void
     */
    public function testParameterTableCostsAcceptIntegerJsonKeys(): void
    {
        $record = $this->record('ability', [
            'type' => 'trait',
            'zones' => [
                'os' => [
                    'kind' => 'parameter_table',
                    'parameter_code' => 'x',
                    'costs' => [1 => 2, 2 => 4],
                ],
            ],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityPlainSpec::class, $spec);
        $os = $spec->getBase()->getZones()['os'] ?? null;
        self::assertInstanceOf(ParameterTableZone::class, $os);
        self::assertSame(2, $os->getTable()['1']);
        self::assertSame(4, $os->getTable()['2']);
    }

    /**
     * Пустые zones grant-only способности целые.
     *
     * @return void
     */
    public function testEmptyZonesKeepAbilitySpec(): void
    {
        $record = $this->record('ability', ['type' => 'trait', 'zones' => []]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityPlainSpec::class, $spec);
        self::assertSame([], $spec->getBase()->getZones());
    }

    /**
     * Таблица costs с ключом 0 остаётся объектом.
     *
     * @return void
     */
    public function testParameterSumTablesKeepZeroCostKeys(): void
    {
        $decoded = JsonDocuments::decode(
            '{"type":"trait","zones":{"or":{"kind":"parameter_sum_tables","max_level":9,'
            . '"tables":{"strength":{"0":0,"1":2,"2":4}}}}}',
        );
        self::assertInstanceOf(JsonObject::class, $decoded);
        $record = $this->record('ability', $decoded->getMembers());
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityPlainSpec::class, $spec);
        $or = $spec->getBase()->getZones()['or'] ?? null;
        self::assertInstanceOf(ParameterSumTablesZone::class, $or);
        self::assertSame(0, $or->getTables()['strength']['0']);
        self::assertSame(2, $or->getTables()['strength']['1']);
    }

    /**
     * Грант предмета связывает параметр экземпляра с параметром способности.
     *
     * @return void
     */
    public function testItemGrantBindsInstanceParameters(): void
    {
        $record = $this->record('ability', [
            'type' => 'trait',
            'grants' => [[
                'level' => 1,
                'grants' => [[
                    'type' => 'item',
                    'item_code' => 'magic-core',
                    'quantity' => 1,
                    'parameters' => ['power' => 'x'],
                ]],
            ]],
        ]);
        $spec = $record->getSpec();
        self::assertInstanceOf(AbilityPlainSpec::class, $spec);
        $grant = $spec->getBase()->getGrantBlocks()[0]->getGrants()[0];
        self::assertInstanceOf(ItemGrant::class, $grant);
        self::assertSame(['power' => 'x'], $grant->getParameters());
    }

    /**
     * Бонус к мощи источника разбирается с областью и формулой.
     *
     * @return void
     */
    public function testSpellSourcePowerScopeAndAmount(): void
    {
        $record = $this->record('ability', [
            'type' => 'skill',
            'spell_source_power' => [
                'scope' => ['kind' => 'item', 'item_code' => 'magic-core'],
                'path_scoped' => true,
                'amount' => ['type' => 'ability_level', 'ability_code' => 'core-flow-optimization', 'multiplier' => 1],
            ],
        ]);
        $spec = $record->getSpec();
        self::assertInstanceOf(AbilityPlainSpec::class, $spec);
        $block = $spec->getBase()->getSpellSourcePower();
        self::assertInstanceOf(SpellSourcePower::class, $block);
        self::assertSame('item', $block->getScopeKind());
        self::assertSame('magic-core', $block->getItemCode());
        self::assertTrue($block->isPathScoped());
        self::assertInstanceOf(AbilityLevelScalar::class, $block->getAmount());
    }

    /**
     * Параметры расы {base,size} после JSON остаются объектом.
     *
     * @return void
     */
    public function testRaceParametersKeepJsonObjects(): void
    {
        $decoded = JsonDocuments::decode(
            '{"abilities":[{"ability_code":"magic-core-capacity","automatic":false,'
            . '"parameters":{"x":{"base":4,"size":0}}}]}',
        );
        self::assertInstanceOf(JsonObject::class, $decoded);
        $record = $this->record('race', $decoded->getMembers());
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(RaceSpec::class, $spec);
        self::assertSame(4, $spec->getAbilities()[0]->getParameters()['x']->getBase());
    }

    /**
     * automatic объектом и amount chosen после JSON.
     *
     * @return void
     */
    public function testCharacteristicAutomaticAndChosenAmountKeepJsonObjects(): void
    {
        $combat = JsonDocuments::decode(
            '{"group":"combat","automatic":{"value":{"base":3,"size":-1}}}',
        );
        self::assertInstanceOf(JsonObject::class, $combat);
        $combatRecord = $this->record('characteristic', $combat->getMembers());
        self::assertFalse($combatRecord->isSpecBroken());

        $wait = JsonDocuments::decode(
            '{"type":"action","action_components":[{"type":"resource","resource_code":"action-points",'
            . '"amount":{"type":"chosen","max":"available"}}]}',
        );
        self::assertInstanceOf(JsonObject::class, $wait);
        $waitRecord = $this->record('ability', $wait->getMembers());
        self::assertFalse($waitRecord->isSpecBroken());
        self::assertInstanceOf(AbilityActionSpec::class, $waitRecord->getSpec());
    }

    /**
     * Дробный вес в base — битая spec.
     *
     * @return void
     */
    public function testItemWeightFloatBaseMarksVersionBroken(): void
    {
        $record = $this->record('item', [
            'category' => 'equipment',
            'weight' => ['base' => 3.5, 'size' => 0],
        ]);

        self::assertTrue($record->isSpecBroken());
        self::assertNull($record->getSpec());
    }

    /**
     * Ходьба: направления и вилка DimensionalFormula.
     *
     * @return void
     */
    public function testWalkMovementOperationIsParsed(): void
    {
        $record = $this->record('ability', [
            'type' => 'action',
            'zones' => ['or' => ['kind' => 'automatic']],
            'operations' => [[
                'type' => 'movement',
                'allowedDirections' => ['horizontal' => ['front'], 'vertical' => []],
                'distance' => [
                    'horizontal' => [
                        'min' => ['type' => 'steps', 'count' => 0],
                        'max' => ['type' => 'current_movement_step', 'multiplier' => 1],
                        'minInclusive' => false,
                        'maxInclusive' => true,
                    ],
                ],
                'freeTurn' => ['maxDegrees' => 90, 'free' => true],
                'clearanceShift' => -1,
            ]],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityActionSpec::class, $spec);
        $operation = $spec->getOperations()[0] ?? null;
        self::assertInstanceOf(MovementOperation::class, $operation);
        self::assertSame(-1, $operation->getClearanceShift());
        self::assertSame(['front'], $operation->getHorizontal());
        $axis = $operation->findHorizontalDistance();
        self::assertNotNull($axis);
        self::assertInstanceOf(DimensionalNode::class, $axis->getMin());
        self::assertInstanceOf(CurrentMovementStepNode::class, $axis->getMax());
        self::assertSame(90, $operation->getMaxDegrees());
        self::assertTrue($operation->isFree());
    }

    /**
     * Поворот читает maxDegrees.
     *
     * @return void
     */
    public function testTurnOperationReadsMaxDegrees(): void
    {
        $record = $this->record('ability', [
            'type' => 'action',
            'operations' => [[
                'type' => 'turn',
                'maxDegrees' => 180,
            ]],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityActionSpec::class, $spec);
        $operation = $spec->getOperations()[0] ?? null;
        self::assertInstanceOf(TurnOperation::class, $operation);
        self::assertSame(180, $operation->getMaxDegrees());
    }

    /**
     * Старые ревизии читают запасной max_degrees.
     *
     * @return void
     */
    public function testTurnOperationReadsLegacyMaxDegrees(): void
    {
        $record = $this->record('ability', [
            'type' => 'action',
            'operations' => [[
                'type' => 'turn',
                'max_degrees' => 90,
            ]],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityActionSpec::class, $spec);
        $operation = $spec->getOperations()[0] ?? null;
        self::assertInstanceOf(TurnOperation::class, $operation);
        self::assertSame(90, $operation->getMaxDegrees());
    }

    /**
     * Scalar-параметр с парой base/size — битая spec.
     *
     * @return void
     */
    public function testScalarParameterPairMarksVersionBroken(): void
    {
        $record = $this->record('ability', [
            'type' => 'trait',
            'parameters' => [[
                'code' => 'x',
                'label' => 'X',
                'kind' => 'scalar',
                'resolution' => 'purchase',
                'default' => ['base' => 0, 'size' => 0],
            ]],
        ]);

        self::assertTrue($record->isSpecBroken());
        self::assertNull($record->getSpec());
    }

    /**
     * Уклонение читает шкалу характеристик и штраф от выстрела.
     *
     * @return void
     */
    public function testDodgeReadsCharacteristicEfficiencyAndShotPenalty(): void
    {
        $record = $this->record('ability', [
            'type' => 'action',
            'combat_action' => 'dodge',
            'dodge_efficiency' => ['base' => 5, 'size' => -1],
            'dodge_ranged_penalty' => [
                'profile_type' => 'shoot',
                'distance' => ['base' => 3, 'size' => 0],
                'delta' => -2,
            ],
        ]);
        $spec = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(AbilityActionSpec::class, $spec);
        $base = $spec->getBase();
        self::assertSame(5, $base->getDodgeEfficiency()?->getBase());
        self::assertSame(-1, $base->getDodgeEfficiency()?->getSize());
        $penalty = $base->getDodgeRangedPenalty();
        self::assertNotNull($penalty);
        self::assertSame('shoot', $penalty->getProfileType());
        self::assertSame(3, $penalty->getDistance()->getBase());
        self::assertSame(-2, $penalty->getDelta());
    }

    /**
     * Эффективность уклона вне шкалы характеристик ломает версию.
     *
     * @return void
     */
    public function testDodgeEfficiencyOutsideCharacteristicRangeBreaksSpec(): void
    {
        $record = $this->record('ability', [
            'type' => 'action',
            'combat_action' => 'dodge',
            'dodge_efficiency' => ['base' => 2, 'size' => 0],
        ]);

        self::assertTrue($record->isSpecBroken());
        self::assertNull($record->getSpec());
    }

    /**
     * Целая проверка.
     *
     * @param array<string, mixed> $spec Документ.
     *
     * @return CheckSpec Spec.
     */
    private function check(array $spec): CheckSpec
    {
        $record = $this->record('check', $spec);
        $parsed = $record->getSpec();

        self::assertFalse($record->isSpecBroken());
        self::assertInstanceOf(CheckSpec::class, $parsed);

        return $parsed;
    }

    /**
     * Запись среза.
     *
     * @param string $type Тип.
     * @param array<string, mixed> $spec Документ.
     *
     * @return RuleVersionRecord Версия.
     */
    /**
     * Scoped-грант читает типы урона, группы и проверки.
     *
     * @return void
     */
    public function testCharacteristicModifyGrantReadsScopes(): void
    {
        $record = $this->record('ability', [
            'grants' => [[
                'level' => 1,
                'grants' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'endurance',
                    'source_code' => 'innate',
                    'amount' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1],
                    'permanent' => true,
                    'check_codes' => ['check-blood-clotting'],
                    'damage_type_codes' => ['poison-1'],
                    'damage_type_groups' => ['poison'],
                ]],
            ]],
        ]);
        $spec = $record->getSpec();

        self::assertInstanceOf(AbilityPlainSpec::class, $spec);
        $grant = $spec->getGrantBlocks()[0]->getGrants()[0];
        self::assertInstanceOf(CharacteristicModifyGrant::class, $grant);
        self::assertSame(['check-blood-clotting'], $grant->getCheckCodes());
        self::assertSame(['poison-1'], $grant->getDamageTypeCodes());
        self::assertSame(['poison'], $grant->getDamageTypeGroups());
    }

    /**
     * Сопутствующее действие, карты параметров и запрет состояния читаются.
     *
     * @return void
     */
    public function testConcomitantAndStateParametersAreParsed(): void
    {
        $record = $this->record('ability', [
            'type' => 'action',
            'concomitant' => true,
            'action_components' => [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 2]],
            'requirements' => [[
                'level' => 1,
                'requirements' => [['type' => 'state_absent', 'state_code' => 'lineage-cooldown']],
            ]],
            'action_effects' => [[
                'type' => 'apply_state',
                'state_code' => 'lineage',
                'parameter_map' => ['duration' => 'n'],
                'choices' => ['codes' => 'x'],
            ]],
        ]);
        self::assertFalse($record->isSpecBroken());
        $spec = $record->getSpec();
        self::assertInstanceOf(AbilityActionSpec::class, $spec);
        self::assertTrue($spec->getBase()->isConcomitant());

        $requirement = $spec->getBase()->getRequirements()[0]['requirements'][0];
        self::assertSame('state_absent', $requirement->getType());

        $effect = $spec->getBase()->getActionEffects()[0];
        self::assertInstanceOf(ApplyStateEffect::class, $effect);
        self::assertSame(['duration' => 'n'], $effect->getParameterMap());
        self::assertSame(['codes' => 'x'], $effect->getChoices());
    }

    /**
     * Пустое значение карты параметров ломает версию.
     *
     * @return void
     */
    public function testEmptyParameterMapBreaksVersion(): void
    {
        $record = $this->record('ability', [
            'type' => 'action',
            'action_effects' => [[
                'type' => 'apply_state',
                'state_code' => 'lineage',
                'parameter_map' => ['duration' => ''],
            ]],
        ]);

        self::assertTrue($record->isSpecBroken());
    }

    private function record(string $type, array $spec): RuleVersionRecord
    {
        return new RuleVersionRecord(1, 1, 'code', true, $type, 'Name', '', $spec, [], [], 'needs_work', '', DateTime::now());
    }
}
