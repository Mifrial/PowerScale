<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Action;

use Mifrial\Cards\CardRules\Dto\Action\GetCardGuideSectionInput;
use Mifrial\Cards\CardRules\Service\CardGuideAdminHttpService;
use Mifrial\Core\Kernel\Interface\Action\IActionHandler;

/**
 * Админское чтение раздела справочника правил.
 */
final class GetCardGuideSectionAction implements IActionHandler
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
     * Возвращает раздел.
     *
     * @param GetCardGuideSectionInput $input JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function handle(GetCardGuideSectionInput $input): array
    {
        return $this->cardGuideAdminHttpService->get($input);
    }
}
