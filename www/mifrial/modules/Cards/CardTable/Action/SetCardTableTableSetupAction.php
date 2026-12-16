<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Action;

use Mifrial\Cards\CardTable\Dto\Action\SetCardTableTableSetupInput;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Действие cardTable.setTableSetup.
 */
final class SetCardTableTableSetupAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardTableHttpService $cardTableHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardTableHttpService $cardTableHttpService,
    ) {
    }

    /**
     * Выполняет действие.
     *
     * @param SetCardTableTableSetupInput $input Вход.
     *
     * @return array<string, mixed> Результат.
     */
    public function handle(SetCardTableTableSetupInput $input): array
    {
        return $this->cardTableHttpService->setTableSetup($input);
    }
}
