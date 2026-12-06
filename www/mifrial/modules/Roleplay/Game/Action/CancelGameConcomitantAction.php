<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\CancelGameConcomitantInput;
use Mifrial\Roleplay\Game\Service\GameTurnHttp;

/**
 * Отмена сопутствующего действия.
 */
final class CancelGameConcomitantAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameTurnHttp $turns Сценарий хода.
     *
     * @return void
     */
    public function __construct(private readonly GameTurnHttp $turns)
    {
    }

    /**
     * Снимает попутчика участника.
     *
     * @param CancelGameConcomitantInput $input Вход.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(CancelGameConcomitantInput $input): array
    {
        return $this->turns->cancelConcomitant($input);
    }
}
