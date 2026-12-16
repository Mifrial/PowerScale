<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Action;

use Mifrial\Cards\CardRules\Dto\Action\UpdateCardGuideSectionInput;
use Mifrial\Cards\CardRules\Service\CardGuideAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Обновление раздела справочника правил.
 */
final class UpdateCardGuideSectionAction implements IActionHandler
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
     * Обновляет раздел.
     *
     * @param UpdateCardGuideSectionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function handle(UpdateCardGuideSectionInput $input): array
    {
        return $this->cardGuideAdminHttpService->update($input);
    }
}
