<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;

/**
 * Публичное HTTP-чтение систем правил без актора.
 */
final class CardHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IRuleSetManifests $ruleSetManifests Порт манифестов.
     * @param RuleSetViewAssembler $viewAssembler Сборка JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $ruleSetManifests,
        private readonly RuleSetViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Возвращает только активные системы правил.
     *
     * @return array<int, array<string, mixed>> JSON-список.
     */
    public function getRulesets(): array
    {
        $views = [];
        foreach ($this->ruleSetManifests->getList(false) as $ruleSetRecord) {
            $views[] = $this->viewAssembler->assemble($ruleSetRecord);
        }

        return $views;
    }

    /**
     * Возвращает систему правил по коду, включая выключенную.
     *
     * @param string $code Код системы.
     *
     * @return array<string, mixed> JSON.
     */
    public function getRulesetByCode(string $code): array
    {
        return $this->viewAssembler->assemble($this->ruleSetManifests->getByCode($code));
    }
}
