<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Setup\CardModuleSetup;
use Mifrial\Cards\Card\Setup\SeedDkiManifestStep;
use Mifrial\Cards\CardDeck\Setup\CardDeckModuleSetup;
use Mifrial\Cards\CardRules\Setup\CardRulesModuleSetup;
use Mifrial\Cards\CardRules\Setup\SeedDkiGuideStep;
use Mifrial\Cards\CardSet\Setup\CardSetModuleSetup;
use Mifrial\Cards\CardTable\Setup\CardTableModuleSetup;
use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Kernel\Service\Setup\ModuleSetupCollector;
use PHPUnit\Framework\TestCase;

final class CardsSetupBootTest extends TestCase
{
    /**
     * bootSetup резолвит closure setup Card и class-string setup остальных четырёх.
     *
     * @return void
     */
    public function testBootSetupCollectsCardsSetupsAndSeedStep(): void
    {
        $application = (new ApplicationFactory())->bootSetup(dirname(__DIR__, 4));
        $entries = (new ModuleSetupCollector())->collect(
            $application->getModuleManager(),
            $application->getLocator(),
        );
        $byKey = [];
        foreach ($entries as $entry) {
            $byKey[$entry['key']] = $entry['setup'];
        }

        self::assertInstanceOf(CardModuleSetup::class, $byKey['Cards/Card']);
        self::assertInstanceOf(CardSetModuleSetup::class, $byKey['Cards/CardSet']);
        self::assertInstanceOf(CardDeckModuleSetup::class, $byKey['Cards/CardDeck']);
        self::assertInstanceOf(CardTableModuleSetup::class, $byKey['Cards/CardTable']);
        self::assertInstanceOf(CardRulesModuleSetup::class, $byKey['Cards/CardRules']);

        $cardSteps = $byKey['Cards/Card']->getDataSteps();
        self::assertCount(1, $cardSteps);
        self::assertSame(SeedDkiManifestStep::ID, $cardSteps[0]->getId());
        self::assertSame([], $byKey['Cards/CardSet']->getDataSteps());
        self::assertSame([], $byKey['Cards/CardDeck']->getDataSteps());
        self::assertSame([], $byKey['Cards/CardTable']->getDataSteps());
        $guideSteps = $byKey['Cards/CardRules']->getDataSteps();
        self::assertCount(1, $guideSteps);
        self::assertSame(SeedDkiGuideStep::ID, $guideSteps[0]->getId());
        self::assertNotEmpty($byKey['Cards/CardTable']->getTableClasses());
    }
}
