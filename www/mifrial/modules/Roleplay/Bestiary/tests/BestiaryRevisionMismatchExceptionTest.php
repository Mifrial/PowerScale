<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryRevisionMismatchException;
use PHPUnit\Framework\TestCase;

/**
 * Код и detail-поля несовпадения ревизии доступны клиенту.
 */
final class BestiaryRevisionMismatchExceptionTest extends TestCase
{
    /**
     * Детали содержат обе пары мир/ревизия.
     *
     * @return void
     */
    public function testDetails(): void
    {
        $exception = new BestiaryRevisionMismatchException(3, 2, 4, 5);

        self::assertSame('BESTIARY_REVISION_MISMATCH', $exception->getErrorCode());
        self::assertSame([
            'variationSpaceId' => 3,
            'variationRevision' => 2,
            'gameSpaceId' => 4,
            'gameRevision' => 5,
        ], $exception->getErrorDetails());
    }
}
