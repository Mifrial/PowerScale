<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies -- поля дескриптора, не порты DI.

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Что изменилось в сцене одной командой.
 *
 * Дескриптор уходит в SSE: клиент догружает только перечисленные фигуры,
 * геометрию, фазу или состав. Метаданные видимости не входят в публичную
 * часть — по ним `GameDelivery` фильтрует скрытые фигуры для получателя.
 */
final class GameSceneChange
{
    /**
     * Создаёт изменение.
     *
     * @param int $sceneId Сцена.
     * @param int $geometryVersion Версия геометрии после записи.
     * @param int $stateVersion Версия состояния после записи.
     * @param string $phase Фаза после записи.
     * @param array<int, int> $pieces Изменённые или добавленные фигуры.
     * @param array<int, int> $removed Снятые фигуры.
     * @param array<int, array<string, mixed>> $visibility Метаданные видимости по id.
     * @param bool $geometry Геометрия изменилась.
     * @param bool $phaseChanged Фаза изменилась.
     * @param bool $roster Состав изменился.
     * @param bool $current Текущая сцена изменилась.
     * @param bool $policy Политика сцены изменилась.
     * @param bool $fog Туман изменился.
     * @param bool $fogEnabled Туман включён на сцене.
     *
     * @return void
     */
    private function __construct(
        private readonly int $sceneId,
        private readonly int $geometryVersion,
        private readonly int $stateVersion,
        private readonly string $phase,
        private readonly array $pieces,
        private readonly array $removed,
        private readonly array $visibility,
        private readonly bool $geometry,
        private readonly bool $phaseChanged,
        private readonly bool $roster,
        private readonly bool $current,
        private readonly bool $policy,
        private readonly bool $fog,
        private readonly bool $fogEnabled,
    ) {
    }

    /**
     * Собирает изменение по строкам фигур.
     *
     * @param GameSceneRecord $scene Сцена после записи.
     * @param array<int, GamePieceRecord> $pieces Добавленные или изменённые фигуры.
     * @param array<int, GamePieceRecord> $removed Снятые фигуры.
     * @param array<int, int> $ownerUserIds Id строки персонажа → владелец.
     * @param bool $geometry Геометрия изменилась.
     * @param bool $phaseChanged Фаза изменилась.
     * @param bool $roster Состав изменился.
     * @param bool $current Текущая сцена изменилась.
     * @param bool $policy Политика сцены изменилась.
     * @param bool $fog Туман изменился.
     *
     * @return self Изменение.
     */
    public static function create(
        GameSceneRecord $scene,
        array $pieces = [],
        array $removed = [],
        array $ownerUserIds = [],
        bool $geometry = false,
        bool $phaseChanged = false,
        bool $roster = false,
        bool $current = false,
        bool $policy = false,
        bool $fog = false,
    ): self {
        [$ids, $removedIds, $visibility] = self::collect($pieces, $removed, $ownerUserIds);

        return new self(
            $scene->getId(),
            $scene->getGeometryVersion(),
            $scene->getStateVersion(),
            $scene->getStatus(),
            $ids,
            $removedIds,
            $visibility,
            $geometry,
            $phaseChanged,
            $roster,
            $current,
            $policy,
            $fog,
            $scene->isFogEnabled(),
        );
    }

    /**
     * Публичный дескриптор без метаданных видимости.
     *
     * @return array<string, mixed> Дескриптор.
     */
    public function descriptor(): array
    {
        return [
            'sceneId' => $this->sceneId,
            'geometryVersion' => $this->geometryVersion,
            'stateVersion' => $this->stateVersion,
            'phase' => $this->phase,
            'changed' => [
                'pieces' => $this->pieces,
                'removed' => $this->removed,
                'geometry' => $this->geometry,
                'phase' => $this->phaseChanged,
                'roster' => $this->roster,
                'current' => $this->current,
                'policy' => $this->policy,
                'fog' => $this->fog,
            ],
        ];
    }

    /**
     * Дескриптор с метаданными видимости для outbox.
     *
     * @return array<string, mixed> Дескриптор.
     */
    public function delivery(): array
    {
        return $this->descriptor() + ['visibility' => $this->visibility, 'fogEnabled' => $this->fogEnabled];
    }

    /**
     * Собирает id и метаданные видимости.
     *
     * @param array<int, GamePieceRecord> $pieces Добавленные или изменённые.
     * @param array<int, GamePieceRecord> $removed Снятые.
     * @param array<int, int> $ownerUserIds Id строки персонажа → владелец.
     *
     * @return array{0: array<int, int>, 1: array<int, int>, 2: array<int, array<string, mixed>>} Части.
     */
    private static function collect(array $pieces, array $removed, array $ownerUserIds): array
    {
        $ids = [];
        $removedIds = [];
        $visibility = [];
        foreach ($pieces as $piece) {
            $ids[$piece->getId()] = true;
            $visibility[$piece->getId()] = self::meta($piece, $ownerUserIds);
        }

        foreach ($removed as $piece) {
            $removedIds[$piece->getId()] = true;
            $visibility[$piece->getId()] = self::meta($piece, $ownerUserIds);
        }

        return [array_keys($ids), array_keys($removedIds), $visibility];
    }

    /**
     * Метаданные одной фигуры.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param array<int, int> $ownerUserIds Id строки персонажа → владелец.
     *
     * @return array<string, mixed> Метаданные.
     */
    private static function meta(GamePieceRecord $piece, array $ownerUserIds): array
    {
        $actorKind = $piece->getActorKind();
        $actorId = $piece->getActorId();

        return [
            'hidden' => $piece->isHidden(),
            'actorKind' => $actorKind,
            'actorId' => $actorId,
            'controlMode' => $piece->getControlMode(),
            'controlUserIds' => $piece->getControlUserIds(),
            'ownerUserId' => $actorKind === 'character' && $actorId !== null
                ? ($ownerUserIds[$actorId] ?? null)
                : null,
        ];
    }
}
