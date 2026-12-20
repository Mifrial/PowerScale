<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Сервис набора карт связывает доступ, репозиторий, порт карт и журнал.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Roleplay\Game\Dto\GameMapRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameMapRepository;
use Mifrial\Roleplay\Map\Exception\MapNotFoundException;
use Mifrial\Roleplay\Map\Interface\Service\IMapSharedViews;

/**
 * Набор карт игры: чтение, добавление, видимость и текущая карта.
 */
final class GameMapService
{
    /**
     * Создаёт сервис.
     *
     * @param GameMapAccess $access Права набора.
     * @param GameMapRepository $maps Строки набора.
     * @param IMapSharedViews $mapViews Чтение карт.
     * @param ITransactionRunner $transactionRunner Единица работы.
     * @param GameMapMutator $mutator Журнал изменений.
     *
     * @return void
     */
    public function __construct(
        private readonly GameMapAccess $access,
        private readonly GameMapRepository $maps,
        private readonly IMapSharedViews $mapViews,
        private readonly ITransactionRunner $transactionRunner,
        private readonly GameMapMutator $mutator,
    ) {
    }

    /**
     * Видимые актору строки набора.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     *
     * @return array{rows: array<int, GameMapRecord>, canManage: bool} Строки и права.
     */
    public function rows(RequestActor $actor, int $gameId): array
    {
        $game = $this->access->requireGameForView($actor, $gameId);
        $canManage = $this->access->isMaster($actor, $game);
        $rows = [];
        foreach ($this->maps->findByGame($gameId) as $record) {
            if (!$canManage && $record->getVisibility() !== 'all') {
                continue;
            }

            $rows[] = $record;
        }

        return ['rows' => $rows, 'canManage' => $canManage];
    }

    /**
     * Снимок карты набора для просмотра.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     * @param int $mapRowId Строка набора.
     * @param int|null $variantId Вариант-эпоха или null.
     *
     * @return array{row: GameMapRecord, map: array<string, mixed>} Строка и снимок.
     *
     * @throws GameNotFoundException Если строки или карты нет.
     * @throws GameInvalidException Если вариант чужой.
     */
    public function snapshot(RequestActor $actor, int $gameId, int $mapRowId, ?int $variantId): array
    {
        $game = $this->access->requireGameForView($actor, $gameId);
        $row = $this->access->requireRowForView($actor, $game, $mapRowId);
        try {
            $map = $this->mapViews->load($row->getMapId(), $this->visibleMapIds($actor, $gameId));
        } catch (MapNotFoundException $exception) {
            throw new GameNotFoundException('Game map source was not found', $exception);
        }

        if ($variantId !== null && !$this->hasVariant($map, $variantId)) {
            throw new GameInvalidException('Game map variant is invalid');
        }

        return ['row' => $row, 'map' => $map];
    }

    /**
     * Добавляет карту владельца игры в набор.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     * @param int $mapId Авторская карта.
     *
     * @return void
     *
     * @throws GameInvalidException Если карта чужая, недоступна или уже добавлена.
     */
    public function add(RequestActor $actor, int $gameId, int $mapId): void
    {
        $game = $this->access->requireGameForWrite($actor, $gameId);
        $summary = $this->mapViews->summaries([$mapId])[$mapId] ?? null;
        if ($summary === null || (int) ($summary['ownerId'] ?? 0) !== $game->getOwnerId()) {
            throw new GameInvalidException('Game map must belong to the game owner');
        }

        if (!$this->mapViews->canView($actor, $mapId)) {
            throw new GameInvalidException('Game map is not available');
        }

        $rows = $this->maps->findByGame($gameId);
        $sortOrder = 0;
        $hasCurrent = false;
        foreach ($rows as $record) {
            if ($record->getMapId() === $mapId) {
                throw new GameInvalidException('Game map is already added');
            }

            $sortOrder = max($sortOrder, $record->getSortOrder() + 1);
            $hasCurrent = $hasCurrent || $record->isCurrent();
        }

        $mapRowId = $this->maps->add($gameId, $mapId, 'all', !$hasCurrent, $sortOrder);
        $this->mutator->announce($gameId, ['action' => 'add', 'worldMapId' => $mapRowId, 'mapId' => $mapId]);
    }

    /**
     * Убирает строку из набора.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     * @param int $mapRowId Строка набора.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     */
    public function remove(RequestActor $actor, int $gameId, int $mapRowId): void
    {
        $this->access->requireGameForWrite($actor, $gameId);
        $row = $this->maps->getById($gameId, $mapRowId);
        $this->transactionRunner->run(function () use ($gameId, $row): void {
            $wasCurrent = $row->isCurrent();
            $this->maps->remove($row->getId());
            if (!$wasCurrent) {
                return;
            }

            $next = $this->maps->findFirstVisible($gameId);
            if ($next !== null) {
                $this->maps->update($next->getId(), ['is_current' => true]);
            }
        });
        $this->mutator->announce($gameId, ['action' => 'remove', 'worldMapId' => $mapRowId]);
    }

    /**
     * Меняет видимость или текущесть строки.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     * @param int $mapRowId Строка набора.
     * @param string|null $visibility Новая видимость или null — не менять.
     * @param bool|null $isCurrent Новая текущесть или null — не менять.
     *
     * @return void
     *
     * @throws GameInvalidException Если видимость недопустима или текущая скрыта.
     * @throws GameNotFoundException Если строки нет.
     */
    public function update(
        RequestActor $actor,
        int $gameId,
        int $mapRowId,
        ?string $visibility,
        ?bool $isCurrent,
    ): void {
        $this->access->requireGameForWrite($actor, $gameId);
        $row = $this->maps->getById($gameId, $mapRowId);
        if ($visibility !== null && !in_array($visibility, ['all', 'gm'], true)) {
            throw new GameInvalidException('Game map visibility is invalid');
        }

        $nextVisibility = $visibility ?? $row->getVisibility();
        $nextCurrent = $isCurrent ?? $row->isCurrent();
        if ($nextCurrent && $nextVisibility !== 'all') {
            throw new GameInvalidException('Game map must be open to players to be current');
        }

        $this->transactionRunner->run(function () use ($mapRowId, $row, $visibility, $isCurrent, $nextCurrent): void {
            if ($nextCurrent) {
                $this->maps->clearCurrent($row->getGameId());
            }

            $fields = [];
            if ($visibility !== null) {
                $fields['visibility'] = $visibility;
            }

            if ($isCurrent !== null) {
                $fields['is_current'] = $isCurrent;
            }

            if ($fields !== []) {
                $this->maps->update($mapRowId, $fields);
            }
        });
        $this->mutator->announce($gameId, [
            'action' => 'update',
            'worldMapId' => $mapRowId,
            'visibility' => $nextVisibility,
            'isCurrent' => $nextCurrent,
        ]);
    }

    /**
     * Id карт набора, доступных актору для переходов по ссылкам.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     *
     * @return array<int, int> Id карт.
     */
    private function visibleMapIds(RequestActor $actor, int $gameId): array
    {
        $ids = [];
        foreach ($this->rows($actor, $gameId)['rows'] as $record) {
            $ids[] = $record->getMapId();
        }

        return $ids;
    }

    /**
     * Есть ли у снимка такой вариант.
     *
     * @param array<string, mixed> $map Снимок карты.
     * @param int $variantId Вариант.
     *
     * @return bool Флаг.
     */
    private function hasVariant(array $map, int $variantId): bool
    {
        $variants = $map['variants'] ?? [];
        if (!is_array($variants)) {
            return false;
        }

        foreach ($variants as $variant) {
            if (is_array($variant) && (int) ($variant['id'] ?? 0) === $variantId) {
                return true;
            }
        }

        return false;
    }
}
