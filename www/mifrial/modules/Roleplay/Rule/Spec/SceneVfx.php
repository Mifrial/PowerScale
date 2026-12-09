<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SceneVfxCue;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Чтение визуальных эффектов способности.
 *
 * Список необязателен: нет ключа — способность ничего не рисует. Форма строки
 * закрыта, потому что рендерер читает только эти поля.
 */
final class SceneVfx
{
    /**
     * Список эффектов из документа спеки.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, SceneVfxCue> Эффекты.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function list(array $document): array
    {
        $rows = SpecShape::list($document, 'vfx');
        $effects = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new RuleSpecShapeException('vfx');
            }

            $effects[] = new SceneVfxCue(
                self::required($row, 'effect_id'),
                self::choice($row, 'on', ['cast', 'hit', 'burst']),
                self::choice($row, 'anchor', ['target', 'targets', 'caster', 'area']),
                self::optionalNumber($row, 'scale'),
                self::optionalNumber($row, 'delay'),
            );
        }

        return $effects;
    }

    /**
     * Непустая строка: пустой идентификатор эффекта бессмыслен.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $key Ключ.
     *
     * @return string Значение.
     *
     * @throws RuleSpecShapeException Если строка пустая.
     */
    private static function required(array $row, string $key): string
    {
        $value = SpecShape::string($row, $key);
        if ($value === '') {
            throw new RuleSpecShapeException('vfx.' . $key);
        }

        return $value;
    }

    /**
     * Значение из закрытого списка.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $key Ключ.
     * @param array<int, string> $allowed Допустимые значения.
     *
     * @return string Значение.
     *
     * @throws RuleSpecShapeException Если значение вне списка.
     */
    private static function choice(array $row, string $key, array $allowed): string
    {
        $value = SpecShape::string($row, $key);
        if (!in_array($value, $allowed, true)) {
            throw new RuleSpecShapeException('vfx.' . $key);
        }

        return $value;
    }

    /**
     * Необязательное число.
     *
     * @param array<string|int, mixed> $row Строка.
     * @param string $key Ключ.
     *
     * @return float|null Число или null, если ключа нет.
     *
     * @throws RuleSpecShapeException Если значение не число.
     */
    private static function optionalNumber(array $row, string $key): ?float
    {
        if (!SpecShape::defined($row, $key)) {
            return null;
        }

        return (float) SpecShape::number($row, $key);
    }
}
