<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\FindCardSetPageInput;
use Mifrial\Cards\CardSet\Service\CardSetHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичная страница наборов.
 */
final class FindCardSetPageAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardSetHttpService $cardSetHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardSetHttpService $cardSetHttpService,
    ) {
    }

    /**
     * Возвращает страницу наборов.
     *
     * @param FindCardSetPageInput $input JSON.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Результат.
     */
    public function handle(FindCardSetPageInput $input): array
    {
        return $this->cardSetHttpService->findPage($input);
    }
}
