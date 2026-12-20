<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Constant\CardPermissionKeys;
use Mifrial\Cards\Card\Interface\Container\ICardContainer;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\Card\Interface\Service\ICardRulesetAdmin;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardDeck\Interface\Container\ICardDeckContainer;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardRules\Interface\Container\ICardRulesContainer;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuides;
use Mifrial\Cards\CardSet\Interface\Container\ICardSetContainer;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Interface\Service\ICardPublicImages;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardTable\Interface\Container\ICardTableContainer;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableBulk;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCommands;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCounters;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableLinks;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOffers;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOverrides;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableProgress;
use Mifrial\Cards\CardTable\Interface\Service\ICardTables;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableSeats;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableStack;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableTokens;
use Mifrial\Cards\CardTable\Service\CardTableFlowHttpService;
use Mifrial\Cards\CardTable\Service\CardTableHttpService;
use Mifrial\Cards\CardTable\Service\CardTableTokensHttpService;
use Mifrial\Cards\CardTable\Service\CardTableToolsHttpService;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class CardPortBootTest extends TestCase
{
    /**
     * boot поднимает все пять lazy-контейнеров и публичный порт манифестов.
     *
     * @return void
     */
    public function testBootResolvesContainersPortAndRoutes(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $locator = $application->getLocator();
        self::assertInstanceOf(ICardContainer::class, $locator->get(ICardContainer::class));
        self::assertInstanceOf(ICardSetContainer::class, $locator->get(ICardSetContainer::class));
        self::assertInstanceOf(ICardDeckContainer::class, $locator->get(ICardDeckContainer::class));
        self::assertInstanceOf(ICardTableContainer::class, $locator->get(ICardTableContainer::class));
        self::assertInstanceOf(ICardRulesContainer::class, $locator->get(ICardRulesContainer::class));

        $cardContainer = $locator->get(ICardContainer::class);
        self::assertInstanceOf(IRuleSetManifests::class, $cardContainer->get(IRuleSetManifests::class));
        self::assertInstanceOf(ICardRulesetAdmin::class, $cardContainer->get(ICardRulesetAdmin::class));
        self::assertInstanceOf(ICardHtmlSanitizer::class, $cardContainer->get(ICardHtmlSanitizer::class));
        $cardSetContainer = $locator->get(ICardSetContainer::class);
        self::assertInstanceOf(ICardSets::class, $cardSetContainer->get(ICardSets::class));
        self::assertInstanceOf(ICardDefinitions::class, $cardSetContainer->get(ICardDefinitions::class));
        self::assertInstanceOf(ICardPublicImages::class, $cardSetContainer->get(ICardPublicImages::class));
        self::assertInstanceOf(ICardDefinitionViews::class, $cardSetContainer->get(ICardDefinitionViews::class));
        $cardDeckContainer = $locator->get(ICardDeckContainer::class);
        self::assertInstanceOf(ICardDecks::class, $cardDeckContainer->get(ICardDecks::class));
        $cardRulesContainer = $locator->get(ICardRulesContainer::class);
        self::assertInstanceOf(ICardGuides::class, $cardRulesContainer->get(ICardGuides::class));
        self::assertInstanceOf(ICardGuideAdmin::class, $cardRulesContainer->get(ICardGuideAdmin::class));
        $cardTableContainer = $locator->get(ICardTableContainer::class);
        self::assertInstanceOf(ICardTables::class, $cardTableContainer->get(ICardTables::class));
        self::assertInstanceOf(ICardTableSeats::class, $cardTableContainer->get(ICardTableSeats::class));
        self::assertInstanceOf(ICardTableCommands::class, $cardTableContainer->get(ICardTableCommands::class));
        self::assertInstanceOf(ICardTableCounters::class, $cardTableContainer->get(ICardTableCounters::class));
        self::assertInstanceOf(ICardTableOverrides::class, $cardTableContainer->get(ICardTableOverrides::class));
        self::assertInstanceOf(ICardTableLinks::class, $cardTableContainer->get(ICardTableLinks::class));
        self::assertInstanceOf(ICardTableOffers::class, $cardTableContainer->get(ICardTableOffers::class));
        self::assertInstanceOf(ICardTableTokens::class, $cardTableContainer->get(ICardTableTokens::class));
        self::assertInstanceOf(ICardTableStack::class, $cardTableContainer->get(ICardTableStack::class));
        self::assertInstanceOf(ICardTableBulk::class, $cardTableContainer->get(ICardTableBulk::class));
        self::assertInstanceOf(ICardTableProgress::class, $cardTableContainer->get(ICardTableProgress::class));
        self::assertInstanceOf(CardTableHttpService::class, $cardTableContainer->get(CardTableHttpService::class));
        self::assertInstanceOf(CardTableToolsHttpService::class, $cardTableContainer->get(CardTableToolsHttpService::class));
        self::assertInstanceOf(CardTableTokensHttpService::class, $cardTableContainer->get(CardTableTokensHttpService::class));
        self::assertInstanceOf(CardTableFlowHttpService::class, $cardTableContainer->get(CardTableFlowHttpService::class));
        self::assertTrue(method_exists($cardContainer->get(IRuleSetManifests::class), 'resolveTypesForManifest'));

        $cardsRoutes = array_values(array_filter(
            array_keys($application->getModuleManager()->getRoutes()),
            static fn (string $route): bool => str_starts_with($route, 'card'),
        ));
        sort($cardsRoutes);
        self::assertSame([
            'card.create',
            'card.deactivate',
            'card.findPage',
            'card.get',
            'card.getRulesetByCode',
            'card.getRulesets',
            'card.update',
            'cardDeck.create',
            'cardDeck.deactivate',
            'cardDeck.findCandidates',
            'cardDeck.findPage',
            'cardDeck.get',
            'cardDeck.update',
            'cardDeck.updateEntries',
            'cardGuide.adminList',
            'cardGuide.create',
            'cardGuide.get',
            'cardGuide.list',
            'cardGuide.reorder',
            'cardGuide.setActive',
            'cardGuide.update',
            'cardRuleset.create',
            'cardRuleset.get',
            'cardRuleset.getList',
            'cardRuleset.setActive',
            'cardRuleset.update',
            'cardSet.create',
            'cardSet.deactivate',
            'cardSet.findPage',
            'cardSet.get',
            'cardSet.update',
            'cardTable.addSeat',
            'cardTable.adjustCounter',
            'cardTable.cancelOffer',
            'cardTable.cancelOffers',
            'cardTable.claimOffer',
            'cardTable.convertToken',
            'cardTable.create',
            'cardTable.createToken',
            'cardTable.dealFromSharedDeck',
            'cardTable.delete',
            'cardTable.deleteToken',
            'cardTable.drawTop',
            'cardTable.findPage',
            'cardTable.finish',
            'cardTable.flipCard',
            'cardTable.get',
            'cardTable.join',
            'cardTable.leave',
            'cardTable.linkCard',
            'cardTable.moveCard',
            'cardTable.popFromStack',
            'cardTable.pushToStack',
            'cardTable.removeCounter',
            'cardTable.removeOverride',
            'cardTable.removeSeat',
            'cardTable.resetHand',
            'cardTable.resolveOfferClaim',
            'cardTable.rotateCard',
            'cardTable.setCounter',
            'cardTable.setOverride',
            'cardTable.setPhase',
            'cardTable.setReservation',
            'cardTable.setRound',
            'cardTable.setSeatDeck',
            'cardTable.setSeatSetup',
            'cardTable.setTableSetup',
            'cardTable.setTurn',
            'cardTable.showHand',
            'cardTable.shuffleDeck',
            'cardTable.stackToGraveyard',
            'cardTable.start',
            'cardTable.transferCard',
            'cardTable.unlinkCard',
            'cardTable.untapMine',
            'cardTable.update',
        ], $cardsRoutes);
        $routes = $application->getModuleManager()->getRoutes();
        foreach (array_filter(array_keys($routes), static fn (string $name): bool => str_starts_with($name, 'cardTable.')) as $cardRoute) {
            self::assertTrue($routes[$cardRoute]['csrf'] ?? false);
        }
        self::assertArrayNotHasKey('cardTable.sync', $routes);
        self::assertArrayNotHasKey('cardGuide.delete', $routes);
        foreach (array_keys(array_filter(
            $routes,
            static fn (string $name): bool => str_starts_with($name, 'cardGuide.'),
            ARRAY_FILTER_USE_KEY,
        )) as $guideRoute) {
            self::assertTrue($routes[$guideRoute]['csrf'] ?? false);
        }
    }

    /**
     * CardPermissionKeys содержит ровно пять ожидаемых ключей.
     *
     * @return void
     */
    public function testPermissionKeysAreExact(): void
    {
        $constants = (new ReflectionClass(CardPermissionKeys::class))->getConstants();
        self::assertSame([
            'SET_CREATE' => 'cardSet.create',
            'DECK_CREATE' => 'cardDeck.create',
            'TABLE_CREATE' => 'cardTable.create',
            'RULESET_MANAGE' => 'cardRuleset.manage',
            'RULES_MANAGE' => 'cardRules.manage',
        ], $constants);
    }
}
