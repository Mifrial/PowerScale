<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// HTTP-сценарий набора карт: чтение, снимок и три мутации.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\AddGameWorldMapInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameWorldMapInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameWorldMapListInput;
use Mifrial\Roleplay\Game\Dto\Action\RemoveGameWorldMapInput;
use Mifrial\Roleplay\Game\Dto\Action\UpdateGameWorldMapInput;

/**
 * HTTP-сценарий набора карт игры.
 */
final class GameMapHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Актор.
     * @param GameMapService $maps Сервис набора.
     * @param GameMapViewAssembler $views JSON.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly GameMapService $maps,
        private readonly GameMapViewAssembler $views,
    ) {
    }

    /**
     * Строки набора, видимые актору.
     *
     * @param GetGameWorldMapListInput $input JSON.
     *
     * @return array<string, mixed> Список.
     */
    public function list(GetGameWorldMapListInput $input): array
    {
        return $this->listOf($this->actor(), $input->gameId);
    }

    /**
     * Снимок одной карты набора.
     *
     * @param GetGameWorldMapInput $input JSON.
     *
     * @return array<string, mixed> Строка и снимок.
     */
    public function get(GetGameWorldMapInput $input): array
    {
        $snapshot = $this->maps->snapshot(
            $this->actor(),
            $input->gameId,
            $input->worldMapId,
            $input->variantId->isPresent() ? $input->variantId->getValue() : null,
        );

        return [
            'row' => $this->views->assembleRow($snapshot['row'], $snapshot['map']),
            'map' => $snapshot['map'],
        ];
    }

    /**
     * Добавляет карту в набор.
     *
     * @param AddGameWorldMapInput $input JSON.
     *
     * @return array<string, mixed> Список.
     */
    public function add(AddGameWorldMapInput $input): array
    {
        $actor = $this->actor();
        $this->maps->add($actor, $input->gameId, $input->mapId);

        return $this->listOf($actor, $input->gameId);
    }

    /**
     * Убирает карту из набора.
     *
     * @param RemoveGameWorldMapInput $input JSON.
     *
     * @return array<string, mixed> Список.
     */
    public function remove(RemoveGameWorldMapInput $input): array
    {
        $actor = $this->actor();
        $this->maps->remove($actor, $input->gameId, $input->worldMapId);

        return $this->listOf($actor, $input->gameId);
    }

    /**
     * Меняет видимость или текущесть карты.
     *
     * @param UpdateGameWorldMapInput $input JSON.
     *
     * @return array<string, mixed> Список.
     */
    public function update(UpdateGameWorldMapInput $input): array
    {
        $actor = $this->actor();
        $this->maps->update(
            $actor,
            $input->gameId,
            $input->worldMapId,
            $input->visibility->isPresent() ? $input->visibility->getValue() : null,
            $input->isCurrent->isPresent() ? $input->isCurrent->getValue() : null,
        );

        return $this->listOf($actor, $input->gameId);
    }

    /**
     * Список строк набора.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     *
     * @return array<string, mixed> Список.
     */
    private function listOf(RequestActor $actor, int $gameId): array
    {
        $result = $this->maps->rows($actor, $gameId);

        return [
            'maps' => $this->views->assembleRows($result['rows'], $result['canManage']),
            'canManage' => $result['canManage'],
        ];
    }

    /**
     * Текущий актор.
     *
     * @return RequestActor Актор.
     */
    private function actor(): RequestActor
    {
        return $this->userAccess->requireActor();
    }
}
