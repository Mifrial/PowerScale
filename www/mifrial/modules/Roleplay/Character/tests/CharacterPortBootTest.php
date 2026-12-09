<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterActualMutations;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterCombatLayers;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterFormulaContexts;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterOsSteps;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\CharacterPortFactory;
use Mifrial\Roleplay\Character\Service\CharacterRuleSliceCache;
use Mifrial\Roleplay\Character\Service\CharacterSheetEngine;
use Mifrial\Roleplay\Character\Service\CharacterSheetEngineCache;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class CharacterPortBootTest extends TestCase
{
    /**
     * Lazy-контейнер отдаёт фасад и маршруты save.
     *
     * @return void
     */
    public function testBootResolvesCharactersWithoutHttpRoutes(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $characterContainer = $application->getLocator()->get(ICharacterContainer::class);
        $characters = $characterContainer->get(ICharacters::class);
        self::assertInstanceOf(ICharacters::class, $characters);
        $ruleSlices = $characterContainer->get(ICharacterRuleSlices::class);
        self::assertInstanceOf(ICharacterRuleSlices::class, $ruleSlices);
        $osSteps = $characterContainer->get(ICharacterOsSteps::class);
        self::assertInstanceOf(ICharacterOsSteps::class, $osSteps);
        $sheets = $characterContainer->get(ICharacterSheets::class);
        self::assertInstanceOf(ICharacterSheets::class, $sheets);
        $mutations = $characterContainer->get(ICharacterActualMutations::class);
        self::assertInstanceOf(ICharacterActualMutations::class, $mutations);
        $formulaContexts = $characterContainer->get(ICharacterFormulaContexts::class);
        self::assertInstanceOf(ICharacterFormulaContexts::class, $formulaContexts);
        $combatLayers = $characterContainer->get(ICharacterCombatLayers::class);
        self::assertInstanceOf(ICharacterCombatLayers::class, $combatLayers);
        $routes = $application->getModuleManager()->getRoutes();
        self::assertArrayHasKey('character.create', $routes);
        self::assertArrayHasKey('character.update', $routes);
        self::assertArrayHasKey('character.validate', $routes);
        self::assertArrayHasKey('character.getList', $routes);
        self::assertArrayHasKey('character.get', $routes);
        self::assertArrayHasKey('character.updateVisibility', $routes);
        self::assertArrayNotHasKey('character.updateOwnerNotes', $routes);
        self::assertArrayHasKey('character.applyActualPatch', $routes);
        $loadedCharacter = false;
        foreach ($application->getModuleManager()->getLoadedModules() as $loadedModule) {
            if ($loadedModule['group'] === 'Roleplay' && $loadedModule['name'] === 'Character') {
                $loadedCharacter = true;
                break;
            }
        }

        self::assertTrue($loadedCharacter);
    }

    /**
     * Порт среза кэширует, и сборка листа берёт тот же экземпляр.
     *
     * @return void
     */
    public function testRuleSlicePortIsSharedWithSheetEngine(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $locator = $application->getLocator();
        $ruleSlices = $locator->get(ICharacterContainer::class)->get(ICharacterRuleSlices::class);
        self::assertInstanceOf(CharacterRuleSliceCache::class, $ruleSlices);
        self::assertSame(
            $ruleSlices,
            $locator->get(ICharacterContainer::class)->get(ICharacterRuleSlices::class),
        );

        $engine = (new CharacterPortFactory())->createSheetEngine($locator);
        self::assertInstanceOf(CharacterSheetEngine::class, $engine);
        self::assertSame($ruleSlices, $this->engineRuleSlices($engine));
    }

    /**
     * Порт сборки листа кэширует полный отчёт.
     *
     * @return void
     */
    public function testSheetEnginePortIsCached(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $container = $application->getLocator()->get(ICharacterContainer::class);
        $engine = $container->get(ICharacterSheetEngines::class);

        self::assertInstanceOf(CharacterSheetEngineCache::class, $engine);
        self::assertSame($engine, $container->get(ICharacterSheetEngines::class));
    }

    /**
     * Срез, с которым собран движок листа.
     *
     * @param CharacterSheetEngine $engine Движок.
     *
     * @return ICharacterRuleSlices Срез движка.
     */
    private function engineRuleSlices(CharacterSheetEngine $engine): ICharacterRuleSlices
    {
        $property = new ReflectionProperty(CharacterSheetEngine::class, 'ruleSlices');
        $ruleSlices = $property->getValue($engine);
        self::assertInstanceOf(ICharacterRuleSlices::class, $ruleSlices);

        return $ruleSlices;
    }
}
