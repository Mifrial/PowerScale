<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Action;

use Mifrial\Cards\CardSet\Dto\Action\DeactivateCardSetInput;
use Mifrial\Cards\CardSet\Service\CardSetHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Мягкое выключение набора.
 */
final class DeactivateCardSetAction implements IActionHandler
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
     * Возвращает успех.
     *
     * @param DeactivateCardSetInput $input JSON.
     *
     * @return null Результат.
     */
    public function handle(DeactivateCardSetInput $input): null
    {
        return $this->cardSetHttpService->deactivate($input);
    }
}
