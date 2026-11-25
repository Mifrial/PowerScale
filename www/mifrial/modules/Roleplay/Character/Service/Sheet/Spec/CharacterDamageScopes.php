<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterEquippedLive;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterStateDeltas;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CharacteristicModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\DamageTypeSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations;
use Mifrial\Roleplay\Rule\Service\SourceDeltas;

/**
 * Scoped-модификаторы характеристик по типу урона.
 *
 * Плоская характеристика листа их не получает: активные записи лежат в
 * `sheet['damageScopes']`, а Стойкость при делении урона собирается
 * `delta()` по совпадению кода типа или группы.
 */
final class CharacterDamageScopes
{
    /**
     * Создаёт сбор и резолвер.
     *
     * @param IFormulaEvaluations $evaluations Формулы.
     * @param CharacterAbilityGrantReader $grantReader Гранты способностей.
     * @param CharacterGrantParameters $parameters Параметры формул.
     * @param CharacterEquippedLive $equippedLive Надетое.
     *
     * @return void
     */
    public function __construct(
        private readonly IFormulaEvaluations $evaluations,
        private readonly CharacterAbilityGrantReader $grantReader,
        private readonly CharacterGrantParameters $parameters,
        private readonly CharacterEquippedLive $equippedLive,
    ) {
    }

    /**
     * Проекция scoped-грантов и предметов.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $choices Выборы.
     * @param array<string, int> $abilityLevels Уровни.
     * @param array<string, mixed> $characteristics Характеристики контекста.
     *
     * @return array<string, array<int, array{
     *     source: string, delta: int, codes: array<int, string>, groups: array<int, string>, scope: string
     * }>> Записи по коду характеристики.
     */
    public function collect(
        CharacterRuleSlice $slice,
        CharacterChoices $choices,
        array $abilityLevels,
        array $characteristics,
    ): array {
        $entries = [];
        foreach ($this->grantReader->grants($slice, $choices, $abilityLevels) as $grant) {
            $body = $grant->getGrant();
            if (!$body instanceof CharacteristicModifyGrant || !$this->hasDamageScope($body)) {
                continue;
            }

            $context = new FormulaContext(
                $characteristics,
                $abilityLevels,
                $this->parameters->forGrant($slice, $choices, $grant),
            );
            $this->append(
                $entries,
                $slice,
                $body->getCharacteristicCode(),
                $body->getSourceCode(),
                $this->amountOf($body, $context),
                $body->getDamageTypeCodes(),
                $body->getDamageTypeGroups(),
            );
        }

        foreach ($this->equippedLive->equipped($slice, $choices) as $item) {
            foreach ($item['spec']->getGrants() as $grant) {
                if (!$grant instanceof CharacteristicModifyGrant || !$this->hasDamageScope($grant)) {
                    continue;
                }

                $this->append(
                    $entries,
                    $slice,
                    $grant->getCharacteristicCode(),
                    $item['ruleCode'],
                    $this->amountOf($grant, new FormulaContext($characteristics, $abilityLevels)),
                    $grant->getDamageTypeCodes(),
                    $grant->getDamageTypeGroups(),
                );
            }
        }

        return $entries;
    }

    /**
     * Суммарный scoped-вклад в характеристику для типа урона.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Sheet.
     * @param string $characteristicCode Характеристика.
     * @param string|null $damageTypeCode Тип урона или null.
     *
     * @return int Дельта.
     */
    public static function delta(
        CharacterRuleSlice $slice,
        array $sheet,
        string $characteristicCode,
        ?string $damageTypeCode,
    ): int {
        if ($damageTypeCode === null || $damageTypeCode === '') {
            return 0;
        }

        $type = $slice->findLive($damageTypeCode)?->getSpec();
        $groups = $type instanceof DamageTypeSpec ? $type->getGroups() : [];
        $rows = [];
        foreach (self::projected($slice, $sheet, $characteristicCode) as $entry) {
            if (self::matches($entry['codes'], $entry['groups'], $damageTypeCode, $groups)) {
                $rows[] = ['source' => $entry['source'], 'delta' => $entry['delta']];
            }
        }

        foreach ((new CharacterStateDeltas())->scoped($slice, $sheet)[$characteristicCode] ?? [] as $entry) {
            if (self::matches($entry['codes'], $entry['groups'], $damageTypeCode, $groups)) {
                $rows[] = ['source' => $entry['source'], 'delta' => $entry['delta']];
            }
        }

        if ($rows === []) {
            return 0;
        }

        $delta = 0;
        foreach (SourceDeltas::collapse($rows) as $row) {
            $delta += $row['delta'];
        }

        return $delta;
    }

    /**
     * Scoped-вклады для попапа характеристики: гранты, предметы и состояния.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Sheet.
     *
     * @return array<string, array<int, array{source: string, delta: int, scope: string}>> Записи.
     */
    public function display(CharacterRuleSlice $slice, array $sheet): array
    {
        $out = [];
        $scopes = $sheet['damageScopes'] ?? [];
        if (is_array($scopes)) {
            foreach ($scopes as $code => $entries) {
                if (!is_string($code) || !is_array($entries)) {
                    continue;
                }

                foreach ($entries as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }

                    $source = $entry['source'] ?? null;
                    $delta = $entry['delta'] ?? null;
                    $scope = $entry['scope'] ?? null;
                    if (!is_string($scope) || $scope === '') {
                        $scope = CharacterScopeLabel::damage(
                            $slice,
                            self::stringList($entry['codes'] ?? []),
                            self::stringList($entry['groups'] ?? []),
                        );
                    }

                    if (!is_string($source) || !is_int($delta) || $delta === 0 || $scope === '') {
                        continue;
                    }

                    $out[$code][] = ['source' => $source, 'delta' => $delta, 'scope' => $scope];
                }
            }
        }

        foreach ((new CharacterStateDeltas())->scoped($slice, $sheet) as $code => $entries) {
            foreach ($entries as $entry) {
                $out[$code][] = [
                    'source' => $entry['source'],
                    'delta' => $entry['delta'],
                    'scope' => $entry['scope'],
                ];
            }
        }

        return $out;
    }

    /**
     * Записи проекции по характеристике.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Sheet.
     * @param string $characteristicCode Характеристика.
     *
     * @return array<int, array{
     *     source: string, delta: int, codes: array<int, string>, groups: array<int, string>, scope: string
     * }> Записи.
     */
    private static function projected(CharacterRuleSlice $slice, array $sheet, string $characteristicCode): array
    {
        $scopes = $sheet['damageScopes'] ?? [];
        if (!is_array($scopes) || !is_array($scopes[$characteristicCode] ?? null)) {
            return [];
        }

        $entries = [];
        foreach ($scopes[$characteristicCode] as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $source = $entry['source'] ?? null;
            $delta = $entry['delta'] ?? null;
            if (!is_string($source) || !is_int($delta) || $delta === 0) {
                continue;
            }

            $codes = self::stringList($entry['codes'] ?? []);
            $groups = self::stringList($entry['groups'] ?? []);
            $entries[] = [
                'source' => $source,
                'delta' => $delta,
                'codes' => $codes,
                'groups' => $groups,
                'scope' => is_string($entry['scope'] ?? null)
                    ? $entry['scope']
                    : CharacterScopeLabel::damage($slice, $codes, $groups),
            ];
        }

        return $entries;
    }

    /**
     * Код типа урона или объявленная группа совпали.
     *
     * @param array<int, string> $codes Коды.
     * @param array<int, string> $groups Группы.
     * @param string $damageTypeCode Тип урона.
     * @param array<int, string> $typeGroups Группы типа.
     *
     * @return bool Признак.
     */
    private static function matches(
        array $codes,
        array $groups,
        string $damageTypeCode,
        array $typeGroups,
    ): bool {
        if ($codes !== [] && in_array($damageTypeCode, $codes, true)) {
            return true;
        }

        return $groups !== [] && array_intersect($groups, $typeGroups) !== [];
    }

    /**
     * Строковые коды из сырого списка.
     *
     * @param mixed $value Значение.
     *
     * @return array<int, string> Коды.
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $codes = [];
        foreach ($value as $code) {
            if (is_string($code) && $code !== '') {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * Кладёт запись на характеристику и её производные.
     *
     * @param array<string, array<int, array{
     *     source: string, delta: int, codes: array<int, string>, groups: array<int, string>, scope: string
     * }>> $entries Записи.
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Характеристика.
     * @param string $source Источник.
     * @param int $delta Дельта.
     * @param array<int, string> $codes Коды типов.
     * @param array<int, string> $groups Группы.
     *
     * @return void
     */
    private function append(
        array &$entries,
        CharacterRuleSlice $slice,
        string $code,
        string $source,
        int $delta,
        array $codes,
        array $groups,
    ): void {
        if ($delta === 0) {
            return;
        }

        foreach (CharacterCharacteristicFormula::targetCodes($slice, $code) as $target) {
            $entries[$target][] = [
                'source' => $source,
                'delta' => $delta,
                'codes' => $codes,
                'groups' => $groups,
                'scope' => CharacterScopeLabel::damage($slice, $codes, $groups),
            ];
        }
    }

    /**
     * У гранта есть damage-scope.
     *
     * @param CharacteristicModifyGrant $grant Грант.
     *
     * @return bool Признак.
     */
    private function hasDamageScope(CharacteristicModifyGrant $grant): bool
    {
        return $grant->getDamageTypeCodes() !== [] || $grant->getDamageTypeGroups() !== [];
    }

    /**
     * Скаляр гранта.
     *
     * @param CharacteristicModifyGrant $grant Грант.
     * @param FormulaContext $context Контекст.
     *
     * @return int Величина.
     */
    private function amountOf(CharacteristicModifyGrant $grant, FormulaContext $context): int
    {
        try {
            return $this->evaluations->evaluateScalar($grant->getAmount(), $context);
        } catch (RuleInvalidException) {
            return 0;
        }
    }
}
