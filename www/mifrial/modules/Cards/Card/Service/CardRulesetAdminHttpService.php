<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Core\Kernel\Value\JsonObject;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии админского редактора систем правил.
 */
final class CardRulesetAdminHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param ICardRulesetAdmin $rulesetAdmin Админский порт.
     * @param RuleSetViewAssembler $viewAssembler Сборка JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardRulesetAdmin $rulesetAdmin,
        private readonly RuleSetViewAssembler $viewAssembler,
    ) {
    }

    /**
     * Список всех систем.
     *
     * @return array<int, array<string, mixed>> JSON-список.
     */
    public function getList(): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULESET_MANAGE);

        return $this->views($this->rulesetAdmin->getList());
    }

    /**
     * Система по id.
     *
     * @param int $id Идентификатор.
     *
     * @return array<string, mixed> JSON.
     */
    public function get(int $id): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULESET_MANAGE);

        return $this->viewAssembler->assemble($this->rulesetAdmin->get($id));
    }

    /**
     * Создаёт систему.
     *
     * @param mixed $manifest Сырой манифест из JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function create(mixed $manifest): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULESET_MANAGE);

        return $this->viewAssembler->assemble($this->rulesetAdmin->create($this->manifestData($manifest)));
    }

    /**
     * Обновляет систему.
     *
     * @param int $id Идентификатор.
     * @param mixed $manifest Сырой манифест из JSON.
     *
     * @return array<string, mixed> JSON.
     */
    public function update(int $id, mixed $manifest): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULESET_MANAGE);

        return $this->viewAssembler->assemble($this->rulesetAdmin->update($id, $this->manifestData($manifest)));
    }

    /**
     * Меняет активность системы.
     *
     * @param int $id Идентификатор.
     * @param bool $active Флаг.
     *
     * @return array<string, mixed> JSON.
     */
    public function setActive(int $id, bool $active): array
    {
        $this->userAccess->requireKey(CardPermissionKeys::RULESET_MANAGE);

        return $this->viewAssembler->assemble($this->rulesetAdmin->setActive($id, $active));
    }

    /**
     * Разворачивает объект манифеста в PHP-массив.
     *
     * @param mixed $manifest Кандидат из JSON.
     *
     * @return array<string, mixed> Массив манифеста.
     *
     * @throws RuleSetManifestInvalidException Если значение не JSON-объект.
     */
    private function manifestData(mixed $manifest): array
    {
        if ($manifest instanceof JsonObject) {
            return $manifest->toNestedArray();
        }

        if (is_array($manifest) && $manifest !== [] && !array_is_list($manifest)) {
            return $manifest;
        }

        throw new RuleSetManifestInvalidException('Manifest must be a JSON object');
    }

    /**
     * Собирает JSON-список.
     *
     * @param array<int, RuleSetRecord> $records Записи.
     *
     * @return array<int, array<string, mixed>> JSON.
     */
    private function views(array $records): array
    {
        $views = [];
        foreach ($records as $record) {
            $views[] = $this->viewAssembler->assemble($record);
        }

        return $views;
    }
}
