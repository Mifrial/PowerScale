<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

/**
 * Описание состава колоды для режима манифеста.
 */
final class ManifestDeck
{
    /**
     * Создаёт описание колоды.
     *
     * @param array<int, ManifestDeckSection> $sections Секции состава.
     * @param string|null $uniqueField Код bool-поля карты, означающего уникальность.
     *
     * @return void
     */
    public function __construct(
        private readonly array $sections,
        private readonly ?string $uniqueField,
    ) {
    }

    /**
     * Секции состава.
     *
     * @return array<int, ManifestDeckSection> Секции.
     */
    public function getSections(): array
    {
        return $this->sections;
    }

    /**
     * Код поля уникальности.
     *
     * @return string|null Код или null.
     */
    public function getUniqueField(): ?string
    {
        return $this->uniqueField;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля описания.
     */
    public function toArray(): array
    {
        return [
            'sections' => array_map(
                static fn (ManifestDeckSection $section): array => $section->toArray(),
                $this->sections,
            ),
            'uniqueField' => $this->uniqueField,
        ];
    }
}
