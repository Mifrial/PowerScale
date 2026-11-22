<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Service\ApplicationFactory;
use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use PHPUnit\Framework\TestCase;

/**
 * Маршруты редактора зарегистрированы и требуют актора; порт игры доступен.
 */
final class BestiaryRoutesTest extends TestCase
{
    /**
     * Действия доступны через диспетчер и требуют актора.
     *
     * @return void
     */
    public function testRoutesAreRegistered(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $payloads = [
            'bestiary.create' => ['name' => 'Волк', 'scope' => 'personal', 'choices' => []],
            'bestiary.update' => ['id' => 1, 'expectedVersion' => 1, 'choices' => []],
            'bestiary.get' => ['id' => 1],
            'bestiary.findPage' => [],
            'bestiary.publish' => ['id' => 1, 'targetScope' => 'personal'],
            'bestiary.movePackCreature' => ['variationId' => 10, 'creatureId' => 2, 'sectionCode' => null],
        ];

        foreach ($payloads as $action => $payload) {
            $result = $application->dispatch($action, $payload)->toArray();
            self::assertFalse($result['success'], $action);
            self::assertSame('AUTH_REQUIRED', $result['error']['code'], $action);
        }
    }

    /**
     * Game публикует реализацию порта игровой области.
     *
     * @return void
     */
    public function testGameScopePortIsAvailable(): void
    {
        $application = (new ApplicationFactory())->boot(dirname(__DIR__, 4));
        $ports = $application->getLocator()->get(IGameContainer::class);

        self::assertInstanceOf(IBestiaryGameScope::class, $ports->get(IBestiaryGameScope::class));
    }
}
