<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Game\Interface\Service\IGameMemberships;
use Mifrial\Roleplay\Game\Interface\Service\IGameProjections;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameActionRepository;
use Mifrial\Roleplay\Game\Repository\GameActiveEffectRepository;
use Mifrial\Roleplay\Game\Repository\GameActiveSpellRepository;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameInvitationRepository;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * Сборка проекций. Не метод GamePortFactory.
 */
final class GameProjectionPortFactory
{
    /**
     * Создаёт порт.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IGameProjections Фасад.
     *
     * @throws KernelException Если нет шлюза.
     */
    public function create(IServiceLocator $serviceLocator): IGameProjections
    {
        $gateway = $this->smartTableGateway($serviceLocator);
        $strikes = new GameStrikePortFactory();
        $cardAccess = new GameCardAccess(
            new GameRepository($gateway),
            new GameMemberRepository($gateway),
            new GameInvitationRepository($gateway),
        );
        $access = new GameProjectionAccess($this->games($serviceLocator), $cardAccess);
        $npcs = new GameNpcProjection(
            new GameNpcRepository($gateway),
            new GameNpcVisibility(),
            $access,
            new GameNpcSheetRefresh($this->sheetEngines($serviceLocator)),
            $this->ruleSlices($serviceLocator),
            $this->characterSheets($serviceLocator),
            new GameActiveSpellRepository($gateway),
            new GameSpellEffect(),
            $this->activeEffectStates($gateway, $serviceLocator),
        );

        return new GameProjections(
            $this->memberships($serviceLocator),
            $access,
            $this->characterProjection($serviceLocator, $access, $gateway),
            $npcs,
            $this->battleProjection($gateway, $strikes, $serviceLocator),
            $this->strikeProjection($gateway),
            $this->wideStrikeProjection($gateway, $cardAccess, $npcs),
            $this->concomitantProjection($gateway, $strikes, $serviceLocator),
        );
    }

    /**
     * Проекция сопутствующих действий боя.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     * @param GameStrikePortFactory $strikes Сборка удара.
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameConcomitantProjection Чтение.
     */
    private function concomitantProjection(
        ISmartTableGateway $gateway,
        GameStrikePortFactory $strikes,
        IServiceLocator $serviceLocator,
    ): GameConcomitantProjection {
        return new GameConcomitantProjection(
            $strikes->createSheets($serviceLocator),
            new GameBattleRepository($gateway),
        );
    }

    /**
     * HTTP проекций.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameProjectionHttp Сценарий.
     *
     * @throws KernelException Если нет порта.
     */
    public function createHttp(IServiceLocator $serviceLocator): GameProjectionHttp
    {
        return new GameProjectionHttp($this->userAccess($serviceLocator), $this->create($serviceLocator));
    }

    /**
     * Листы персонажей.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     * @param GameProjectionAccess $access Доступ читателя.
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameCharacterProjection Чтение.
     *
     * @throws KernelException Если порта нет.
     */
    private function characterProjection(
        IServiceLocator $serviceLocator,
        GameProjectionAccess $access,
        ISmartTableGateway $gateway,
    ): GameCharacterProjection {
        return new GameCharacterProjection(
            $this->characters($serviceLocator),
            $this->ruleSlices($serviceLocator),
            $this->characterSheets($serviceLocator),
            new GameCharacterProjectionMask(),
            $access,
            new GameActiveSpellRepository($gateway),
            new GameSpellEffect(),
            $this->activeEffectStates($gateway, $serviceLocator),
        );
    }

    /**
     * Бой и процессы.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     * @param GameStrikePortFactory $strikes Сборка удара.
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameBattleProjection Чтение.
     *
     * @throws KernelException Если порта нет.
     */
    private function battleProjection(
        ISmartTableGateway $gateway,
        GameStrikePortFactory $strikes,
        IServiceLocator $serviceLocator,
    ): GameBattleProjection {
        return new GameBattleProjection(
            new GameSessionRepository($gateway),
            new GameBattleRepository($gateway),
            $strikes->createProcessFlow($serviceLocator),
            $strikes->createSheets($serviceLocator),
        );
    }

    /**
     * Открытый удар 1→1 боя.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     *
     * @return GameStrikeProjection Чтение.
     */
    private function strikeProjection(ISmartTableGateway $gateway): GameStrikeProjection
    {
        return new GameStrikeProjection(new GameActionRepository($gateway), new GameViewAssembler());
    }

    /**
     * Широкий удар боя.
     *
     * @param ISmartTableGateway $gateway Шлюз.
     * @param GameCardAccess $cardAccess Видимость карточки.
     * @param GameNpcProjection $npcs NPC игры.
     *
     * @return GameWideStrikeProjection Чтение.
     */
    private function wideStrikeProjection(
        ISmartTableGateway $gateway,
        GameCardAccess $cardAccess,
        GameNpcProjection $npcs,
    ): GameWideStrikeProjection {
        return new GameWideStrikeProjection(
            new GameActionRepository($gateway),
            new GameStrikeAccess(
                new GameMemberRepository($gateway),
                new GameCharacterRepository($gateway),
                new GameBattleRepository($gateway),
                $cardAccess,
            ),
            $npcs,
        );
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
            throw new KernelException('PORT_TYPE', 'Game requires ISmartTableGateway');
        }

        return $gateway;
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
            throw new KernelException('PORT_TYPE', 'Game projection requires IGames');
        }

        return $games;
    }

    /**
     * Строки персонажа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IGameMemberships Фасад.
     *
     * @throws KernelException Если порта нет.
     */
    private function memberships(IServiceLocator $serviceLocator): IGameMemberships
    {
        $memberships = $serviceLocator->get(IGameContainer::class)->get(IGameMemberships::class);
        if (!$memberships instanceof IGameMemberships) {
            throw new KernelException('PORT_TYPE', 'Game projection requires IGameMemberships');
        }

        return $memberships;
    }

    /**
     * Actual персонажа.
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
            throw new KernelException('PORT_TYPE', 'Game projection requires ICharacters');
        }

        return $characters;
    }

    /**
     * Срезы ревизии.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacterRuleSlices Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function ruleSlices(IServiceLocator $serviceLocator): ICharacterRuleSlices
    {
        $slices = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterRuleSlices::class);
        if (!$slices instanceof ICharacterRuleSlices) {
            throw new KernelException('PORT_TYPE', 'Game projection requires ICharacterRuleSlices');
        }

        return $slices;
    }

    /**
     * Сборка листа NPC из общего кэширующего порта.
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
            throw new KernelException('PORT_TYPE', 'Game projection requires ICharacterSheetEngines');
        }

        return $sheetEngines;
    }

    /**
     * Полный пересчёт листа.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICharacterSheets Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function characterSheets(IServiceLocator $serviceLocator): ICharacterSheets
    {
        $sheets = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterSheets::class);
        if (!$sheets instanceof ICharacterSheets) {
            throw new KernelException('PORT_TYPE', 'Game projection requires ICharacterSheets');
        }

        return $sheets;
    }

    /**
     * Состояния цели из наложенных эффектов.
     *
     * @param ISmartTableGateway $gateway Шлюз таблиц.
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return GameActiveEffectStates Чтение.
     */
    private function activeEffectStates(
        ISmartTableGateway $gateway,
        IServiceLocator $serviceLocator,
    ): GameActiveEffectStates {
        return new GameActiveEffectStates(
            new GameSessionRepository($gateway),
            new GameActiveEffectRepository($gateway),
            new GameStrikeSlices($this->ruleSlices($serviceLocator)),
            $this->characterSheets($serviceLocator),
        );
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
            throw new KernelException('PORT_TYPE', 'Game projection requires IUserAccess');
        }

        return $userAccess;
    }
}
