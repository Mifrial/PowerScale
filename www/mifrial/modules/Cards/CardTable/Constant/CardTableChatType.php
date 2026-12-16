<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Constant;

/**
 * Строка типа чата карточного стола в реестре донора Chat.
 */
final class CardTableChatType
{
    public const TYPE = 'card_table';

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
