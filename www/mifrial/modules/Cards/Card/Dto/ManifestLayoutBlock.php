<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Dto;

use Mifrial\Cards\Card\Enum\CardLayoutBlock;

/**
 * Блок вёрстки типа карты и его поля.
 */
final class ManifestLayoutBlock
{
    /**
     * Создаёт блок раскладки.
     *
     * @param CardLayoutBlock $block Вид слота.
     * @param array<int, string> $fields Коды полей блока.
     *
     * @return void
     */
    public function __construct(
        private readonly CardLayoutBlock $block,
        private readonly array $fields,
    ) {
    }

    /**
     * Вид слота.
     *
     * @return CardLayoutBlock Вид.
     */
    public function getBlock(): CardLayoutBlock
    {
        return $this->block;
    }

    /**
     * Коды полей блока.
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
     * @return array<string, mixed> Поля блока.
     */
    public function toArray(): array
    {
        return [
            'block' => $this->block->value,
            'fields' => $this->fields,
        ];
    }
}
