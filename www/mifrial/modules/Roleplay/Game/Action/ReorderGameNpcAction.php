<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\ReorderGameNpcInput;
use Mifrial\Roleplay\Game\Service\GameNpcOrderHttp;

/**
 * Порядок НПС внутри папки.
 */
final class ReorderGameNpcAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameNpcOrderHttp $orderHttp Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcOrderHttp $orderHttp,
    ) {
    }

    /**
     * Переставляет NPC.
     *
     * @param ReorderGameNpcInput $input JSON.
     *
     * @return array<string, mixed> Новые позиции.
     */
    public function handle(ReorderGameNpcInput $input): array
    {
        return $this->orderHttp->reorder($input);
    }
}
