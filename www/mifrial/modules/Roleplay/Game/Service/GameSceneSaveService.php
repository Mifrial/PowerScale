<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Service\SceneSaveValidator;

/**
 * Сохранение геометрии игровой сцены одной транзакцией.
 *
 * В отличие от локации, игровая сцена не создаётся из снимка: строку пишет
 * `sceneCopy`, а редактор только меняет её геометрию.
 */
final class GameSceneSaveService
{
    /**
     * Создаёт сервис.
     *
     * @param SceneSaveValidator $validator Проверка снимка.
     * @param GameSceneWriter $writer Запись геометрии и CAS.
     * @param ITransactionRunner $transactionRunner Единица работы.
     *
     * @return void
     */
    public function __construct(
        private readonly SceneSaveValidator $validator,
        private readonly GameSceneWriter $writer,
        private readonly ITransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Проверяет снимок и пишет геометрию.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedGeometryVersion Версия, которую загрузил клиент.
     * @param array<string|int, mixed> $payload Тело `scene`.
     *
     * @return int Новая версия геометрии.
     *
     * @throws SceneInvalidException Если снимок недопустим.
     * @throws GameSceneConflictException Если версия геометрии устарела.
     * @throws GameInvalidException Если сцена завершена.
     */
    public function save(
        RequestActor $actor,
        int $sceneId,
        int $expectedGeometryVersion,
        array $payload,
    ): int {
        $data = $this->validator->validate($payload);

        return $this->transactionRunner->run(
            fn (): int => $this->writer->write($actor, $sceneId, $expectedGeometryVersion, $data),
        );
    }
}
