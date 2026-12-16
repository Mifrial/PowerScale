<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GameSceneFogRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Настройки тумана войны: включение, неизвестная зона и сброс разведанного.
 */
final class GameSceneFogSettings
{
    /**
     * Создаёт запись настроек.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneRepository $scenes Сцены.
     * @param GameSceneFogRepository $fog Хранилище масок.
     * @param GameSceneMutator $mutator Журнал изменений.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameSceneRepository $scenes,
        private readonly GameSceneFogRepository $fog,
        private readonly GameSceneMutator $mutator,
    ) {
    }

    /**
     * Меняет настройки тумана и поднимает версию состояния.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param bool $enabled Включить туман.
     * @param bool $unknownZone Скрывать неизвестную зону.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameInvalidException Если сцена не assisted или завершена.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setOptions(
        RequestActor $actor,
        int $sceneId,
        int $expectedStateVersion,
        bool $enabled,
        bool $unknownZone,
        ?string $idempotencyKey = null,
    ): GameSceneRecord {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        if ($scene->getStatus() === 'finished') {
            throw new GameInvalidException('Game scene is finished');
        }

        if ($enabled && $scene->getBattlegroundPolicy() !== GameScenePolicy::ASSISTED) {
            throw new GameInvalidException('Game scene fog requires assisted policy');
        }

        $updated = $this->scenes->advanceState($sceneId, $expectedStateVersion, [
            'fog_enabled' => $enabled,
            'fog_unknown_zone' => $unknownZone,
        ]);
        $this->fog->deleteByScene($sceneId);
        $this->announce($updated, $idempotencyKey, ['fogOptions' => true] + [
            'fogEnabled' => $enabled,
            'fogUnknownZone' => $unknownZone,
        ]);

        return $updated;
    }

    /**
     * Сбрасывает разведанное и воспоминания всех игроков сцены.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GameSceneRecord Сцена.
     *
     * @throws GameInvalidException Если сцена завершена.
     */
    public function reset(RequestActor $actor, int $sceneId, ?string $idempotencyKey = null): GameSceneRecord
    {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        if ($scene->getStatus() === 'finished') {
            throw new GameInvalidException('Game scene is finished');
        }

        $this->fog->deleteByScene($sceneId);
        $this->announce($scene, $idempotencyKey, ['sceneId' => $sceneId, 'fogReset' => true]);

        return $scene;
    }

    /**
     * Пишет изменение настроек тумана в журнал сцены.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param string|null $idempotencyKey Ключ клиента или null.
     * @param array<string, mixed> $body Тело команды.
     *
     * @return void
     */
    private function announce(GameSceneRecord $scene, ?string $idempotencyKey, array $body): void
    {
        $this->mutator->announce(
            $scene->getGameId(),
            null,
            $idempotencyKey,
            ['sceneId' => $scene->getId()] + $body,
            GameSceneChange::create($scene, fog: true),
        );
    }
}
