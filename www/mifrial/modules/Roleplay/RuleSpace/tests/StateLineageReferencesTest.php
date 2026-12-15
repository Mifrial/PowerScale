<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Tests;

use Mifrial\Roleplay\RuleSpace\Service\StateSpecReferences;
use PHPUnit\Framework\TestCase;

/**
 * Проверки каталога эффектов, code-параметра и грантов родословной.
 */
final class StateLineageReferencesTest extends TestCase
{
    /**
     * Каталог без code-параметра — проблема.
     *
     * @return void
     */
    public function testCatalogWithoutCodeParameterIsReported(): void
    {
        $messages = $this->messages([
            $this->state('lineage', [
                'effects_by_code' => ['lineage-strength' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'strength',
                    'amount' => 3,
                ]]],
            ]),
        ]);

        self::assertContains('state.effects_by_code/ticks_by_code: каталог требует code-параметр', $messages);
    }

    /**
     * code-параметр без каталога — проблема.
     *
     * @return void
     */
    public function testCodeParameterWithoutCatalogIsReported(): void
    {
        $messages = $this->messages([
            $this->state('lineage', [
                'parameters' => [['code' => 'codes', 'type' => 'code', 'max_choices' => 2, 'default' => []]],
            ]),
        ]);

        self::assertContains('state.parameters: code «codes» без effects_by_code/ticks_by_code', $messages);
    }

    /**
     * Два code-параметра — проблема.
     *
     * @return void
     */
    public function testTwoCodeParametersAreReported(): void
    {
        $messages = $this->messages([
            $this->state('lineage', [
                'parameters' => [
                    ['code' => 'codes', 'type' => 'code', 'max_choices' => 2, 'default' => []],
                    ['code' => 'more', 'type' => 'code', 'max_choices' => 1, 'default' => []],
                ],
                'effects_by_code' => ['lineage-strength' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'strength',
                    'amount' => 3,
                ]]],
            ]),
        ]);

        self::assertContains('state.parameters: не более одного code-параметра', $messages);
    }

    /**
     * max_choices меньше единицы — проблема.
     *
     * @return void
     */
    public function testZeroMaxChoicesIsReported(): void
    {
        $messages = $this->messages([
            $this->state('lineage', [
                'parameters' => [['code' => 'codes', 'type' => 'code', 'max_choices' => 0, 'default' => []]],
                'effects_by_code' => ['lineage-strength' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'strength',
                    'amount' => 3,
                ]]],
            ]),
        ]);

        self::assertContains('state.parameters: code «codes» требует max_choices ≥ 1', $messages);
    }

    /**
     * Тип урона сопротивления проверяется по составу.
     *
     * @return void
     */
    public function testResistanceDamageTypeIsChecked(): void
    {
        $messages = $this->messages([
            $this->state('lineage', [
                'effects' => [[
                    'type' => 'resistance',
                    'damage_type_code' => 'magic-damage',
                    'value' => ['base' => 3, 'size' => 0],
                    'source_code' => 'lineage',
                ]],
            ]),
        ]);

        self::assertContains(
            'state.effects.resistance: тип урона «magic-damage» не найден',
            $messages,
        );
    }

    /**
     * Коды гранта родословной: пустые и повторы — проблемы.
     *
     * @return void
     */
    public function testLineageGrantCodesAreChecked(): void
    {
        $messages = $this->messages([
            [
                'code' => 'dragon-blood',
                'type' => 'ability',
                'name' => 'Даргран Блют',
                'spec' => [
                    'type' => 'trait',
                    'grants' => [['type' => 'lineage_access', 'codes' => ['lineage-strength', 'lineage-strength']]],
                ],
            ],
            [
                'code' => 'dragon-blood-modify',
                'type' => 'ability',
                'name' => 'Энергия родословной',
                'spec' => [
                    'type' => 'trait',
                    'grants' => [['type' => 'lineage_modify', 'codes' => ['']]],
                ],
            ],
        ]);

        self::assertContains('grant.lineage_access: код «lineage-strength» повторяется', $messages);
        self::assertContains('grant.lineage_modify: код должен быть непустой строкой', $messages);
    }

    /**
     * Группы скидки purchase_discount проверяются по составу.
     *
     * @return void
     */
    public function testPurchaseDiscountGroupsAreChecked(): void
    {
        $messages = $this->messages([
            [
                'code' => 'discounts',
                'type' => 'ability',
                'name' => 'Скидки',
                'spec' => [
                    'type' => 'trait',
                    'grants' => [[
                        'type' => 'purchase_discount',
                        'group_codes' => ['missing-group', 'not-a-group', 'card-group'],
                        'positive_only' => true,
                        'fraction' => 0.5,
                    ]],
                ],
            ],
            [
                'code' => 'not-a-group',
                'type' => 'ability',
                'name' => 'Не группа',
                'spec' => ['type' => 'trait'],
            ],
            [
                'code' => 'card-group',
                'type' => 'ability',
                'name' => 'Группа карточек',
                'spec' => ['type' => 'group', 'selectLimit' => 1],
            ],
        ]);

        self::assertContains('grant.purchase_discount: группа «missing-group» не найдена', $messages);
        self::assertContains('grant.purchase_discount: группа «not-a-group» не является группой', $messages);
        self::assertNotContains('grant.purchase_discount: группа «card-group» не является группой', $messages);
        self::assertNotContains('grant.purchase_discount: группа «card-group» не найдена', $messages);
    }

    /**
     * Тики по кодам: цель снятия обязана существовать.
     *
     * @return void
     */
    public function testTicksByCodeRemoveTargetIsChecked(): void
    {
        $messages = $this->messages([
            $this->state('lineage', [
                'parameters' => [['code' => 'codes', 'type' => 'code', 'max_choices' => 3, 'default' => []]],
                'ticks_by_code' => ['lineage-energy' => [[
                    'type' => 'state_remove',
                    'target_state_code' => 'missing',
                    'amount' => ['type' => 'fixed', 'value' => 1],
                ]]],
            ]),
        ]);

        self::assertContains(
            'state.ticks_by_code[lineage-energy]: state.ticks.state_remove: состояние «missing» не найдено',
            $messages,
        );
    }

    /**
     * Проверка смерти должна существовать в составе.
     *
     * @return void
     */
    public function testDeathCheckCodeMustExist(): void
    {
        $messages = $this->messages([
            $this->state('maim', [
                'value_type' => 'number',
                'maim' => true,
                'death_check_code' => 'check-death',
            ]),
            $this->state('dead', ['death' => true]),
        ]);

        self::assertContains(
            'state.death_check_code: проверка «check-death» не найдена',
            $messages,
        );
    }

    /**
     * Поле допустимо только у увечья.
     *
     * @return void
     */
    public function testDeathCheckCodeIsOnlyForMaim(): void
    {
        $messages = $this->messages([
            $this->check('check-death'),
            $this->state('bleeding', ['death_check_code' => 'check-death']),
            $this->state('dead', ['death' => true]),
        ]);

        self::assertContains(
            'state.death_check_code: допустим только у состояния с maim: true',
            $messages,
        );
    }

    /**
     * С проверкой смерти в составе должно быть ровно одно состояние смерти.
     *
     * @return void
     */
    public function testDeathCheckCodeRequiresSingleDeathState(): void
    {
        $messages = $this->messages([
            $this->check('check-death'),
            $this->state('maim', [
                'value_type' => 'number',
                'maim' => true,
                'death_check_code' => 'check-death',
            ]),
        ]);

        self::assertContains(
            'state.death_check_code: в составе должно быть ровно одно состояние с death: true',
            $messages,
        );
    }

    /**
     * Смерть нельзя подавить другим состоянием.
     *
     * @return void
     */
    public function testDeathStateCannotBeSuppressed(): void
    {
        $messages = $this->messages([
            $this->check('check-death'),
            $this->state('maim', [
                'value_type' => 'number',
                'maim' => true,
                'death_check_code' => 'check-death',
            ]),
            $this->state('dead', ['death' => true]),
            $this->state('revive', ['suppressed_state_codes' => ['dead']]),
        ]);

        self::assertContains(
            'state.suppressed_state_codes: состояние смерти не может подавляться',
            $messages,
        );
    }

    /**
     * Сообщения по всем карточкам плоским списком.
     *
     * @param array<int, array<string, mixed>> $rules Карточки.
     *
     * @return array<int, string> Сообщения.
     */
    private function messages(array $rules): array
    {
        $messages = [];
        foreach ((new StateSpecReferences())->messages($rules) as $items) {
            foreach ($items as $message) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * Карточка проверки.
     *
     * @param string $code Код.
     *
     * @return array<string, mixed> Карточка.
     */
    private function check(string $code): array
    {
        return [
            'code' => $code,
            'type' => 'check',
            'name' => $code,
            'spec' => ['roll_pool' => ['dice' => '4d6']],
        ];
    }

    /**
     * Карточка состояния.
     *
     * @param string $code Код.
     * @param array<string, mixed> $extra Дополнительные поля.
     *
     * @return array<string, mixed> Карточка.
     */
    private function state(string $code, array $extra): array
    {
        return [
            'code' => $code,
            'type' => 'state',
            'name' => $code,
            'spec' => ['value_type' => 'flag', 'aggregation' => 'max', ...$extra],
        ];
    }
}
