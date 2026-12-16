<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Action;

use Mifrial\Cards\CardRules\Dto\Action\AdminListCardGuideSectionsInput;
use Mifrial\Cards\CardRules\Service\CardGuideAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Админский список разделов справочника правил.
 */
final class AdminListCardGuideSectionsAction implements IActionHandler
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
     * Возвращает все разделы системы.
     *
     * @param AdminListCardGuideSectionsInput $input JSON.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    public function handle(AdminListCardGuideSectionsInput $input): array
    {
        return $this->cardGuideAdminHttpService->getSections($input);
    }
}
