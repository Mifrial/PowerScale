<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Cache\Interface\Service\ICacheStore;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Character\Service\CharacterSheetEngineCache;
use PHPUnit\Framework\TestCase;

/**
 * Content-addressed кэш полной сборки листа.
 */
final class CharacterSheetEngineCacheTest extends TestCase
{
    /**
     * Повторная сборка того же входа берётся из кэша.
     *
     * @return void
     */
    public function testSecondBuildComesFromCache(): void
    {
        $data = [];
        $source = $this->createMock(ICharacterSheetEngines::class);
        $source->expects(self::once())
            ->method('build')
            ->willReturn(['kind' => 'ok', 'sheet' => ['speed' => 2]]);
        $cache = new CharacterSheetEngineCache($source, $this->store($data));

        $first = $cache->build(['raceCode' => 'human'], 1, 2, null, ['states' => []]);
        $second = $cache->build(['raceCode' => 'human'], 1, 2, null, ['states' => []]);

        self::assertSame($first, $second);
        self::assertSame(['speed' => 2], $second['sheet']);
    }

    /**
     * Другой вход — другой ключ, источник считается снова.
     *
     * @return void
     */
    public function testDifferentInputRecomputes(): void
    {
        $data = [];
        $source = $this->createMock(ICharacterSheetEngines::class);
        $source->expects(self::exactly(2))
            ->method('build')
            ->willReturnOnConsecutiveCalls(['sheet' => ['value' => 1]], ['sheet' => ['value' => 2]]);
        $cache = new CharacterSheetEngineCache($source, $this->store($data));

        $first = $cache->build(['raceCode' => 'human'], 1, 2, null, ['states' => []]);
        $second = $cache->build(['raceCode' => 'elf'], 1, 2, null, ['states' => []]);

        self::assertSame(1, $first['sheet']['value']);
        self::assertSame(2, $second['sheet']['value']);
    }

    /**
     * Непригодное хранилище не мешает сборке.
     *
     * @return void
     */
    public function testUnusableStoreAlwaysBuilds(): void
    {
        $store = $this->createMock(ICacheStore::class);
        $store->method('isUsable')->willReturn(false);
        $store->expects(self::never())->method('read');
        $store->expects(self::never())->method('write');
        $source = $this->createMock(ICharacterSheetEngines::class);
        $source->expects(self::exactly(2))
            ->method('build')
            ->willReturn(['sheet' => ['value' => 1]]);
        $cache = new CharacterSheetEngineCache($source, $store);

        $cache->build(['raceCode' => 'human'], 1, 2, null, ['states' => []]);
        $cache->build(['raceCode' => 'human'], 1, 2, null, ['states' => []]);
    }

    /**
     * Битый payload трактуется как промах.
     *
     * @return void
     */
    public function testBrokenPayloadFallsBackToSource(): void
    {
        $store = $this->createMock(ICacheStore::class);
        $store->method('isUsable')->willReturn(true);
        $store->method('read')->willReturn('{');
        $store->method('write');
        $source = $this->createMock(ICharacterSheetEngines::class);
        $source->expects(self::once())
            ->method('build')
            ->willReturn(['sheet' => ['value' => 1]]);
        $cache = new CharacterSheetEngineCache($source, $store);

        self::assertSame(
            ['sheet' => ['value' => 1]],
            $cache->build(['raceCode' => 'human'], 1, 2, null, ['states' => []]),
        );
    }

    /**
     * Ремап тоже кэшируется по своему входу.
     *
     * @return void
     */
    public function testRemapIsCached(): void
    {
        $data = [];
        $source = $this->createMock(ICharacterSheetEngines::class);
        $source->expects(self::once())
            ->method('remap')
            ->willReturn(['kind' => 'ok', 'sheet' => ['value' => 2]]);
        $cache = new CharacterSheetEngineCache($source, $this->store($data));

        $first = $cache->remap(['raceCode' => 'human'], 1, 2, 3, ['states' => []], 1);
        $second = $cache->remap(['raceCode' => 'human'], 1, 2, 3, ['states' => []], 1);

        self::assertSame($first, $second);
    }

    /**
     * Хранилище в памяти.
     *
     * @param array<string, string> $data Слоты.
     *
     * @return ICacheStore Store.
     */
    private function store(array &$data): ICacheStore
    {
        $store = $this->createMock(ICacheStore::class);
        $store->method('isUsable')->willReturn(true);
        $store->method('read')->willReturnCallback(
            static function (string $key) use (&$data): ?string {
                return $data[$key] ?? null;
            },
        );
        $store->method('write')->willReturnCallback(
            static function (string $key, string $payload) use (&$data): void {
                $data[$key] = $payload;
            },
        );

        return $store;
    }
}
