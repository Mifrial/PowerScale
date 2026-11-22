<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\AttachBestiaryPackInput;
use Mifrial\Roleplay\Game\Service\GameBestiaryPackHttp;

/**
 * HTTP-обработчик `game.attachBestiaryPack`.
 */
final class AttachBestiaryPackAction implements IActionHandler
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
     * @param AttachBestiaryPackInput $input JSON.
     *
     * @return array<string, mixed> Подключение.
     *
     * @throws ActionException Если вход, права или доступ недопустимы.
     */
    public function handle(AttachBestiaryPackInput $input): array
    {
        return $this->service->attach($input);
    }
}
