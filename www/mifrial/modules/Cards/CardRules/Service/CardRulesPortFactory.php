<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Service;

use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardRules\Interface\Container\ICardRulesContainer;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuides;
use Mifrial\Cards\CardRules\Repository\CardGuideSectionRepository;
use Mifrial\Cards\CardRules\Table\CardGuideSectionTable;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\SmartTable\Service\SmartTableTransactionRunner;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * Сборка портов и HTTP-сценариев CardRules из локатора.
 */
final class CardRulesPortFactory
{
    /**
     * Создаёт публичный порт справочника правил.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardGuides Порт.
     */
    public function createGuides(IServiceLocator $serviceLocator): ICardGuides
    {
        return new CardGuides($this->sectionRepository($serviceLocator), $this->guideRules($serviceLocator));
    }

    /**
     * Создаёт админский порт справочника правил.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardGuideAdmin Порт.
     */
    public function createAdmin(IServiceLocator $serviceLocator): ICardGuideAdmin
    {
        return new CardGuideAdmin(
            $this->sectionRepository($serviceLocator),
            $this->guideRules($serviceLocator),
            new SmartTableTransactionRunner($this->smartTableGateway($serviceLocator)),
        );
    }

    /**
     * Создаёт публичный HTTP-сценарий правил.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardGuideHttpService Сценарий.
     */
    public function createHttp(IServiceLocator $serviceLocator): CardGuideHttpService
    {
        return new CardGuideHttpService($this->guidesPort($serviceLocator), new CardGuideViewAssembler());
    }

    /**
     * Создаёт админский HTTP-сценарий правил.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardGuideAdminHttpService Сценарий.
     */
    public function createAdminHttp(IServiceLocator $serviceLocator): CardGuideAdminHttpService
    {
        return new CardGuideAdminHttpService(
            $this->userAccess($serviceLocator),
            $this->adminPort($serviceLocator),
            new CardGuideViewAssembler(),
        );
    }

    /**
     * Публичный HTTP-сценарий из контейнера CardRules.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardGuideHttpService Сценарий.
     *
     * @throws KernelException Если тип неверен.
     */
    public function fromContainer(IServiceLocator $serviceLocator): CardGuideHttpService
    {
        $httpService = $serviceLocator->get(ICardRulesContainer::class)->get(CardGuideHttpService::class);
        if (!$httpService instanceof CardGuideHttpService) {
            throw new KernelException('PORT_TYPE', 'CardRules HTTP service has a wrong type');
        }

        return $httpService;
    }

    /**
     * Админский HTTP-сценарий из контейнера CardRules.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardGuideAdminHttpService Сценарий.
     *
     * @throws KernelException Если тип неверен.
     */
    public function fromAdminContainer(IServiceLocator $serviceLocator): CardGuideAdminHttpService
    {
        $httpService = $serviceLocator->get(ICardRulesContainer::class)->get(CardGuideAdminHttpService::class);
        if (!$httpService instanceof CardGuideAdminHttpService) {
            throw new KernelException('PORT_TYPE', 'CardRules admin HTTP service has a wrong type');
        }

        return $httpService;
    }

    /**
     * Репозиторий разделов поверх шлюза.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardGuideSectionRepository Репозиторий.
     */
    private function sectionRepository(IServiceLocator $serviceLocator): CardGuideSectionRepository
    {
        return new CardGuideSectionRepository(
            $this->smartTableGateway($serviceLocator)->open(CardGuideSectionTable::class)->records(),
        );
    }

    /**
     * Правила справочника с манифестами и санитайзером из публичных портов Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardGuideRules Правила.
     */
    private function guideRules(IServiceLocator $serviceLocator): CardGuideRules
    {
        return new CardGuideRules($this->manifests($serviceLocator), $this->htmlSanitizer($serviceLocator));
    }

    /**
     * Публичный порт правил из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardGuides Порт.
     *
     * @throws KernelException Если тип неверен.
     */
    private function guidesPort(IServiceLocator $serviceLocator): ICardGuides
    {
        $guides = $serviceLocator->get(ICardRulesContainer::class)->get(ICardGuides::class);
        if (!$guides instanceof ICardGuides) {
            throw new KernelException('PORT_TYPE', 'CardRules requires ICardGuides');
        }

        return $guides;
    }

    /**
     * Админский порт из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardGuideAdmin Порт.
     *
     * @throws KernelException Если тип неверен.
     */
    private function adminPort(IServiceLocator $serviceLocator): ICardGuideAdmin
    {
        $admin = $serviceLocator->get(ICardRulesContainer::class)->get(ICardGuideAdmin::class);
        if (!$admin instanceof ICardGuideAdmin) {
            throw new KernelException('PORT_TYPE', 'CardRules requires ICardGuideAdmin');
        }

        return $admin;
    }

    /**
     * Манифесты систем из контейнера Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IRuleSetManifests Порт.
     *
     * @throws KernelException Если тип неверен.
     */
    private function manifests(IServiceLocator $serviceLocator): IRuleSetManifests
    {
        $manifests = $serviceLocator->get(ICardContainer::class)->get(IRuleSetManifests::class);
        if (!$manifests instanceof IRuleSetManifests) {
            throw new KernelException('PORT_TYPE', 'CardRules requires IRuleSetManifests');
        }

        return $manifests;
    }

    /**
     * Санитайзер HTML из контейнера Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardHtmlSanitizer Порт.
     *
     * @throws KernelException Если тип неверен.
     */
    private function htmlSanitizer(IServiceLocator $serviceLocator): ICardHtmlSanitizer
    {
        $sanitizer = $serviceLocator->get(ICardContainer::class)->get(ICardHtmlSanitizer::class);
        if (!$sanitizer instanceof ICardHtmlSanitizer) {
            throw new KernelException('PORT_TYPE', 'CardRules requires ICardHtmlSanitizer');
        }

        return $sanitizer;
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Guard.
     *
     * @throws KernelException Если тип неверен.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'CardRules requires IUserAccess');
        }

        return $userAccess;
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
            throw new KernelException('PORT_TYPE', 'CardRules requires ISmartTableGateway');
        }

        return $gateway;
    }
}
