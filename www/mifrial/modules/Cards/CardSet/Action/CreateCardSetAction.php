<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\CreateCardSetInput;
use Mifrial\Cards\CardSet\Service\CardSetHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Создание набора.
 */
final class CreateCardSetAction implements IActionHandler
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
     * Возвращает набор.
     *
     * @param CreateCardSetInput $input JSON.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(CreateCardSetInput $input): array
    {
        return $this->cardSetHttpService->create($input);
    }
}
