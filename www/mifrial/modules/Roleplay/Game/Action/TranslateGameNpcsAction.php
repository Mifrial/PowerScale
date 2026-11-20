<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\TranslateGameNpcsInput;
use Mifrial\Roleplay\Game\Service\GameNpcMassTranslateHttp;

/**
 * Массовый перевод NPC на ревизию игры.
 */
final class TranslateGameNpcsAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameNpcMassTranslateHttp $npcHttp Сценарий батча.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcMassTranslateHttp $npcHttp,
    ) {
    }

    /**
     * Переводит один батч.
     *
     * @param TranslateGameNpcsInput $input JSON.
     *
     * @return array<string, mixed> Итог батча.
     */
    public function handle(TranslateGameNpcsInput $input): array
    {
        return $this->npcHttp->translateNpcs($input);
    }
}
