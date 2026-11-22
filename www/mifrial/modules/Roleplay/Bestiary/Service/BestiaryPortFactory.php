<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Bestiary\Interface\Container\IBestiaryContainer;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryPacks;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryCreatureTagRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackCreatureRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackSectionRepository;
use Mifrial\Roleplay\Bestiary\Repository\BestiaryPackVariationRepository;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTagTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackCreatureTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackSectionTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackVariationTable;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;

/**
 * Сборка портов и сценариев бестиария из локатора.
 */
final class BestiaryPortFactory
{
    /**
     * Собирает хранилище существ.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IBestiaryCreatures Порт.
     *
     * @throws KernelException Если нужный порт отсутствует.
     */
    public function createCreatures(IServiceLocator $serviceLocator): IBestiaryCreatures
    {
        return new BestiaryCreatures(
            $this->repository($serviceLocator),
            $this->sheetEngines($serviceLocator),
            $this->ruleSlices($serviceLocator),
            $this->createAccess($serviceLocator),
            $this->tagWriter($serviceLocator),
        );
    }

    /**
     * Проверка прав по областям.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryAccess Проверка.
     *
     * @throws KernelException Если порт игры недоступен.
     */
    public function createAccess(IServiceLocator $serviceLocator): BestiaryAccess
    {
        return new BestiaryAccess($this->gameScope($serviceLocator));
    }

    /**
     * Сценарии редактора.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryEditor Редактор.
     *
     * @throws KernelException Если нужный порт отсутствует.
     */
    public function createEditor(IServiceLocator $serviceLocator): BestiaryEditor
    {
        return new BestiaryEditor(
            $this->createCreatures($serviceLocator),
            $this->createAccess($serviceLocator),
            $this->ruleSlices($serviceLocator),
            $this->gameScope($serviceLocator),
        );
    }

    /**
     * HTTP-сценарий редактора.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryHttpService Сценарий.
     *
     * @throws KernelException Если нужный порт отсутствует.
     */
    public function createHttp(IServiceLocator $serviceLocator): BestiaryHttpService
    {
        return new BestiaryHttpService(
            $this->userAccess($serviceLocator),
            $this->createEditor($serviceLocator),
            $this->createCreatures($serviceLocator),
            $this->createAccess($serviceLocator),
            $this->repository($serviceLocator),
            new BestiaryViewAssembler($this->tagRepository($serviceLocator)),
        );
    }

    /**
     * Сценарий переноса существа между играми и ревизиями.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryCopier Сценарий.
     *
     * @throws KernelException Если нужный порт отсутствует.
     */
    public function createCopier(IServiceLocator $serviceLocator): BestiaryCopier
    {
        return new BestiaryCopier(
            $this->createCreatures($serviceLocator),
            $this->createAccess($serviceLocator),
            $this->sheetEngines($serviceLocator),
            $this->ruleSlices($serviceLocator),
            $this->gameScope($serviceLocator),
        );
    }

    /**
     * HTTP-сценарий переноса существа.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryCopyHttp Сценарий.
     *
     * @throws KernelException Если нужный порт отсутствует.
     */
    public function createCopyHttp(IServiceLocator $serviceLocator): BestiaryCopyHttp
    {
        return new BestiaryCopyHttp(
            $this->userAccess($serviceLocator),
            $this->createCopier($serviceLocator),
            new BestiaryViewAssembler($this->tagRepository($serviceLocator)),
        );
    }

    /**
     * Права паков.
     *
     * @return BestiaryPackAccess Проверка.
     */
    public function createPackAccess(): BestiaryPackAccess
    {
        return new BestiaryPackAccess();
    }

    /**
     * Вариации паков.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackVariations Сценарий.
     *
     * @throws KernelException Если шлюз неверен.
     */
    public function createPackVariations(IServiceLocator $serviceLocator): BestiaryPackVariations
    {
        return new BestiaryPackVariations(
            $this->packVariationRepository($serviceLocator),
            $this->packRepository($serviceLocator),
            $this->createPackAccess(),
            $this->ruleSpaces($serviceLocator),
        );
    }

    /**
     * Паки и публичный порт для B7.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IBestiaryPacks Порт.
     *
     * @throws KernelException Если шлюз неверен.
     */
    public function createPacks(IServiceLocator $serviceLocator): IBestiaryPacks
    {
        return new BestiaryPacks(
            $this->packRepository($serviceLocator),
            $this->createPackAccess(),
            $this->createPackVariations($serviceLocator),
            $this->packCreatureRepository($serviceLocator),
        );
    }

    /**
     * Вхождения существ в вариации паков.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackMembers Сценарий.
     *
     * @throws KernelException Если порт отсутствует.
     */
    public function createPackMembers(IServiceLocator $serviceLocator): BestiaryPackMembers
    {
        return new BestiaryPackMembers(
            $this->createPackVariations($serviceLocator),
            $this->packCreatureRepository($serviceLocator),
            $this->packSectionRepository($serviceLocator),
            $this->createCreatures($serviceLocator),
        );
    }

    /**
     * Дерево разделов пака.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackSections Сценарий.
     *
     * @throws KernelException Если шлюз неверен.
     */
    public function createPackSections(IServiceLocator $serviceLocator): BestiaryPackSections
    {
        $packs = $this->createPacks($serviceLocator);
        if (!$packs instanceof BestiaryPacks) {
            throw new KernelException('PORT_TYPE', 'Bestiary packs have a wrong type');
        }

        return new BestiaryPackSections(
            $packs,
            $this->createPackAccess(),
            $this->packSectionRepository($serviceLocator),
            new BestiarySectionTreeValidator(),
            $this->smartTableGateway($serviceLocator),
        );
    }

    /**
     * Создание вариаций паков.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackVariationCreator Сценарий.
     *
     * @throws KernelException Если порт отсутствует.
     */
    public function createPackVariationCreator(IServiceLocator $serviceLocator): BestiaryPackVariationCreator
    {
        $packs = $this->createPacks($serviceLocator);
        if (!$packs instanceof BestiaryPacks) {
            throw new KernelException('PORT_TYPE', 'Bestiary packs have a wrong type');
        }

        return new BestiaryPackVariationCreator(
            $packs,
            $this->createPackVariations($serviceLocator),
            $this->packCreatureRepository($serviceLocator),
            $this->createCopier($serviceLocator),
            new BestiaryVariationRules($this->ruleSpaces($serviceLocator)),
            $this->smartTableGateway($serviceLocator),
        );
    }

    /**
     * Вид пака.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackViewAssembler Сборщик.
     *
     * @throws KernelException Если порт отсутствует.
     */
    public function createPackViewAssembler(IServiceLocator $serviceLocator): BestiaryPackViewAssembler
    {
        $packs = $this->createPacks($serviceLocator);
        if (!$packs instanceof BestiaryPacks) {
            throw new KernelException('PORT_TYPE', 'Bestiary packs have a wrong type');
        }

        return new BestiaryPackViewAssembler(
            $packs,
            $this->createPackSections($serviceLocator),
            $this->createPackVariations($serviceLocator),
            $this->createPackMembers($serviceLocator),
            $this->createPackAccess(),
            $this->createCreatures($serviceLocator),
        );
    }

    /**
     * HTTP-сценарии паков.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackHttp Сценарий.
     *
     * @throws KernelException Если порт отсутствует.
     */
    public function createPackHttp(IServiceLocator $serviceLocator): BestiaryPackHttp
    {
        $packs = $this->createPacks($serviceLocator);
        if (!$packs instanceof BestiaryPacks) {
            throw new KernelException('PORT_TYPE', 'Bestiary packs have a wrong type');
        }

        return new BestiaryPackHttp(
            $this->userAccess($serviceLocator),
            $packs,
            $this->createPackSections($serviceLocator),
            $this->createPackViewAssembler($serviceLocator),
        );
    }

    /**
     * HTTP-сценарии вариаций и вхождений.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackVariationHttp Сценарий.
     *
     * @throws KernelException Если порт отсутствует.
     */
    public function createPackVariationHttp(IServiceLocator $serviceLocator): BestiaryPackVariationHttp
    {
        return new BestiaryPackVariationHttp(
            $this->userAccess($serviceLocator),
            $this->createPackVariations($serviceLocator),
            $this->createPackVariationCreator($serviceLocator),
            $this->createPackMembers($serviceLocator),
        );
    }

    /**
     * HTTP-сценарий пикера по вариациям.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackPickerHttp Сценарий.
     *
     * @throws KernelException Если порт отсутствует.
     */
    public function createPackPickerHttp(IServiceLocator $serviceLocator): BestiaryPackPickerHttp
    {
        return new BestiaryPackPickerHttp(
            $this->userAccess($serviceLocator),
            $this->createPacks($serviceLocator),
            $this->repository($serviceLocator),
            new BestiaryViewAssembler($this->tagRepository($serviceLocator)),
        );
    }

    /**
     * HTTP-сценарий из контейнера модуля.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryHttpService Сценарий.
     *
     * @throws KernelException Если сценарий неверного типа.
     */
    public function fromContainer(IServiceLocator $serviceLocator): BestiaryHttpService
    {
        $service = $serviceLocator->get(IBestiaryContainer::class)->get(BestiaryHttpService::class);
        if (!$service instanceof BestiaryHttpService) {
            throw new KernelException('PORT_TYPE', 'Bestiary HTTP has a wrong type');
        }

        return $service;
    }

    /**
     * Строки существ.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryCreatureRepository Репозиторий.
     *
     * @throws KernelException Если шлюз неверен.
     */
    private function repository(IServiceLocator $serviceLocator): BestiaryCreatureRepository
    {
        $openedTable = $this->smartTableGateway($serviceLocator)->open(BestiaryCreatureTable::class);

        return new BestiaryCreatureRepository(
            $openedTable->records(),
            $openedTable->conditionalRecords(),
            $this->tagRepository($serviceLocator),
        );
    }

    /**
     * Хранение тегов существ.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryCreatureTagRepository Репозиторий.
     *
     * @throws KernelException Если шлюз неверен.
     */
    private function tagRepository(IServiceLocator $serviceLocator): BestiaryCreatureTagRepository
    {
        $records = $this->smartTableGateway($serviceLocator)
            ->open(BestiaryCreatureTagTable::class)
            ->records();

        return new BestiaryCreatureTagRepository($records);
    }

    /**
     * Запись существа вместе с тегами.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryCreatureTagWriter Writer.
     *
     * @throws KernelException Если шлюз неверен.
     */
    private function tagWriter(IServiceLocator $serviceLocator): BestiaryCreatureTagWriter
    {
        return new BestiaryCreatureTagWriter(
            $this->tagRepository($serviceLocator),
            new BestiaryCreatureTagNormalizer(),
            $this->smartTableGateway($serviceLocator),
        );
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
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Bestiary requires ISmartTableGateway');
        }

        return $gateway;
    }

    /**
     * Сборка листа.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return ICharacterSheetEngines Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function sheetEngines(IServiceLocator $serviceLocator): ICharacterSheetEngines
    {
        $sheetEngines = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterSheetEngines::class);
        if (!$sheetEngines instanceof ICharacterSheetEngines) {
            throw new KernelException('PORT_TYPE', 'Bestiary requires ICharacterSheetEngines');
        }

        return $sheetEngines;
    }

    /**
     * Срезы правил.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return ICharacterRuleSlices Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function ruleSlices(IServiceLocator $serviceLocator): ICharacterRuleSlices
    {
        $ruleSlices = $serviceLocator->get(ICharacterContainer::class)->get(ICharacterRuleSlices::class);
        if (!$ruleSlices instanceof ICharacterRuleSlices) {
            throw new KernelException('PORT_TYPE', 'Bestiary requires ICharacterRuleSlices');
        }

        return $ruleSlices;
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IUserAccess Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'Bestiary requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Игровая область (реализация порта в Game).
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IBestiaryGameScope Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function gameScope(IServiceLocator $serviceLocator): IBestiaryGameScope
    {
        $scope = $serviceLocator->get(IGameContainer::class)->get(IBestiaryGameScope::class);
        if (!$scope instanceof IBestiaryGameScope) {
            throw new KernelException('PORT_TYPE', 'Bestiary requires IBestiaryGameScope');
        }

        return $scope;
    }

    /**
     * Строки паков.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackRepository Репозиторий.
     *
     * @throws KernelException Если шлюз неверен.
     */
    private function packRepository(IServiceLocator $serviceLocator): BestiaryPackRepository
    {
        return new BestiaryPackRepository(
            $this->smartTableGateway($serviceLocator)->open(BestiaryPackTable::class)->records(),
        );
    }

    /**
     * Строки разделов паков.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackSectionRepository Репозиторий.
     *
     * @throws KernelException Если шлюз неверен.
     */
    private function packSectionRepository(IServiceLocator $serviceLocator): BestiaryPackSectionRepository
    {
        return new BestiaryPackSectionRepository(
            $this->smartTableGateway($serviceLocator)->open(BestiaryPackSectionTable::class)->records(),
            $this->packCreatureRepository($serviceLocator),
        );
    }

    /**
     * Строки вариаций паков.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackVariationRepository Репозиторий.
     *
     * @throws KernelException Если шлюз неверен.
     */
    private function packVariationRepository(IServiceLocator $serviceLocator): BestiaryPackVariationRepository
    {
        return new BestiaryPackVariationRepository(
            $this->smartTableGateway($serviceLocator)->open(BestiaryPackVariationTable::class)->records(),
        );
    }

    /**
     * Строки вхождений существ в вариации.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return BestiaryPackCreatureRepository Репозиторий.
     *
     * @throws KernelException Если шлюз неверен.
     */
    private function packCreatureRepository(IServiceLocator $serviceLocator): BestiaryPackCreatureRepository
    {
        return new BestiaryPackCreatureRepository(
            $this->smartTableGateway($serviceLocator)->open(BestiaryPackCreatureTable::class)->records(),
            $this->packVariationRepository($serviceLocator),
        );
    }

    /**
     * Пространства правил через публичный порт RuleSpace.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IRuleSpaces Порт.
     *
     * @throws KernelException Если порта нет.
     */
    private function ruleSpaces(IServiceLocator $serviceLocator): IRuleSpaces
    {
        $ruleSpaces = $serviceLocator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
        if (!$ruleSpaces instanceof IRuleSpaces) {
            throw new KernelException('PORT_TYPE', 'Bestiary requires IRuleSpaces');
        }

        return $ruleSpaces;
    }
}
