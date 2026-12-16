<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Action;

use Mifrial\Cards\CardRules\Dto\Action\ListCardGuideSectionsInput;
use Mifrial\Cards\CardRules\Service\CardGuideHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Публичный список разделов справочника правил.
 */
final class ListCardGuideSectionsAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardGuideHttpService $cardGuideHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardGuideHttpService $cardGuideHttpService,
    ) {
    }

    /**
     * Возвращает активные разделы системы.
     *
     * @param ListCardGuideSectionsInput $input JSON.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    public function handle(ListCardGuideSectionsInput $input): array
    {
        return $this->cardGuideHttpService->getSections($input);
    }
}
