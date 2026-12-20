<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods -- порт собирает все чтения и записи одной сцены.
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassTooLong -- одна сборка сцены без дробления на фабрики.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Event\Interface\Container\IEventContainer;
use Mifrial\Core\Event\Interface\Service\IEventManager;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\SmartTableTransactionRunner;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Game\Interface\Service\IGameBattles;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameActiveEffectRepository;
use Mifrial\Roleplay\Game\Repository\GameActiveSpellRepository;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameInvitationRepository;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameProcessRepository;
use Mifrial\Roleplay\Game\Repository\GameRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneEnclosureRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneFogRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;
use Mifrial\Roleplay\Game\Service\ElementKind\DeployZoneElementProps;
use Mifrial\Roleplay\Game\Service\ElementKind\GameElementKindPolicy;
use Mifrial\Roleplay\Scene\Interface\Container\ISceneContainer;
use Mifrial\Roleplay\Scene\Interface\Service\ISceneDetails;
use Mifrial\Roleplay\Scene\Interface\Service\ISceneViews;
use Mifrial\Roleplay\Scene\Service\SceneContour;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;
use Mifrial\Roleplay\Scene\Service\ScenePortFactory;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;
use Mifrial\Roleplay\Scene\Service\SceneSaveRows;
use Mifrial\Roleplay\Scene\Service\SceneSaveValidator;

/**
 * Сборка сервисов игровой сцены из локатора.
 */
final class GameScenePortFactory
{
    /**
     * Копирование локации в игру.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneCopy Сервис.
     */
    public function createCopy(IServiceLocator $serviceLocator): GameSceneCopy
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $access = $this->access($serviceLocator, $gateway);
        $boards = $this->boardRepository($gateway);
        $elements = $this->elementRepository($gateway);
        $enclosures = $this->enclosureRepository($gateway);

        return new GameSceneCopy(
            $access,
            $this->port($serviceLocator, ISceneContainer::class, ISceneDetails::class),
            $this->sceneRepository($gateway),
            $boards,
            $elements,
            $enclosures,
            new GameSceneDetailService($access, $boards, $elements, $enclosures),
            $this->transactionRunner($serviceLocator),
        );
    }

    /**
     * Запись геометрии.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneWriter Сервис.
     */
    public function createWriter(IServiceLocator $serviceLocator): GameSceneWriter
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneWriter(
            $this->access($serviceLocator, $gateway),
            $this->sceneRepository($gateway),
            $this->boardRepository($gateway),
            $this->elementRepository($gateway),
            $this->enclosureRepository($gateway),
            new SceneSaveRows(),
            $this->mutator($serviceLocator, $gateway),
            new GameSceneFogRepository($gateway),
        );
    }

    /**
     * Снимок игровой сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneDetailService Сервис.
     */
    public function createDetail(IServiceLocator $serviceLocator): GameSceneDetailService
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneDetailService(
            $this->access($serviceLocator, $gateway),
            $this->boardRepository($gateway),
            $this->elementRepository($gateway),
            $this->enclosureRepository($gateway),
        );
    }

    /**
     * Представление JSON.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneViewAssembler Сборщик.
     */
    public function createViewAssembler(IServiceLocator $serviceLocator): GameSceneViewAssembler
    {
        return new GameSceneViewAssembler(
            $this->port($serviceLocator, ISceneContainer::class, ISceneViews::class),
        );
    }

    /**
     * Политика элементов игровой сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameElementKindPolicy Политика.
     */
    public function createElementKindPolicy(IServiceLocator $serviceLocator): GameElementKindPolicy
    {
        return new GameElementKindPolicy(
            (new ScenePortFactory())->createElementKindPolicy($serviceLocator),
            new DeployZoneElementProps(new SceneSaveFields()),
        );
    }

    /**
     * Валидатор снимка игровой сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return SceneSaveValidator Валидатор.
     */
    public function createSaveValidator(IServiceLocator $serviceLocator): SceneSaveValidator
    {
        return (new ScenePortFactory())->createSaveValidator(
            $serviceLocator,
            $this->createElementKindPolicy($serviceLocator),
        );
    }

    /**
     * Хранилище снимка игровой сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameDocumentStore Хранилище.
     */
    public function createDocumentStore(IServiceLocator $serviceLocator): GameDocumentStore
    {
        return new GameDocumentStore($this->createWriter($serviceLocator));
    }

    /**
     * Фазы сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneState Сервис.
     */
    public function createState(IServiceLocator $serviceLocator): GameSceneState
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneState(
            $this->access($serviceLocator, $gateway),
            $this->sceneRepository($gateway),
            $this->mutator($serviceLocator, $gateway),
            $this->transactionRunner($serviceLocator),
        );
    }

    /**
     * Состав сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneRoster Сервис.
     */
    public function createRoster(IServiceLocator $serviceLocator): GameSceneRoster
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneRoster(
            $this->access($serviceLocator, $gateway),
            $this->sceneRepository($gateway),
            $this->pieceRepository($gateway),
            $this->createRosterEntry($serviceLocator),
            $this->transactionRunner($serviceLocator),
            $this->mutator($serviceLocator, $gateway),
            new GameScenePieceOwners(new GameCharacterRepository($gateway)),
        );
    }

    /**
     * Разбор пары состава в фигуру.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneRosterEntry Сервис.
     */
    public function createRosterEntry(IServiceLocator $serviceLocator): GameSceneRosterEntry
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneRosterEntry(
            new GameCharacterRepository($gateway),
            new GameNpcRepository($gateway),
            $this->port($serviceLocator, ICharacterContainer::class, ICharacters::class),
            $this->port($serviceLocator, ICharacterContainer::class, ICharacterRuleSlices::class),
        );
    }

    /**
     * Проверка точки фигуры.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameScenePlacement Сервис.
     */
    public function createPlacement(IServiceLocator $serviceLocator): GameScenePlacement
    {
        return $this->placement($this->smartTableGateway($serviceLocator));
    }

    /**
     * Политика сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameScenePolicy Сервис.
     */
    public function createPolicy(IServiceLocator $serviceLocator): GameScenePolicy
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameScenePolicy(
            $this->access($serviceLocator, $gateway),
            $this->sceneRepository($gateway),
            $this->pieceRepository($gateway),
            $this->placement($gateway),
            $this->mutator($serviceLocator, $gateway),
            new GameBattleRepository($gateway),
            new GameProcessRepository($gateway),
            new GameSessionRepository($gateway),
        );
    }

    /**
     * Перенос ведущего.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneMasterMove Сервис.
     */
    public function createMasterMove(IServiceLocator $serviceLocator): GameSceneMasterMove
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $battles = new GameBattleRepository($gateway);
        $sessions = new GameSessionRepository($gateway);

        return new GameSceneMasterMove(
            $this->access($serviceLocator, $gateway),
            $this->pieceRepository($gateway),
            $this->placement($gateway),
            new GameProcessRepository($gateway),
            $battles,
            $sessions,
            new GameMovementState($battles),
            $this->mutator($serviceLocator, $gateway),
            new GameScenePieceOwners(new GameCharacterRepository($gateway)),
            new GameManualSheetChat(
                (new GameChatPortFactory($serviceLocator, $gateway))->chats(),
                $sessions,
                $battles,
            ),
        );
    }

    /**
     * Фигуры сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameScenePieces Сервис.
     */
    public function createPieces(IServiceLocator $serviceLocator): GameScenePieces
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameScenePieces(
            $this->access($serviceLocator, $gateway),
            new GameScenePieceAccess(
                $this->access($serviceLocator, $gateway),
                new GameCharacterRepository($gateway),
            ),
            $this->sceneRepository($gateway),
            $this->pieceRepository($gateway),
            $this->placement($gateway),
            new GameNpcRepository($gateway),
            $this->createRosterEntry($serviceLocator),
            $this->transactionRunner($serviceLocator),
            $this->mutator($serviceLocator, $gateway),
            new GameScenePieceOwners(new GameCharacterRepository($gateway)),
        );
    }

    /**
     * Точечное чтение фигур сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameScenePieceReader Сервис.
     */
    public function createPieceReader(IServiceLocator $serviceLocator): GameScenePieceReader
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $access = $this->access($serviceLocator, $gateway);

        return new GameScenePieceReader(
            $access,
            new GameScenePieceAccess($access, new GameCharacterRepository($gateway)),
            $this->pieceRepository($gateway),
            $this->createViewAssembler($serviceLocator),
            new GameCharacterRepository($gateway),
            $this->createAppearances($serviceLocator),
            $this->createFogViewer($serviceLocator),
        );
    }

    /**
     * Чтение тумана войны.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneFogViewer Сервис.
     */
    public function createFogViewer(IServiceLocator $serviceLocator): GameSceneFogViewer
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $access = $this->access($serviceLocator, $gateway);

        return new GameSceneFogViewer(
            new GameSceneFogRepository($gateway),
            $this->boardRepository($gateway),
            new GameSceneElementRepository($gateway),
            $this->pieceRepository($gateway),
            $this->createSenseResolver($serviceLocator),
            new GameScenePieceAccess($access, new GameCharacterRepository($gateway)),
            new GameSceneFogGeometry(new GameSceneFogOcclusion(
                new SceneGeometry(new SceneContour()),
                new SceneContour(),
            )),
        );
    }

    /**
     * Настройки тумана войны.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneFogSettings Сервис.
     */
    public function createFogSettings(IServiceLocator $serviceLocator): GameSceneFogSettings
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneFogSettings(
            $this->access($serviceLocator, $gateway),
            $this->sceneRepository($gateway),
            new GameSceneFogRepository($gateway),
            $this->mutator($serviceLocator, $gateway),
        );
    }

    /**
     * Живые точные чувства фигур.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneSenseResolver Сервис.
     */
    private function createSenseResolver(IServiceLocator $serviceLocator): GameSceneSenseResolver
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $characters = $this->port($serviceLocator, ICharacterContainer::class, ICharacters::class);
        $ruleSlices = $this->port($serviceLocator, ICharacterContainer::class, ICharacterRuleSlices::class);
        $sheets = $this->port($serviceLocator, ICharacterContainer::class, ICharacterSheets::class);

        return new GameSceneSenseResolver(
            $characters,
            $ruleSlices,
            $sheets,
            new GameCharacterRepository($gateway),
            new GameNpcRepository($gateway),
            new GameActiveSpellRepository($gateway),
            new GameSpellEffect(),
            new GameActiveEffectStates(
                new GameSessionRepository($gateway),
                new GameActiveEffectRepository($gateway),
                new GameStrikeSlices($ruleSlices),
                $sheets,
            ),
        );
    }

    /**
     * Внешность фигур из живых листов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneAppearances Сервис.
     */
    private function createAppearances(IServiceLocator $serviceLocator): GameSceneAppearances
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneAppearances(
            $this->sceneRepository($gateway),
            new GameCharacterRepository($gateway),
            new GameNpcRepository($gateway),
            $this->port($serviceLocator, ICharacterContainer::class, ICharacters::class),
        );
    }

    /**
     * Сохранение геометрии.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneSaveService Сервис.
     */
    public function createSaveService(IServiceLocator $serviceLocator): GameSceneSaveService
    {
        return new GameSceneSaveService(
            $this->createSaveValidator($serviceLocator),
            $this->createWriter($serviceLocator),
            $this->transactionRunner($serviceLocator),
        );
    }

    /**
     * HTTP-сценарий сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneHttp Сценарий.
     *
     * @throws KernelException Если нет порта пользователя.
     */
    public function createHttp(IServiceLocator $serviceLocator): GameSceneHttp
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSceneHttp(
            $this->userAccess($serviceLocator),
            $this->access($serviceLocator, $gateway),
            $this->createCopy($serviceLocator),
            $this->createSaveService($serviceLocator),
            $this->createDetail($serviceLocator),
            $this->sceneRepository($gateway),
            $this->createState($serviceLocator),
            $this->createRoster($serviceLocator),
            $this->createPieces($serviceLocator),
            $this->createPieceReader($serviceLocator),
            $this->createViewAssembler($serviceLocator),
            $this->battles($serviceLocator),
            $this->createPolicy($serviceLocator),
            $this->createMasterMove($serviceLocator),
            $this->createAppearances($serviceLocator),
            $this->createFogViewer($serviceLocator),
            $this->createFogSettings($serviceLocator),
        );
    }

    /**
     * Журнал изменений сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSceneMutator Сервис.
     *
     * @throws KernelException Если нет порта событий.
     */
    public function createMutator(IServiceLocator $serviceLocator): GameSceneMutator
    {
        return $this->mutator($serviceLocator, $this->smartTableGateway($serviceLocator));
    }

    /**
     * Права сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameSceneAccess Проверки.
     */
    private function access(IServiceLocator $serviceLocator, ISmartTableGateway $gateway): GameSceneAccess
    {
        return new GameSceneAccess(
            new GameAccess(
                $this->games($serviceLocator),
                new GameCardAccess(
                    new GameRepository($gateway),
                    new GameMemberRepository($gateway),
                    new GameInvitationRepository($gateway),
                ),
                new GameMemberRepository($gateway),
                new GameSessionRepository($gateway),
            ),
            $this->sceneRepository($gateway),
        );
    }

    /**
     * Журнал изменений сцены.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameSceneMutator Сервис.
     *
     * @throws KernelException Если нет порта событий.
     */
    private function mutator(IServiceLocator $serviceLocator, ISmartTableGateway $gateway): GameSceneMutator
    {
        $events = $this->events($serviceLocator);
        // Мутация может идти раньше, чем клиент откроет SSE: подписка нужна заранее.
        GameDeliveryListener::register(
            $events,
            (new GameDeliveryPortFactory())->create($serviceLocator),
        );

        return new GameSceneMutator(
            new GameCommandRepository($gateway),
            new GameSessionRepository($gateway),
            new GameDeliverySignal($events),
        );
    }

    /**
     * События приложения.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IEventManager Менеджер.
     *
     * @throws KernelException Если порта нет.
     */
    private function events(IServiceLocator $serviceLocator): IEventManager
    {
        $events = $serviceLocator->get(IEventContainer::class)->get(IEventManager::class);
        if (!$events instanceof IEventManager) {
            throw new KernelException('PORT_TYPE', 'Game scene requires IEventManager');
        }

        return $events;
    }

    /**
     * Актор запроса.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Доступ.
     *
     * @throws KernelException Если порта нет.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'Game scene requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Бои игры.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IGameBattles Фасад.
     *
     * @throws KernelException Если порта нет.
     */
    private function battles(IServiceLocator $serviceLocator): IGameBattles
    {
        $battles = $serviceLocator->get(IGameContainer::class)->get(IGameBattles::class);
        if (!$battles instanceof IGameBattles) {
            throw new KernelException('PORT_TYPE', 'Game scene requires IGameBattles');
        }

        return $battles;
    }

    /**
     * Строка игры.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IGames Фасад.
     *
     * @throws KernelException Если порта нет.
     */
    private function games(IServiceLocator $serviceLocator): IGames
    {
        $games = $serviceLocator->get(IGameContainer::class)->get(IGames::class);
        if (!$games instanceof IGames) {
            throw new KernelException('PORT_TYPE', 'Game scene requires IGames');
        }

        return $games;
    }

    /**
     * Сцены.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameSceneRepository Строки.
     */
    private function sceneRepository(ISmartTableGateway $gateway): GameSceneRepository
    {
        return new GameSceneRepository($gateway);
    }

    /**
     * Поля.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameSceneBoardRepository Строки.
     */
    private function boardRepository(ISmartTableGateway $gateway): GameSceneBoardRepository
    {
        return new GameSceneBoardRepository($gateway);
    }

    /**
     * Элементы.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameSceneElementRepository Строки.
     */
    private function elementRepository(ISmartTableGateway $gateway): GameSceneElementRepository
    {
        return new GameSceneElementRepository($gateway);
    }

    /**
     * Вложения.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameSceneEnclosureRepository Строки.
     */
    private function enclosureRepository(ISmartTableGateway $gateway): GameSceneEnclosureRepository
    {
        return new GameSceneEnclosureRepository($gateway);
    }

    /**
     * Фигуры.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GamePieceRepository Строки.
     */
    private function pieceRepository(ISmartTableGateway $gateway): GamePieceRepository
    {
        return new GamePieceRepository($gateway);
    }

    /**
     * Проверка точки фигуры.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameScenePlacement Сервис.
     */
    private function placement(ISmartTableGateway $gateway): GameScenePlacement
    {
        $geometry = new SceneGeometry(new SceneContour());

        return new GameScenePlacement(
            $this->boardRepository($gateway),
            $this->elementRepository($gateway),
            $this->pieceRepository($gateway),
            $this->enclosureRepository($gateway),
            $geometry,
            new GameSceneSurfaceResolver($geometry),
        );
    }

    /**
     * Единица работы.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ITransactionRunner Runner.
     */
    private function transactionRunner(IServiceLocator $serviceLocator): ITransactionRunner
    {
        return new SmartTableTransactionRunner($this->smartTableGateway($serviceLocator));
    }

    /**
     * Порт соседнего модуля.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param class-string $container Контейнер.
     * @param class-string $port Порт.
     *
     * @return mixed Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function port(IServiceLocator $serviceLocator, string $container, string $port): mixed
    {
        $resolved = $serviceLocator->get($container)->get($port);
        if (!$resolved instanceof $port) {
            throw new KernelException('PORT_TYPE', 'Game scene requires ' . $port);
        }

        return $resolved;
    }

    /**
     * Шлюз таблиц.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     *
     * @throws KernelException Если порта нет.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Game scene requires ISmartTableGateway');
        }

        return $gateway;
    }
}
