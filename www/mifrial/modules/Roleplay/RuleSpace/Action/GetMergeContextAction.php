<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\RuleSpace\Dto\Action\GetMergeContextInput;
use Mifrial\Roleplay\RuleSpace\Service\RuleSpaceMergeContextService;

/**
 * Чтение контекста обновления игрового пространства из основного.
 */
final class GetMergeContextAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param RuleSpaceMergeContextService $service Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly RuleSpaceMergeContextService $service,
    ) {
    }

    /**
     * Возвращает базу, источник и цель.
     *
     * @param GetMergeContextInput $input JSON.
     *
     * @return array<string, mixed> Контекст.
     */
    public function handle(GetMergeContextInput $input): array
    {
        return $this->service->getContext($input->spaceId);
    }
}
