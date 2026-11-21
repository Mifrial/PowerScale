<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\RuleSpace\Dto\Action\SetMergeBaseInput;
use Mifrial\Roleplay\RuleSpace\Service\RuleSpaceMergeContextService;

/**
 * Запись ревизии основного пространства, принятой за базу мерджа.
 */
final class SetMergeBaseAction implements IActionHandler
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
     * Продвигает базу.
     *
     * @param SetMergeBaseInput $input JSON.
     *
     * @return array<string, int> Новая база.
     */
    public function handle(SetMergeBaseInput $input): array
    {
        return $this->service->setMergeBase($input->spaceId, $input->revision, $input->expectedMergeBase);
    }
}
