<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Service\CharacterRuleSliceCache;
use PHPUnit\Framework\TestCase;

/**
 * Кэш среза ревизии на время запроса.
 */
final class CharacterRuleSliceCacheTest extends TestCase
{
    /**
     * Повторный запрос той же пары не идёт в источник.
     *
     * @return void
     */
    public function testSamePairIsLoadedOnce(): void
    {
        $source = $this->source();
        $cache = new CharacterRuleSliceCache($source);

        $first = $cache->get(13, 98);
        $second = $cache->get(13, 98);

        self::assertSame($first, $second);
        self::assertSame(1, $source->calls);
    }

    /**
     * Разные пары кэшируются раздельно.
     *
     * @return void
     */
    public function testDifferentPairsAreSeparate(): void
    {
        $source = $this->source();
        $cache = new CharacterRuleSliceCache($source);

        $cache->get(13, 98);
        $cache->get(14, 4);
        $cache->get(13, 98);

        self::assertSame(2, $source->calls);
    }

    /**
     * forget снимает только названную пару.
     *
     * @return void
     */
    public function testForgetReloadsOnlyNamedPair(): void
    {
        $source = $this->source();
        $cache = new CharacterRuleSliceCache($source);
        $cache->get(13, 98);
        $cache->get(14, 4);

        $cache->forget(13, 98);
        $cache->get(14, 4);
        self::assertSame(2, $source->calls);

        $cache->get(13, 98);
        self::assertSame(3, $source->calls);
    }

    /**
     * reset снимает все пары.
     *
     * @return void
     */
    public function testResetDropsEverything(): void
    {
        $source = $this->source();
        $cache = new CharacterRuleSliceCache($source);
        $cache->get(13, 98);
        $cache->get(14, 4);

        $cache->reset();
        $cache->get(13, 98);
        $cache->get(14, 4);

        self::assertSame(4, $source->calls);
    }

    /**
     * Отказ источника не запоминается.
     *
     * @return void
     */
    public function testExceptionIsNotCached(): void
    {
        $source = $this->source();
        $source->failNext = true;
        $cache = new CharacterRuleSliceCache($source);

        try {
            $cache->get(13, 98);
            self::fail('missing slice must fail');
        } catch (CharacterNotFoundException $exception) {
            self::assertSame('CHARACTER_NOT_FOUND', $exception->getErrorCode());
        }

        self::assertSame(13, $cache->get(13, 98)->getSpaceId());
        self::assertSame(2, $source->calls);
    }

    /**
     * Источник счёта вызовов.
     *
     * @return ICharacterRuleSlices Источник.
     */
    private function source(): ICharacterRuleSlices
    {
        return new class () implements ICharacterRuleSlices {
            public int $calls = 0;

            public bool $failNext = false;

            public function get(int $spaceId, int $revision): CharacterRuleSlice
            {
                $this->calls++;
                if ($this->failNext) {
                    $this->failNext = false;

                    throw new CharacterNotFoundException();
                }

                return new CharacterRuleSlice($spaceId, $revision, 'world', [], []);
            }
        };
    }
}
