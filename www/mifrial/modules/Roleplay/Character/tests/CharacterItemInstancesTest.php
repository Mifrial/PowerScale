<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Save\CharacterItemInstances;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use PHPUnit\Framework\TestCase;

/**
 * Пересчёт параметров экземпляра предмета из живого параметра донора.
 */
final class CharacterItemInstancesTest extends TestCase
{
    /**
     * Клиентское значение перезаписывается параметром способности-донора.
     *
     * @return void
     */
    public function testNormalizeTakesDonorParameter(): void
    {
        $slice = $this->slice([$this->capacity()]);
        $result = (new CharacterItemInstances())->normalize($slice, [
            'abilities' => [[
                'ruleCode' => 'magic-core-capacity',
                'level' => 1,
                'parameters' => ['x' => ['base' => 4, 'size' => -1]],
            ]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-core',
                'grantedBy' => ['ruleCode' => 'magic-core-capacity'],
                'parameters' => ['power' => ['base' => 5, 'size' => 1]],
            ]],
        ]);

        self::assertSame([], $result['problems']);
        self::assertSame(
            ['power' => ['base' => 4, 'size' => -1]],
            $result['choices']['inventory'][0]['parameters'],
        );
    }

    /**
     * Без выбранного значения берётся default параметра.
     *
     * @return void
     */
    public function testNormalizeUsesParameterDefault(): void
    {
        $slice = $this->slice([$this->capacity()]);
        $result = (new CharacterItemInstances())->normalize($slice, [
            'abilities' => [['ruleCode' => 'magic-core-capacity', 'level' => 1]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-core',
                'grantedBy' => ['ruleCode' => 'magic-core-capacity'],
            ]],
        ]);

        self::assertSame([], $result['problems']);
        self::assertSame(
            ['power' => ['base' => 3, 'size' => 0]],
            $result['choices']['inventory'][0]['parameters'],
        );
    }

    /**
     * Ссылка на отсутствующего донора — отказ, чужие параметры снимаются.
     *
     * @return void
     */
    public function testNormalizeRejectsMissingDonor(): void
    {
        $slice = $this->slice([$this->capacity()]);
        $result = (new CharacterItemInstances())->normalize($slice, [
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-core',
                'grantedBy' => ['ruleCode' => 'magic-core-capacity'],
                'parameters' => ['power' => ['base' => 5, 'size' => 1]],
            ]],
        ]);

        self::assertCount(1, $result['problems']);
        self::assertSame('CHARACTER_ITEM_DONOR', $result['problems'][0]->getCode());
        self::assertArrayNotHasKey('parameters', $result['choices']['inventory'][0]);
    }

    /**
     * Строка без ссылки на донора не трогается.
     *
     * @return void
     */
    public function testNormalizeKeepsManualItem(): void
    {
        $slice = $this->slice([$this->capacity()]);
        $result = (new CharacterItemInstances())->normalize($slice, [
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'sword',
                'parameters' => ['power' => ['base' => 4, 'size' => 0]],
            ]],
        ]);

        self::assertSame([], $result['problems']);
        self::assertSame(
            ['power' => ['base' => 4, 'size' => 0]],
            $result['choices']['inventory'][0]['parameters'],
        );
    }

    /**
     * Предпросмотр создаёт строку предмета из активного гранта.
     *
     * @return void
     */
    public function testPreviewCreatesGrantedItem(): void
    {
        $slice = $this->slice([$this->capacity(), $this->core()]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'abilities' => [[
                'ruleCode' => 'magic-core-capacity',
                'level' => 1,
                'parameters' => ['x' => ['base' => 4, 'size' => 0]],
            ]],
            'inventory' => [],
        ]);

        self::assertTrue($result['changed']);
        self::assertSame([[
            'id' => 1,
            'ruleCode' => 'magic-core',
            'quantity' => 1,
            'equipped' => true,
            'parameters' => ['power' => ['base' => 4, 'size' => 0]],
            'grantedBy' => ['ruleCode' => 'magic-core-capacity'],
        ]], $result['choices']['inventory']);
    }

    /**
     * Грант кристалла связывает и параметры, и поля payload.
     *
     * @return void
     */
    public function testPreviewBindsStoragePayload(): void
    {
        $slice = $this->slice([$this->crystalCapacity(), $this->crystal()]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'abilities' => [[
                'ruleCode' => 'magic-crystal-capacity',
                'level' => 1,
                'parameters' => ['x' => ['base' => 4, 'size' => 0], 'volume' => 30],
            ]],
            'inventory' => [],
        ]);

        self::assertTrue($result['changed']);
        self::assertSame([[
            'id' => 1,
            'ruleCode' => 'magic-crystal',
            'quantity' => 1,
            'equipped' => true,
            'parameters' => ['max_power' => ['base' => 4, 'size' => 0]],
            'grantedBy' => ['ruleCode' => 'magic-crystal-capacity'],
            'payload' => ['volume' => 30],
        ]], $result['choices']['inventory']);
    }

    /**
     * Повторный предпросмотр не меняет ни id, ни значения.
     *
     * @return void
     */
    public function testPreviewIsIdempotent(): void
    {
        $slice = $this->slice([$this->capacity(), $this->core()]);
        $instances = new CharacterItemInstances();
        $choices = [
            'abilities' => [[
                'ruleCode' => 'magic-core-capacity',
                'level' => 1,
                'parameters' => ['x' => ['base' => 4, 'size' => 0]],
            ]],
            'inventory' => [],
        ];
        $first = $instances->preview($slice, $choices);
        $second = $instances->preview($slice, $first['choices']);

        self::assertFalse($second['changed']);
        self::assertSame($first['choices']['inventory'], $second['choices']['inventory']);
    }

    /**
     * Грант `item_recorded_spell` кладёт запись в уже выданный предмет.
     *
     * @return void
     */
    public function testPreviewRecordsSpellInGrantedItem(): void
    {
        $slice = $this->slice([
            $this->artifact(),
            $this->plainItem('wood-armor-item'),
            $this->reinforcement(),
        ]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'abilities' => [['ruleCode' => 'magic-armor', 'level' => 1]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'wood-armor-item',
                'quantity' => 1,
                'equipped' => true,
                'grantedBy' => ['ruleCode' => 'wood-armor'],
            ]],
        ], false);

        self::assertSame([[
            'ruleCode' => 'magic-reinforcement',
            'grantedBy' => ['ruleCode' => 'magic-armor'],
        ]], $result['choices']['inventory'][0]['payload']['recorded_spells'] ?? null);
    }

    /**
     * Снятие черты убирает только выданную запись; ручная остаётся.
     *
     * @return void
     */
    public function testPreviewDropsGrantedRecordAndKeepsManual(): void
    {
        $slice = $this->slice([$this->plainItem('wood-armor-item'), $this->reinforcement()]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'wood-armor-item',
                'quantity' => 1,
                'equipped' => true,
                'payload' => ['recorded_spells' => [
                    ['ruleCode' => 'magic-reinforcement', 'grantedBy' => ['ruleCode' => 'magic-armor']],
                    ['ruleCode' => 'spark'],
                ]],
            ]],
        ], false);

        self::assertSame([['ruleCode' => 'spark']], $result['choices']['inventory'][0]['payload']['recorded_spells']);
    }

    /**
     * Свободная строка того же кода подхватывается, а не дублируется.
     *
     * @return void
     */
    public function testPreviewAdoptsUnboundRow(): void
    {
        $slice = $this->slice([$this->capacity(), $this->core()]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'abilities' => [[
                'ruleCode' => 'magic-core-capacity',
                'level' => 1,
                'parameters' => ['x' => ['base' => 3, 'size' => -1]],
            ]],
            'inventory' => [[
                'id' => 7,
                'ruleCode' => 'magic-core',
                'quantity' => 1,
                'equipped' => false,
            ]],
        ]);

        self::assertTrue($result['changed']);
        self::assertCount(1, $result['choices']['inventory']);
        self::assertSame(7, $result['choices']['inventory'][0]['id']);
        self::assertSame(['power' => ['base' => 3, 'size' => -1]], $result['choices']['inventory'][0]['parameters']);
        self::assertSame(['ruleCode' => 'magic-core-capacity'], $result['choices']['inventory'][0]['grantedBy']);
    }

    /**
     * Автоматическая ссылка расы — донор: мощь берётся из её параметра (4↓).
     *
     * @return void
     */
    public function testNormalizeBindsAutomaticRacialGift(): void
    {
        $slice = $this->slice([$this->crystalCapacity(), $this->crystal(), $this->yappi()]);
        $result = (new CharacterItemInstances())->normalize($slice, [
            'raceCode' => 'yappi',
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-crystal',
                'grantedBy' => ['ruleCode' => 'magic-crystal-capacity'],
                'parameters' => ['max_power' => ['base' => 5, 'size' => 1]],
                'payload' => ['volume' => 20],
            ]],
        ]);

        self::assertSame([], $result['problems']);
        self::assertSame(
            ['max_power' => ['base' => 4, 'size' => -1]],
            $result['choices']['inventory'][0]['parameters'],
        );
        self::assertSame(['volume' => 20], $result['choices']['inventory'][0]['payload']);
    }

    /**
     * Выбранный экземпляр перекрывает automatic-мощь расы.
     *
     * @return void
     */
    public function testSelectedGiftOverridesAutomaticPower(): void
    {
        $slice = $this->slice([$this->crystalCapacity(), $this->crystal(), $this->yappi()]);
        $result = (new CharacterItemInstances())->normalize($slice, [
            'raceCode' => 'yappi',
            'abilities' => [[
                'ruleCode' => 'magic-crystal-capacity',
                'level' => 1,
                'parameters' => ['x' => ['base' => 5, 'size' => 0]],
            ]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'magic-crystal',
                'grantedBy' => ['ruleCode' => 'magic-crystal-capacity'],
                'payload' => ['volume' => 20],
            ]],
        ]);

        self::assertSame(
            ['max_power' => ['base' => 5, 'size' => 0]],
            $result['choices']['inventory'][0]['parameters'],
        );
    }

    /**
     * Предпросмотр создаёт врождённый кристалл из automatic-ссылки расы.
     *
     * @return void
     */
    public function testPreviewCreatesAutomaticRacialGift(): void
    {
        $slice = $this->slice([$this->crystalCapacity(), $this->crystal(), $this->yappi()]);
        $result = (new CharacterItemInstances())->preview($slice, ['raceCode' => 'yappi', 'inventory' => []]);

        self::assertTrue($result['changed']);
        self::assertSame([[
            'id' => 1,
            'ruleCode' => 'magic-crystal',
            'quantity' => 1,
            'equipped' => true,
            'parameters' => ['max_power' => ['base' => 4, 'size' => -1]],
            'grantedBy' => ['ruleCode' => 'magic-crystal-capacity'],
            'payload' => ['volume' => 20],
        ]], $result['choices']['inventory']);
    }

    /**
     * Грант без параметров даёт строку предмета; два гранта одного донора не теряются.
     *
     * @return void
     */
    public function testPreviewCreatesParameterlessItemsForEachGrant(): void
    {
        $slice = $this->slice([$this->body(), $this->plainItem('ruka'), $this->plainItem('noga')]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'abilities' => [['ruleCode' => 'body', 'level' => 1]],
            'inventory' => [],
        ]);

        self::assertTrue($result['changed']);
        self::assertCount(2, $result['choices']['inventory']);
        self::assertSame('ruka', $result['choices']['inventory'][0]['ruleCode']);
        self::assertSame(2, $result['choices']['inventory'][0]['quantity']);
        self::assertSame(['ruleCode' => 'body'], $result['choices']['inventory'][0]['grantedBy']);
        self::assertArrayNotHasKey('parameters', $result['choices']['inventory'][0]);
        self::assertSame('noga', $result['choices']['inventory'][1]['ruleCode']);
        self::assertSame(2, $result['choices']['inventory'][1]['quantity']);
    }

    /**
     * Параметрless-грант не считается ошибкой при сохранении.
     *
     * @return void
     */
    public function testNormalizeAcceptsParameterlessGrant(): void
    {
        $slice = $this->slice([$this->body(), $this->plainItem('ruka'), $this->plainItem('noga')]);
        $result = (new CharacterItemInstances())->normalize($slice, [
            'abilities' => [['ruleCode' => 'body', 'level' => 1]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'ruka',
                'quantity' => 1,
                'grantedBy' => ['ruleCode' => 'body'],
                'parameters' => ['x' => ['base' => 9, 'size' => 0]],
            ]],
        ]);

        self::assertSame([], $result['problems']);
        self::assertCount(2, $result['choices']['inventory']);
        self::assertSame('ruka', $result['choices']['inventory'][0]['ruleCode']);
        self::assertSame(2, $result['choices']['inventory'][0]['quantity']);
        self::assertArrayNotHasKey('parameters', $result['choices']['inventory'][0]);
        self::assertSame('noga', $result['choices']['inventory'][1]['ruleCode']);
    }

    /**
     * Шаблон по умолчанию выдаёт кожу, две руки и две ноги.
     *
     * @return void
     */
    public function testBodyPlanGrantsDefaultHumanoid(): void
    {
        $slice = $this->bodyPlanSlice();
        $result = (new CharacterItemInstances())->preview($slice, [
            'raceCode' => 'test-race',
            'inventory' => [],
        ]);

        $rows = $result['choices']['inventory'];
        self::assertCount(3, $rows);
        self::assertSame('skin', $rows[0]['ruleCode']);
        self::assertSame(1, $rows[0]['quantity']);
        self::assertSame(['ruleCode' => 'body-plan:humanoid'], $rows[0]['grantedBy']);
        self::assertSame('ruka', $rows[1]['ruleCode']);
        self::assertSame(2, $rows[1]['quantity']);
        self::assertSame('noga', $rows[2]['ruleCode']);
        self::assertSame(2, $rows[2]['quantity']);
    }

    /**
     * Отклонения расы заменяют количество и убирают часть тела.
     *
     * @return void
     */
    public function testBodyPlanOverridesQuantityAndRemovesPart(): void
    {
        $slice = $this->bodyPlanSlice([
            ['item_code' => 'ruka', 'quantity' => 4],
            ['item_code' => 'noga', 'quantity' => 0],
        ]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'raceCode' => 'test-race',
            'inventory' => [],
        ]);

        $rows = $result['choices']['inventory'];
        self::assertCount(2, $rows);
        self::assertSame('skin', $rows[0]['ruleCode']);
        self::assertSame('ruka', $rows[1]['ruleCode']);
        self::assertSame(4, $rows[1]['quantity']);
    }

    /**
     * Явный null отключает шаблон: частей тела нет.
     *
     * @return void
     */
    public function testBodyPlanNullDisablesTemplate(): void
    {
        $slice = $this->bodyPlanSlice([], null, true);
        $result = (new CharacterItemInstances())->preview($slice, [
            'raceCode' => 'test-race',
            'inventory' => [],
        ]);

        self::assertSame([], $result['choices']['inventory']);
    }

    /**
     * Старая строка авто-черты принимается шаблоном без дубля и сохраняет модификаторы.
     *
     * @return void
     */
    public function testLegacyBodyDonorIsAdopted(): void
    {
        $slice = $this->bodyPlanSlice();
        $result = (new CharacterItemInstances())->preview($slice, [
            'raceCode' => 'test-race',
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'skin',
                'quantity' => 1,
                'equipped' => true,
                'grantedBy' => ['ruleCode' => 'natural-skin'],
                'modifierRuleCodes' => ['bark-skin'],
            ]],
        ]);

        $rows = $result['choices']['inventory'];
        $skins = array_values(array_filter(
            $rows,
            static fn (mixed $row): bool => is_array($row) && ($row['ruleCode'] ?? null) === 'skin',
        ));
        self::assertCount(1, $skins);
        self::assertSame(['ruleCode' => 'body-plan:humanoid'], $skins[0]['grantedBy']);
        self::assertSame(['bark-skin'], $skins[0]['modifierRuleCodes']);
        self::assertTrue($result['changed']);
    }

    /**
     * Явный грант способности важнее шаблона: предмет не дублируется.
     *
     * @return void
     */
    public function testBodyPlanDoesNotDuplicateAbilityGrant(): void
    {
        $slice = $this->bodyPlanSlice([], null, false, [$this->skinAbility()]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'raceCode' => 'test-race',
            'abilities' => [['ruleCode' => 'skin-ability', 'level' => 1]],
            'inventory' => [],
        ]);

        $rows = $result['choices']['inventory'];
        $skins = array_values(array_filter(
            $rows,
            static fn (mixed $row): bool => is_array($row) && ($row['ruleCode'] ?? null) === 'skin',
        ));
        self::assertCount(1, $skins);
        self::assertSame(['ruleCode' => 'skin-ability'], $skins[0]['grantedBy']);
    }

    /**
     * Смена шаблона убирает лишнюю часть тела уже при чтении.
     *
     * @return void
     */
    public function testBodyPlanPrunesStalePartOnRead(): void
    {
        $slice = $this->bodyPlanSlice([['item_code' => 'noga', 'quantity' => 0]]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'raceCode' => 'test-race',
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'noga',
                'quantity' => 2,
                'equipped' => true,
                'grantedBy' => ['ruleCode' => 'body-plan:old'],
            ]],
        ], false);

        $rows = $result['choices']['inventory'];
        self::assertCount(2, $rows);
        foreach ($rows as $row) {
            self::assertNotSame('noga', $row['ruleCode']);
        }
        self::assertTrue($result['changed']);
    }

    /**
     * Строка шаблона в normalize не считается ссылкой на способность.
     *
     * @return void
     */
    public function testNormalizeAcceptsBodyPlanDonor(): void
    {
        $slice = $this->bodyPlanSlice();
        $result = (new CharacterItemInstances())->normalize($slice, [
            'raceCode' => 'test-race',
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'skin',
                'quantity' => 1,
                'grantedBy' => ['ruleCode' => 'body-plan:humanoid'],
            ]],
        ]);

        self::assertSame([], $result['problems']);
        self::assertArrayNotHasKey('parameters', $result['choices']['inventory'][0]);
    }

    /**
     * На старой ревизии без шаблона старый донор остаётся обычным грантом.
     *
     * @return void
     */
    public function testLegacyDonorStaysWhenTemplateMissing(): void
    {
        $slice = $this->slice([
            $this->planRace(null, false, []),
            $this->plainItem('skin'),
            $this->naturalSkinAbility(),
        ]);
        $result = (new CharacterItemInstances())->preview($slice, [
            'raceCode' => 'test-race',
            'abilities' => [['ruleCode' => 'natural-skin', 'level' => 1]],
            'inventory' => [[
                'id' => 1,
                'ruleCode' => 'skin',
                'quantity' => 1,
                'grantedBy' => ['ruleCode' => 'natural-skin'],
            ]],
        ], false);

        $rows = $result['choices']['inventory'];
        self::assertCount(1, $rows);
        self::assertSame(1, $rows[0]['id']);
        self::assertSame(['ruleCode' => 'natural-skin'], $rows[0]['grantedBy']);
    }

    /**
     * Срез с шаблоном тела и частями.
     *
     * @param array<int, array{item_code: string, quantity: int}> $overrides Отклонения расы.
     * @param string|null $planCode Код шаблона.
     * @param bool $planSpecified Ключ задан явно.
     * @param array<int, CharacterResolvedRule> $extra Дополнительные правила.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function bodyPlanSlice(
        array $overrides = [],
        ?string $planCode = null,
        bool $planSpecified = false,
        array $extra = [],
    ): CharacterRuleSlice {
        return $this->slice([
            $this->planRace($planCode, $planSpecified, $overrides),
            $this->humanoidPlan(),
            $this->plainItem('skin'),
            $this->plainItem('ruka'),
            $this->plainItem('noga'),
            ...$extra,
        ]);
    }

    /**
     * Раса с шаблоном.
     *
     * @param string|null $planCode Код шаблона.
     * @param bool $specified Ключ задан.
     * @param array<int, array{item_code: string, quantity: int}> $overrides Отклонения.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function planRace(?string $planCode, bool $specified, array $overrides): CharacterResolvedRule
    {
        $spec = [
            'parent_race_code' => null,
            'cost_os' => 0,
            'characteristics' => [],
            'abilities' => [],
        ];
        if ($specified) {
            $spec['body_plan_code'] = $planCode;
        }

        if ($overrides !== []) {
            $spec['body_item_overrides'] = $overrides;
        }

        return new CharacterResolvedRule(
            new RuleVersionRecord(21, 1, 'test-race', true, 'race', 'Тест', '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Базовый шаблон гуманоида.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function humanoidPlan(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(20, 1, 'humanoid', true, 'body_plan', 'Гуманоид', '', [
                'items' => [
                    ['item_code' => 'skin', 'quantity' => 1],
                    ['item_code' => 'ruka', 'quantity' => 2],
                    ['item_code' => 'noga', 'quantity' => 2],
                ],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Способность, выдающая кожу.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function skinAbility(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(22, 1, 'skin-ability', true, 'ability', 'Кожа', '', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [0]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [['type' => 'item', 'item_code' => 'skin', 'quantity' => 1]],
                ]],
                'requirements' => [],
                'parent_ability_code' => null,
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Прежняя авто-черта «Естественная кожа».
     *
     * @return CharacterResolvedRule Правило.
     */
    private function naturalSkinAbility(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(23, 1, 'natural-skin', true, 'ability', 'Естественная кожа', '', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [0]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [['type' => 'item', 'item_code' => 'skin', 'quantity' => 1]],
                ]],
                'requirements' => [],
                'parent_ability_code' => null,
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Срез с одной способностью.
     *
     * @param array<int, CharacterResolvedRule> $live Правила.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $live): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', $live, []);
    }

    /**
     * Гуманоидное тело: два параметрless-гранта одного донора.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function body(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(8, 1, 'body', true, 'ability', 'Тело', '', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [0]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [
                        ['type' => 'item', 'item_code' => 'ruka', 'quantity' => 2],
                        ['type' => 'item', 'item_code' => 'noga', 'quantity' => 2],
                    ],
                ]],
                'requirements' => [],
                'parent_ability_code' => null,
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Черта-артефакт, записывающая заклинание в доспех.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function artifact(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(12, 1, 'magic-armor', true, 'ability', 'Магический доспех', '', [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item_recorded_spell',
                        'item_code' => 'wood-armor-item',
                        'spell_code' => 'magic-reinforcement',
                        'permanent' => true,
                    ]],
                ]],
                'requirements' => [],
                'parent_ability_code' => 'wood-armor',
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Записанное заклинание «Магическое укрепление».
     *
     * @return CharacterResolvedRule Правило.
     */
    private function reinforcement(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(13, 1, 'magic-reinforcement', true, 'ability', 'Магическое укрепление', '', [
                'type' => 'spell',
                'spell' => [
                    'duration' => ['type' => 'sustained'],
                    'effects' => [[
                        'type' => 'defense',
                        'source_code' => 'magic-reinforcement',
                        'value' => ['from' => 'sustain_power'],
                    ]],
                ],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Простой врождённый предмет.
     *
     * @param string $code Код.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function plainItem(string $code): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(9, 1, $code, true, 'item', $code, '', [
                'category' => 'equipment',
                'cost_gm' => null,
                'innate' => true,
                'weight' => null,
                'special_rule_codes' => [],
                'armor' => [
                    'defense_slots' => [],
                    'resistance_slots' => [],
                    'characteristic_limits' => [],
                ],
                'inventory_visible' => false,
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Раса Яппи: врождённый кристалл с мощью 4↓ и потолком 5.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function yappi(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(5, 1, 'yappi', true, 'race', 'Яппи', '', [
                'parent_race_code' => null,
                'cost_os' => 0,
                'characteristics' => [],
                'abilities' => [[
                    'automatic' => true,
                    'ability_code' => 'magic-crystal-capacity',
                    'parameters' => ['x' => ['base' => 4, 'size' => -1]],
                ], [
                    'automatic' => false,
                    'ability_code' => 'magic-crystal-capacity',
                    'parameters' => ['x' => ['base' => 5, 'size' => 0]],
                ]],
                'movement_step' => ['base' => 1, 'size' => 0],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Карточка «Врождённое магическое ядро».
     *
     * @return CharacterResolvedRule Правило.
     */
    private function capacity(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, 'magic-core-capacity', true, 'ability', 'Ядро', '', [
                'type' => 'trait',
                'parameters' => [[
                    'code' => 'x',
                    'label' => 'X',
                    'kind' => 'dimensional',
                    'resolution' => 'purchase',
                    'default' => ['base' => 3, 'size' => 0],
                    'min' => ['base' => 3, 'size' => -1],
                    'max' => ['base' => 5, 'size' => 1],
                ]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item',
                        'item_code' => 'magic-core',
                        'quantity' => 1,
                        'parameters' => ['power' => 'x'],
                    ]],
                ]],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Карточка «Врождённый кристалл».
     *
     * @return CharacterResolvedRule Правило.
     */
    private function crystalCapacity(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(3, 1, 'magic-crystal-capacity', true, 'ability', 'Кристалл', '', [
                'type' => 'trait',
                'parameters' => [[
                    'code' => 'x',
                    'label' => 'X',
                    'kind' => 'dimensional',
                    'resolution' => 'purchase',
                    'default' => ['base' => 3, 'size' => 0],
                    'min' => ['base' => 3, 'size' => -1],
                    'max' => ['base' => 5, 'size' => 1],
                ], [
                    'code' => 'volume',
                    'label' => 'Объём',
                    'kind' => 'scalar',
                    'resolution' => 'purchase',
                    'default' => 20,
                    'min' => 20,
                    'max' => 200,
                ]],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'item',
                        'item_code' => 'magic-crystal',
                        'quantity' => 1,
                        'parameters' => ['max_power' => 'x'],
                        'payload' => ['volume' => 'volume'],
                    ]],
                ]],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Карточка кристалла-хранилища.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function crystal(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(4, 1, 'magic-crystal', true, 'item', 'Кристалл', '', [
                'category' => 'equipment',
                'innate' => true,
                'special_rule_codes' => [],
                'storage' => [
                    'power_parameter' => 'max_power',
                    'volume_parameter' => 'volume',
                    'recorded_parameter' => 'recorded_spells',
                    'volume_base' => 20,
                    'volume_increment' => 10,
                    'min_volume_power_delta' => 3,
                ],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }

    /**
     * Карточка магического ядра.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function core(): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(2, 1, 'magic-core', true, 'item', 'Магическое ядро', '', [
                'category' => 'equipment',
                'innate' => true,
                'special_rule_codes' => [],
                'grants' => [[
                    'type' => 'characteristic_parameter',
                    'characteristic_code' => 'magic-power',
                    'parameter_code' => 'power',
                    'per_unit' => 1,
                    'permanent' => true,
                ]],
            ], [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
