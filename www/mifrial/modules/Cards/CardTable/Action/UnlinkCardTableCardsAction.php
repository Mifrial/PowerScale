<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\UnlinkCardTableCardsInput;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.unlinkCard.
 */
final class UnlinkCardTableCardsAction implements IActionHandler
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
     * @param UnlinkCardTableCardsInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(UnlinkCardTableCardsInput $input): array
    {
        return $this->cardTableHttpService->unlinkCard($input);
    }
}
