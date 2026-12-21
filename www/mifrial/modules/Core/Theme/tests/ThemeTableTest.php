<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\Theme\Table\UserThemePageTable;
use Mifrial\Core\Theme\Table\UserThemePreferenceTable;
use Mifrial\Core\Theme\Table\UserThemeTable;
use PHPUnit\Framework\TestCase;

final class ThemeTableTest extends TestCase
{
    /**
     * Карта темы: имя, поля, unique и отсутствие mode.
     *
     * @return void
     */
    public function testUserThemeTable(): void
    {
        $table = new UserThemeTable();
        self::assertSame('user_theme', $table->getName());

        $map = $table->getMap();
        self::assertArrayNotHasKey('mode', $map);
        self::assertSame([['user_id', 'title']], $table->getUniqueKeys());
        self::assertSame('json', $map['seeds']->type());
        self::assertInstanceOf(StringField::class, $map['title']);
        self::assertSame(255, $map['title']->maxLength());
        self::assertSame('datetime', $map['created_at']->type());
        self::assertSame('datetime', $map['updated_at']->type());
        $this->assertUserReference($map['user_id']);
    }

    /**
     * Preference: user_id уникален, default nullable.
     *
     * @return void
     */
    public function testUserThemePreferenceTable(): void
    {
        $table = new UserThemePreferenceTable();
        self::assertSame('user_theme_preference', $table->getName());

        $map = $table->getMap();
        self::assertTrue($map['user_id']->settings()->unique());
        self::assertFalse($map['default_theme_ref']->settings()->required());
        self::assertInstanceOf(StringField::class, $map['default_theme_ref']);
        self::assertSame(64, $map['default_theme_ref']->maxLength());
        self::assertSame('datetime', $map['updated_at']->type());
        $this->assertUserReference($map['user_id']);
    }

    /**
     * Page: составной unique и binary-коллация page_key.
     *
     * @return void
     */
    public function testUserThemePageTable(): void
    {
        $table = new UserThemePageTable();
        self::assertSame('user_theme_page', $table->getName());

        $map = $table->getMap();
        self::assertSame([['user_id', 'page_key']], $table->getUniqueKeys());
        self::assertInstanceOf(StringField::class, $map['page_key']);
        self::assertSame(64, $map['page_key']->maxLength());
        self::assertSame('utf8mb4_bin', $map['page_key']->column()->collation);
        self::assertInstanceOf(StringField::class, $map['theme_ref']);
        self::assertSame(64, $map['theme_ref']->maxLength());
        self::assertNull($map['theme_ref']->column()->collation);
        $this->assertUserReference($map['user_id']);
    }

    /**
     * user_id ссылается на user с ON DELETE CASCADE.
     *
     * @param object $field Поле карты.
     *
     * @return void
     */
    private function assertUserReference(object $field): void
    {
        self::assertInstanceOf(ReferenceField::class, $field);
        self::assertSame('user', $field->targetTableName());
        self::assertSame('cascade', $field->onDelete());
        self::assertTrue($field->settings()->required());
    }
}
