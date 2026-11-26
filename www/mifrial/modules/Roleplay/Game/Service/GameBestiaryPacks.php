<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks;
use Mifrial\Roleplay\Game\Dto\BestiaryPackAttachmentView;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameBestiaryPackRepository;

/**
 * Подключение вариаций паков бестиария к игре.
 */
final class GameBestiaryPacks
{
    /**
     * Создаёт сценарий.
     *
     * @param GameBestiaryPackRepository $repository Подключения.
     * @param IBestiaryGameScope $scope Доступ к игре.
     * @param IBestiaryPacks $packs Порт паков.
     * @param GameWorldGate $worldGate Мир и ревизия игры.
     *
     * @return void
     */
    public function __construct(
        private readonly GameBestiaryPackRepository $repository,
        private readonly IBestiaryGameScope $scope,
        private readonly IBestiaryPacks $packs,
        private readonly GameWorldGate $worldGate,
    ) {
    }

    /**
     * Подключает вариацию пака к игре.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация.
     * @param RequestActor $actor Актор.
     *
     * @return BestiaryPackAttachmentView Подключение.
     *
     * @throws GameInvalidException Если пак/вариация неактивны.
     * @throws GameNotFoundException Если игра недоступна или закрыта для записи.
     */
    public function attach(int $gameId, int $variationId, RequestActor $actor): BestiaryPackAttachmentView
    {
        $this->assertWritable($gameId, $actor);
        $variation = $this->packs->getVariationForActor($variationId, $actor->getUserId());
        if ($variation === null) {
            throw new GameNotFoundException('Bestiary variation was not found');
        }

        if (!$this->repository->has($gameId, $variationId)) {
            if (!$variation->isActive() || !$variation->isPackActive()) {
                throw new GameInvalidException('Inactive pack variation cannot be attached');
            }

            $this->assertGameWorld($gameId);
            $this->repository->attach($gameId, $variationId);
        }

        return new BestiaryPackAttachmentView($gameId, $variation);
    }

    /**
     * Отключает вариацию от игры.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws GameNotFoundException Если игра недоступна или закрыта для записи.
     */
    public function detach(int $gameId, int $variationId, RequestActor $actor): void
    {
        $this->assertWritable($gameId, $actor);
        $this->repository->detach($gameId, $variationId);
    }

    /**
     * Список подключённых вариаций.
     *
     * @param int $gameId Игра.
     * @param RequestActor $actor Актор.
     *
     * @return array<int, BestiaryPackAttachmentView> Подключения.
     *
     * @throws GameNotFoundException Если актор не ведущий.
     */
    public function listForGame(int $gameId, RequestActor $actor): array
    {
        $this->assertReadable($gameId, $actor);
        $views = [];
        foreach ($this->repository->variationIdsForGame($gameId) as $variationId) {
            $variation = $this->packs->getVariationForActor($variationId, $actor->getUserId());
            if ($variation !== null) {
                $views[] = new BestiaryPackAttachmentView($gameId, $variation);
            }
        }

        return $views;
    }

    /**
     * Id подключённых активных вариаций для пикера.
     *
     * @param int $gameId Игра.
     * @param RequestActor $actor Актор.
     *
     * @return array<int, int> Id вариаций.
     */
    public function activeVariationIds(int $gameId, RequestActor $actor): array
    {
        $ids = [];
        foreach ($this->repository->variationIdsForGame($gameId) as $variationId) {
            $variation = $this->packs->getVariationForActor($variationId, $actor->getUserId());
            if ($variation !== null && $variation->isActive() && $variation->isPackActive()) {
                $ids[] = $variationId;
            }
        }

        return $ids;
    }

    /**
     * Проверка права спавна из вариации.
     *
     * @param int $gameId Игра.
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws GameInvalidException Если вариация отключена или существо не входит в неё.
     */
    public function assertSpawnAllowed(int $gameId, int $variationId, int $creatureId, RequestActor $actor): void
    {
        if (!$this->repository->has($gameId, $variationId)) {
            throw new GameInvalidException('Bestiary variation is not attached to this game');
        }

        $variation = $this->packs->getVariationForActor($variationId, $actor->getUserId());
        if ($variation === null || !$variation->isActive() || !$variation->isPackActive()) {
            throw new GameInvalidException('Bestiary variation or pack is inactive');
        }

        if (!$this->packs->isCreatureInVariation($creatureId, $variationId)) {
            throw new GameInvalidException('Creature is not in this bestiary variation');
        }
    }

    /**
     * Проверяет мир и ревизию самой игры; метки вариации не сверяются.
     *
     * @param int $gameId Игра.
     *
     * @return void
     *
     * @throws GameNotFoundException Если игры нет.
     * @throws GameInvalidException Если мир выключен или ревизии нет.
     */
    private function assertGameWorld(int $gameId): void
    {
        $rules = $this->scope->gameRules($gameId);
        if ($rules === null) {
            throw new GameNotFoundException();
        }

        $this->worldGate->requireCode($rules['spaceId'], $rules['revision']);
    }

    /**
     * Ведущий открытой игры.
     *
     * @param int $gameId Игра.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws GameNotFoundException Если доступ закрыт.
     */
    private function assertWritable(int $gameId, RequestActor $actor): void
    {
        if (!$this->scope->isGameEditor($gameId, $actor->getUserId())) {
            throw new GameNotFoundException();
        }

        if (!$this->scope->isGameOpen($gameId)) {
            throw new GameInvalidException('Completed game cannot change bestiary packs');
        }
    }

    /**
     * Ведущий игры (чтение доступно и после завершения).
     *
     * @param int $gameId Игра.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws GameNotFoundException Если доступ закрыт.
     */
    private function assertReadable(int $gameId, RequestActor $actor): void
    {
        if (!$this->scope->isGameEditor($gameId, $actor->getUserId())) {
            throw new GameNotFoundException();
        }
    }
}
