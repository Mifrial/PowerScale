<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Action;

use Mifrial\Cards\CardRules\Dto\Action\ReorderCardGuideSectionsInput;
use Mifrial\Cards\CardRules\Service\CardGuideAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Перестановка разделов справочника правил.
 */
final class ReorderCardGuideSectionsAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CardGuideAdminHttpService $cardGuideAdminHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CardGuideAdminHttpService $cardGuideAdminHttpService,
    ) {
    }

    /**
     * Переставляет разделы.
     *
     * @param ReorderCardGuideSectionsInput $input JSON.
     *
     * @return null Успех.
     */
    public function handle(ReorderCardGuideSectionsInput $input): null
    {
        return $this->cardGuideAdminHttpService->reorder($input);
    }
}
