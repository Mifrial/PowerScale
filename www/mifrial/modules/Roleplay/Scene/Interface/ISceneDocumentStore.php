<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Interface;

use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Хранилище снимка документа сцены.
 *
 * Локация пишет в `scene_*`, игровая сцена — в `game_scene_*`; общий писатель
 * и редактор не знают конкретные таблицы.
 */
interface ISceneDocumentStore
{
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
    public function write(RequestActor $actor, ?int $documentId, ?int $expectedVersion, array $data): int;
}
