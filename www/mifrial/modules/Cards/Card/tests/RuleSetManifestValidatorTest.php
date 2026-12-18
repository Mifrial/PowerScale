<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleSetManifestValidatorTest extends TestCase
{
    /**
     * DKI и duel проходят схему; DKI содержит 7 типов, 8 зон, 12 жетонов.
     *
     * @return void
     */
    public function testDkiAndDuelAreValid(): void
    {
        $validator = new RuleSetManifestValidator();
        $dki = $validator->validateManifest(DkiManifest::data());
        self::assertSame('dki', $dki->getCode());
        self::assertCount(2, $dki->getModes());
        self::assertSame('commander', $dki->getModes()[0]->getCode());
        self::assertSame('instant', $dki->getModes()[1]->getCode());
        self::assertCount(8, $dki->getModes()[0]->getZones());
        self::assertNotNull($dki->getModes()[1]->getDeck());
        self::assertCount(5, $dki->getModes()[1]->getDeck()->getSections());
        self::assertCount(7, $dki->getTypes());
        self::assertContains('wall', array_map(
            static fn ($type): string => $type->getCode(),
            $dki->getTypes(),
        ));
        self::assertCount(13, $dki->getTokenTypes());
        self::assertSame(
            RuleSetManifestSchema::ROOT_KEYS,
            array_keys($dki->toArray()),
        );

        $duel = $validator->validateManifest(DuelManifest::data());
        self::assertSame('duel', $duel->getCode());
        self::assertCount(2, $duel->getTypes());
        self::assertCount(5, $duel->getModes()[0]->getZones());
        self::assertCount(2, $duel->getTokenTypes());
    }

    /**
     * Секции колоды режима валидируются как данные без привязки к DKI.
     *
     * @return void
     */
    public function testDeckConfigValidation(): void
    {
        $data = DuelManifest::data();
        $data['modes'][0]['deck'] = [
            'uniqueField' => 'elite',
            'sections' => [[
                'code' => 'hero_section',
                'title' => 'Лидер',
                'min' => 1,
                'max' => 1,
                'cardTypes' => ['fighter'],
                'excludeCardTypes' => ['scout'],
                'fieldFilters' => [['field' => 'might', 'value' => 3]],
                'maxCopies' => 1,
                'targetZone' => 'discard',
                'shuffle' => false,
                'faceUp' => true,
            ], [
                'code' => 'library',
                'title' => 'Библиотека',
                'min' => 2,
                'max' => 10,
                'cardTypes' => ['fighter', 'scout'],
                'excludeCardTypes' => [],
                'fieldFilters' => [],
                'maxCopies' => 2,
                'targetZone' => 'deck',
                'shuffle' => true,
                'faceUp' => null,
            ]],
        ];
        $manifest = (new RuleSetManifestValidator())->validateManifest($data);
        $deck = $manifest->getModes()[0]->getDeck();
        self::assertNotNull($deck);
        self::assertCount(2, $deck->getSections());
        self::assertSame('elite', $deck->getUniqueField());
        self::assertSame('hero_section', $deck->getSections()[0]->getCode());
        self::assertSame([['field' => 'might', 'value' => 3]], $deck->getSections()[0]->getFieldFilters());

        $badTarget = $data;
        $badTarget['modes'][0]['deck']['sections'][0]['targetZone'] = 'board';
        $this->assertManifestInvalid($badTarget, 'targetZone');
        $badType = $data;
        $badType['modes'][0]['deck']['sections'][0]['cardTypes'] = ['missing'];
        $this->assertManifestInvalid($badType, 'unknown type');
        $badFilter = $data;
        $badFilter['modes'][0]['deck']['sections'][0]['fieldFilters'] = [['field' => 'might', 'value' => []]];
        $this->assertManifestInvalid($badFilter, 'value');
        $badBounds = $data;
        $badBounds['modes'][0]['deck']['sections'][0]['min'] = 2;
        $this->assertManifestInvalid($badBounds, 'min');
    }

    /**
     * Ожидает ошибку схемы манифеста.
     *
     * @param array<string, mixed> $data Манифест.
     * @param string $fragment Фрагмент сообщения.
     *
     * @return void
     */
    private function assertManifestInvalid(array $data, string $fragment): void
    {
        try {
            (new RuleSetManifestValidator())->validateManifest($data);
            self::fail('RuleSetManifestInvalidException expected');
        } catch (RuleSetManifestInvalidException $exception) {
            self::assertStringContainsString($fragment, $exception->getMessage());
        }
    }

    /**
     * Произвольный новый ruleset с другими кодами проходит без DKI-ветвлений.
     *
     * @return void
     */
    public function testArbitraryRulesetIsValid(): void
    {
        $manifest = [
            'code' => 'my-game-2',
            'title' => 'Произвольная система',
            'modes' => [[
                'code' => 'quick',
                'title' => 'Быстрый',
                'zones' => [[
                    'code' => 'space',
                    'title' => 'Пространство',
                    'scope' => 'table',
                    'kind' => 'storage',
                    'visibility' => 'public',
                    'ownerOnly' => false,
                ]],
            ]],
            'types' => [[
                'code' => 'unit',
                'title' => 'Юнит',
                'fields' => [
                    ['code' => 'power', 'title' => 'Сила', 'type' => 'number', 'required' => true],
                    ['code' => 'text', 'title' => 'Текст', 'type' => 'html'],
                    ['code' => 'secret', 'title' => 'Скрытое', 'type' => 'text'],
                ],
                'layout' => [
                    ['slot' => 'corner', 'fields' => ['power']],
                    ['slot' => 'body', 'fields' => ['text']],
                ],
            ]],
            'tokenTypes' => [],
        ];
        $dto = (new RuleSetManifestValidator())->validateManifest($manifest);
        self::assertSame('my-game-2', $dto->getCode());
        self::assertSame('none', $dto->getModes()[0]->getZones()[0]->getStarting()->getSource()->value);
        self::assertFalse($dto->getTypes()[0]->getFields()[1]->isRequired());
        self::assertCount(3, $dto->getTypes()[0]->getFields());
    }

    /**
     * Одинаковое поле с разным required допустимо.
     *
     * @return void
     */
    public function testSameFieldWithDifferentRequiredIsValid(): void
    {
        $data = DuelManifest::data();
        $data['types'][1]['fields'][2]['required'] = true;
        $dto = (new RuleSetManifestValidator())->validateManifest($data);
        self::assertTrue($dto->getTypes()[1]->getFields()[2]->isRequired());
    }

    /**
     * Необязательный active у полей и жетонов: по умолчанию true, canonical toArray с active.
     *
     * @return void
     */
    public function testFieldAndTokenActiveFlag(): void
    {
        $data = DuelManifest::data();
        $data['types'][0]['fields'][1]['active'] = false;
        $data['tokenTypes'][0]['active'] = false;
        $dto = (new RuleSetManifestValidator())->validateManifest($data);
        $fieldView = $dto->toArray()['types'][0]['fields'][1];
        self::assertFalse($fieldView['active']);
        $tokenView = $dto->toArray()['tokenTypes'][0];
        self::assertFalse($tokenView['active']);
        self::assertTrue($dto->toArray()['types'][0]['fields'][0]['active']);
        self::assertTrue($dto->toArray()['tokenTypes'][1]['active']);
        self::assertTrue($dto->getTypes()[0]->getFields()[0]->isActive());
        self::assertFalse($dto->getTypes()[0]->getFields()[1]->isActive());
        self::assertFalse($dto->getTokenTypes()[0]->isActive());
    }

    /**
     * Нарушения схемы дают CARD_MANIFEST_INVALID.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $mutator Порча манифеста.
     *
     * @return void
     */
    #[DataProvider('invalidProvider')]
    public function testInvalidManifestIsRejected(callable $mutator): void
    {
        $data = $mutator(DuelManifest::data());
        try {
            (new RuleSetManifestValidator())->validateManifest($data);
            self::fail('Invalid manifest must fail');
        } catch (RuleSetManifestInvalidException $exception) {
            self::assertSame('CARD_MANIFEST_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Набор нарушений схемы.
     *
     * @return array<string, array{0: callable(array<string, mixed>): array<string, mixed>}> Кейсы.
     */
    public static function invalidProvider(): array
    {
        return [
            'extra root key' => [static function (array $data): array {
                $data['extra'] = true;

                return $data;
            }],
            'missing root key' => [static function (array $data): array {
                unset($data['tokenTypes']);

                return $data;
            }],
            'root is list' => [static fn (array $data): array => array_values($data)],
            'bad code' => [static function (array $data): array {
                $data['code'] = 'Bad Code';

                return $data;
            }],
            'empty title' => [static function (array $data): array {
                $data['title'] = '   ';

                return $data;
            }],
            'empty modes' => [static function (array $data): array {
                $data['modes'] = [];

                return $data;
            }],
            'unknown mode key' => [static function (array $data): array {
                $data['modes'][0]['extra'] = 1;

                return $data;
            }],
            'duplicate mode code' => [static function (array $data): array {
                $data['modes'][] = $data['modes'][0];

                return $data;
            }],
            'mode active not bool' => [static function (array $data): array {
                $data['modes'][0]['active'] = 'yes';

                return $data;
            }],
            'empty zones' => [static function (array $data): array {
                $data['modes'][0]['zones'] = [];

                return $data;
            }],
            'unknown zone key' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['extra'] = 1;

                return $data;
            }],
            'unknown field key' => [static function (array $data): array {
                $data['types'][0]['fields'][0]['extra'] = 1;

                return $data;
            }],
            'unknown layout block key' => [static function (array $data): array {
                $data['types'][0]['layout'][0]['extra'] = 1;

                return $data;
            }],
            'unknown starting key' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['starting']['extra'] = 1;

                return $data;
            }],
            'duplicate zone code' => [static function (array $data): array {
                $data['modes'][0]['zones'][] = $data['modes'][0]['zones'][0];

                return $data;
            }],
            'zone missing ownerOnly' => [static function (array $data): array {
                unset($data['modes'][0]['zones'][0]['ownerOnly']);

                return $data;
            }],
            'unknown zone scope' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['scope'] = 'board';

                return $data;
            }],
            'unknown zone kind' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['kind'] = 'pocket';

                return $data;
            }],
            'unknown visibility' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['visibility'] = 'secret';

                return $data;
            }],
            'table private zone' => [static function (array $data): array {
                $data['modes'][0]['zones'][3]['visibility'] = 'private';

                return $data;
            }],
            'table ownerOnly zone' => [static function (array $data): array {
                $data['modes'][0]['zones'][3]['ownerOnly'] = true;

                return $data;
            }],
            'publicFace on private zone' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['publicFace'] = true;

                return $data;
            }],
            'publicFace not bool' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['publicFace'] = 'yes';

                return $data;
            }],
            'starting none with count' => [static function (array $data): array {
                $data['modes'][0]['zones'][2]['starting'] = ['source' => 'none', 'count' => 1];

                return $data;
            }],
            'unknown starting source' => [static function (array $data): array {
                $data['modes'][0]['zones'][2]['starting'] = ['source' => 'random'];

                return $data;
            }],
            'seatDeck not deck zone' => [static function (array $data): array {
                $data['modes'][0]['zones'][1]['kind'] = 'storage';

                return $data;
            }],
            'drawFromDeck without deck zone' => [static function (array $data): array {
                array_splice($data['modes'][0]['zones'], 1, 1);

                return $data;
            }],
            'drawFromDeck wrong count' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['starting']['count'] = 0;

                return $data;
            }],
            'drawFromDeck too many' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['starting']['count'] = 101;

                return $data;
            }],
            'drawFromDeck string count' => [static function (array $data): array {
                $data['modes'][0]['zones'][0]['starting']['count'] = '3';

                return $data;
            }],
            'manual min above max' => [static function (array $data): array {
                $data['modes'][0]['zones'][2]['starting'] = ['source' => 'manual', 'min' => 3, 'max' => 1];

                return $data;
            }],
            'manual max above 100' => [static function (array $data): array {
                $data['modes'][0]['zones'][2]['starting'] = ['source' => 'manual', 'min' => 0, 'max' => 101];

                return $data;
            }],
            'manual with count' => [static function (array $data): array {
                $data['modes'][0]['zones'][2]['starting'] = [
                    'source' => 'manual',
                    'min' => 0,
                    'max' => 1,
                    'count' => 1,
                ];

                return $data;
            }],
            'seatDeck shuffle not bool' => [static function (array $data): array {
                $data['modes'][0]['zones'][1]['starting']['shuffle'] = 1;

                return $data;
            }],
            'empty types' => [static function (array $data): array {
                $data['types'] = [];

                return $data;
            }],
            'duplicate type code' => [static function (array $data): array {
                $data['types'][] = $data['types'][0];

                return $data;
            }],
            'type unknown key' => [static function (array $data): array {
                $data['types'][0]['extra'] = 1;

                return $data;
            }],
            'empty fields' => [static function (array $data): array {
                $data['types'][0]['fields'] = [];

                return $data;
            }],
            'unknown field type' => [static function (array $data): array {
                $data['types'][0]['fields'][0]['type'] = 'date';

                return $data;
            }],
            'duplicate field code' => [static function (array $data): array {
                $data['types'][0]['fields'][] = $data['types'][0]['fields'][1];

                return $data;
            }],
            'field required not bool' => [static function (array $data): array {
                $data['types'][0]['fields'][0]['required'] = 'yes';

                return $data;
            }],
            'field active not bool' => [static function (array $data): array {
                $data['types'][0]['fields'][0]['active'] = 'yes';

                return $data;
            }],
            'token active not bool' => [static function (array $data): array {
                $data['tokenTypes'][0]['active'] = 1;

                return $data;
            }],
            'field icon invalid' => [static function (array $data): array {
                $data['types'][0]['fields'][0]['icon'] = 'Bad Icon';
                return $data;
            }],
            'field color invalid' => [static function (array $data): array {
                $data['types'][0]['fields'][0]['color'] = 'red';
                return $data;
            }],
            'layout empty' => [static function (array $data): array {
                $data['types'][0]['layout'] = [];

                return $data;
            }],
            'unknown block' => [static function (array $data): array {
                $data['types'][0]['layout'][0]['slot'] = 'aside';

                return $data;
            }],
            'duplicate block' => [static function (array $data): array {
                $data['types'][0]['layout'][] = $data['types'][0]['layout'][0];

                return $data;
            }],
            'unknown field in layout' => [static function (array $data): array {
                $data['types'][0]['layout'][0]['fields'][] = 'missing';

                return $data;
            }],
            'field in two blocks' => [static function (array $data): array {
                $data['types'][0]['layout'][2]['fields'][] = 'stance';

                return $data;
            }],
            'empty non-structural block' => [static function (array $data): array {
                $data['types'][0]['layout'][3]['fields'] = [];

                return $data;
            }],
            'field type incompatible with stats' => [static function (array $data): array {
                $data['types'][0]['fields'][] = ['code' => 'big_text', 'title' => 'Текст', 'type' => 'html'];
                $data['types'][0]['layout'][2]['fields'][] = 'big_text';

                return $data;
            }],
            'image in header' => [static function (array $data): array {
                $data['types'][0]['fields'][] = ['code' => 'icon', 'title' => 'Иконка', 'type' => 'image'];
                $data['types'][0]['layout'][0]['fields'][] = 'icon';

                return $data;
            }],
            'text in art' => [static function (array $data): array {
                $data['types'][0]['fields'][] = ['code' => 'caption', 'title' => 'Подпись', 'type' => 'text'];
                $data['types'][0]['layout'][1]['fields'][] = 'caption';

                return $data;
            }],
            'tags in body' => [static function (array $data): array {
                $data['types'][0]['fields'][] = ['code' => 'badge', 'title' => 'Значок', 'type' => 'tags'];
                $data['types'][0]['layout'][4]['fields'][] = 'badge';

                return $data;
            }],
            'incompatible field titles' => [static function (array $data): array {
                $data['types'][1]['fields'][2]['title'] = 'Другие признаки';

                return $data;
            }],
            'incompatible field types' => [static function (array $data): array {
                $data['types'][1]['fields'][2]['type'] = 'text';

                return $data;
            }],
            'unknown token type key' => [static function (array $data): array {
                $data['tokenTypes'][0]['extra'] = 1;

                return $data;
            }],
            'duplicate token code' => [static function (array $data): array {
                $data['tokenTypes'][] = $data['tokenTypes'][0];

                return $data;
            }],
            'empty token code' => [static function (array $data): array {
                $data['tokenTypes'][0]['code'] = '   ';

                return $data;
            }],
        ];
    }
}
