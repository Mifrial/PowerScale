<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.previewNpcTranslation — только id NPC.
 */
final class PreviewGameNpcTranslationInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $npcId NPC.
     *
     * @return void
     */
    public function __construct(
        public readonly int $npcId,
    ) {
    }
}
