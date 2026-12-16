<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

use Mifrial\Cards\Card\Enum\CardLayoutSlot;

/**
 * Слот вёрстки типа карты и размещённые в нём поля.
 */
final class ManifestLayoutSlot
{
    /**
     * Создаёт слот раскладки.
     *
     * @param CardLayoutSlot $slot Вид слота.
     * @param array<int, string> $fields Коды полей слота.
     *
     * @return void
     */
    public function __construct(
        private readonly CardLayoutSlot $slot,
        private readonly array $fields,
    ) {
    }

    /**
     * Вид слота.
     *
     * @return CardLayoutSlot Вид.
     */
    public function getSlot(): CardLayoutSlot
    {
        return $this->slot;
    }

    /**
     * Коды полей слота.
     *
     * @return array<int, string> Коды.
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array<string, mixed> Поля слота.
     */
    public function toArray(): array
    {
        return [
            'slot' => $this->slot->value,
            'fields' => $this->fields,
        ];
    }
}
