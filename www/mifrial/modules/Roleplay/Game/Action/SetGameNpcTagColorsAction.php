<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SetGameNpcTagColorsInput;
use Mifrial\Roleplay\Game\Service\GameNpcHttp;

/**
 * Пакетная смена цветов уже существующих тегов NPC игры.
 */
final class SetGameNpcTagColorsAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameNpcHttp $npcHttp Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcHttp $npcHttp,
    ) {
    }

    /**
     * Меняет цвета тегов.
     *
     * @param SetGameNpcTagColorsInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     */
    public function handle(SetGameNpcTagColorsInput $input): array
    {
        return $this->npcHttp->setTagColors($input);
    }
}
