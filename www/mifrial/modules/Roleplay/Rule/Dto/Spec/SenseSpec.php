<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Spec чувства.
 */
final class SenseSpec implements RuleSpec
{
    /**
     * Создаёт значение.
     *
     * @param string $status Статус.
     * @param DimensionalNumber $radius Радиус.
     * @param bool $autoAdd Добавлять автоматически.
     * @param array<int, string> $reveals Что раскрывает чувство.
     * @param string $coverageShape Форма области: circle или sector.
     * @param int $coverageAngle Угол сектора в градусах.
     *
     * @return void
     */
    public function __construct(
        private readonly string $status,
        private readonly DimensionalNumber $radius,
        private readonly bool $autoAdd,
        private readonly array $reveals = [],
        private readonly string $coverageShape = 'circle',
        private readonly int $coverageAngle = 360,
    ) {
    }

    /**
     * Тип правила.
     *
     * @return string Код.
     */
    public function getRuleType(): string
    {
        return 'sense';
    }

    /**
     * Статус.
     *
     * @return string Значение.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Радиус.
     *
     * @return DimensionalNumber Значение.
     */
    public function getRadius(): DimensionalNumber
    {
        return $this->radius;
    }

    /**
     * Чувство есть у каждого персонажа с бонусом 0, пока грант его не изменит.
     *
     * @return bool Значение.
     */
    public function isAutoAdd(): bool
    {
        return $this->autoAdd;
    }

    /**
     * Что раскрывает чувство: terrain, creatures, objects.
     *
     * @return array<int, string> Список.
     */
    public function getReveals(): array
    {
        return $this->reveals;
    }

    /**
     * Форма области чувства.
     *
     * @return string circle или sector.
     */
    public function getCoverageShape(): string
    {
        return $this->coverageShape;
    }

    /**
     * Угол сектора в градусах.
     *
     * @return int Градусы.
     */
    public function getCoverageAngle(): int
    {
        return $this->coverageAngle;
    }
}
