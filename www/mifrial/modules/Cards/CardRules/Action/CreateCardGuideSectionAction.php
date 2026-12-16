<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Action;

use Mifrial\Cards\CardRules\Dto\Action\CreateCardGuideSectionInput;
use Mifrial\Cards\CardRules\Service\CardGuideAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Создание раздела справочника правил.
 */
final class CreateCardGuideSectionAction implements IActionHandler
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
     * Создаёт раздел.
     *
     * @param CreateCardGuideSectionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function handle(CreateCardGuideSectionInput $input): array
    {
        return $this->cardGuideAdminHttpService->create($input);
    }
}
