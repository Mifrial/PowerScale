<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Tests;

use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Enum\CardFieldType;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Service\CardHtmlSanitizer;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Cards\CardSet\Service\CardFieldsPayload;
use Mifrial\Cards\CardSet\Service\CardFieldValueValidator;
use Mifrial\Core\Kernel\Value\JsonObject;
use PHPUnit\Framework\TestCase;

final class CardFieldValueValidatorTest extends TestCase
{
    /**
     * Каждый тип поля нормализуется по правилам и лимитам.
     *
     * @return void
     */
    public function testAllFieldTypesAndLimits(): void
    {
        $validator = new CardFieldValueValidator(new CardHtmlSanitizer());
        self::assertSame(' text ', $validator->normalize($this->field(CardFieldType::TEXT), ' text '));
        self::assertSame(7, $validator->normalize($this->field(CardFieldType::NUMBER), 7));
        self::assertSame(1.5, $validator->normalize($this->field(CardFieldType::NUMBER), 1.5));
        self::assertSame(['a', 'b'], $validator->normalize($this->field(CardFieldType::TAGS), [' a ', 'b', 'a', ' ']));
        self::assertTrue($validator->normalize($this->field(CardFieldType::BOOL), true));
        self::assertNull($validator->normalize($this->field(CardFieldType::IMAGE), null));
        self::assertSame(5, $validator->normalize($this->field(CardFieldType::IMAGE), 5));
        self::assertSame('<p>x</p>', $validator->normalize($this->field(CardFieldType::HTML), '<p>x</p>'));
        self::assertSame(
            '<p>Текст</p>',
            $validator->normalize($this->field(CardFieldType::HTML), '<p onclick="x()">Текст</p><script>bad()</script>'),
        );
        self::assertSame('', $validator->normalize($this->field(CardFieldType::HTML), '<script>bad()</script>'));

        $this->assertInvalid(fn () => $validator->normalize($this->field(CardFieldType::NUMBER), '7'), 'fields.value');
        $this->assertInvalid(fn () => $validator->normalize($this->field(CardFieldType::NUMBER), NAN), 'fields.value');
        $this->assertInvalid(fn () => $validator->normalize($this->field(CardFieldType::TAGS), 'a'), 'fields.value');
        $this->assertInvalid(fn () => $validator->normalize($this->field(CardFieldType::TAGS), [1]), 'fields.value');
        $this->assertInvalid(fn () => $validator->normalize($this->field(CardFieldType::IMAGE), 0), 'fields.value');
        $this->assertInvalid(fn () => $validator->normalize($this->field(CardFieldType::BOOL), 1), 'fields.value');
        $this->assertInvalid(
            fn () => $validator->normalize(
                $this->field(CardFieldType::TEXT),
                str_repeat('a', CardDefinitionLimits::TEXT_MAX + 1),
            ),
            'fields.value',
        );
        $this->assertInvalid(
            fn () => $validator->normalize(
                $this->field(CardFieldType::HTML),
                str_repeat('a', CardDefinitionLimits::HTML_MAX + 1),
            ),
            'fields.value',
        );
        $this->assertInvalid(
            fn () => $validator->normalize(
                $this->field(CardFieldType::TAGS),
                array_map(static fn (int $i): string => 't' . $i, range(1, CardDefinitionLimits::TAGS_MAX_COUNT + 1)),
            ),
            'fields.value',
        );
        $this->assertInvalid(
            fn () => $validator->normalize(
                $this->field(CardFieldType::TAGS),
                [str_repeat('a', CardDefinitionLimits::TAGS_MAX_LENGTH + 1)],
            ),
            'fields.value',
        );
    }

    /**
     * required проверяется по типу поля.
     *
     * @return void
     */
    public function testRequiredPerType(): void
    {
        $validator = new CardFieldValueValidator(new CardHtmlSanitizer());
        $required = $this->field(CardFieldType::TEXT, true);
        $validator->assertRequired($required, 'x');
        $this->assertInvalid(fn () => $validator->assertRequired($required, '   '), 'fields.value');
        $this->assertInvalid(fn () => $validator->assertRequired($this->field(CardFieldType::TAGS, true), []), 'fields.value');
        $validator->assertRequired($this->field(CardFieldType::NUMBER, true), 0);
        $validator->assertRequired($this->field(CardFieldType::BOOL, true), false);
        $this->assertInvalid(fn () => $validator->assertRequired($this->field(CardFieldType::IMAGE, true), null), 'fields.value');
        $this->assertInvalid(
            fn () => $validator->assertRequired(
                $this->field(CardFieldType::HTML, true),
                $validator->normalize($this->field(CardFieldType::HTML), '<script>bad()</script>'),
            ),
            'fields.value',
        );
        $this->assertInvalid(
            fn () => $validator->assertRequired(
                $this->field(CardFieldType::HTML, true),
                $validator->normalize($this->field(CardFieldType::HTML), '<p>   </p>'),
            ),
            'fields.value',
        );
    }

    /**
     * CardFieldsPayload принимает JsonObject {} и ассоциативный непустой массив.
     *
     * @return void
     */
    public function testPayloadStrictObject(): void
    {
        $payload = new CardFieldsPayload();
        self::assertSame([], $payload->parse(new JsonObject([])));
        self::assertSame(['hp' => 3], $payload->parse(new JsonObject(['hp' => 3])));
        self::assertSame(['hp' => 3], $payload->parse(['hp' => 3]));

        foreach ([[], ['x'], 'x', 1, null] as $bad) {
            $this->assertInvalid(fn () => $payload->parse($bad), 'fields');
        }
    }

    /**
     * Поле-объявление.
     *
     * @param CardFieldType $type Тип.
     * @param bool $required Обязательность.
     *
     * @return ManifestField Поле.
     */
    private function field(CardFieldType $type, bool $required = false): ManifestField
    {
        return new ManifestField('value', 'Поле', $type, $required);
    }

    /**
     * Проверяет CARD_INVALID и details.field.
     *
     * @param callable(): void $action Действие.
     * @param string $field Ожидаемое поле.
     *
     * @return void
     */
    private function assertInvalid(callable $action, string $field): void
    {
        try {
            $action();
            self::fail('CARD_INVALID expected');
        } catch (CardInvalidException $exception) {
            self::assertSame('CARD_INVALID', $exception->getErrorCode());
            self::assertSame($field, $exception->getErrorDetails()['field'] ?? null);
        }
    }
}
