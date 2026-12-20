<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Schema\CardSchema;
use Mifrial\Cards\Card\Setup\CardModuleSetup;
use Mifrial\Cards\Card\Setup\SeedDkiManifestStep;
use Mifrial\Cards\Card\Table\CardRulesetTable;
use Mifrial\Cards\CardDeck\Schema\CardDeckSchema;
use Mifrial\Cards\CardDeck\Setup\CardDeckModuleSetup;
use Mifrial\Cards\CardDeck\Table\CardDeckEntryTable;
use Mifrial\Cards\CardDeck\Table\CardDeckTable;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Cards\CardRules\Schema\CardRulesSchema;
use Mifrial\Cards\CardRules\Setup\CardRulesModuleSetup;
use Mifrial\Cards\CardRules\Setup\SeedDkiGuideStep;
use Mifrial\Cards\CardRules\Table\CardGuideSectionTable;
use Mifrial\Cards\CardSet\Schema\CardSetSchema;
use Mifrial\Cards\CardSet\Setup\CardSetModuleSetup;
use Mifrial\Cards\CardSet\Table\CardDefinitionTable;
use Mifrial\Cards\CardSet\Table\CardSetTable;
use Mifrial\Cards\CardTable\Schema\CardTableSchema;
use Mifrial\Cards\CardTable\Setup\CardTableModuleSetup;
use Mifrial\Cards\CardTable\Table\CardCounterTable;
use Mifrial\Cards\CardTable\Table\CardInstanceTable;
use Mifrial\Cards\CardTable\Table\CardLinkTable;
use Mifrial\Cards\CardTable\Table\CardOverrideTable;
use Mifrial\Cards\CardTable\Table\CardTableDeliveryTable;
use Mifrial\Cards\CardTable\Table\CardTableOfferTable;
use Mifrial\Cards\CardTable\Table\CardTableSeatTable;
use Mifrial\Cards\CardTable\Table\CardTableSetupTable;
use Mifrial\Cards\CardTable\Table\CardTableTable;
use Mifrial\Cards\CardTable\Table\CardZoneTable;
use PHPUnit\Framework\TestCase;

final class CardSchemaAndSetupTest extends TestCase
{
    /**
     * Точные списки таблиц всех пяти Schema.
     *
     * @return void
     */
    public function testSchemasListExactTables(): void
    {
        self::assertSame([CardRulesetTable::class], CardSchema::getTableClasses());
        self::assertSame([CardSetTable::class, CardDefinitionTable::class], CardSetSchema::getTableClasses());
        self::assertSame([CardDeckTable::class, CardDeckEntryTable::class], CardDeckSchema::getTableClasses());
        self::assertSame([
            CardTableTable::class,
            CardTableSeatTable::class,
            CardTableSetupTable::class,
            CardZoneTable::class,
            CardInstanceTable::class,
            CardCounterTable::class,
            CardOverrideTable::class,
            CardLinkTable::class,
            CardTableOfferTable::class,
            CardTableDeliveryTable::class,
        ], CardTableSchema::getTableClasses());
        self::assertSame([CardGuideSectionTable::class], CardRulesSchema::getTableClasses());
    }

    /**
     * Setup совпадают со Schema; data-шаг только у Card.
     *
     * @return void
     */
    public function testSetupsAndDataSteps(): void
    {
        $manifests = $this->createStub(IRuleSetManifests::class);
        $cardSetup = new CardModuleSetup($manifests);
        self::assertSame(CardSchema::getTableClasses(), $cardSetup->getTableClasses());
        $dataSteps = $cardSetup->getDataSteps();
        self::assertCount(1, $dataSteps);
        self::assertInstanceOf(SeedDkiManifestStep::class, $dataSteps[0]);
        self::assertSame(SeedDkiManifestStep::ID, $dataSteps[0]->getId());
        self::assertSame('Cards/Card:seed.dki-manifest', $dataSteps[0]->getId());

        $setSetup = new CardSetModuleSetup();
        self::assertSame(CardSetSchema::getTableClasses(), $setSetup->getTableClasses());
        self::assertSame([], $setSetup->getDataSteps());
        $deckSetup = new CardDeckModuleSetup();
        self::assertSame(CardDeckSchema::getTableClasses(), $deckSetup->getTableClasses());
        self::assertSame([], $deckSetup->getDataSteps());
        $tableSetup = new CardTableModuleSetup();
        self::assertSame(CardTableSchema::getTableClasses(), $tableSetup->getTableClasses());
        self::assertSame([], $tableSetup->getDataSteps());
        $guideAdmin = $this->createStub(ICardGuideAdmin::class);
        $rulesSetup = new CardRulesModuleSetup($guideAdmin);
        self::assertSame(CardRulesSchema::getTableClasses(), $rulesSetup->getTableClasses());
        $guideSteps = $rulesSetup->getDataSteps();
        self::assertCount(1, $guideSteps);
        self::assertInstanceOf(SeedDkiGuideStep::class, $guideSteps[0]);
        self::assertSame(SeedDkiGuideStep::ID, $guideSteps[0]->getId());
        self::assertSame('Cards/CardRules:seed.dki-guide', $guideSteps[0]->getId());
    }
}
