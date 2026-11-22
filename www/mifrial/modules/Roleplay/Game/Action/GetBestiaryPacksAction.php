<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetBestiaryPacksInput;
use Mifrial\Roleplay\Game\Service\GameBestiaryPackHttp;

/**
 * HTTP-обработчик `game.getBestiaryPacks`.
 */
final class GetBestiaryPacksAction implements IActionHandler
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
     * @param GetBestiaryPacksInput $input JSON.
     *
     * @return array<string, mixed> `items`.
     *
     * @throws ActionException Если вход, права или доступ недопустимы.
     */
    public function handle(GetBestiaryPacksInput $input): array
    {
        return $this->service->getPacks($input);
    }
}
