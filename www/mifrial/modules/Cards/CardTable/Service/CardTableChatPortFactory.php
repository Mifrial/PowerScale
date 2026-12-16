<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Core\Kernel\Exception\KernelException;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Service\ILogger;
use Mifrial\Core\Kernel\Interface\Service\IServiceLocator;
use Mifrial\Messages\Chat\Interface\Container\IChatContainer;
use Mifrial\Messages\Chat\Interface\Service\IChats;
use Mifrial\Messages\Chat\Interface\Service\IChatTypeRegistry;

/**
 * Сборка чата и журнала карточного стола из публичных портов Chat.
 */
final class CardTableChatPortFactory
{
    /**
     * Создаёт сценарий чата стола.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return CardTableChat Сценарий чата.
     *
     * @throws KernelException Если порта Chat нет или неверный тип.
     */
    public function createChat(IServiceLocator $serviceLocator): CardTableChat
    {
        $chatContainer = $this->chatContainer($serviceLocator);
        $registry = $chatContainer->get(IChatTypeRegistry::class);
        $chats = $chatContainer->get(IChats::class);
        if (!$registry instanceof IChatTypeRegistry || !$chats instanceof IChats) {
            throw new KernelException('PORT_TYPE', 'CardTable requires chat ports');
        }

        $deps = new CardTableDependencyFactory();

        return new CardTableChat(
            $registry,
            $chats,
            $deps->tableRepository($serviceLocator),
            $deps->seatRepository($serviceLocator),
            $deps->transactionRunner($serviceLocator),
            $this->logger($serviceLocator),
        );
    }

    /**
     * Создаёт журнал стола.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return CardTableJournal Журнал.
     *
     * @throws KernelException Если порта Chat или логгера нет.
     */
    public function createJournal(IServiceLocator $serviceLocator): CardTableJournal
    {
        $chatContainer = $this->chatContainer($serviceLocator);
        $chats = $chatContainer->get(IChats::class);
        if (!$chats instanceof IChats) {
            throw new KernelException('PORT_TYPE', 'CardTable requires IChats');
        }

        $deps = new CardTableDependencyFactory();

        return new CardTableJournal(
            $chats,
            $this->createChat($serviceLocator),
            $deps->tableRepository($serviceLocator),
            new CardTableJournalFormatter(),
            $this->logger($serviceLocator),
        );
    }

    /**
     * Контейнер Chat из локатора.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return IChatContainer Контейнер.
     *
     * @throws KernelException Если контейнера нет.
     */
    private function chatContainer(IServiceLocator $serviceLocator): IChatContainer
    {
        $chatContainer = $serviceLocator->get(IChatContainer::class);
        if (!$chatContainer instanceof IChatContainer) {
            throw new KernelException('PORT_TYPE', 'CardTable requires IChatContainer');
        }

        return $chatContainer;
    }

    /**
     * Логгер процесса из контейнера Kernel.
     *
     * @param IServiceLocator $serviceLocator Каталог контейнеров.
     *
     * @return ILogger Логгер.
     *
     * @throws KernelException Если порта логгера нет.
     */
    private function logger(IServiceLocator $serviceLocator): ILogger
    {
        $kernelContainer = $serviceLocator->get(IKernelContainer::class);
        if (!$kernelContainer instanceof IKernelContainer) {
            throw new KernelException('PORT_TYPE', 'CardTable requires IKernelContainer');
        }

        $logger = $kernelContainer->get(ILogger::class);
        if (!$logger instanceof ILogger) {
            throw new KernelException('PORT_TYPE', 'CardTable requires ILogger');
        }

        return $logger;
    }
}
