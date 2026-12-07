<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Фабрика собирает порты и сценарии одного модуля; каждый публичный метод — отдельная точка входа.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Core\User\Interface\Service\IUserAccounts;
use Mifrial\Roleplay\Bestiary\Interface\Container\IBestiaryContainer;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterActualMutations;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSessionParticipants;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Game\Interface\Service\IGameAdmissions;
use Mifrial\Roleplay\Game\Interface\Service\IGameMemberships;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameActionRepository;
use Mifrial\Roleplay\Game\Repository\GameActiveEffectRepository;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameBestiaryPackRepository;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameInvitationRepository;
use Mifrial\Roleplay\Game\Repository\GameJoinRequestRepository;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagColorRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcTagRepository;
use Mifrial\Roleplay\Game\Repository\GameRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;
use Mifrial\Roleplay\Game\Table\GameBestiaryPackTable;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;

/**
 * Сборка фасада игры из локатора.
 */
final class GamePortFactory
{
    /**
     * Создаёт фасад.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IGames Фасад.
     *
     * @throws KernelException Если нет шлюза, учёток или миров.
     */
    public function create(IServiceLocator $serviceLocator): IGames
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new Games(
            new GameRepository($gateway),
            new GameMemberRepository($gateway),
            $this->userAccounts($serviceLocator),
            $this->worldGate($serviceLocator),
            new GameInputNormalizer(),
            $this->sessionRoster($serviceLocator),
            $gateway,
            $this->chatPorts($serviceLocator)->donorChats(),
        );
    }

    /**
     * Сценарий HTTP.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameHttp Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createHttp(IServiceLocator $serviceLocator): GameHttp
    {
        return new GameHttp(
            $this->userAccess($serviceLocator),
            $this->create($serviceLocator),
            $this->worldGate($serviceLocator),
            new GameViewAssembler(),
            $this->cardAccess($serviceLocator),
            new GameSessionFacts(
                $this->sessionRoster($serviceLocator),
                new GameActionRepository($this->smartTableGateway($serviceLocator)),
            ),
        );
    }

    /**
     * Сценарий создания игры с форком пространства правил.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameSpaceFork Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createSpaceFork(IServiceLocator $serviceLocator): GameSpaceFork
    {
        return new GameSpaceFork(
            $this->userAccess($serviceLocator),
            $this->ruleSpaces($serviceLocator),
            $this->createHttp($serviceLocator),
            $this->smartTableGateway($serviceLocator),
        );
    }

    /**
     * Порт вступления.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IGameAdmissions Порт.
     *
     * @throws KernelException Если нет шлюза или учёток.
     */
    public function createAdmissions(IServiceLocator $serviceLocator): IGameAdmissions
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameAdmissions(
            $this->create($serviceLocator),
            $this->userAccounts($serviceLocator),
            new GameRepository($gateway),
            new GameInvitationRepository($gateway),
            new GameJoinRequestRepository($gateway),
            $this->cardAccess($serviceLocator),
        );
    }

    /**
     * HTTP вступления.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameAdmissionHttp Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createAdmissionHttp(IServiceLocator $serviceLocator): GameAdmissionHttp
    {
        return new GameAdmissionHttp(
            $this->userAccess($serviceLocator),
            $this->createAdmissions($serviceLocator),
        );
    }

    /**
     * Фасад строки персонажа.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IGameMemberships Фасад.
     *
     * @throws KernelException Если нет шлюза или персонажей.
     */
    public function createMemberships(IServiceLocator $serviceLocator): IGameMemberships
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameCharacterMemberships(
            new GameMembershipPorts($gateway, $this->mutations($serviceLocator)),
            $this->create($serviceLocator),
            $this->characters($serviceLocator),
            $this->review($serviceLocator),
            $this->chatPorts($serviceLocator)->donorChats(),
            (new GameProcessPortFactory())->create($serviceLocator),
        );
    }

    /**
     * Игровая область бестиария; реализация порта объявлена в Bestiary.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IBestiaryGameScope Порт.
     *
     * @throws KernelException Если нет шлюза.
     */
    public function createBestiaryScope(IServiceLocator $serviceLocator): IBestiaryGameScope
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameBestiaryScope(
            $this->create($serviceLocator),
            new GameMemberRepository($gateway),
        );
    }

    /**
     * HTTP секций строки персонажа.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameCharacterSectionHttp Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createCharacterSectionHttp(IServiceLocator $serviceLocator): GameCharacterSectionHttp
    {
        return new GameCharacterSectionHttp(
            new GameCharacterSections(
                $this->userAccess($serviceLocator),
                $this->create($serviceLocator),
                new GameCharacterRepository($this->smartTableGateway($serviceLocator)),
            ),
            $this->createMemberships($serviceLocator),
            new GameCharacterViewAssembler(),
        );
    }

    /**
     * HTTP строки персонажа.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameCharacterHttp Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createCharacterHttp(IServiceLocator $serviceLocator): GameCharacterHttp
    {
        return new GameCharacterHttp(
            $this->userAccess($serviceLocator),
            $this->create($serviceLocator),
            $this->createMemberships($serviceLocator),
            $this->characters($serviceLocator),
            $this->review($serviceLocator),
            new GameCharacterViewAssembler(),
        );
    }

    /**
     * Старт и stop.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameSessionHttp Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createSessionHttp(IServiceLocator $serviceLocator): GameSessionHttp
    {
        return new GameSessionHttp(
            $this->userAccess($serviceLocator),
            $this->create($serviceLocator),
            $this->sessions($serviceLocator),
            $this->sessionRoster($serviceLocator),
            new GameViewAssembler(),
            new GameCombatNotices($this->chatPorts($serviceLocator)->chats()),
        );
    }

    /**
     * Порт migrate: персонаж в текущей сессии.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return ICharacterSessionParticipants Чтение состава.
     *
     * @throws KernelException Если нет шлюза.
     */
    public function createSessionParticipants(IServiceLocator $serviceLocator): ICharacterSessionParticipants
    {
        return $this->sessionRoster($serviceLocator);
    }

    /**
     * HTTP карточки NPC.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameNpcHttp Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createNpcHttp(IServiceLocator $serviceLocator): GameNpcHttp
    {
        $visibility = new GameNpcVisibility();
        $gateway = $this->smartTableGateway($serviceLocator);
        $npcRepository = new GameNpcRepository($gateway);
        $tagRepository = new GameNpcTagRepository($gateway);
        $normalizer = new GameNpcTagNormalizer();
        $colorRepository = new GameNpcTagColorRepository($gateway, new GameNpcTagColorPalette(), $normalizer);
        $games = $this->create($serviceLocator);

        return new GameNpcHttp(
            $this->userAccess($serviceLocator),
            $games,
            $this->npcs(
                $serviceLocator,
                $npcRepository,
                $tagRepository,
                $colorRepository,
                $normalizer,
                $visibility,
                $games,
            ),
            new GameNpcView(
                $visibility,
                new GameNpcSheetRefresh($this->sheetEngines($serviceLocator)),
                new GameActiveEffectStates(
                    new GameSessionRepository($gateway),
                    new GameActiveEffectRepository($gateway),
                    new GameStrikeSlices((new GameStrikeCharacterPorts($serviceLocator))->ruleSlices()),
                    $this->sheets($serviceLocator),
                ),
                $tagRepository,
                $colorRepository,
            ),
            new GameNpcList(
                $npcRepository,
                $tagRepository,
                $colorRepository,
                new GameProjectionAccess($games, $this->cardAccess($serviceLocator)),
                $this->userAccess($serviceLocator),
                new GameNpcCandidateSearch($npcRepository, $tagRepository, $normalizer),
            ),
            $colorRepository,
        );
    }

    /**
     * HTTP сценарий спавна пачки существ.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameBestiarySpawnHttp Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createSpawnBestiaryHttp(IServiceLocator $serviceLocator): GameBestiarySpawnHttp
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $games = $this->create($serviceLocator);
        $npcRepository = new GameNpcRepository($gateway);
        $documents = new GameNpcDocument();
        $translator = new GameNpcTranslate(
            $this->sheetEngines($serviceLocator),
            $documents,
            $npcRepository,
            $this->ruleSlices($serviceLocator),
        );
        $spawner = new GameBestiarySpawner(
            $games,
            $npcRepository,
            $translator,
            $documents,
            $this->bestiaryCreatures($serviceLocator),
            new GameCommandRepository($gateway),
            new GameReplayTransaction($gateway),
        );

        $bestiaryPacks = new GameBestiaryPacks(
            new GameBestiaryPackRepository($gateway->open(GameBestiaryPackTable::class)->records()),
            $this->createBestiaryScope($serviceLocator),
            $this->bestiaryPacks($serviceLocator),
            new GameWorldGate($this->ruleSpaces($serviceLocator)),
        );

        return new GameBestiarySpawnHttp(
            $this->userAccess($serviceLocator),
            $games,
            $spawner,
            new GameNpcVisibility(),
            $bestiaryPacks,
            (new GameNpcFolderPortFactory())->createFolders($serviceLocator),
        );
    }

    /**
     * HTTP-сценарий подключения паков бестиария.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameBestiaryPackHttp Сценарий.
     *
     * @throws KernelException Если порт отсутствует.
     */
    public function createBestiaryPackHttp(IServiceLocator $serviceLocator): GameBestiaryPackHttp
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $packs = new GameBestiaryPacks(
            new GameBestiaryPackRepository($gateway->open(GameBestiaryPackTable::class)->records()),
            $this->createBestiaryScope($serviceLocator),
            $this->bestiaryPacks($serviceLocator),
            new GameWorldGate($this->ruleSpaces($serviceLocator)),
        );

        return new GameBestiaryPackHttp($this->userAccess($serviceLocator), $packs);
    }

    /**
     * HTTP-сценарий отчёта совместимости вариации пака и игры.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameBestiaryPackCompatibilityHttp Сценарий.
     *
     * @throws KernelException Если порт отсутствует.
     */
    public function createBestiaryPackCompatibilityHttp(
        IServiceLocator $serviceLocator,
    ): GameBestiaryPackCompatibilityHttp {
        $gateway = $this->smartTableGateway($serviceLocator);
        $ruleSlices = $this->ruleSlices($serviceLocator);
        $npcRepository = new GameNpcRepository($gateway);
        $translator = new GameNpcTranslate(
            $this->sheetEngines($serviceLocator),
            new GameNpcDocument(),
            $npcRepository,
            $ruleSlices,
        );
        $compatibility = new GameBestiaryPackCompatibility(
            $this->create($serviceLocator),
            new GameBestiaryScope($this->create($serviceLocator), new GameMemberRepository($gateway)),
            $this->bestiaryPacks($serviceLocator),
            $this->bestiaryCreatures($serviceLocator),
            $translator,
            new GameBestiaryRuleCompatibility($ruleSlices),
        );

        return new GameBestiaryPackCompatibilityHttp($this->userAccess($serviceLocator), $compatibility);
    }

    /**
     * Фасад массового перевода NPC.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameNpcMassTranslateHttp Сценарий батча.
     *
     * @throws KernelException Если нет порта.
     */
    public function createNpcMassTranslateHttp(IServiceLocator $serviceLocator): GameNpcMassTranslateHttp
    {
        $games = $this->create($serviceLocator);

        return new GameNpcMassTranslateHttp(
            $this->userAccess($serviceLocator),
            $games,
            $this->massTranslate($serviceLocator, $games),
            new GameSessionRepository($this->smartTableGateway($serviceLocator)),
        );
    }

    /**
     * Строка NPC с общим сценарием перевода.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     * @param GameNpcRepository $npcRepository Строки NPC.
     * @param GameNpcTagRepository $tagRepository Теги.
     * @param GameNpcTagColorRepository $colorRepository Цвета тегов.
     * @param GameNpcTagNormalizer $normalizer Нормализация тегов.
     * @param GameNpcVisibility $visibility Видимость.
     * @param IGames $games Игра.
     * @param GameNpcTranslate|null $translator Готовый переводчик или null.
     *
     * @return GameNpcs Сценарий NPC.
     *
     * @throws KernelException Если нет порта.
     */
    private function npcs(
        IServiceLocator $serviceLocator,
        GameNpcRepository $npcRepository,
        GameNpcTagRepository $tagRepository,
        GameNpcTagColorRepository $colorRepository,
        GameNpcTagNormalizer $normalizer,
        GameNpcVisibility $visibility,
        IGames $games,
        ?GameNpcTranslate $translator = null,
    ): GameNpcs {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameNpcs(
            $npcRepository,
            $games,
            $translator ?? new GameNpcTranslate(
                $this->sheetEngines($serviceLocator),
                new GameNpcDocument(),
                $npcRepository,
                $this->ruleSlices($serviceLocator),
            ),
            $gateway,
            new GameNpcTagWriter($tagRepository, $colorRepository, $normalizer, $gateway),
            $visibility,
        );
    }

    /**
     * Сценарий массового перевода.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     * @param IGames $games Игра.
     *
     * @return GameNpcMassTranslate Батч.
     *
     * @throws KernelException Если нет порта.
     */
    private function massTranslate(IServiceLocator $serviceLocator, IGames $games): GameNpcMassTranslate
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $npcRepository = new GameNpcRepository($gateway);
        $documents = new GameNpcDocument();
        $translator = new GameNpcTranslate(
            $this->sheetEngines($serviceLocator),
            $documents,
            $npcRepository,
            $this->ruleSlices($serviceLocator),
        );
        $tagRepository = new GameNpcTagRepository($gateway);
        $normalizer = new GameNpcTagNormalizer();
        $colorRepository = new GameNpcTagColorRepository($gateway, new GameNpcTagColorPalette(), $normalizer);
        $npcs = $this->npcs(
            $serviceLocator,
            $npcRepository,
            $tagRepository,
            $colorRepository,
            $normalizer,
            new GameNpcVisibility(),
            $games,
            $translator,
        );

        return new GameNpcMassTranslate($npcs, $translator, $npcRepository, $documents);
    }

    /**
     * Сборка чатов игры.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameChatPortFactory Сборка чатов.
     */
    private function chatPorts(IServiceLocator $serviceLocator): GameChatPortFactory
    {
        return new GameChatPortFactory($serviceLocator, $this->smartTableGateway($serviceLocator));
    }

    /**
     * Шлюз SmartTable.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return ISmartTableGateway Шлюз.
     *
     * @throws KernelException Если тип неверен.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $smartTableGateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$smartTableGateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Game requires ISmartTableGateway');
        }

        return $smartTableGateway;
    }

    /**
     * Учётки.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccounts Фасад.
     *
     * @throws KernelException Если порта нет.
     */
    private function userAccounts(IServiceLocator $serviceLocator): IUserAccounts
    {
        $userAccounts = $serviceLocator->get(IUserContainer::class)->get(IUserAccounts::class);
        if (!$userAccounts instanceof IUserAccounts) {
            throw new KernelException('PORT_TYPE', 'Game requires IUserAccounts');
        }

        return $userAccounts;
    }

    /**
     * Допуск строки персонажа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameCharacterReview Компаратор и лист.
     *
     * @throws KernelException Если порта нет.
     */
    private function review(IServiceLocator $serviceLocator): GameCharacterReview
    {
        return new GameCharacterReview(
            new GameCharacterDiff(),
            $this->sheets($serviceLocator),
            $this->sessionRoster($serviceLocator),
        );
    }

    /**
     * Чтение сессии. Контейнер Character не открывает.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSessionRoster Состав.
     *
     * @throws KernelException Если нет шлюза.
     */
    private function sessionRoster(IServiceLocator $serviceLocator): GameSessionRoster
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameSessionRoster(new GameSessionRepository($gateway), new GameBattleRepository($gateway));
    }

    /**
     * Старт и stop без HTTP.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameSessions Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    private function sessions(IServiceLocator $serviceLocator): GameSessions
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $sessionRepository = new GameSessionRepository($gateway);

        return new GameSessions(
            $this->create($serviceLocator),
            $this->createMemberships($serviceLocator),
            $this->characters($serviceLocator),
            $this->review($serviceLocator),
            $sessionRepository,
            new GameBattleCleanup(
                $gateway,
                $sessionRepository,
                (new GameProcessPortFactory())->create($serviceLocator),
                (new GameScenePortFactory())->createState($serviceLocator),
            ),
        );
    }

    /**
     * Проверка листа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacterSheets Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function sheets(IServiceLocator $serviceLocator): ICharacterSheets
    {
        $sheets = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterSheets::class);
        if (!$sheets instanceof ICharacterSheets) {
            throw new KernelException('PORT_TYPE', 'Game requires ICharacterSheets');
        }

        return $sheets;
    }

    /**
     * Сборка листа NPC.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacterSheetEngines Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function sheetEngines(IServiceLocator $serviceLocator): ICharacterSheetEngines
    {
        $sheetEngines = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterSheetEngines::class);
        if (!$sheetEngines instanceof ICharacterSheetEngines) {
            throw new KernelException('PORT_TYPE', 'Game requires ICharacterSheetEngines');
        }

        return $sheetEngines;
    }

    /**
     * Срез правил персонажа для имён в объяснениях перевода.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacterRuleSlices Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function ruleSlices(IServiceLocator $serviceLocator): ICharacterRuleSlices
    {
        $ruleSlices = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterRuleSlices::class);
        if (!$ruleSlices instanceof ICharacterRuleSlices) {
            throw new KernelException('PORT_TYPE', 'Game requires ICharacterRuleSlices');
        }

        return $ruleSlices;
    }

    /**
     * Строки персонажа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacters Фасад.
     *
     * @throws KernelException Если порта нет.
     */

    /**
     * Запись листа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacterActualMutations Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function mutations(IServiceLocator $serviceLocator): ICharacterActualMutations
    {
        $mutations = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterActualMutations::class);
        if (!$mutations instanceof ICharacterActualMutations) {
            throw new KernelException('PORT_TYPE', 'Game requires ICharacterActualMutations');
        }

        return $mutations;
    }

    /**
     * Строки персонажа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacters Фасад.
     *
     * @throws KernelException Если порта нет.
     */
    private function characters(IServiceLocator $serviceLocator): ICharacters
    {
        $characters = $serviceLocator->get(ICharacterContainer::class)->get(ICharacters::class);
        if (!$characters instanceof ICharacters) {
            throw new KernelException('PORT_TYPE', 'Game requires ICharacters');
        }

        return $characters;
    }

    /**
     * Публичный порт бестиария с проверкой прав.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IBestiaryCreatures Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function bestiaryCreatures(IServiceLocator $serviceLocator): IBestiaryCreatures
    {
        $creatures = $serviceLocator->get(IBestiaryContainer::class)->get(IBestiaryCreatures::class);
        if (!$creatures instanceof IBestiaryCreatures) {
            throw new KernelException('PORT_TYPE', 'Game requires IBestiaryCreatures');
        }

        return $creatures;
    }

    /**
     * Порт паков бестиария.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IBestiaryPacks Порт.
     *
     * @throws KernelException Если порт отсутствует.
     */
    private function bestiaryPacks(IServiceLocator $serviceLocator): IBestiaryPacks
    {
        $packs = $serviceLocator->get(IBestiaryContainer::class)->get(IBestiaryPacks::class);
        if (!$packs instanceof IBestiaryPacks) {
            throw new KernelException('PORT_TYPE', 'Game requires IBestiaryPacks');
        }

        return $packs;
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
            throw new KernelException('PORT_TYPE', 'Game HTTP requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Фильтр карточки.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameCardAccess Разбор.
     *
     * @throws KernelException Если нет шлюза.
     */
    private function cardAccess(IServiceLocator $serviceLocator): GameCardAccess
    {
        $gateway = $this->smartTableGateway($serviceLocator);

        return new GameCardAccess(
            new GameRepository($gateway),
            new GameMemberRepository($gateway),
            new GameInvitationRepository($gateway),
        );
    }

    /**
     * Сверка мира.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return GameWorldGate Сверка.
     *
     * @throws KernelException Если нет миров.
     */
    private function worldGate(IServiceLocator $serviceLocator): GameWorldGate
    {
        return new GameWorldGate($this->ruleSpaces($serviceLocator));
    }

    /**
     * Оператор миров правил.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IRuleSpaces Оператор.
     *
     * @throws KernelException Если порта нет.
     */
    private function ruleSpaces(IServiceLocator $serviceLocator): IRuleSpaces
    {
        $ruleSpaces = $serviceLocator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
        if (!$ruleSpaces instanceof IRuleSpaces) {
            throw new KernelException('PORT_TYPE', 'Game requires IRuleSpaces');
        }

        return $ruleSpaces;
    }
}
