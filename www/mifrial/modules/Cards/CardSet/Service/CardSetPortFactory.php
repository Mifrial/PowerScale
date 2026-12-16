<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Interface\Service\ICardPublicImages;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardSet\Repository\CardDefinitionRepository;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardSet\Table\CardSetTable;
use Mifrial\Core\File\Interface\Container\IFileContainer;
use Mifrial\Core\File\Interface\Service\IFileAttachments;
use Mifrial\Core\File\Interface\Service\IFilePublicBytes;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Core\User\Interface\Container\IUserContainer;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * Сборка портов и HTTP-сценариев CardSet из локатора.
 */
final class CardSetPortFactory
{
    /**
     * Создаёт порт наборов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardSets Порт.
     */
    public function createSets(IServiceLocator $serviceLocator): ICardSets
    {
        return new CardSets($this->cardSetRepository($serviceLocator), $this->manifests($serviceLocator));
    }

    /**
     * Создаёт порт определений.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDefinitions Порт.
     */
    public function createDefinitions(IServiceLocator $serviceLocator): ICardDefinitions
    {
        $rules = new CardDefinitionRules(
            $this->manifests($serviceLocator),
            $this->fileAttachments($serviceLocator),
            new CardFieldValueValidator($this->htmlSanitizer($serviceLocator)),
        );

        return new CardDefinitions(
            $this->cardSetRepository($serviceLocator),
            $this->definitionRepository($serviceLocator),
            $rules,
        );
    }

    /**
     * Создаёт порт батчевых JSON-видов определений.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDefinitionViews Порт.
     */
    public function createDefinitionViews(IServiceLocator $serviceLocator): ICardDefinitionViews
    {
        return new CardDefinitionViews(
            $this->definitionRepository($serviceLocator),
            $this->cardSetRepository($serviceLocator),
            $this->manifests($serviceLocator),
            $this->files($serviceLocator),
            $this->htmlSanitizer($serviceLocator),
        );
    }

    /**
     * Создаёт публичный порт байтов картинок карт.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardPublicImages Порт.
     */
    public function createPublicImages(IServiceLocator $serviceLocator): ICardPublicImages
    {
        return new CardPublicImages(
            $this->cardSetRepository($serviceLocator),
            $this->definitionRepository($serviceLocator),
            $this->manifests($serviceLocator),
            $this->filePublicBytes($serviceLocator),
        );
    }

    /**
     * Создаёт HTTP-сценарий наборов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardSetHttpService Сценарий.
     */
    public function createSetHttp(IServiceLocator $serviceLocator): CardSetHttpService
    {
        return new CardSetHttpService(
            $this->userAccess($serviceLocator),
            $this->setsPort($serviceLocator),
            new CardSetViewAssembler(),
        );
    }

    /**
     * Создаёт HTTP-сценарий определений.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardDefinitionHttpService Сценарий.
     */
    public function createDefinitionHttp(IServiceLocator $serviceLocator): CardDefinitionHttpService
    {
        return new CardDefinitionHttpService(
            $this->userAccess($serviceLocator),
            $this->definitionsPort($serviceLocator),
            new CardDefinitionViewAssembler(
                $this->files($serviceLocator),
                $this->setsPort($serviceLocator),
                $this->manifests($serviceLocator),
                $this->htmlSanitizer($serviceLocator),
            ),
        );
    }

    /**
     * HTTP наборов из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardSetHttpService Сценарий.
     */
    public function fromContainer(IServiceLocator $serviceLocator): CardSetHttpService
    {
        $httpService = $serviceLocator->get(ICardSetContainer::class)->get(CardSetHttpService::class);
        if (!$httpService instanceof CardSetHttpService) {
            throw new KernelException('PORT_TYPE', 'CardSet HTTP service has a wrong type');
        }

        return $httpService;
    }

    /**
     * HTTP определений из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardDefinitionHttpService Сценарий.
     */
    public function fromDefinitionContainer(IServiceLocator $serviceLocator): CardDefinitionHttpService
    {
        $httpService = $serviceLocator->get(ICardSetContainer::class)->get(CardDefinitionHttpService::class);
        if (!$httpService instanceof CardDefinitionHttpService) {
            throw new KernelException('PORT_TYPE', 'CardDefinition HTTP service has a wrong type');
        }

        return $httpService;
    }

    /**
     * Порт наборов из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardSets Порт.
     */
    private function setsPort(IServiceLocator $serviceLocator): ICardSets
    {
        $sets = $serviceLocator->get(ICardSetContainer::class)->get(ICardSets::class);
        if (!$sets instanceof ICardSets) {
            throw new KernelException('PORT_TYPE', 'CardSet requires ICardSets');
        }

        return $sets;
    }

    /**
     * Порт определений из контейнера.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardDefinitions Порт.
     */
    private function definitionsPort(IServiceLocator $serviceLocator): ICardDefinitions
    {
        $definitions = $serviceLocator->get(ICardSetContainer::class)->get(ICardDefinitions::class);
        if (!$definitions instanceof ICardDefinitions) {
            throw new KernelException('PORT_TYPE', 'CardSet requires ICardDefinitions');
        }

        return $definitions;
    }

    /**
     * Репозиторий наборов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardSetRepository Репозиторий.
     */
    private function cardSetRepository(IServiceLocator $serviceLocator): CardSetRepository
    {
        return new CardSetRepository(
            $this->smartTableGateway($serviceLocator)->open(CardSetTable::class)->records(),
        );
    }

    /**
     * Репозиторий определений.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return CardDefinitionRepository Репозиторий.
     */
    private function definitionRepository(IServiceLocator $serviceLocator): CardDefinitionRepository
    {
        return new CardDefinitionRepository(
            $this->smartTableGateway($serviceLocator)->open(CardDefinitionTable::class)->records(),
        );
    }

    /**
     * Манифесты из контейнера Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IRuleSetManifests Порт.
     */
    private function manifests(IServiceLocator $serviceLocator): IRuleSetManifests
    {
        $manifests = $serviceLocator->get(ICardContainer::class)->get(IRuleSetManifests::class);
        if (!$manifests instanceof IRuleSetManifests) {
            throw new KernelException('PORT_TYPE', 'CardSet requires IRuleSetManifests');
        }

        return $manifests;
    }

    /**
     * Публичный санитайзер HTML из контейнера Card.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ICardHtmlSanitizer Порт.
     *
     * @throws KernelException Если порт неверного типа.
     */
    private function htmlSanitizer(IServiceLocator $serviceLocator): ICardHtmlSanitizer
    {
        $sanitizer = $serviceLocator->get(ICardContainer::class)->get(ICardHtmlSanitizer::class);
        if (!$sanitizer instanceof ICardHtmlSanitizer) {
            throw new KernelException('PORT_TYPE', 'CardSet requires ICardHtmlSanitizer');
        }

        return $sanitizer;
    }

    /**
     * Guard учёток.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IUserAccess Guard.
     */
    private function userAccess(IServiceLocator $serviceLocator): IUserAccess
    {
        $userAccess = $serviceLocator->get(IUserContainer::class)->get(IUserAccess::class);
        if (!$userAccess instanceof IUserAccess) {
            throw new KernelException('PORT_TYPE', 'CardSet requires IUserAccess');
        }

        return $userAccess;
    }

    /**
     * Порт привязки файлов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFileAttachments Порт.
     */
    private function fileAttachments(IServiceLocator $serviceLocator): IFileAttachments
    {
        $attachments = $serviceLocator->get(IFileContainer::class)->get(IFileAttachments::class);
        if (!$attachments instanceof IFileAttachments) {
            throw new KernelException('PORT_TYPE', 'CardSet requires IFileAttachments');
        }

        return $attachments;
    }

    /**
     * Порт байтов файлов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFilePublicBytes Порт.
     */
    private function filePublicBytes(IServiceLocator $serviceLocator): IFilePublicBytes
    {
        $publicBytes = $serviceLocator->get(IFileContainer::class)->get(IFilePublicBytes::class);
        if (!$publicBytes instanceof IFilePublicBytes) {
            throw new KernelException('PORT_TYPE', 'CardSet requires IFilePublicBytes');
        }

        return $publicBytes;
    }

    /**
     * Порт проекций файлов.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return IFiles Порт.
     */
    private function files(IServiceLocator $serviceLocator): IFiles
    {
        $files = $serviceLocator->get(IFileContainer::class)->get(IFiles::class);
        if (!$files instanceof IFiles) {
            throw new KernelException('PORT_TYPE', 'CardSet requires IFiles');
        }

        return $files;
    }

    /**
     * Шлюз SmartTable.
     *
     * @param IServiceLocator $serviceLocator Каталог.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function smartTableGateway(IServiceLocator $serviceLocator): ISmartTableGateway
    {
        $gateway = $serviceLocator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
        if (!$gateway instanceof ISmartTableGateway) {
            throw new KernelException('PORT_TYPE', 'CardSet requires ISmartTableGateway');
        }

        return $gateway;
    }
}
