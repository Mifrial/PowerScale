<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Админский сценарий систем правил поверх репозитория и валидатора.
 */
final class CardRulesetAdmin implements ICardRulesetAdmin
{
    /**
     * Создаёт админский сервис.
     *
     * @param CardRulesetRepository $ruleSetRepository Строки.
     * @param RuleSetManifestValidator $validator Валидатор манифестов.
     * @param CardRulesetCodeGuard $codeGuard Защита сохранённых кодов.
     *
     * @return void
     */
    public function __construct(
        private readonly CardRulesetRepository $ruleSetRepository,
        private readonly RuleSetManifestValidator $validator,
        private readonly CardRulesetCodeGuard $codeGuard = new CardRulesetCodeGuard(),
    ) {
    }

    /**
     * Список всех систем правил.
     *
     * @return array<int, RuleSetRecord> Записи.
     */
    public function getList(): array
    {
        return $this->ruleSetRepository->findAll(true);
    }

    /**
     * Система по id.
     *
     * @param int $id Идентификатор.
     *
     * @return RuleSetRecord Запись.
     */
    public function get(int $id): RuleSetRecord
    {
        return $this->ruleSetRepository->getById($id);
    }

    /**
     * Создаёт систему правил.
     *
     * @param array<string, mixed> $manifestData Сырой манифест.
     *
     * @return RuleSetRecord Созданная запись.
     */
    public function create(array $manifestData): RuleSetRecord
    {
        $manifest = $this->validator->validateManifest($manifestData);
        $ruleSetId = $this->ruleSetRepository->add($manifest, true);

        return $this->ruleSetRepository->getById($ruleSetId);
    }

    /**
     * Обновляет манифест с защитой кодов.
     *
     * @param int $id Идентификатор.
     * @param array<string, mixed> $manifestData Сырой манифест.
     *
     * @return RuleSetRecord Обновлённая запись.
     */
    public function update(int $id, array $manifestData): RuleSetRecord
    {
        $current = $this->ruleSetRepository->getById($id);
        $manifest = $this->validator->validateManifest($manifestData);
        if ($manifest->getCode() !== $current->getCode()) {
            throw new RuleSetManifestInvalidException('Manifest code must not change');
        }

        $this->codeGuard->assertPreserved($current->getManifest(), $manifest);
        $this->ruleSetRepository->updateManifest($id, $manifest, DateTime::now());

        return $this->ruleSetRepository->getById($id);
    }

    /**
     * Меняет активность системы.
     *
     * @param int $id Идентификатор.
     * @param bool $active Флаг.
     *
     * @return RuleSetRecord Обновлённая запись.
     */
    public function setActive(int $id, bool $active): RuleSetRecord
    {
        $this->ruleSetRepository->setActive($id, $active, DateTime::now());

        return $this->ruleSetRepository->getById($id);
    }
}
