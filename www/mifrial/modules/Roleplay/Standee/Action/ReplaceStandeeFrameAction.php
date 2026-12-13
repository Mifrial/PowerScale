<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Dto\Action\ReplaceStandeeFrameInput;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Замена файла кадра.
 */
final class ReplaceStandeeFrameAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param StandeeHttpService $http Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly StandeeHttpService $http,
    ) {
    }

    /**
     * Возвращает набор.
     *
     * @param ReplaceStandeeFrameInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function handle(ReplaceStandeeFrameInput $input): array
    {
        return $this->http->replaceFrame($input);
    }
}
