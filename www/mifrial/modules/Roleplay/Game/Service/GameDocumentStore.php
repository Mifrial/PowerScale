<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Scene\Interface\ISceneDocumentStore;

/**
 * Запись снимка игровой сцены через `GameSceneWriter`.
 *
 * Игровая сцена всегда рождается из копии локации, поэтому новый документ
 * здесь не создаётся: `sceneCopy` пишет строку сам, а редактор только правит
 * геометрию существующей сцены.
 */
final class GameDocumentStore implements ISceneDocumentStore
{
    /**
     * Создаёт хранилище.
     *
     * @param GameSceneWriter $writer Запись геометрии и CAS.
     *
     * @return void
     */
    public function __construct(private readonly GameSceneWriter $writer)
    {
    }

    /**
     * Записывает геометрию игровой сцены.
     *
     * @param RequestActor $actor Актор.
     * @param int|null $documentId Сцена или null для новой.
     * @param int|null $expectedVersion Версия геометрии, которую загрузил клиент.
     * @param array<string, mixed> $data Нормализованные данные снимка.
     *
     * @return int Id сцены.
     *
     * @throws GameInvalidException Если сцена новая или версия не передана.
     * @throws GameSceneConflictException Если версия геометрии устарела.
     */
    public function write(RequestActor $actor, ?int $documentId, ?int $expectedVersion, array $data): int
    {
        if ($documentId === null) {
            throw new GameInvalidException('Game scene must be created from a location copy');
        }

        if ($expectedVersion === null) {
            throw new GameInvalidException('game scene.expectedGeometryVersion is required');
        }

        $this->writer->write($actor, $documentId, $expectedVersion, $data);

        return $documentId;
    }
}
