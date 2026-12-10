<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\GameSpellCastPrepared;
use Mifrial\Roleplay\Game\Dto\GameStrikeSceneContext;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Mifrial\Roleplay\Scene\Service\SceneUnits;

/**
 * Взрыв магического отклонения по проверяемой сцене.
 *
 * В assisted-сцене сервер сам знает, кто попал в радиус: клиент не выбирает
 * цели и не присылает их список. Свободная сцена и её отсутствие остаются на
 * ручном пути клиента — там расстояний нет.
 */
final class GameSpellSceneBurst
{
    /**
     * Создаёт расчёт взрыва по сцене.
     *
     * @param GameStrikeSceneConditions $conditions Дистанция по сцене.
     * @param GameSpellCastDistance $distance Разбор размерной дистанции.
     * @param SceneUnits $units Перевод ипари в единицы сцены.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeSceneConditions $conditions,
        private readonly GameSpellCastDistance $distance,
        private readonly SceneUnits $units,
    ) {
    }

    /**
     * Владеет ли сцена целями взрыва.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     *
     * @return bool true, если сцена проверяемая.
     *
     * @throws GameInvalidException Если бой ссылается на чужую сцену.
     */
    public function isVerified(GameRecord $game, GameBattleRecord $battle): bool
    {
        return $this->context($game, $battle) !== null;
    }

    /**
     * Цели взрыва и его радиус в единицах сцены.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     *
     * @return array{
     *     targets: list<array{type: string, id: int, distanceIpari: int}>,
     *     radius: int
     * }|null Цели и радиус или null, если сцена не проверяемая.
     *
     * @throws GameInvalidException Если метрики цели нет.
     */
    public function resolve(GameRecord $game, GameBattleRecord $battle, GameSpellCastPrepared $prepared): ?array
    {
        $context = $this->context($game, $battle);
        $scene = $context?->getScene();
        if ($context === null || $scene === null) {
            return null;
        }

        $radius = $this->radius($prepared);
        $caster = ['type' => $prepared->casterKind, 'id' => $prepared->casterId];

        return [
            'targets' => $this->targets(
                $context,
                $caster,
                $radius,
                $battle->getTurnOrder(),
            ),
            'radius' => $this->visualRadius($context, $caster, $scene->getResolution(), $radius),
        ];
    }

    /**
     * Радиус взрыва в единицах сцены, если у сцены есть разрешение.
     *
     * Нужен и ручному пути: в свободной сцене цели выбирает клиент, но волна
     * всё равно должна совпасть с радиусом взрыва.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     *
     * @return int|null Радиус или null, если сцены нет.
     */
    public function radiusUnits(GameRecord $game, GameBattleRecord $battle, GameSpellCastPrepared $prepared): ?int
    {
        $context = $this->conditions->prepare($game->getId(), $battle->getId());
        $scene = $context->getScene();
        if ($scene === null) {
            return null;
        }

        return $this->visualRadius(
            $context,
            ['type' => $prepared->casterKind, 'id' => $prepared->casterId],
            $scene->getResolution(),
            $this->radius($prepared),
        );
    }

    /**
     * Радиус волны в единицах сцены.
     *
     * Дистанция в правилах — целые ипари: цель с краевой дистанцией 3.9
     * считается целью на 3 и попадает под взрыв. Поэтому волна рисуется на
     * один ипари дальше мощи, иначе она обрывается, не дойдя до целей на
     * дробной части. Плюс радиус фигуры кастера: расстояние считается от
     * края токена, а волна расходится из его центра.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{type: string, id: int} $caster Кастер.
     * @param int $resolution Разрешение сцены.
     * @param DimensionalNumber $radius Радиус в ипари.
     *
     * @return int Радиус в единицах сцены.
     */
    private function visualRadius(
        GameStrikeSceneContext $context,
        array $caster,
        int $resolution,
        DimensionalNumber $radius,
    ): int {
        return $this->units->fromIpari($radius, $resolution)
            + $this->casterRadius($context, $caster)
            + $this->units->fromIpari(new DimensionalNumber(1, 0), $resolution);
    }

    /**
     * Радиус фигуры кастера в единицах сцены.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{type: string, id: int} $caster Кастер.
     *
     * @return int Радиус или 0, если фигуры на сцене нет.
     */
    private function casterRadius(GameStrikeSceneContext $context, array $caster): int
    {
        foreach ($context->getPieces() as $piece) {
            if ($piece->getActorKind() === $caster['type'] && $piece->getActorId() === $caster['id']) {
                return max(0, $piece->getRadius());
            }
        }

        return 0;
    }

    /**
     * Цели в радиусе взрыва: бойцы на сцене плюс кастер.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{type: string, id: int} $caster Кастер.
     * @param DimensionalNumber $radius Радиус в ипари.
     * @param array<int, array<string, mixed>>|null $turnOrder Состав боя.
     *
     * @return list<array{type: string, id: int, distanceIpari: int}> Цели.
     *
     * @throws GameInvalidException Если метрики цели нет.
     */
    public function targets(
        GameStrikeSceneContext $context,
        array $caster,
        DimensionalNumber $radius,
        ?array $turnOrder,
    ): array {
        $limit = $radius->toInteger();
        $targets = [];
        $seen = [];
        foreach ($turnOrder ?? [] as $entry) {
            $side = $this->side($entry);
            if ($side === null) {
                continue;
            }

            $key = $side['type'] . ':' . $side['id'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $distanceIpari = $this->distanceIpari($context, $caster, $side);
            if ($distanceIpari === null || $distanceIpari > $limit) {
                continue;
            }

            $targets[] = ['type' => $side['type'], 'id' => $side['id'], 'distanceIpari' => $distanceIpari];
        }

        $casterKey = $caster['type'] . ':' . $caster['id'];
        if (!isset($seen[$casterKey])) {
            $targets[] = ['type' => $caster['type'], 'id' => $caster['id'], 'distanceIpari' => 0];
        }

        usort(
            $targets,
            static fn (array $left, array $right): int => [$left['distanceIpari'], $left['type'], $left['id']]
                <=> [$right['distanceIpari'], $right['type'], $right['id']],
        );

        return $targets;
    }

    /**
     * Дистанция цели от кастера в ипари.
     *
     * @param GameStrikeSceneContext $context Контекст сцены.
     * @param array{type: string, id: int} $caster Кастер.
     * @param array{type: string, id: int} $side Цель.
     *
     * @return int|null Ипари или null, если фигуры нет на сцене.
     *
     * @throws GameInvalidException Если метрики цели нет.
     */
    private function distanceIpari(GameStrikeSceneContext $context, array $caster, array $side): ?int
    {
        if ($side === $caster) {
            return 0;
        }

        $resolution = $this->conditions->resolve($context, $caster, $side);
        if ($resolution['distance'] === null) {
            return null;
        }

        return $this->distance->document($resolution['distance'])->toInteger();
    }

    /**
     * Радиус взрыва: используемая мощь в ипари.
     *
     * @param GameSpellCastPrepared $prepared Подготовка каста.
     *
     * @return DimensionalNumber Радиус.
     */
    private function radius(GameSpellCastPrepared $prepared): DimensionalNumber
    {
        return new DimensionalNumber($prepared->usedPower->getBase(), $prepared->usedPower->getSize());
    }

    /**
     * Контекст проверяемой сцены или null, если взрыв не проверяется.
     *
     * @param GameRecord $game Игра.
     * @param GameBattleRecord $battle Бой.
     *
     * @return GameStrikeSceneContext|null Контекст или null.
     *
     * @throws GameInvalidException Если бой ссылается на чужую сцену.
     */
    private function context(GameRecord $game, GameBattleRecord $battle): ?GameStrikeSceneContext
    {
        $context = $this->conditions->prepare($game->getId(), $battle->getId());
        $scene = $context->getScene();
        if ($scene === null) {
            if ($context->getReason() === 'no_scene') {
                return null;
            }

            throw new GameInvalidException('Game spell burst is unavailable: ' . $context->getReason());
        }

        if ($scene->getBattlegroundPolicy() !== GameScenePolicy::ASSISTED) {
            return null;
        }

        if ($context->getReason() !== null) {
            throw new GameInvalidException('Game spell burst is unavailable: ' . $context->getReason());
        }

        return $context;
    }

    /**
     * Сторона боя из массива.
     *
     * @param mixed $value Значение.
     *
     * @return array{type: string, id: int}|null Сторона или null.
     */
    private function side(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $type = $value['type'] ?? null;
        $id = $value['id'] ?? null;
        if (($type !== 'character' && $type !== 'npc') || !is_int($id) || $id < 1) {
            return null;
        }

        return ['type' => $type, 'id' => $id];
    }
}
