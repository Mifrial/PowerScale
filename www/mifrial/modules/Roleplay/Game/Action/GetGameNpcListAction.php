<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameNpcListInput;
use Mifrial\Roleplay\Game\Service\GameNpcHttp;

/**
 * Список NPC с поиском и пагинацией.
 */
final class GetGameNpcListAction implements IActionHandler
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
     * Возвращает страницу NPC.
     *
     * @param GetGameNpcListInput $input JSON.
     *
     * @return array<string, mixed> Страница.
     */
    public function handle(GetGameNpcListInput $input): array
    {
        return $this->npcHttp->getList($input);
    }
}
