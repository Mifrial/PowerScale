<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * Сборка портов и HTTP-сценария Card из локатора.
 */
final class CardPortFactory
{
    /**
     * Создаёт порт систем правил.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IRuleSetManifests Порт.
     *
     * @throws KernelException Если нет шлюза SmartTable.
     */
    public function create(IServiceLocator $serviceLocator): IRuleSetManifests
    {
        $validator = new RuleSetManifestValidator();
        $records = $this->smartTableGateway($serviceLocator)->open(CardRulesetTable::class)->records();

        return new RuleSetManifests(
            new CardRulesetRepository($records, $validator),
            $validator,
            new TypeSchemaMerger(),
        );
    }

    /**
     * Создаёт админский порт систем правил.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardRulesetAdmin Порт.
     *
     * @throws KernelException Если нет шлюза SmartTable.
     */
    public function createAdmin(IServiceLocator $serviceLocator): ICardRulesetAdmin
    {
        $validator = new RuleSetManifestValidator();
        $records = $this->smartTableGateway($serviceLocator)->open(CardRulesetTable::class)->records();

        return new CardRulesetAdmin(new CardRulesetRepository($records, $validator), $validator);
    }

    /**
     * Создаёт публичный порт санитайзера HTML.
     *
     * @return ICardHtmlSanitizer Порт.
     */
    public function createHtmlSanitizer(): ICardHtmlSanitizer
    {
        return new CardHtmlSanitizer();
    }

    /**
     * Создаёт HTTP-сценарий.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardHttpService Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function createHttp(IServiceLocator $serviceLocator): CardHttpService
    {
        return new CardHttpService($this->manifests($serviceLocator), new RuleSetViewAssembler());
    }

    /**
     * Создаёт HTTP-сценарий админского редактора.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardRulesetAdminHttpService Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function createAdminHttp(IServiceLocator $serviceLocator): CardRulesetAdminHttpService
    {
        return new CardRulesetAdminHttpService(
            $this->userAccess($serviceLocator),
            $this->adminPort($serviceLocator),
            new RuleSetViewAssembler(),
        );
    }

    /**
     * Админский HTTP-сценарий из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardRulesetAdminHttpService Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromAdminContainer(IServiceLocator $serviceLocator): CardRulesetAdminHttpService
    {
        $cardHttpService = $serviceLocator->get(ICardContainer::class)->get(CardRulesetAdminHttpService::class);
        if (!$cardHttpService instanceof CardRulesetAdminHttpService) {
            throw new KernelException('PORT_TYPE', 'Card admin HTTP service has a wrong type');
        }

        return $cardHttpService;
    }

    /**
     * Возвращает HTTP-сценарий из контейнера Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardHttpService Сценарий.
     *
     * @throws KernelException Если порт неверного типа.
     */
    public function fromContainer(IServiceLocator $serviceLocator): CardHttpService
    {
        $cardContainer = $serviceLocator->get(ICardContainer::class);
        $cardHttpService = $cardContainer->get(CardHttpService::class);
        if (!$cardHttpService instanceof CardHttpService) {
            throw new KernelException('PORT_TYPE', 'Card HTTP service has a wrong type');
        }

        return $cardHttpService;
    }

    /**
     * Админский порт из контейнера Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardRulesetAdmin Порт.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function adminPort(IServiceLocator $serviceLocator): ICardRulesetAdmin
    {
        $admin = $serviceLocator->get(ICardContainer::class)->get(ICardRulesetAdmin::class);
        if (!$admin instanceof ICardRulesetAdmin) {
            throw new KernelException('PORT_TYPE', 'Card admin requires ICardRulesetAdmin');
        }

        return $admin;
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Guard.
     *
     * @throws KernelException Если тип чужой.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'Card admin requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Порт манифестов из контейнера Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IRuleSetManifests Порт.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function manifests(IServiceLocator $serviceLocator): IRuleSetManifests
    {
        $manifests = $serviceLocator->get(ICardContainer::class)->get(IRuleSetManifests::class);
        if (!$manifests instanceof IRuleSetManifests) {
            throw new KernelException('PORT_TYPE', 'Card HTTP requires IRuleSetManifests');
        }

        return $manifests;
    }

    /**
     * Шлюз SmartTable.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     *
     * @throws KernelException Если тип неверен.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'Card requires ISmartTableGateway');
        }

        return $gateway;
    }
}
