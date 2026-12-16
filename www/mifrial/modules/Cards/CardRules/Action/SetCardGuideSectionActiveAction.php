<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Action;

use Mifrial\Cards\CardRules\Dto\Action\SetCardGuideSectionActiveInput;
use Mifrial\Cards\CardRules\Service\CardGuideAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Мягкое включение/выключение раздела справочника правил.
 */
final class SetCardGuideSectionActiveAction implements IActionHandler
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
     * Меняет активность раздела.
     *
     * @param SetCardGuideSectionActiveInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function handle(SetCardGuideSectionActiveInput $input): array
    {
        return $this->cardGuideAdminHttpService->setActive($input);
    }
}
