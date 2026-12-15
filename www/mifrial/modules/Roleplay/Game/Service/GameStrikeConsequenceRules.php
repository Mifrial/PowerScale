<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterFormulaContexts;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDamageScopes;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterMaimThresholds;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Mechanic\Interface\IBluntUnconscious;
use Mifrial\Roleplay\Mechanic\Interface\IDamageAsWounds;
use Mifrial\Roleplay\Mechanic\Interface\IInjuryExtraDice;
use Mifrial\Roleplay\Mechanic\Interface\IMechanicHandler;
use Mifrial\Roleplay\Rule\Dto\Spec\MaimThresholds;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Чистые расчёты урона, раны и увечья.
 */
final class GameStrikeConsequenceRules
{
    /**
     * Создаёт расчёты последствий.
     *
     * @param ICharacterFormulaContexts $contexts Лист.
     * @param GameStrikeConsequenceStates $states Состояния.
     * @param CharacterMaimThresholds $thresholds Пороги увечья с грантами листа.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterFormulaContexts $contexts,
        private readonly GameStrikeConsequenceStates $states,
        private readonly CharacterMaimThresholds $thresholds,
    ) {
    }

    /**
     * Код раны, если среди хуков есть превращение урона в раны.
     *
     * @param list<array{handler: IMechanicHandler, payload: array<string, mixed>}> $hooks Хуки.
     *
     * @return string|null Код раны или null.
     */
    public function cutting(array $hooks): ?string
    {
        foreach ($hooks as $hook) {
            if ($hook['handler'] instanceof IDamageAsWounds) {
                return $this->states->code($hook['payload']);
            }
        }

        return null;
    }

    /**
     * Проверяет нокаут от тупого урона по порогу РУ и стойкости.
     *
     * @param list<array{handler: IMechanicHandler, payload: array<string, mixed>}> $hooks Хуки.
     * @param int $success РУ.
     * @param DimensionalNumber $injury Повреждение.
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param DimensionalNumber|null $endurance Стойкость.
     *
     * @return bool Признак нокаута.
     */
    public function blunt(
        array $hooks,
        int $success,
        DimensionalNumber $injury,
        CharacterRuleSlice $slice,
        array $sheet,
        ?DimensionalNumber $endurance = null,
    ): bool {
        foreach ($hooks as $hook) {
            if (!$hook['handler'] instanceof IBluntUnconscious) {
                continue;
            }

            $threshold = $hook['payload']['successAtLeast'] ?? 6;
            if (!is_int($threshold)) {
                $threshold = 6;
            }

            $endurance ??= $this->endurance($slice, $sheet);

            // Канон: нужны оба условия — порог РУ и урон не ниже стойкости.
            return $success >= $threshold && $injury->compare($endurance) >= 0;
        }

        return false;
    }

    /**
     * Сила раны как частное урона и стойкости.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param DimensionalNumber $injury Повреждение.
     * @param DimensionalNumber|null $endurance Стойкость или null.
     * @param string|null $damageTypeCode Тип урона или null.
     *
     * @return int Сила раны.
     *
     * @throws GameInvalidException Если деление размерностей невозможно.
     */
    public function woundStrength(
        CharacterRuleSlice $slice,
        array $sheet,
        DimensionalNumber $injury,
        ?DimensionalNumber $endurance = null,
        ?string $damageTypeCode = null,
    ): int {
        $endurance ??= $this->endurance($slice, $sheet, $damageTypeCode);
        $unit = new DimensionalNumber($endurance->getBase(), $endurance->getSize() - 2);
        try {
            return $injury->divide($unit)->getQuotient();
        } catch (RuleInvalidException $exception) {
            throw new GameInvalidException('Game strike wound is invalid', $exception);
        }
    }

    /**
     * Добавка ⌊РУ / 2⌋, если на типе есть маркер колющего увечья.
     *
     * @param list<array{handler: IMechanicHandler, payload: array<string, mixed>}> $hooks Хуки.
     * @param int $success РУ атаки.
     *
     * @return int Добавка к сложности.
     */
    public function getInjuryExtra(array $hooks, int $success): int
    {
        foreach ($hooks as $hook) {
            if ($hook['handler'] instanceof IInjuryExtraDice) {
                return intdiv(max(0, $success), 2);
            }
        }

        return 0;
    }

    /**
     * Срок увечья по силе. Та же карта, что у проверки увечья на фронте.
     *
     * Постоянное увечье срока не имеет: срок не бросается и в sidecar не пишется.
     *
     * @param int $strength Сила увечья.
     * @param array{permanent?: bool, lethal?: bool, disfiguring?: bool} $flags Флаги исхода.
     *
     * @return array{permanent: bool, lethal: bool, disfiguring: bool, healTotal?: int, healUnit?: string} Sidecar.
     */
    public function maimSidecar(int $strength, array $flags = []): array
    {
        $permanent = ($flags['permanent'] ?? false) === true;
        $result = [
            'permanent' => $permanent,
            'lethal' => ($flags['lethal'] ?? false) === true,
            'disfiguring' => ($flags['disfiguring'] ?? false) === true,
        ];
        if ($permanent) {
            return $result;
        }

        $spec = match (true) {
            $strength <= 1 => [1, 6, 'days'],
            $strength === 2 => [2, 6, 'days'],
            $strength === 3 => [4, 6, 'days'],
            $strength === 4 => [1, 6, 'decades'],
            $strength === 5 => [1, 5, 'months'],
            default => [1, 6, 'years'],
        };
        $total = 0;
        for ($i = 0; $i < $spec[0]; $i++) {
            $total += random_int(1, $spec[1]);
        }

        return ['healTotal' => $total, 'healUnit' => $spec[2], ...$result];
    }

    /**
     * Сила увечья: провал проверки, ограниченный её сложностью.
     *
     * `Y = min(F, C)`. Сложность и провал должны быть в одном масштабе:
     * боевое увечье считается с `check_difficulty_size: -1`, тик крови — в
     * размере `0`.
     *
     * @param int $failure Провал проверки, `F >= 0`.
     * @param int $difficulty Сложность проверки `C`.
     *
     * @return int Сила увечья.
     */
    public function maimStrength(int $failure, int $difficulty): int
    {
        return min(max(0, $failure), max(0, $difficulty));
    }

    /**
     * Исход увечья: сила, флаги и sidecar срока.
     *
     * Размеры `rating` и `difficulty` вызывающий держит в одном масштабе.
     * Для тика крови `C = 64`, поэтому `Y` будет 56–64, а не «≈56» из
     * концепта: `maimStrength()` не пересчитывает размерности.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param string $maimCode Код состояния увечья.
     * @param array<string, mixed> $roll Бросок проверки увечья.
     * @param int $difficulty Сложность проверки `C`.
     *
     * @return array{
     *     strength: int,
     *     flags: array{permanent: bool, lethal: bool, disfiguring: bool},
     *     sidecar: array<string, mixed>
     * }
     *
     * @throws GameInvalidException Если спека увечья битая.
     */
    public function maimOutcome(
        CharacterRuleSlice $slice,
        array $sheet,
        string $maimCode,
        array $roll,
        int $difficulty,
    ): array {
        $rating = is_int($roll['rating'] ?? null) ? $roll['rating'] : 0;
        $failure = $rating < 0 ? -$rating : 0;
        $strength = $this->maimStrength($failure, $difficulty);
        $thresholds = $this->thresholds->resolve(
            $slice,
            $sheet,
            $this->states->spec($slice, $maimCode)->getMaimThresholds(),
        );
        $flags = $strength > 0
            ? $this->maimFlags($roll, $thresholds, $failure)
            : ['permanent' => false, 'lethal' => false, 'disfiguring' => false];

        return [
            'strength' => $strength,
            'flags' => $flags,
            'sidecar' => $this->maimSidecar($strength, $flags),
        ];
    }

    /**
     * Флаги исхода увечья по граням броска и величине провала.
     *
     * Грани берутся после сброса преимуществ; при их отсутствии — сырые.
     * Если у карточки задан `lethal_failure`, смертельность считается по
     * провалу `F`; иначе работает старое правило по шестёркам.
     *
     * @param array<string, mixed> $roll Бросок проверки.
     * @param MaimThresholds $thresholds Эффективные пороги.
     * @param int $failure Величина провала `F`.
     *
     * @return array{permanent: bool, lethal: bool, disfiguring: bool} Флаги.
     */
    public function maimFlags(array $roll, MaimThresholds $thresholds, int $failure = 0): array
    {
        $faces = is_array($roll['adjustedRolls'] ?? null) ? $roll['adjustedRolls'] : [];
        if ($faces === []) {
            $faces = is_array($roll['faces'] ?? null) ? $roll['faces'] : [];
        }

        $fours = 0;
        $fives = 0;
        $sixes = 0;
        foreach ($faces as $face) {
            if ($face === 4) {
                $fours++;
            } elseif ($face === 5) {
                $fives++;
            } elseif ($face === 6) {
                $sixes++;
            }
        }

        return [
            'permanent' => $sixes >= $thresholds->getPermanentSixes()
                && $fives >= $thresholds->getPermanentFives(),
            'lethal' => $thresholds->getLethalFailure() !== null
                ? $failure >= $thresholds->getLethalFailure()
                : $sixes >= $thresholds->getLethalSixes(),
            'disfiguring' => $sixes >= $thresholds->getDisfiguringSixes()
                && $fours >= $thresholds->getDisfiguringFours(),
        ];
    }

    /**
     * Стойкость персонажа из его листа.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param string|null $damageTypeCode Тип урона или null.
     *
     * @return DimensionalNumber Стойкость.
     *
     * @throws GameInvalidException Если характеристика стойкости не найдена.
     */
    private function endurance(
        CharacterRuleSlice $slice,
        array $sheet,
        ?string $damageTypeCode = null,
    ): DimensionalNumber {
        $code = GameStrikeCharacteristicCodes::enduranceCode($slice);
        try {
            $value = $this->contexts->build($sheet)->findCharacteristic($code);
        } catch (CharacterInvalidException $exception) {
            throw new GameInvalidException('Game strike endurance is invalid', $exception);
        }

        if (!$value instanceof DimensionalNumber) {
            throw new GameInvalidException('Game strike endurance is invalid');
        }

        if (!$value instanceof CharacteristicNumber || $damageTypeCode === null) {
            return $value;
        }

        $delta = CharacterDamageScopes::delta($slice, $sheet, $code, $damageTypeCode);

        return $delta === 0 ? $value : $value->modify($delta);
    }
}
