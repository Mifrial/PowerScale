<?php

declare(strict_types=1);

namespace Mifrial\Core\SmartTable\Tests;

use Illuminate\Database\Schema\Blueprint;
use Mifrial\Core\Kernel\Dto\DatabaseSettings;
use Mifrial\Core\SmartTable\Dto\ColumnMeta;
use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateConnectionFactory;
use Mifrial\Core\SmartTable\Service\Connection\IlluminateDatabaseConnection;
use Mifrial\Core\SmartTable\Service\Schema\ColumnSchema;
use Mifrial\Core\SmartTable\Tests\Fixture\CustomColumnField;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class ColumnCollationTest extends TestCase
{
    /**
     * Коллация из настроек попадает в ColumnMeta, без неё — null.
     *
     * @return void
     */
    public function testStringFieldPassesCollationToColumnMeta(): void
    {
        $collated = new StringField(
            'page_key',
            FieldSettings::fromOptions(['required' => true, 'collation' => 'utf8mb4_bin']),
            64,
        );
        self::assertSame('utf8mb4_bin', $collated->settings()->collation());
        self::assertSame('utf8mb4_bin', $collated->column()->collation);

        $plain = new StringField('title', FieldSettings::fromOptions());
        self::assertNull($plain->settings()->collation());
        self::assertNull($plain->column()->collation);
    }

    /**
     * Нестроковая опция нормализуется в null, неверная строка отвергается.
     *
     * @return void
     */
    public function testInvalidCollationIsRejected(): void
    {
        self::assertNull(FieldSettings::fromOptions(['collation' => 123])->collation());

        foreach (['UTF8MB4_BIN', 'utf8mb4-bin', '', '1abc', 'utf8mb4 bin'] as $collation) {
            try {
                new StringField('page_key', FieldSettings::fromOptions(['collation' => $collation]));
                self::fail('invalid collation must fail: ' . $collation);
            } catch (MapInvalidException $exception) {
                self::assertSame('MAP_INVALID', $exception->getErrorCode());
            }
        }
    }

    /**
     * defineColumn ставит коллацию только на VARCHAR.
     *
     * @return void
     */
    public function testColumnSchemaAppliesCollationOnlyToVarchar(): void
    {
        $schema = new ColumnSchema(new IlluminateDatabaseConnection(
            new IlluminateConnectionFactory(),
            DatabaseSettings::fromConfig([]),
        ));
        $defineColumn = new ReflectionMethod(ColumnSchema::class, 'defineColumn');
        $defineColumn->setAccessible(true);

        $varcharBlueprint = new Blueprint('st_meta');
        $defineColumn->invoke($schema, $varcharBlueprint, new StringField(
            'page_key',
            FieldSettings::fromOptions(['required' => true, 'collation' => 'utf8mb4_bin']),
            64,
        ));
        $varcharColumn = $varcharBlueprint->getColumns()[0];
        self::assertSame('utf8mb4_bin', $varcharColumn->collation);
        self::assertFalse($varcharColumn->nullable);

        $plainBlueprint = new Blueprint('st_meta');
        $defineColumn->invoke($schema, $plainBlueprint, new StringField('title', FieldSettings::fromOptions()));
        self::assertNull($plainBlueprint->getColumns()[0]->collation);

        $intBlueprint = new Blueprint('st_meta');
        $defineColumn->invoke($schema, $intBlueprint, new CustomColumnField(
            'amount',
            new ColumnMeta('INT', null, 'utf8mb4_bin'),
        ));
        self::assertNull($intBlueprint->getColumns()[0]->collation);
    }
}
