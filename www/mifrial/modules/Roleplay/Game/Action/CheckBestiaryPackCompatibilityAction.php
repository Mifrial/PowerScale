<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\CheckBestiaryPackCompatibilityInput;
use Mifrial\Roleplay\Game\Service\GameBestiaryPackCompatibilityHttp;

/**
 * HTTP-обработчик `game.checkBestiaryPackCompatibility`.
 */
final class CheckBestiaryPackCompatibilityAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameBestiaryPackCompatibilityHttp $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameBestiaryPackCompatibilityHttp $service,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @param CheckBestiaryPackCompatibilityInput $input JSON.
     *
     * @return array<string, mixed> Отчёт.
     *
     * @throws ActionException Если вход, права или доступ недопустимы.
     */
    public function handle(CheckBestiaryPackCompatibilityInput $input): array
    {
        return $this->service->check($input);
    }
}
