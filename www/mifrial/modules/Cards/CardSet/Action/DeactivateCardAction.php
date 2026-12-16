<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\DeactivateCardDefinitionInput;
use Mifrial\Cards\CardSet\Service\CardDefinitionHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Мягкое выключение определения карты.
 */
final class DeactivateCardAction implements IActionHandler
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
     * Возвращает успех.
     *
     * @param DeactivateCardDefinitionInput $input JSON.
     *
     * @return null Результат.
     */
    public function handle(DeactivateCardDefinitionInput $input): null
    {
        return $this->cardDefinitionHttpService->deactivate($input);
    }
}
