<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameSceneFogRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameSceneRowErrors;
use Mifrial\Roleplay\Game\Table\GameSceneFogTable;

/**
 * Строки `game_scene_fog`: разведанное и воспоминания получателя.
 */
final class GameSceneFogRepository
{
    private readonly IOpenedRecords $records;

    private readonly GameSceneRowErrors $errors;

    /**
     * Создаёт репозиторий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз ST.
     *
     * @return void
     */
    public function __construct(ISmartTableGateway $smartTableGateway)
    {
        $this->records = $smartTableGateway->open(GameSceneFogTable::class)->records();
        $this->errors = new GameSceneRowErrors();
    }

    /**
     * Снимок тумана получателя.
     *
     * @param int $sceneId Сцена.
     * @param int $userId Получатель.
     *
     * @return GameSceneFogRecord|null Запись или null.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function find(int $sceneId, int $userId): ?GameSceneFogRecord
    {
        $list = $this->errors->list(
            $this->records,
            ListQuery::fromOptions([
                'filter' => ['=scene_id' => $sceneId, '=user_id' => $userId],
                'sort' => ['id' => 'asc'],
                'limit' => 1,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game scene fog query is invalid',
        );
        foreach ($list->rows() as $row) {
            return GameSceneFogRecord::fromNormalized($row);
        }

        return null;
    }

    /**
     * Сохраняет разведанное и воспоминания получателя.
     *
     * @param int $sceneId Сцена.
     * @param int $userId Получатель.
     * @param array<string, mixed> $explored Разведанное.
     * @param array<int, array<string, mixed>> $memories Воспоминания.
     *
     * @return void
     *
     * @throws GameInvalidException Если запись недопустима.
     */
    public function save(int $sceneId, int $userId, array $explored, array $memories): void
    {
        $fields = [
            'explored' => $explored,
            'memories' => array_values($memories),
            'updated_at' => DateTime::now(),
        ];
        $existing = $this->find($sceneId, $userId);
        if ($existing !== null) {
            $this->errors->updateById(
                $this->records,
                $existing->getId(),
                $fields,
                'Game scene fog field is invalid',
            );

            return;
        }

        $this->errors->insert(
            $this->records,
            ['scene_id' => $sceneId, 'user_id' => $userId] + $fields,
            'Game scene fog row is invalid',
        );
    }

    /**
     * Сбрасывает туман всей сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return void
     *
     * @throws GameInvalidException Если выборка или удаление недопустимы.
     */
    public function deleteByScene(int $sceneId): void
    {
        $list = $this->errors->list(
            $this->records,
            ListQuery::fromOptions([
                'filter' => ['=scene_id' => $sceneId],
                'sort' => ['id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game scene fog query is invalid',
        );
        foreach ($list->rows() as $row) {
            $id = $row['id'] ?? null;
            if (is_int($id)) {
                $this->errors->deleteById($this->records, $id, 'Game scene fog cannot be deleted');
            }
        }
    }

    /**
     * Сбрасывает туман одного получателя.
     *
     * @param int $sceneId Сцена.
     * @param int $userId Получатель.
     *
     * @return void
     *
     * @throws GameInvalidException Если удаление недопустимо.
     */
    public function deleteForUser(int $sceneId, int $userId): void
    {
        $existing = $this->find($sceneId, $userId);
        if ($existing !== null) {
            $this->errors->deleteById($this->records, $existing->getId(), 'Game scene fog cannot be deleted');
        }
    }
}
