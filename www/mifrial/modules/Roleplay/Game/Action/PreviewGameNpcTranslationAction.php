<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\PreviewGameNpcTranslationInput;
use Mifrial\Roleplay\Game\Service\GameNpcHttp;

/**
 * Предпросмотр перевода NPC без записи.
 */
final class PreviewGameNpcTranslationAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameNpcHttp $npcHttp Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcHttp $npcHttp,
    ) {
    }

    /**
     * Возвращает отчёт и отличия перевода.
     *
     * @param PreviewGameNpcTranslationInput $input JSON.
     *
     * @return array<string, mixed> kind, problems, changes и документы before/after.
     */
    public function handle(PreviewGameNpcTranslationInput $input): array
    {
        return $this->npcHttp->preview($input);
    }
}
