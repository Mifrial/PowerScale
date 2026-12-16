<?php

declare(strict_types=1);

use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\CardDeck\Interface\Container\ICardDeckContainer;
use Mifrial\Cards\CardRules\Interface\Container\ICardRulesContainer;
use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardTable\Interface\Container\ICardTableContainer;
use Mifrial\Library\Asset\Interface\Container\IAssetContainer;
use Mifrial\Messages\Chat\Interface\Container\IChatContainer;
use Mifrial\Messages\Notes\Interface\Container\INotesContainer;
use Mifrial\Roleplay\Bestiary\Interface\Container\IBestiaryContainer;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Keyword\Interface\Container\IKeywordContainer;
use Mifrial\Roleplay\Lore\Interface\Container\ILoreContainer;
use Mifrial\Roleplay\Map\Interface\Container\IMapContainer;
use Mifrial\Roleplay\Mechanic\Interface\Container\IMechanicContainer;
use Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\Scene\Interface\Container\ISceneContainer;
use Mifrial\Roleplay\Standee\Interface\Container\IStandeeContainer;
use Mifrial\Versioning\Space\Interface\Container\ISpaceContainer;

return [
    'lazy' => [
        IAssetContainer::class => [
            'group' => 'Library',
            'name' => 'Asset',
        ],
        IChatContainer::class => [
            'group' => 'Messages',
            'name' => 'Chat',
        ],
        ICardContainer::class => [
            'group' => 'Cards',
            'name' => 'Card',
        ],
        ICardSetContainer::class => [
            'group' => 'Cards',
            'name' => 'CardSet',
        ],
        ICardDeckContainer::class => [
            'group' => 'Cards',
            'name' => 'CardDeck',
        ],
        ICardTableContainer::class => [
            'group' => 'Cards',
            'name' => 'CardTable',
        ],
        ICardRulesContainer::class => [
            'group' => 'Cards',
            'name' => 'CardRules',
        ],
        INotesContainer::class => [
            'group' => 'Messages',
            'name' => 'Notes',
        ],
        ISpaceContainer::class => [
            'group' => 'Versioning',
            'name' => 'Space',
        ],
        IKeywordContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Keyword',
        ],
        ILoreContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Lore',
        ],
        IMapContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Map',
        ],
        ISceneContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Scene',
        ],
        IMechanicContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Mechanic',
        ],
        IRuleContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Rule',
        ],
        IRuleSpaceContainer::class => [
            'group' => 'Roleplay',
            'name' => 'RuleSpace',
        ],
        ICharacterContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Character',
        ],
        IBestiaryContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Bestiary',
        ],
        IGameContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Game',
        ],
        IStandeeContainer::class => [
            'group' => 'Roleplay',
            'name' => 'Standee',
        ],
    ],
];
