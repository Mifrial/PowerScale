<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackVariationRecord;

/**
 * Подключённая к игре вариация пака в ответе `game.getBestiaryPacks`.
 */
final class BestiaryPackAttachmentView
{
    /**
     * Собирает вид.
     *
     * @param int $gameId Игра.
     * @param BestiaryPackVariationRecord $variation Вариация.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly BestiaryPackVariationRecord $variation,
    ) {
    }

    /**
     * JSON-вид подключения.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return array_merge(['gameId' => $this->gameId], $this->variation->toArray());
    }
}
