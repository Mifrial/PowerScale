<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\CurrentSpeed;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;

/**
 * Карта скоростей боя: чтение и запись без CAS, как карта долга.
 */
final class GameMovementState
{
    /**
     * Создаёт состояние.
     *
     * @param GameBattleRepository $battles Строки боя.
     *
     * @return void
     */
    public function __construct(private readonly GameBattleRepository $battles)
    {
    }

    /**
     * Записывает скорость актора по оси.
     *
     * @param int $battleId Бой.
     * @param string $actorKey Ключ актора `type:id`.
     * @param CurrentSpeed $speed Скорость.
     * @param string $axis Ось.
     *
     * @return void
     */
    public function record(int $battleId, string $actorKey, CurrentSpeed $speed, string $axis = 'horizontal'): void
    {
        $battle = $this->battles->find($battleId);
        if ($battle === null) {
            return;
        }

        $map = $battle->getRawCurrentSpeed();
        $map[$actorKey][$axis] = $speed->toRaw();
        $this->battles->replaceCurrentSpeed($battleId, $map);
    }

    /**
     * Обнуляет скорость актора после действия без движения.
     *
     * @param int $battleId Бой.
     * @param string $actorKey Ключ актора.
     *
     * @return void
     */
    public function recordZero(int $battleId, string $actorKey): void
    {
        $battle = $this->battles->find($battleId);
        if ($battle === null) {
            return;
        }

        $map = $battle->getRawCurrentSpeed();
        $map[$actorKey] = [];
        $this->battles->replaceCurrentSpeed($battleId, $map);
    }

    /**
     * Снимает скорость актора, например при ручном переносе.
     *
     * @param int $battleId Бой.
     * @param string $actorKey Ключ актора.
     *
     * @return void
     */
    public function clearActor(int $battleId, string $actorKey): void
    {
        $battle = $this->battles->find($battleId);
        if ($battle === null) {
            return;
        }

        $map = $battle->getRawCurrentSpeed();
        unset($map[$actorKey]);
        $this->battles->replaceCurrentSpeed($battleId, $map);
    }

    /**
     * Производная скорость актора.
     *
     * @param int $battleId Бой.
     * @param string $actorKey Ключ актора.
     *
     * @return array<string, array{direction: string|null, stepsPerActionPoint: int}>|null Карта осей или null.
     */
    public function get(int $battleId, string $actorKey): ?array
    {
        $battle = $this->battles->find($battleId);
        if ($battle === null) {
            return null;
        }

        return $battle->getCurrentSpeed()[$actorKey] ?? null;
    }
}
