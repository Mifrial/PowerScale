<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\LinkCardTableCardsInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.linkCard.
 */
final class LinkCardTableCardsAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableToolsHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableToolsHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param LinkCardTableCardsInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(LinkCardTableCardsInput $input): array
    {
        return $this->cardTableHttpService->linkCard($input);
    }
}
