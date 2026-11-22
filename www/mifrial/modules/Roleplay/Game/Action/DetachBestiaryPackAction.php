<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\DetachBestiaryPackInput;
use Mifrial\Roleplay\Game\Service\GameBestiaryPackHttp;

/**
 * HTTP-обработчик `game.detachBestiaryPack`.
 */
final class DetachBestiaryPackAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameBestiaryPackHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameBestiaryPackHttp $service,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @param DetachBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Пустой ответ.
     *
     * @throws ActionException Если вход, права или доступ недопустимы.
     */
    public function handle(DetachBestiaryPackInput $input): array
    {
        return $this->service->detach($input);
    }
}
