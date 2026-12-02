<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Результат одного шага движения или поворота.
 */
final class GameMovementResolution
{
    /**
     * Создаёт результат.
     *
     * @param string $status Completed или interrupted.
     * @param DimensionalNumber $traversedDistance Пройденная дистанция.
     * @param array<string, mixed> $piece Фигура после записи.
     * @param CurrentSpeed $currentSpeed Скорость актора.
     * @param int|null $availableActionPoints Остаток ОД, если известен.
     *
     * @return void
     */
    public function __construct(
        private readonly string $status,
        private readonly DimensionalNumber $traversedDistance,
        private readonly array $piece,
        private readonly CurrentSpeed $currentSpeed,
        private readonly ?int $availableActionPoints,
    ) {
    }

    /**
     * JSON результата.
     *
     * @return array<string, mixed> Поля.
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'traversedDistance' => [
                'base' => $this->traversedDistance->getBase(),
                'size' => $this->traversedDistance->getSize(),
            ],
            'piece' => $this->piece,
            'currentSpeed' => $this->currentSpeed->toDerived(),
            'availableActionPoints' => $this->availableActionPoints,
        ];
    }
}
