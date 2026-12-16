<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\CreateCardTableTokenInput;
use Mifrial\Cards\CardTable\Service\CardTableTokensHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.createToken.
 */
final class CreateCardTableTokenAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableTokensHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableTokensHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param CreateCardTableTokenInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(CreateCardTableTokenInput $input): array
    {
        return $this->cardTableHttpService->createToken($input);
    }
}
