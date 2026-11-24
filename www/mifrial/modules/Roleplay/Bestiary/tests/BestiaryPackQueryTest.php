<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Roleplay\Bestiary\Dto\BestiaryPackQuery;
use PHPUnit\Framework\TestCase;

/**
 * Поиск паков — подстрока имени или кода.
 */
final class BestiaryPackQueryTest extends TestCase
{
    /**
     * Пустой поиск не даёт LIKE-условия.
     *
     * @return void
     */
    public function testEmptyQueryHasNoPattern(): void
    {
        self::assertNull($this->query(null)->queryLike());
        self::assertNull($this->query('')->queryLike());
        self::assertNull($this->query('   ')->queryLike());
    }

    /**
     * Непустой поиск обрамляется звёздочками и очищается от краёв.
     *
     * @return void
     */
    public function testQueryBecomesSubstringPattern(): void
    {
        self::assertSame('%Долина%', $this->query('Долина')->queryLike());
        self::assertSame('%Долина%', $this->query('  Долина  ')->queryLike());
        self::assertSame('%bandits%', $this->query('bandits')->queryLike());
    }

    /**
     * Собирает фильтр с заданным поиском.
     *
     * @param string|null $query Поиск.
     *
     * @return BestiaryPackQuery Фильтр.
     */
    private function query(?string $query): BestiaryPackQuery
    {
        return new BestiaryPackQuery('shared', null, $query, 0, 20);
    }
}
