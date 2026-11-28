<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Scene\Interface\ISceneDocumentStore;

/**
 * Запись снимка документа сцены через выбранное хранилище.
 */
final class SceneDocumentWriter
{
    /**
     * Создаёт писатель.
     *
     * @param ISceneDocumentStore $store Хранилище документа.
     *
     * @return void
     */
    public function __construct(private readonly ISceneDocumentStore $store)
    {
    }

    /**
     * Записывает снимок документа.
     *
     * @param RequestActor $actor Актор.
     * @param int|null $documentId Документ или null для нового.
     * @param int|null $expectedVersion Версия, которую загрузил клиент.
     * @param array<string, mixed> $data Нормализованные данные снимка.
     *
     * @return int Id документа.
     */
    public function write(RequestActor $actor, ?int $documentId, ?int $expectedVersion, array $data): int
    {
        return $this->store->write($actor, $documentId, $expectedVersion, $data);
    }
}
