<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Roleplay\Bestiary\Interface\Container\IBestiaryContainer;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryCreatures;
use PHPUnit\Framework\TestCase;

/**
 * Модуль бестиария грузится через lazy-слот и отдаёт порт.
 */
final class BestiaryModuleTest extends TestCase
{
    /**
     * Контейнер и порт доступны через локатор приложения.
     *
     * @return void
     */
    public function testModuleIsRegistered(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $locator = $application->getLocator();

        $container = $locator->get(IBestiaryContainer::class);
        self::assertInstanceOf(IBestiaryContainer::class, $container);
        self::assertInstanceOf(IBestiaryCreatures::class, $container->get(IBestiaryCreatures::class));
    }
}
