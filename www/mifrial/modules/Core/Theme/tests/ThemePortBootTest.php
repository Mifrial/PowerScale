<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Core\Theme\Interface\Container\IThemeContainer;
use Mifrial\Core\Theme\Interface\Service\IThemes;
use Mifrial\Core\Theme\Service\ThemeHttpService;
use PHPUnit\Framework\TestCase;

final class ThemePortBootTest extends TestCase
{
    /**
     * Boot разрешает контейнер, фасад и HTTP-сценарий.
     *
     * @return void
     */
    public function testBootResolvesThemePorts(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $themeContainer = $application->getLocator()->get(IThemeContainer::class);
        self::assertInstanceOf(IThemeContainer::class, $themeContainer);
        self::assertInstanceOf(IThemes::class, $themeContainer->get(IThemes::class));
        self::assertInstanceOf(ThemeHttpService::class, $themeContainer->get(ThemeHttpService::class));
    }

    /**
     * Все семь маршрутов есть, у каждого CSRF, лишних theme.* нет.
     *
     * @return void
     */
    public function testThemeRoutesRequireCsrf(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $routes = $application->getModuleManager()->getRoutes();
        $expectedRoutes = [
            'theme.getState',
            'theme.create',
            'theme.update',
            'theme.delete',
            'theme.setDefault',
            'theme.setPageTheme',
            'theme.clearPageTheme',
        ];

        foreach ($expectedRoutes as $routeName) {
            self::assertArrayHasKey($routeName, $routes);
            self::assertTrue($routes[$routeName]['csrf'] ?? false, $routeName . ' must require CSRF');
        }

        $themeRoutes = array_values(array_filter(
            array_keys($routes),
            static fn (string $routeName): bool => str_starts_with($routeName, 'theme.'),
        ));
        sort($themeRoutes);
        sort($expectedRoutes);
        self::assertSame($expectedRoutes, $themeRoutes);
        self::assertArrayNotHasKey('theme.get', $routes);
        self::assertArrayNotHasKey('theme.list', $routes);
    }
}
