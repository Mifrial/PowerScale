<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackQuery;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackRecord;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackVariationRecord;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackCreatureRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackRepository;

/**
 * CRUD паков и публичный порт чтения вариаций для B7.
 */
final class BestiaryPacks implements IBestiaryPacks
{
    /**
     * Создаёт сценарий.
     *
     * @param BestiaryPackRepository $packs Паки.
     * @param BestiaryPackAccess $access Права.
     * @param BestiaryPackVariations $variations Вариации.
     * @param BestiaryPackCreatureRepository $members Вхождения.
     *
     * @return void
     */
    public function __construct(
        private readonly BestiaryPackRepository $packs,
        private readonly BestiaryPackAccess $access,
        private readonly BestiaryPackVariations $variations,
        private readonly BestiaryPackCreatureRepository $members,
    ) {
    }

    /**
     * Создаёт пак в личной или общей области.
     *
     * @param string $code Код.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $icon Иконка.
     * @param string $scope Область.
     * @param int $sortOrder Порядок.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackRecord Пак.
     *
     * @throws BestiaryInvalidException Если код/имя/область некорректны.
     */
    public function create(
        string $code,
        string $name,
        string $description,
        string $icon,
        string $scope,
        int $sortOrder,
        RequestActor $actor,
    ): BestiaryPackRecord {
        $parsedScope = BestiaryScope::fromInput($scope);
        $this->access->assertCanCreate($scope, $actor);
        $code = trim($code);
        $name = trim($name);
        if ($code === '' || $name === '' || strlen($code) > 64 || mb_strlen($name) > 255) {
            throw new BestiaryInvalidException('Pack code and name are required');
        }

        $ownerId = $parsedScope === BestiaryScope::Personal ? $actor->getUserId() : null;
        $existing = $this->packs->findByScopeAndCode($parsedScope->value, $code, $ownerId);
        if ($existing !== null) {
            throw new BestiaryConflictException('Pack code is already used');
        }

        return $this->packs->add($code, $name, $description, $icon, $parsedScope->value, $ownerId, $sortOrder);
    }

    /**
     * Обновляет редактируемые поля пака.
     *
     * @param int $packId Пак.
     * @param string $name Название.
     * @param string $description Описание.
     * @param string $icon Иконка.
     * @param int $sortOrder Порядок.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackRecord Пак.
     *
     * @throws BestiaryInvalidException Если имя пустое.
     */
    public function update(
        int $packId,
        string $name,
        string $description,
        string $icon,
        int $sortOrder,
        RequestActor $actor,
    ): BestiaryPackRecord {
        $pack = $this->getForActor($packId, $actor);
        $this->access->assertCanWrite($pack, $actor);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new BestiaryInvalidException('Pack name is required');
        }

        return $this->packs->update($packId, $name, $description, $icon, $sortOrder, DateTime::now());
    }

    /**
     * Включает или выключает пак.
     *
     * @param int $packId Пак.
     * @param bool $active Активность.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackRecord Пак.
     */
    public function setActive(int $packId, bool $active, RequestActor $actor): BestiaryPackRecord
    {
        $pack = $this->getForActor($packId, $actor);
        $this->access->assertCanWrite($pack, $actor);

        return $this->packs->setActive($packId, $active, DateTime::now());
    }

    /**
     * Пак с проверкой чтения.
     *
     * @param int $packId Пак.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackRecord Пак.
     */
    public function getForActor(int $packId, RequestActor $actor): BestiaryPackRecord
    {
        $pack = $this->packs->getById($packId);
        $this->access->assertCanRead($pack, $actor);

        return $pack;
    }

    /**
     * Пак с проверкой права записи.
     *
     * @param int $packId Пак.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackRecord Пак.
     */
    public function getWritable(int $packId, RequestActor $actor): BestiaryPackRecord
    {
        $pack = $this->getForActor($packId, $actor);
        $this->access->assertCanWrite($pack, $actor);

        return $pack;
    }

    /**
     * Страница паков, доступных актору.
     *
     * @param BestiaryPackQuery $query Фильтр.
     * @param RequestActor $actor Актор.
     *
     * @return array<int, BestiaryPackRecord> Паки.
     *
     * @throws BestiaryInvalidException Если фильтр битый.
     */
    public function findPage(BestiaryPackQuery $query, RequestActor $actor): array
    {
        $ownerId = $query->scope === BestiaryScope::Personal->value ? $actor->getUserId() : null;
        $effective = new BestiaryPackQuery(
            $query->scope,
            $ownerId,
            $query->query,
            $query->cursor,
            $query->limit,
        );

        return $this->packs->findPage($effective);
    }

    /**
     * Число паков по фильтру.
     *
     * @param BestiaryPackQuery $query Фильтр.
     * @param RequestActor $actor Актор.
     *
     * @return int Число.
     *
     * @throws BestiaryInvalidException Если фильтр битый.
     */
    public function count(BestiaryPackQuery $query, RequestActor $actor): int
    {
        $ownerId = $query->scope === BestiaryScope::Personal->value ? $actor->getUserId() : null;

        return $this->packs->count(new BestiaryPackQuery(
            $query->scope,
            $ownerId,
            $query->query,
            $query->cursor,
            $query->limit,
        ));
    }

    /**
     * Вариация, доступная актору на чтение.
     *
     * @param int $variationId Вариация.
     * @param int $userId Актор.
     *
     * @return BestiaryPackVariationRecord|null Запись или null.
     */
    public function getVariationForActor(int $variationId, int $userId): ?BestiaryPackVariationRecord
    {
        return $this->variations->findForActor(
            $variationId,
            new RequestActor($userId, [], false),
        );
    }

    /**
     * Id существ вариации.
     *
     * @param int $variationId Вариация.
     *
     * @return array<int, int> Id.
     */
    public function creatureIdsForVariation(int $variationId): array
    {
        return $this->members->creatureIdsForVariation($variationId);
    }

    /**
     * Входит ли существо в вариацию.
     *
     * @param int $creatureId Существо.
     * @param int $variationId Вариация.
     *
     * @return bool true, если входит.
     */
    public function isCreatureInVariation(int $creatureId, int $variationId): bool
    {
        return $this->members->isCreatureInVariation($creatureId, $variationId);
    }
}
