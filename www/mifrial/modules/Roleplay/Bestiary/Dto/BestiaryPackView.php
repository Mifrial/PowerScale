<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

/**
 * Полный вид пака: разделы, вариации и вхождения.
 */
final class BestiaryPackView
{
    /**
     * Собирает вид.
     *
     * @param BestiaryPackRecord $pack Пак.
     * @param array<int, BestiarySectionRecord> $sections Разделы.
     * @param array<int, BestiaryPackVariationRecord> $variations Вариации.
     * @param array<int, BestiaryPackCreatureRecord> $creatures Вхождения.
     * @param bool $canWrite Право записи в пак.
     *
     * @return void
     */
    public function __construct(
        public readonly BestiaryPackRecord $pack,
        public readonly array $sections,
        public readonly array $variations,
        public readonly array $creatures,
        public readonly bool $canWrite,
    ) {
    }

    /**
     * JSON-вид пака.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return [
            'pack' => [
                'id' => $this->pack->getId(),
                'code' => $this->pack->getCode(),
                'name' => $this->pack->getName(),
                'description' => $this->pack->getDescription(),
                'icon' => $this->pack->getIcon(),
                'scope' => $this->pack->getScope(),
                'ownerId' => $this->pack->getOwnerId(),
                'active' => $this->pack->isActive(),
                'sortOrder' => $this->pack->getSortOrder(),
                'canWrite' => $this->canWrite,
            ],
            'sections' => array_map(
                static fn (BestiarySectionRecord $s): array => $s->toArray(),
                $this->sections,
            ),
            'variations' => array_map(
                static fn (BestiaryPackVariationRecord $v): array => $v->toArray(),
                $this->variations,
            ),
            'creatures' => array_map(
                static fn (BestiaryPackCreatureRecord $c): array => $c->toArray(),
                $this->creatures,
            ),
        ];
    }
}
