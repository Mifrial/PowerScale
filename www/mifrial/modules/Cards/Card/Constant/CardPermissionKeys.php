<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Constant;

/**
 * Глобальные ключи прав карточных столов.
 */
final class CardPermissionKeys
{
    public const SET_CREATE = 'cardSet.create';

    public const DECK_CREATE = 'cardDeck.create';

    public const TABLE_CREATE = 'cardTable.create';

    public const RULESET_MANAGE = 'cardRuleset.manage';

    public const RULES_MANAGE = 'cardRules.manage';

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
