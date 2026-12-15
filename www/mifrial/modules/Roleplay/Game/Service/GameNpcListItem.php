<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Плоский элемент списка: поля копируются в JSON без зависимостей.

namespace Mifrial\Roleplay\Game\Service;

/**
 * Элемент страницы списка NPC.
 */
final class GameNpcListItem
{
    /**
     * Собирает элемент.
     *
     * @param int $id NPC.
     * @param string $name Имя.
     * @param int $actualVersion CAS.
     * @param array<int, array{code: string, label: string, color: string}> $tags Теги.
     * @param int|null $rulesRevision Ревизия листа.
     * @param string|null $spaceCode Код мира листа.
     * @param int|null $batchId Пачка спавна или null.
     * @param int|null $creatureId Существо-источник или null.
     * @param string $folderCode Папка или '' для корня.
     * @param int $sortOrder Порядок в папке.
     * @param bool $dead Мёртв ли NPC.
     *
     * @return void
     */
    public function __construct(
        private readonly int $id,
        private readonly string $name,
        private readonly int $actualVersion,
        private readonly array $tags,
        private readonly ?int $rulesRevision = null,
        private readonly ?string $spaceCode = null,
        private readonly ?int $batchId = null,
        private readonly ?int $creatureId = null,
        private readonly string $folderCode = '',
        private readonly int $sortOrder = 0,
        private readonly bool $dead = false,
    ) {
    }

    /**
     * JSON-вид элемента.
     *
     * @return array<string, mixed> JSON.
     */
    public function toJson(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'actualVersion' => $this->actualVersion,
            'tags' => $this->tags,
            'rulesRevision' => $this->rulesRevision,
            'spaceCode' => $this->spaceCode,
            'batchId' => $this->batchId,
            'creatureId' => $this->creatureId,
            'folderCode' => $this->folderCode,
            'sortOrder' => $this->sortOrder,
            'dead' => $this->dead,
        ];
    }
}
