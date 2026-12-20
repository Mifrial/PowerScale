<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies -- чтения и записи одной сцены.
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods -- один HTTP-порт сцены.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\AddGameScenePieceInput;
use Mifrial\Roleplay\Game\Dto\Action\CopyGameSceneInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneFogInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneGeometryInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameScenePiecesInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneRosterInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameScenesInput;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneStateInput;
use Mifrial\Roleplay\Game\Dto\Action\MoveGameScenePieceInput;
use Mifrial\Roleplay\Game\Dto\Action\RemoveGameScenePieceInput;
use Mifrial\Roleplay\Game\Dto\Action\ResetGameSceneFogInput;
use Mifrial\Roleplay\Game\Dto\Action\SaveGameSceneInput;
use Mifrial\Roleplay\Game\Dto\Action\SetCurrentGameSceneInput;
use Mifrial\Roleplay\Game\Dto\Action\SetGameSceneFogOptionsInput;
use Mifrial\Roleplay\Game\Dto\Action\SetGameSceneGridOptionsInput;
use Mifrial\Roleplay\Game\Dto\Action\SetGameScenePhaseInput;
use Mifrial\Roleplay\Game\Dto\Action\SetGameScenePieceVisibilityInput;
use Mifrial\Roleplay\Game\Dto\Action\SetGameScenePolicyInput;
use Mifrial\Roleplay\Game\Dto\Action\SetGameSceneRosterInput;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Exception\GameScenePolicyConflictException;
use Mifrial\Roleplay\Game\Interface\Service\IGameBattles;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;

/**
 * HTTP-сценарий игровой сцены.
 *
 * Чтения отдают только видимое актору, записи проверяют версии и права.
 * Ответы мутаций минимальные: версия и изменённая сущность.
 */
final class GameSceneHttp
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Актор.
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneCopy $copyService Копирование локации.
     * @param GameSceneSaveService $saveService Сохранение геометрии.
     * @param GameSceneDetailService $detailService Снимок геометрии.
     * @param GameSceneRepository $scenes Сцены.
     * @param GameSceneState $state Фазы.
     * @param GameSceneRoster $roster Состав.
     * @param GameScenePieces $pieces Фигуры.
     * @param GameScenePieceReader $reader Чтение фигур.
     * @param GameSceneViewAssembler $views JSON.
     * @param IGameBattles $battles Бои.
     * @param GameScenePolicy $policy Политика сцены.
     * @param GameSceneMasterMove $masterMove Перенос ведущего.
     * @param GameSceneAppearances $appearances Внешность фигур.
     * @param GameSceneFogViewer $fogViewer Чтение тумана.
     * @param GameSceneFogSettings $fogSettings Настройки тумана.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly GameSceneAccess $access,
        private readonly GameSceneCopy $copyService,
        private readonly GameSceneSaveService $saveService,
        private readonly GameSceneDetailService $detailService,
        private readonly GameSceneRepository $scenes,
        private readonly GameSceneState $state,
        private readonly GameSceneRoster $roster,
        private readonly GameScenePieces $pieces,
        private readonly GameScenePieceReader $reader,
        private readonly GameSceneViewAssembler $views,
        private readonly IGameBattles $battles,
        private readonly GameScenePolicy $policy,
        private readonly GameSceneMasterMove $masterMove,
        private readonly GameSceneAppearances $appearances,
        private readonly GameSceneFogViewer $fogViewer,
        private readonly GameSceneFogSettings $fogSettings,
    ) {
    }

    /**
     * Сцены игры.
     *
     * @param GetGameScenesInput $input JSON.
     *
     * @return array<string, mixed> Список сцен.
     *
     * @throws GameNotFoundException Если игра скрыта.
     */
    public function list(GetGameScenesInput $input): array
    {
        $this->access->requireGameForView($this->actor(), $input->gameId);
        $scenes = array_map(
            fn (GameSceneRecord $scene): array => $this->views->assembleScene($scene),
            $this->scenes->findByGame($input->gameId),
        );

        return ['gameId' => $input->gameId, 'scenes' => $scenes];
    }

    /**
     * Геометрия сцены и зоны.
     *
     * @param GetGameSceneGeometryInput $input JSON.
     *
     * @return array<string, mixed> Снимок.
     */
    public function geometry(GetGameSceneGeometryInput $input): array
    {
        return $this->views->assembleGeometry(
            $this->detailService->load($this->actor(), $input->sceneId),
        );
    }

    /**
     * Статус, версии и текущесть.
     *
     * @param GetGameSceneStateInput $input JSON.
     *
     * @return array<string, mixed> Состояние.
     *
     * @throws GameNotFoundException Если сцена скрыта.
     */
    public function state(GetGameSceneStateInput $input): array
    {
        $actor = $this->actor();
        $scene = $this->access->requireSceneForView($actor, $input->sceneId);

        return [
            'sceneId' => $scene->getId(),
            'gameId' => $scene->getGameId(),
            'status' => $scene->getStatus(),
            'stateVersion' => $scene->getStateVersion(),
            'geometryVersion' => $scene->getGeometryVersion(),
            'isCurrent' => $scene->isCurrent(),
            'isEnabled' => $scene->isEnabled(),
            'fogEnabled' => $scene->isFogEnabled(),
            'fogUnknownZone' => $scene->isFogUnknownZone(),
            'canEdit' => $this->access->canEdit($actor, $scene),
        ];
    }

    /**
     * Туман войны для актора: маски, воспоминания и признак ведущего.
     *
     * @param GetGameSceneFogInput $input JSON.
     *
     * @return array<string, mixed> Состояние тумана.
     *
     * @throws GameNotFoundException Если сцена скрыта.
     */
    public function getFog(GetGameSceneFogInput $input): array
    {
        $actor = $this->actor();
        $scene = $this->access->requireSceneForView($actor, $input->sceneId);

        return $this->fogViewer->state($actor, $scene, $input->observerPieceId);
    }

    /**
     * Меняет настройки тумана сцены.
     *
     * @param SetGameSceneFogOptionsInput $input JSON.
     *
     * @return array<string, mixed> Версия и настройки.
     *
     * @throws GameInvalidException Если сцена не assisted или завершена.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setFogOptions(SetGameSceneFogOptionsInput $input): array
    {
        $scene = $this->fogSettings->setOptions(
            $this->actor(),
            $input->sceneId,
            $input->expectedStateVersion,
            $input->fogEnabled,
            $input->fogUnknownZone,
        );

        return [
            'stateVersion' => $scene->getStateVersion(),
            'fogEnabled' => $scene->isFogEnabled(),
            'fogUnknownZone' => $scene->isFogUnknownZone(),
        ];
    }

    /**
     * Сбрасывает разведанное и воспоминания сцены.
     *
     * @param ResetGameSceneFogInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если сцена завершена.
     */
    public function resetFog(ResetGameSceneFogInput $input): array
    {
        $scene = $this->fogSettings->reset($this->actor(), $input->sceneId);

        return [
            'sceneId' => $scene->getId(),
            'fogEnabled' => $scene->isFogEnabled(),
            'fogUnknownZone' => $scene->isFogUnknownZone(),
        ];
    }

    /**
     * Видимые фигуры сцены.
     *
     * @param GetGameScenePiecesInput $input JSON.
     *
     * @return array<string, mixed> Фигуры.
     *
     * @throws GameInvalidException Если id недопустим.
     */
    public function pieces(GetGameScenePiecesInput $input): array
    {
        return [
            'sceneId' => $input->sceneId,
            'pieces' => $this->reader->load($this->actor(), $input->sceneId, $this->pieceIds($input->ids)),
        ];
    }

    /**
     * Состав сцены: персонажи и NPC.
     *
     * @param GetGameSceneRosterInput $input JSON.
     *
     * @return array<string, mixed> Состав.
     */
    public function roster(GetGameSceneRosterInput $input): array
    {
        return [
            'sceneId' => $input->sceneId,
            'roster' => $this->reader->loadRoster($this->actor(), $input->sceneId),
        ];
    }

    /**
     * Копия локации в игру.
     *
     * @param CopyGameSceneInput $input JSON.
     *
     * @return array<string, mixed> Новая сцена.
     */
    public function copy(CopyGameSceneInput $input): array
    {
        return $this->views->assembleGeometry(
            $this->copyService->copy($this->actor(), $input->gameId, $input->locationId, $input->name),
        );
    }

    /**
     * Сохранение геометрии.
     *
     * @param SaveGameSceneInput $input JSON.
     *
     * @return array<string, mixed> Новая версия.
     *
     * @throws SceneInvalidException Если снимок недопустим.
     * @throws GameSceneConflictException Если версия геометрии устарела.
     * @throws GameInvalidException Если сцена завершена.
     */
    public function save(SaveGameSceneInput $input): array
    {
        return [
            'geometryVersion' => $this->saveService->save(
                $this->actor(),
                $input->sceneId,
                $input->expectedGeometryVersion,
                $input->scene,
            ),
        ];
    }

    /**
     * Смена фазы.
     *
     * @param SetGameScenePhaseInput $input JSON.
     *
     * @return array<string, mixed> Версия и фаза.
     *
     * @throws GameInvalidException Если переход недопустим.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setPhase(SetGameScenePhaseInput $input): array
    {
        $scene = $this->state->setPhase(
            $this->actor(),
            $input->sceneId,
            $input->expectedStateVersion,
            $input->phase,
        );
        if ($input->phase === 'finished') {
            $this->battles->endByScene($scene->getGameId(), $scene->getId());
        }

        return ['stateVersion' => $scene->getStateVersion(), 'status' => $scene->getStatus()];
    }

    /**
     * Настройки сетки.
     *
     * @param SetGameSceneGridOptionsInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setGridOptions(SetGameSceneGridOptionsInput $input): array
    {
        $scene = $this->state->setGridOptions(
            $this->actor(),
            $input->sceneId,
            $input->expectedStateVersion,
            $input->showGrid,
            $input->snapToGrid,
        );

        return [
            'stateVersion' => $scene->getStateVersion(),
            'showGrid' => $scene->isShowGrid(),
            'snapToGrid' => $scene->isSnapToGrid(),
        ];
    }

    /**
     * Смена политики сцены.
     *
     * @param SetGameScenePolicyInput $input JSON.
     *
     * @return array<string, mixed> Версия и политика.
     *
     * @throws GameInvalidException Если политика или фаза недопустимы.
     * @throws GameScenePolicyConflictException Если фигуры мешают движению.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setPolicy(SetGameScenePolicyInput $input): array
    {
        $scene = $this->policy->set(
            $this->actor(),
            $input->sceneId,
            $input->expectedStateVersion,
            $input->policy,
        );

        return [
            'stateVersion' => $scene->getStateVersion(),
            'battlegroundPolicy' => $scene->getBattlegroundPolicy(),
        ];
    }

    /**
     * Текущая сцена.
     *
     * @param SetCurrentGameSceneInput $input JSON.
     *
     * @return array<string, mixed> Текущесть.
     *
     * @throws GameInvalidException Если фаза не допускает текущесть.
     */
    public function setCurrent(SetCurrentGameSceneInput $input): array
    {
        $scene = $this->state->setCurrent($this->actor(), $input->sceneId);

        return ['sceneId' => $scene->getId(), 'isCurrent' => $scene->isCurrent()];
    }

    /**
     * Замена состава.
     *
     * @param SetGameSceneRosterInput $input JSON.
     *
     * @return array<string, mixed> Версия и состав.
     *
     * @throws GameInvalidException Если состав недопустим.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setRoster(SetGameSceneRosterInput $input): array
    {
        $actor = $this->actor();
        $this->roster->setRoster(
            $actor,
            $input->sceneId,
            $input->expectedStateVersion,
            $this->rosterEntries($input->roster),
        );

        return [
            'stateVersion' => $this->scenes->getById($input->sceneId)->getStateVersion(),
            'roster' => $this->reader->loadRoster($actor, $input->sceneId),
        ];
    }

    /**
     * Новая фигура.
     *
     * @param AddGameScenePieceInput $input JSON.
     *
     * @return array<string, mixed> Фигура и версия состояния.
     *
     * @throws GameInvalidException Если вид или подпись недопустимы.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function addPiece(AddGameScenePieceInput $input): array
    {
        $piece = $this->pieces->addPiece(
            $this->actor(),
            $input->sceneId,
            $input->expectedStateVersion,
            $input->pieceKind,
            $input->npcId,
            trim($input->label ?? ''),
        );

        return [
            'piece' => $this->views->assemblePiece($piece, true, $this->appearances->forPiece($piece)),
            'stateVersion' => $this->scenes->getById($piece->getSceneId())->getStateVersion(),
        ];
    }

    /**
     * Движение фигуры.
     *
     * @param MoveGameScenePieceInput $input JSON.
     *
     * @return array<string, mixed> Фигура после записи.
     *
     * @throws GameInvalidException Если координаты недопустимы.
     * @throws GameSceneConflictException Если версия фигуры устарела.
     */
    public function movePiece(MoveGameScenePieceInput $input): array
    {
        $piece = $input->override
            ? $this->masterMove->move(
                $this->actor(),
                $input->pieceId,
                $input->expectedPieceVersion,
                $input->boardId,
                $input->x,
                $input->y,
                $input->facing,
                $input->surfaceLevel,
                $input->comment,
            )
            : $this->pieces->movePiece(
                $this->actor(),
                $input->pieceId,
                $input->expectedPieceVersion,
                $input->boardId,
                $input->x,
                $input->y,
                $input->facing,
                $input->surfaceLevel,
            );

        return ['piece' => $this->assembleOwned($piece)];
    }

    /**
     * Видимость фигуры.
     *
     * @param SetGameScenePieceVisibilityInput $input JSON.
     *
     * @return array<string, mixed> Фигура после записи.
     *
     * @throws GameSceneConflictException Если версия фигуры устарела.
     */
    public function setPieceVisibility(SetGameScenePieceVisibilityInput $input): array
    {
        $piece = $this->pieces->setVisibility(
            $this->actor(),
            $input->pieceId,
            $input->expectedPieceVersion,
            $input->isHidden,
        );

        return ['piece' => $this->assembleOwned($piece)];
    }

    /**
     * Удаление фигуры.
     *
     * @param RemoveGameScenePieceInput $input JSON.
     *
     * @return array<string, mixed> Версия состояния.
     *
     * @throws GameInvalidException Если удалять нельзя.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function removePiece(RemoveGameScenePieceInput $input): array
    {
        $scene = $this->pieces->removePiece(
            $this->actor(),
            $input->pieceId,
            $input->expectedStateVersion,
        );

        return ['stateVersion' => $scene->getStateVersion()];
    }

    /**
     * JSON фигуры, которой актор только что управлял.
     *
     * @param GamePieceRecord $piece Фигура.
     *
     * @return array<string, mixed> JSON.
     */
    private function assembleOwned(GamePieceRecord $piece): array
    {
        return $this->views->assemblePiece($piece, true, $this->appearances->forPiece($piece));
    }

    /**
     * Проверенный список id фигур.
     *
     * @param array<mixed>|null $ids Значения из JSON.
     *
     * @return array<int, int>|null Id или null — все.
     *
     * @throws GameInvalidException Если id не целое.
     */
    private function pieceIds(?array $ids): ?array
    {
        if ($ids === null) {
            return null;
        }

        $result = [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1) {
                throw new GameInvalidException('Game scene piece id is invalid');
            }

            $result[] = $id;
        }

        return $result;
    }

    /**
     * Проверенный состав.
     *
     * @param array<mixed> $roster Значения из JSON.
     *
     * @return array<int, array{kind: string, id: int}> Состав.
     *
     * @throws GameInvalidException Если пара недопустима.
     */
    private function rosterEntries(array $roster): array
    {
        $entries = [];
        foreach ($roster as $entry) {
            $kind = is_array($entry) ? ($entry['kind'] ?? null) : null;
            $id = is_array($entry) ? ($entry['id'] ?? null) : null;
            if (!is_string($kind) || !is_int($id)) {
                throw new GameInvalidException('Game scene roster entry is invalid');
            }

            $entries[] = ['kind' => $kind, 'id' => $id];
        }

        return $entries;
    }

    /**
     * Актор запроса.
     *
     * @return RequestActor Актор.
     *
     * @throws \Mifrial\Core\Kernel\Exception\ActionException AUTH_REQUIRED.
     */
    private function actor(): RequestActor
    {
        return $this->userAccess->requireActor();
    }
}
