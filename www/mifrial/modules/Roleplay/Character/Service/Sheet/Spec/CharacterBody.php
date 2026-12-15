<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityWithBase;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyBaseSpec;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Тело персонажа: рост и база.
 *
 * Рост резолвит `CharacterHeight`; база берётся из `body_plan` и сдвигается
 * врождёнными и купленными чертами с `base_size_delta`.
 */
final class CharacterBody
{
    private readonly CharacterHeight $height;

    private readonly CharacterBodyPlan $plan;

    private readonly CharacterRaceAbilityCodes $raceCodes;

    /**
     * Собирает резолвер.
     *
     * @return void
     */
    public function __construct()
    {
        $this->height = new CharacterHeight();
        $this->plan = new CharacterBodyPlan();
        $this->raceCodes = new CharacterRaceAbilityCodes();
    }

    /**
     * Рост и база персонажа.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param string|null $raceCode Код расы.
     * @param array<string, mixed> $abilityLevels Купленные уровни.
     * @param mixed $heightChoice Сохранённый выбор роста или null.
     *
     * @return array{height: DimensionalNumber, base: BodyBaseSpec} Тело.
     *
     * @throws RuleInvalidException Если сдвиг базы делает ось неположительной.
     */
    public function resolve(
        CharacterRuleSlice $slice,
        ?string $raceCode,
        array $abilityLevels,
        mixed $heightChoice,
    ): array {
        $base = $this->plan->resolve($slice, $raceCode)['base'];

        return [
            'height' => $this->height->resolve($slice, $raceCode, $heightChoice),
            'base' => $this->shifted($base, $this->delta($slice, $raceCode, $abilityLevels)),
        ];
    }

    /**
     * Документ базы для листа.
     *
     * @param BodyBaseSpec $base База.
     *
     * @return array<string, mixed> Документ.
     */
    public static function toSheet(BodyBaseSpec $base): array
    {
        $length = $base->getLength();

        return [
            'shape' => $base->getShape(),
            'width' => self::number($base->getWidth()),
            'depth' => self::number($base->getDepth()),
            'length' => $length === null ? null : self::number($length),
            'orientation' => $base->getOrientation(),
            'angle' => $base->getAngle(),
        ];
    }

    /**
     * Габарит движения: каждая линейная ось базы на размер меньше.
     *
     * Это производная геометрия, а не отдельная зона правила: форма, оси и
     * ориентация те же, что у базы. Логика принадлежит Character; сцена не
     * выводит её из своих констант.
     *
     * @param BodyBaseSpec $base База в ипари.
     *
     * @return BodyBaseSpec Габарит движения.
     */
    public static function clearance(BodyBaseSpec $base): BodyBaseSpec
    {
        $length = $base->getLength();

        return new BodyBaseSpec(
            $base->getShape(),
            self::smaller($base->getWidth()),
            self::smaller($base->getDepth()),
            $length === null ? null : self::smaller($length),
            $base->getOrientation(),
            $base->getAngle(),
        );
    }

    /**
     * Радиус габарита движения по радиусу базы в единицах сцены.
     *
     * Сдвиг на размер — деление диаметра пополам; радиус базы уже округлён
     * вверх при переводе в единицы, поэтому половина радиуса с округлением
     * вверх совпадает с габаритом, посчитанным до перевода.
     *
     * @param int $baseRadius Радиус базы в единицах сцены.
     *
     * @return int Радиус габарита движения.
     */
    public static function clearanceRadius(int $baseRadius): int
    {
        return self::shiftRadius($baseRadius, -1);
    }

    /**
     * Сдвигает радиус на указанное число размеров.
     *
     * Отрицательный сдвиг уменьшает габарит в два раза за размер; сцена
     * переводит результат в единицы и округляет вверх, как и базу.
     *
     * @param int $radius Радиус в единицах сцены.
     * @param int $shift Сдвиг размеров.
     *
     * @return int Новый радиус, не меньше единицы.
     */
    public static function shiftRadius(int $radius, int $shift): int
    {
        $value = max(1, $radius);
        $steps = abs($shift);
        if ($steps > 30) {
            $steps = 30;
        }

        if ($shift < 0) {
            for ($index = 0; $index < $steps; $index += 1) {
                $value = max(1, intdiv($value + 1, 2));
            }

            return $value;
        }

        return max(1, $value * (2 ** $steps));
    }

    /**
     * Ось на один размер меньше.
     *
     * @param DimensionalNumber $value Размер.
     *
     * @return DimensionalNumber Уменьшенный размер.
     */
    private static function smaller(DimensionalNumber $value): DimensionalNumber
    {
        return new DimensionalNumber($value->getBase(), $value->getSize() - 1);
    }

    /**
     * База из сохранённого `sheet.body`.
     *
     * @param mixed $body Значение `sheet.body` или сама база.
     *
     * @return BodyBaseSpec|null База или null при чужой форме.
     */
    public static function fromSheet(mixed $body): ?BodyBaseSpec
    {
        if (!is_array($body)) {
            return null;
        }

        $base = isset($body['base']) && is_array($body['base']) ? $body['base'] : $body;
        $shape = $base['shape'] ?? null;
        $orientation = $base['orientation'] ?? null;
        $width = self::numberFromSheet($base['width'] ?? null);
        $depth = self::numberFromSheet($base['depth'] ?? null);
        $length = self::numberFromSheet($base['length'] ?? null);
        $angle = $base['angle'] ?? null;
        if (
            !is_string($shape)
            || !is_string($orientation)
            || $width === null
            || $depth === null
            || ($angle !== null && !is_int($angle))
        ) {
            return null;
        }

        return new BodyBaseSpec($shape, $width, $depth, $length, $orientation, $angle);
    }

    /**
     * Сумма `base_size_delta` автоматических и купленных черт.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string|null $raceCode Код расы.
     * @param array<string, mixed> $abilityLevels Купленные уровни.
     *
     * @return int Сдвиг.
     */
    private function delta(CharacterRuleSlice $slice, ?string $raceCode, array $abilityLevels): int
    {
        $codes = $this->raceCodes->getAutomaticCodes($slice, $raceCode);
        foreach ($abilityLevels as $code => $level) {
            if (is_int($level) && $level > 0) {
                $codes[] = $code;
            }
        }

        $delta = 0;
        foreach (array_unique($codes) as $code) {
            $rule = $slice->findLive($code);
            $spec = $rule?->getSpec();
            if ($rule === null || $rule->isSpecBroken() || !$spec instanceof AbilityWithBase) {
                continue;
            }

            $delta += $spec->getBase()->getBaseSizeDelta() ?? 0;
        }

        return $delta;
    }

    /**
     * Сдвигает все линейные размеры базы.
     *
     * @param BodyBaseSpec $base База.
     * @param int $delta Сдвиг размера.
     *
     * @return BodyBaseSpec База.
     *
     * @throws RuleInvalidException Если ось стала неположительной.
     */
    private function shifted(BodyBaseSpec $base, int $delta): BodyBaseSpec
    {
        if ($delta === 0) {
            return $base;
        }

        $length = $base->getLength();

        return new BodyBaseSpec(
            $base->getShape(),
            $this->shift($base->getWidth(), $delta, 'width'),
            $this->shift($base->getDepth(), $delta, 'depth'),
            $length === null ? null : $this->shift($length, $delta, 'length'),
            $base->getOrientation(),
            $base->getAngle(),
        );
    }

    /**
     * Сдвиг одной оси.
     *
     * @param DimensionalNumber $value Размер.
     * @param int $delta Сдвиг.
     * @param string $axis Ось для сообщения.
     *
     * @return DimensionalNumber Размер.
     *
     * @throws RuleInvalidException Если размер стал неположительным.
     */
    private function shift(DimensionalNumber $value, int $delta, string $axis): DimensionalNumber
    {
        $shifted = new DimensionalNumber($value->getBase(), $value->getSize() + $delta);
        if ($shifted->getBase() <= 0) {
            throw new RuleInvalidException('База тела: ось ' . $axis . ' неположительна');
        }

        return $shifted;
    }

    /**
     * Размерное число в документ.
     *
     * @param DimensionalNumber $value Число.
     *
     * @return array{base: int, size: int} Документ.
     */
    private static function number(DimensionalNumber $value): array
    {
        return ['base' => $value->getBase(), 'size' => $value->getSize()];
    }

    /**
     * Размерное число из документа.
     *
     * @param mixed $value Значение.
     *
     * @return DimensionalNumber|null Число или null.
     */
    private static function numberFromSheet(mixed $value): ?DimensionalNumber
    {
        if (!is_array($value) || !is_int($value['base'] ?? null) || !is_int($value['size'] ?? null)) {
            return null;
        }

        return new DimensionalNumber($value['base'], $value['size']);
    }
}
