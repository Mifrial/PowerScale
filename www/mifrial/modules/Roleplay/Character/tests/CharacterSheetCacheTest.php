<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Cache\Interface\Service\ICacheStore;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\CharacterSheetCache;
use PHPUnit\Framework\TestCase;

/**
 * Content-addressed кэш полного пересчёта листа.
 */
final class CharacterSheetCacheTest extends TestCase
{
    /**
     * Повторный расчёт того же входа берётся из кэша.
     *
     * @return void
     */
    public function testSecondComputeComesFromCache(): void
    {
        $data = [];
        $source = $this->createMock(ICharacterSheets::class);
        $source->expects(self::once())
            ->method('compute')
            ->willReturn(['abilityLevels' => ['strike' => 2]]);
        $cache = new CharacterSheetCache($source, $this->store($data));

        $first = $cache->compute($this->slice(), ['raceCode' => 'human'], ['states' => []]);
        $second = $cache->compute($this->slice(), ['raceCode' => 'human'], ['states' => []]);

        self::assertSame($first, $second);
        self::assertSame(['abilityLevels' => ['strike' => 2]], $second);
    }

    /**
     * Другой sheet — другой ключ, источник считается снова.
     *
     * @return void
     */
    public function testDifferentInputRecomputes(): void
    {
        $data = [];
        $source = $this->createMock(ICharacterSheets::class);
        $source->expects(self::exactly(2))
            ->method('compute')
            ->willReturnOnConsecutiveCalls(['value' => 1], ['value' => 2]);
        $cache = new CharacterSheetCache($source, $this->store($data));

        $first = $cache->compute($this->slice(), ['raceCode' => 'human'], ['states' => []]);
        $second = $cache->compute($this->slice(), ['raceCode' => 'human'], ['states' => ['wound']]);

        self::assertSame(1, $first['value']);
        self::assertSame(2, $second['value']);
    }

    /**
     * Непригодное хранилище не мешает расчёту.
     *
     * @return void
     */
    public function testUnusableStoreAlwaysComputes(): void
    {
        $store = $this->createMock(ICacheStore::class);
        $store->method('isUsable')->willReturn(false);
        $store->expects(self::never())->method('read');
        $store->expects(self::never())->method('write');
        $source = $this->createMock(ICharacterSheets::class);
        $source->expects(self::exactly(2))
            ->method('compute')
            ->willReturn(['value' => 1]);
        $cache = new CharacterSheetCache($source, $store);

        $cache->compute($this->slice(), ['raceCode' => 'human'], ['states' => []]);
        $cache->compute($this->slice(), ['raceCode' => 'human'], ['states' => []]);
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
        $source = $this->createMock(ICharacterSheets::class);
        $source->expects(self::once())
            ->method('compute')
            ->willReturn(['value' => 1]);
        $cache = new CharacterSheetCache($source, $store);

        self::assertSame(['value' => 1], $cache->compute($this->slice(), ['raceCode' => 'human'], ['states' => []]));
    }

    /**
     * Валидатор и допуск делегируются источнику.
     *
     * @return void
     */
    public function testValidationDelegates(): void
    {
        $validation = new CharacterValidation([], [], [], 0, [], [], [], true);
        $source = $this->createMock(ICharacterSheets::class);
        $source->expects(self::once())->method('validate')->willReturn($validation);
        $source->expects(self::once())->method('acceptsStoredChoices')->willReturn(true);
        $data = [];
        $cache = new CharacterSheetCache($source, $this->store($data));

        self::assertSame($validation, $cache->validate($this->slice(), new CharacterChoices('Hero', 'human', [], [], [], [], null)));
        self::assertTrue($cache->acceptsStoredChoices(1, 2, []));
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

    /**
     * Пустой срез ревизии.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 2, 'world', [], []);
    }
}
