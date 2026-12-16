<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies -- репозитории полей, элементов и вложений одной геометрии.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneEnclosureRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneEnclosureRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneFogRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Service\SceneSaveRows;

/**
 * Запись геометрии игровой сцены из нормализованного снимка редактора.
 *
 * Повторяет правила `LocationDocumentStore`: отрицательный id — новая строка,
 * положительный обязан существовать, пропавшие строки удаляются.
 */
final class GameSceneWriter
{
    /**
     * Создаёт писатель.
     *
     * @param GameSceneAccess $access Права игры.
     * @param GameSceneRepository $scenes Сцены.
     * @param GameSceneBoardRepository $boards Поля.
     * @param GameSceneElementRepository $elements Элементы.
     * @param GameSceneEnclosureRepository $enclosures Вложения.
     * @param SceneSaveRows $rows Общие операции над строками снимка.
     * @param GameSceneMutator $mutator Журнал изменений.
     * @param GameSceneFogRepository $fog Хранилище тумана.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameSceneRepository $scenes,
        private readonly GameSceneBoardRepository $boards,
        private readonly GameSceneElementRepository $elements,
        private readonly GameSceneEnclosureRepository $enclosures,
        private readonly SceneSaveRows $rows,
        private readonly GameSceneMutator $mutator,
        private readonly GameSceneFogRepository $fog,
    ) {
    }

    /**
     * Пишет геометрию и поднимает `geometry_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedGeometryVersion Версия, которую загрузил клиент.
     * @param array<string, mixed> $data Нормализованный снимок.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return int Новая версия геометрии.
     *
     * @throws GameSceneConflictException Если версия геометрии устарела.
     * @throws GameInvalidException Если строка снимка неизвестна.
     */
    public function write(
        RequestActor $actor,
        int $sceneId,
        int $expectedGeometryVersion,
        array $data,
        ?string $idempotencyKey = null,
    ): int {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        if ($scene->getStatus() === 'finished') {
            throw new GameInvalidException('Game scene is finished');
        }

        $this->assertVersion($scene, $expectedGeometryVersion);
        $this->writeRows($sceneId, $data);
        $this->fog->deleteByScene($sceneId);
        $version = $scene->getGeometryVersion() + 1;
        $this->scenes->update($sceneId, $this->sceneFields($data, $version));
        $updated = $this->scenes->getById($sceneId);
        $this->mutator->announce(
            $scene->getGameId(),
            null,
            $idempotencyKey,
            ['sceneId' => $sceneId, 'geometryVersion' => $version],
            GameSceneChange::create($updated, [], [], [], geometry: true, fog: true),
        );

        return $version;
    }

    /**
     * Пишет поля, элементы и вложения снимка.
     *
     * @param int $sceneId Сцена.
     * @param array<string, mixed> $data Нормализованный снимок.
     *
     * @return void
     */
    private function writeRows(int $sceneId, array $data): void
    {
        $existingBoards = $this->boards->findByScene($sceneId);
        $boardIds = $this->boardIds($existingBoards);
        $existingElements = $this->elements->findByBoardIds($boardIds);
        $existingEnclosures = $this->enclosures->findByParentBoardIds($boardIds);
        $this->deleteStaleElements($existingElements, $data['elements']);
        $this->deleteStaleEnclosures($existingEnclosures, $data['enclosures']);
        $boardMap = $this->writeBoards($sceneId, $data['boards'], $existingBoards);
        $this->writeElements($data['elements'], $existingElements, $boardMap);
        $this->writeEnclosures($sceneId, $data['enclosures'], $existingEnclosures, $boardMap);
    }

    /**
     * Проверяет версию геометрии.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $expectedVersion Ожидаемая версия.
     *
     * @return void
     *
     * @throws GameSceneConflictException Если версия не совпала.
     */
    private function assertVersion(GameSceneRecord $scene, int $expectedVersion): void
    {
        if ($scene->getGeometryVersion() === $expectedVersion) {
            return;
        }

        throw new GameSceneConflictException(
            $scene->getGeometryVersion(),
            $scene->getStateVersion(),
        );
    }

    /**
     * Поля строки сцены после сохранения.
     *
     * @param array<string, mixed> $data Снимок.
     * @param int $geometryVersion Новая версия.
     *
     * @return array<string, mixed> Поля.
     */
    private function sceneFields(array $data, int $geometryVersion): array
    {
        return [
            'name' => $data['name'],
            'description' => $data['description'],
            'resolution' => $data['resolution'],
            'schema_version' => $data['schemaVersion'],
            'lighting' => $data['lighting'],
            'weather' => $data['weather'],
            'geometry_version' => $geometryVersion,
            'updated_at' => DateTime::now(),
        ];
    }

    /**
     * Id существующих полей.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля.
     *
     * @return array<int, int> Id.
     */
    private function boardIds(array $boards): array
    {
        $ids = [];
        foreach ($boards as $boardRecord) {
            $ids[] = $boardRecord->getId();
        }

        return $ids;
    }

    /**
     * Пишет поля и возвращает карту id снимка.
     *
     * @param int $sceneId Сцена.
     * @param array<int, array<string, mixed>> $rows Поля снимка.
     * @param array<int, GameSceneBoardRecord> $existing Существующие поля.
     *
     * @return array<int, int> Id снимка → реальный id.
     */
    private function writeBoards(int $sceneId, array $rows, array $existing): array
    {
        $existingById = $this->boardIndex($existing);
        [$updates, $inserts] = $this->split($rows, $existingById, 'Game scene board is unknown');
        foreach ($updates as $id => $board) {
            $this->boards->update($id, $this->boardFields($board));
        }

        foreach ($this->rows->stale($existingById, $updates) as $id) {
            $this->boards->delete($id);
        }

        $idMap = $this->rows->ids($updates);
        foreach ($inserts as $board) {
            $idMap[$board['id']] = $this->boards->add($sceneId, $this->boardFields($board));
        }

        return $idMap;
    }

    /**
     * Поля строки поля.
     *
     * @param array<string, mixed> $board Поле снимка.
     *
     * @return array<string, mixed> Поля.
     */
    private function boardFields(array $board): array
    {
        return [
            'name' => $board['name'],
            'sort_order' => $board['sortOrder'],
            'base_file_id' => $board['baseFileId'],
            'base_file_width' => $board['baseFileWidth'],
            'base_file_height' => $board['baseFileHeight'],
            'bound_width' => $board['boundWidth'],
            'bound_height' => $board['boundHeight'],
            'occupancy_cell' => $board['occupancyCell'],
            'z_quantum' => $board['zQuantum'],
            'grid_step' => $board['gridStep'],
        ];
    }

    /**
     * Удаляет элементы, которых нет в снимке.
     *
     * @param array<int, GameSceneElementRecord> $existing Существующие элементы.
     * @param array<int, array<string, mixed>> $rows Элементы снимка.
     *
     * @return void
     */
    private function deleteStaleElements(array $existing, array $rows): void
    {
        $existingById = $this->elementIndex($existing);
        [$updates] = $this->split($rows, $existingById, 'Game scene element is unknown');
        foreach ($this->rows->stale($existingById, $updates) as $id) {
            $this->elements->delete($id);
        }
    }

    /**
     * Пишет элементы.
     *
     * @param array<int, array<string, mixed>> $rows Элементы снимка.
     * @param array<int, GameSceneElementRecord> $existing Существующие элементы.
     * @param array<int, int> $boardMap Id снимка → реальный id.
     *
     * @return void
     */
    private function writeElements(array $rows, array $existing, array $boardMap): void
    {
        $existingById = $this->elementIndex($existing);
        [$updates, $inserts] = $this->split($rows, $existingById, 'Game scene element is unknown');
        foreach ($updates as $id => $element) {
            $this->elements->update($id, $this->elementFields($element, $boardMap));
        }

        foreach ($inserts as $element) {
            $this->elements->add(
                $boardMap[$element['boardId']],
                $this->elementFields($element, $boardMap),
            );
        }
    }

    /**
     * Поля строки элемента.
     *
     * @param array<string, mixed> $element Элемент снимка.
     * @param array<int, int> $boardMap Id снимка → реальный id.
     *
     * @return array<string, mixed> Поля.
     */
    private function elementFields(array $element, array $boardMap): array
    {
        $targetBoardId = $element['targetBoardId'];

        return [
            'kind' => $element['kind'],
            'shape' => $element['shape'],
            'props' => $element['props'],
            'sort_order' => $element['sortOrder'],
            'target_board_id' => $targetBoardId === null ? null : $boardMap[$targetBoardId],
            'asset_file_id' => $element['assetFileId'],
        ];
    }

    /**
     * Удаляет вложения, которых нет в снимке.
     *
     * @param array<int, GameSceneEnclosureRecord> $existing Существующие вложения.
     * @param array<int, array<string, mixed>> $rows Вложения снимка.
     *
     * @return void
     */
    private function deleteStaleEnclosures(array $existing, array $rows): void
    {
        $existingById = $this->enclosureIndex($existing);
        [$updates] = $this->split($rows, $existingById, 'Game scene enclosure is unknown');
        foreach ($this->rows->stale($existingById, $updates) as $id) {
            $this->enclosures->delete($id);
        }
    }

    /**
     * Пишет вложения.
     *
     * @param int $sceneId Сцена.
     * @param array<int, array<string, mixed>> $rows Вложения снимка.
     * @param array<int, GameSceneEnclosureRecord> $existing Существующие вложения.
     * @param array<int, int> $boardMap Id снимка → реальный id.
     *
     * @return void
     */
    private function writeEnclosures(int $sceneId, array $rows, array $existing, array $boardMap): void
    {
        $existingById = $this->enclosureIndex($existing);
        [$updates, $inserts] = $this->split($rows, $existingById, 'Game scene enclosure is unknown');
        foreach ($updates as $id => $enclosure) {
            $this->enclosures->update($id, $this->enclosureFields($enclosure, $boardMap));
        }

        foreach ($inserts as $enclosure) {
            $this->enclosures->add($sceneId, $this->enclosureFields($enclosure, $boardMap));
        }
    }

    /**
     * Поля строки вложения.
     *
     * @param array<string, mixed> $enclosure Вложение снимка.
     * @param array<int, int> $boardMap Id снимка → реальный id.
     *
     * @return array<string, mixed> Поля.
     */
    private function enclosureFields(array $enclosure, array $boardMap): array
    {
        return [
            'parent_board_id' => $boardMap[$enclosure['parentBoardId']],
            'child_board_id' => $boardMap[$enclosure['childBoardId']],
            'footprint' => $enclosure['footprint'],
            'elevation' => $enclosure['elevation'],
            'label' => $enclosure['label'],
            'sort_order' => $enclosure['sortOrder'],
        ];
    }

    /**
     * Делит строки снимка на обновления и вставки.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     * @param array<int, true> $existingById Известные строки.
     * @param string $unknown Текст ошибки.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} Части.
     *
     * @throws GameInvalidException Если строка снимка неизвестна.
     */
    private function split(array $rows, array $existingById, string $unknown): array
    {
        try {
            return $this->rows->split($rows, $existingById, $unknown);
        } catch (SceneInvalidException $exception) {
            throw new GameInvalidException($exception->getMessage(), $exception);
        }
    }

    /**
     * Индекс полей.
     *
     * @param array<int, GameSceneBoardRecord> $boards Поля.
     *
     * @return array<int, true> Id → true.
     */
    private function boardIndex(array $boards): array
    {
        $index = [];
        foreach ($boards as $boardRecord) {
            $index[$boardRecord->getId()] = true;
        }

        return $index;
    }

    /**
     * Индекс элементов.
     *
     * @param array<int, GameSceneElementRecord> $elements Элементы.
     *
     * @return array<int, true> Id → true.
     */
    private function elementIndex(array $elements): array
    {
        $index = [];
        foreach ($elements as $elementRecord) {
            $index[$elementRecord->getId()] = true;
        }

        return $index;
    }

    /**
     * Индекс вложений.
     *
     * @param array<int, GameSceneEnclosureRecord> $enclosures Вложения.
     *
     * @return array<int, true> Id → true.
     */
    private function enclosureIndex(array $enclosures): array
    {
        $index = [];
        foreach ($enclosures as $enclosureRecord) {
            $index[$enclosureRecord->getId()] = true;
        }

        return $index;
    }
}
