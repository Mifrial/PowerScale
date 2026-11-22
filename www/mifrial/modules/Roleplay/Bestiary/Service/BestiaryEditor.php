<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureNew;
use Mifrial\Roleplay\Bestiary\Dto\BestiaryCreatureRecord;
use Mifrial\Roleplay\Bestiary\Enum\BestiaryScope;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryConflictException;
use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;

/**
 * Сценарии редактора существа: из расы, из существа, правка и публикация.
 */
final class BestiaryEditor
{
    /**
     * Создаёт редактор.
     *
     * @param IBestiaryCreatures $creatures Хранение существ.
     * @param BestiaryAccess $access Проверка прав.
     * @param ICharacterRuleSlices $ruleSlices Срезы правил.
     * @param IBestiaryGameScope $gameScope Игровая область.
     *
     * @return void
     */
    public function __construct(
        private readonly IBestiaryCreatures $creatures,
        private readonly BestiaryAccess $access,
        private readonly ICharacterRuleSlices $ruleSlices,
        private readonly IBestiaryGameScope $gameScope,
    ) {
    }

    /**
     * Создаёт существо из расы.
     *
     * @param array<string, mixed> $fields Поля входа.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryInvalidException Если метки, раса или лист не годятся.
     */
    public function createFromRace(array $fields, RequestActor $actor): BestiaryCreatureRecord
    {
        $scope = BestiaryScope::fromInput($fields['scope']);
        $gameId = $fields['gameId'] ?? null;
        $this->access->assertCanCreate($scope, $actor, is_int($gameId) ? $gameId : null);
        $rules = $this->resolveRules($scope, $fields);
        $this->assertBaseRace($fields['baseRaceCode'], $rules['spaceId'], $rules['revision']);

        return $this->creatures->create(
            BestiaryCreatureNew::fromNormalized(array_merge($fields, $rules)),
            $this->tags($fields),
        );
    }

    /**
     * Создаёт существо копией другого, на его ревизии.
     *
     * @param int $sourceId Исходное существо.
     * @param array<string, mixed> $fields Поля входа.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryCreatureRecord Строка.
     *
     * @throws BestiaryInvalidException Если метки, лист или ревизия не годятся.
     */
    public function createFromCreature(
        int $sourceId,
        array $fields,
        RequestActor $actor,
    ): BestiaryCreatureRecord {
        $scope = BestiaryScope::fromInput($fields['scope']);
        $gameId = $fields['gameId'] ?? null;
        $gameId = is_int($gameId) ? $gameId : null;
        $this->access->assertCanCreate($scope, $actor, $gameId);
        $source = $this->creatures->getForActor($sourceId, $actor->getUserId(), $gameId);
        $rules = $this->sourceRules($source, $scope, $gameId);

        return $this->creatures->create(
            BestiaryCreatureNew::fromNormalized(array_merge($fields, $rules, [
                'choices' => $source->getVersion()['choices'] ?? [],
                'baseRaceCode' => $source->getBaseRaceCode(),
                'sourceCreatureId' => $source->getId(),
            ])),
            $this->tags($fields),
        );
    }

    /**
     * Правит choices с CAS по ожидаемой версии.
     *
     * @param int $id Существо.
     * @param int $expectedVersion Ожидаемая версия из входа.
     * @param array<string, mixed> $choices Новые choices.
     * @param array<string, mixed>|null $meta Описание или null.
     * @param RequestActor $actor Актор.
     * @param array<mixed>|null $tags Сырые теги или null, если не меняются.
     *
     * @return BestiaryCreatureRecord Строка после записи.
     *
     * @throws BestiaryConflictException Если версия устарела.
     */
    public function update(
        int $id,
        int $expectedVersion,
        array $choices,
        ?array $meta,
        RequestActor $actor,
        ?array $tags = null,
    ): BestiaryCreatureRecord {
        $record = $this->creatures->get($id);
        $this->access->assertCanWrite($record, $actor);
        if ($record->getActualVersion() !== $expectedVersion) {
            throw new BestiaryConflictException();
        }

        return $this->creatures->save($record, $choices, $meta, $tags);
    }

    /**
     * Публикует копию в личную или общую область, не трогая исходник.
     *
     * @param int $id Исходное существо.
     * @param BestiaryScope $target Целевая область.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryCreatureRecord Новая строка.
     *
     * @throws BestiaryInvalidException Если исходная строка битая.
     */
    public function publish(int $id, BestiaryScope $target, RequestActor $actor): BestiaryCreatureRecord
    {
        $source = $this->creatures->getForActor($id, $actor->getUserId());
        $this->access->assertCanCreate($target, $actor, null);
        $version = $source->getVersion();

        return $this->creatures->create(BestiaryCreatureNew::fromNormalized([
            'name' => $source->getName(),
            'scope' => $target->value,
            'ownerId' => $target === BestiaryScope::Personal
                ? ($source->getOwnerId() ?? $actor->getUserId())
                : null,
            'gameId' => null,
            'baseRaceCode' => $source->getBaseRaceCode(),
            'sourceCreatureId' => $source->getId(),
            'choices' => $version['choices'] ?? [],
            'spaceId' => $version['spaceId'] ?? null,
            'revision' => $version['rulesRevision'] ?? null,
            'spaceCode' => $version['spaceCode'] ?? null,
        ]));
    }

    /**
     * Сырые теги из полей входа.
     *
     * @param array<string, mixed> $fields Поля.
     *
     * @return array<mixed>|null Теги или null.
     */
    private function tags(array $fields): ?array
    {
        $tags = $fields['tags'] ?? null;

        return is_array($tags) ? $tags : null;
    }

    /**
     * Метки мира и ревизии для новой записи.
     *
     * @param BestiaryScope $scope Область.
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return array{spaceId: int, revision: int, spaceCode: string} Метки.
     *
     * @throws BestiaryInvalidException Если игры или ревизии нет.
     */
    private function resolveRules(BestiaryScope $scope, array $fields): array
    {
        if ($scope === BestiaryScope::Game) {
            return $this->gameRules($fields);
        }

        $spaceId = $fields['spaceId'] ?? null;
        $revision = $fields['revision'] ?? null;
        if (!is_int($spaceId) || !is_int($revision)) {
            throw new BestiaryInvalidException('Space and revision are required');
        }

        try {
            $slice = $this->ruleSlices->get($spaceId, $revision);
        } catch (ActionException $exception) {
            throw new BestiaryInvalidException('Creature revision was not found', $exception);
        }

        return [
            'spaceId' => $spaceId,
            'revision' => $revision,
            'spaceCode' => $slice->getSpaceCode(),
        ];
    }

    /**
     * Метки правил игры из порта Game.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return array{spaceId: int, revision: int, spaceCode: string} Метки.
     *
     * @throws BestiaryInvalidException Если игры нет.
     */
    private function gameRules(array $fields): array
    {
        $gameId = $fields['gameId'] ?? null;
        if (!is_int($gameId)) {
            throw new BestiaryInvalidException('Game is required');
        }

        $rules = $this->gameScope->gameRules($gameId);
        if ($rules === null) {
            throw new BestiaryInvalidException('Game rules were not found');
        }

        return $rules;
    }

    /**
     * Метки существующего существа; для игры сверяются с ревизией игры.
     *
     * @param BestiaryCreatureRecord $source Существо.
     * @param BestiaryScope $scope Целевая область.
     * @param int|null $gameId Игра из входа.
     *
     * @return array{spaceId: int, revision: int, spaceCode: string} Метки.
     *
     * @throws BestiaryInvalidException Если лист битый или ревизии не совпадают.
     */
    private function sourceRules(BestiaryCreatureRecord $source, BestiaryScope $scope, ?int $gameId): array
    {
        $version = $source->getVersion();
        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        $spaceCode = $version['spaceCode'] ?? null;
        if (!is_int($spaceId) || !is_int($revision) || !is_string($spaceCode)) {
            throw new BestiaryInvalidException('Source creature has no revision labels');
        }

        if ($scope !== BestiaryScope::Game) {
            return ['spaceId' => $spaceId, 'revision' => $revision, 'spaceCode' => $spaceCode];
        }

        $rules = $this->gameScope->gameRules($gameId);
        if (
            $rules === null
            || $rules['spaceId'] !== $spaceId
            || $rules['revision'] !== $revision
        ) {
            throw new BestiaryInvalidException('Source creature is from another game revision');
        }

        return $rules;
    }

    /**
     * Проверяет, что раса-основа есть в ревизии.
     *
     * @param string|null $baseRaceCode Код расы или null.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return void
     *
     * @throws BestiaryInvalidException Если расы нет в ревизии.
     */
    private function assertBaseRace(?string $baseRaceCode, int $spaceId, int $revision): void
    {
        if ($baseRaceCode === null) {
            return;
        }

        try {
            $slice = $this->ruleSlices->get($spaceId, $revision);
        } catch (ActionException $exception) {
            throw new BestiaryInvalidException('Creature revision was not found', $exception);
        }

        foreach ($slice->getLiveRules() as $rule) {
            if ($rule->getCode() === $baseRaceCode && $rule->getType() === 'race') {
                return;
            }
        }

        throw new BestiaryInvalidException('Base race is not in the revision');
    }
}
