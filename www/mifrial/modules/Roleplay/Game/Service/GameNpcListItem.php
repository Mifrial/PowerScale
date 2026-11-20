<?php

declare(strict_types=1);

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
        ];
    }
}
