<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\FindCardDefinitionPageInput;
use Mifrial\Cards\CardSet\Service\CardDefinitionHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичная страница определений карт.
 */
final class FindCardPageAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardDefinitionHttpService $cardDefinitionHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardDefinitionHttpService $cardDefinitionHttpService,
    ) {
    }

    /**
     * Возвращает страницу определений.
     *
     * @param FindCardDefinitionPageInput $input JSON.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Результат.
     */
    public function handle(FindCardDefinitionPageInput $input): array
    {
        return $this->cardDefinitionHttpService->findPage($input);
    }
}
