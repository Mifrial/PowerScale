<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Dto\RuleSetRecord;
use Mifrial\Cards\Card\Dto\TypeSchema;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;

/**
 * Публичный порт систем правил поверх репозитория и валидатора.
 */
final class RuleSetManifests implements IRuleSetManifests
{
    /**
     * Создаёт сервис.
     *
     * @param CardRulesetRepository $ruleSetRepository Строки.
     * @param RuleSetManifestValidator $validator Валидатор манифестов.
     * @param TypeSchemaMerger $typeSchemaMerger Объединение типов.
     *
     * @return void
     */
    public function __construct(
        private readonly CardRulesetRepository $ruleSetRepository,
        private readonly RuleSetManifestValidator $validator,
        private readonly TypeSchemaMerger $typeSchemaMerger,
    ) {
    }

    /**
     * Возвращает систему правил по коду.
     *
     * @param string $code Код системы.
     *
     * @return RuleSetRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     */
    public function getByCode(string $code): RuleSetRecord
    {
        $record = $this->ruleSetRepository->findByCode($code);
        if ($record === null) {
            throw new CardNotFoundException('Card ruleset was not found');
        }

        return $record;
    }

    /**
     * Возвращает список систем правил по id ASC.
     *
     * @param bool $includeInactive Включать ли выключенные.
     *
     * @return array<int, RuleSetRecord> Записи.
     */
    public function getList(bool $includeInactive = false): array
    {
        return $this->ruleSetRepository->findAll($includeInactive);
    }

    /**
     * Валидирует сырой манифест.
     *
     * @param array<string, mixed> $data Сырой манифест.
     *
     * @return RuleSetManifest Канонический DTO.
     */
    public function validateManifest(array $data): RuleSetManifest
    {
        return $this->validator->validateManifest($data);
    }

    /**
     * Объединяет поля и блоки выбранных типов.
     *
     * @param string $ruleset Код системы правил.
     * @param array<int, mixed> $types Коды типов.
     * @param array<int, string> $allowedInactiveTypes Прежние неактивные типы карты.
     *
     * @return TypeSchema Объединённая схема.
     */
    public function resolveTypes(string $ruleset, array $types, array $allowedInactiveTypes = []): TypeSchema
    {
        return $this->resolveTypesForManifest(
            $this->getByCode($ruleset)->getManifest(),
            $types,
            $allowedInactiveTypes,
        );
    }

    /**
     * Объединяет поля и блоки типов по уже загруженному манифесту.
     *
     * @param RuleSetManifest $manifest Манифест системы правил.
     * @param array<int, mixed> $types Коды типов.
     * @param array<int, string> $allowedInactiveTypes Прежние неактивные типы карты.
     *
     * @return TypeSchema Объединённая схема.
     */
    public function resolveTypesForManifest(
        RuleSetManifest $manifest,
        array $types,
        array $allowedInactiveTypes = [],
    ): TypeSchema {
        return $this->typeSchemaMerger->merge($manifest, $types, $allowedInactiveTypes);
    }

    /**
     * Вставляет манифест, если строки с его кодом ещё нет.
     *
     * @param RuleSetManifest $manifest Уже провалидированный манифест.
     *
     * @return bool true, если строка вставлена.
     */
    public function ensureManifest(RuleSetManifest $manifest): bool
    {
        if ($this->hasCode($manifest->getCode())) {
            return false;
        }

        $this->ruleSetRepository->add($manifest, true);

        return true;
    }

    /**
     * Проверяет наличие строки по коду, не перезаписывая битый stored-манифест.
     *
     * @param string $code Код системы.
     *
     * @return bool true, если строка уже есть.
     */
    private function hasCode(string $code): bool
    {
        try {
            return $this->ruleSetRepository->findByCode($code) !== null;
        } catch (RuleSetManifestInvalidException) {
            return true;
        }
    }
}
