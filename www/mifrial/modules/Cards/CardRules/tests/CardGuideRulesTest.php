<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Tests;

use Mifrial\Cards\Card\Constant\DkiManifest;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\Card\Repository\CardRulesetRepository;
use Mifrial\Cards\Card\Service\CardHtmlSanitizer;
use Mifrial\Cards\Card\Service\RuleSetManifests;
use Mifrial\Cards\Card\Service\RuleSetManifestValidator;
use Mifrial\Cards\Card\Service\TypeSchemaMerger;
use Mifrial\Cards\Card\Tests\Fixture\DuelManifest;
use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Cards\CardRules\Constant\CardGuideLimits;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionNew;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionPatch;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;
use Mifrial\Cards\CardRules\Service\CardGuideRules;
use Mifrial\Core\Kernel\Value\DateTime;
use PHPUnit\Framework\TestCase;

final class CardGuideRulesTest extends TestCase
{
    /**
     * Title trim/пустота/длина, html sanitize и лимиты, неизвестная система.
     *
     * @return void
     */
    public function testNewAndPatchValidationAndSanitize(): void
    {
        $rules = $this->rules();
        $new = $rules->prepareNew(CardGuideSectionNew::fromNormalized([
            'ruleset' => ' dki ',
            'title' => '  Заголовок  ',
            'html' => '<p onclick="evil()">Текст</p><script>bad()</script>',
        ]));
        self::assertSame('dki', $new->getRuleset());
        self::assertSame('Заголовок', $new->getTitle());
        self::assertSame('<p>Текст</p>', $new->getHtml());
        self::assertNull($new->getPosition());

        $patch = $rules->preparePatch(CardGuideSectionPatch::fromNormalized([
            'title' => ' Новый ',
            'html' => '<p><a href="/cards/rules?ruleset=dki#section-5">Ссылка</a></p>',
        ]));
        self::assertSame('Новый', $patch->getTitle());
        self::assertStringContainsString('href="/cards/rules?ruleset=dki#section-5"', $patch->getHtml());

        $this->assertInvalid(
            fn () => $rules->prepareNew(CardGuideSectionNew::fromNormalized([
                'ruleset' => 'dki',
                'title' => '   ',
                'html' => '<p>x</p>',
            ])),
            'title',
        );
        $this->assertInvalid(
            fn () => $rules->prepareNew(CardGuideSectionNew::fromNormalized([
                'ruleset' => 'dki',
                'title' => str_repeat('a', CardGuideLimits::TITLE_MAX + 1),
                'html' => '<p>x</p>',
            ])),
            'title',
        );
        $this->assertInvalid(
            fn () => $rules->prepareNew(CardGuideSectionNew::fromNormalized([
                'ruleset' => 'dki',
                'title' => 'Т',
                'html' => '<script>alert(1)</script>',
            ])),
            'html',
        );
        $this->assertInvalid(
            fn () => $rules->prepareNew(CardGuideSectionNew::fromNormalized([
                'ruleset' => 'dki',
                'title' => 'Т',
                'html' => '<p>' . str_repeat('a', CardGuideLimits::HTML_MAX) . '</p>',
            ])),
            'html',
        );
        $this->assertInvalid(
            fn () => $rules->preparePatch(CardGuideSectionPatch::fromNormalized([
                'title' => 'Т',
                'html' => '<script>x</script>',
            ])),
            'html',
        );

        try {
            $rules->prepareNew(CardGuideSectionNew::fromNormalized([
                'ruleset' => 'missing',
                'title' => 'Т',
                'html' => '<p>x</p>',
            ]));
            self::fail('Missing ruleset must fail');
        } catch (CardNotFoundException $exception) {
            self::assertSame('CARD_NOT_FOUND', $exception->getErrorCode());
        }
    }

    /**
     * Позиция 0..POSITION_MAX и явная позиция в prepareNew.
     *
     * @return void
     */
    public function testPositionBounds(): void
    {
        $rules = $this->rules();
        self::assertSame(0, $rules->normalizePosition(0));
        self::assertSame(CardGuideLimits::POSITION_MAX, $rules->normalizePosition(CardGuideLimits::POSITION_MAX));
        $this->assertInvalid(fn () => $rules->normalizePosition(-1), 'position');
        $this->assertInvalid(
            fn () => $rules->prepareNew(CardGuideSectionNew::fromNormalized([
                'ruleset' => 'dki',
                'title' => 'Т',
                'html' => '<p>x</p>',
                'position' => CardGuideLimits::POSITION_MAX + 1,
            ])),
            'position',
        );
    }

    /**
     * Reorder принимает только точную перестановку id без дублей, чужих и пропусков.
     *
     * @return void
     */
    public function testReorderValidation(): void
    {
        $rules = $this->rules();
        $existing = [
            $this->record(1, 'dki'),
            $this->record(2, 'dki', false),
            $this->record(3, 'dki'),
        ];
        self::assertSame([3, 1, 2], $rules->normalizeReorderIds([3, 1, 2], $existing));

        foreach ([[1, 2], [1, 2, 2], [1, 2, 4], ['1', 2, 3], ['a' => 1, 2, 3], [1, 2, 0]] as $bad) {
            $this->assertInvalid(fn () => $rules->normalizeReorderIds($bad, $existing), 'ids');
        }
    }

    /**
     * Правила на реальном порте манифестов и санитайзере.
     *
     * @return CardGuideRules Правила.
     */
    private function rules(): CardGuideRules
    {
        return new CardGuideRules($this->manifests(), new CardHtmlSanitizer());
    }

    /**
     * Порт манифестов dki/duel на in-memory строках.
     *
     * @return IRuleSetManifests Порт.
     */
    private function manifests(): IRuleSetManifests
    {
        $validator = new RuleSetManifestValidator();
        $store = new InMemoryOpenedRecords([
            [
                'id' => 1,
                'code' => 'dki',
                'manifest' => $validator->validateManifest(DkiManifest::data())->toArray(),
                'active' => true,
            ],
            [
                'id' => 2,
                'code' => 'duel',
                'manifest' => $validator->validateManifest(DuelManifest::data())->toArray(),
                'active' => true,
            ],
        ]);

        return new RuleSetManifests(
            new CardRulesetRepository($store, $validator),
            $validator,
            new TypeSchemaMerger(),
        );
    }

    /**
     * Запись раздела.
     *
     * @param int $id Id.
     * @param string $ruleset Система.
     * @param bool $active Активность.
     *
     * @return CardGuideSectionRecord Запись.
     */
    private function record(int $id, string $ruleset, bool $active = true): CardGuideSectionRecord
    {
        return CardGuideSectionRecord::fromNormalized([
            'id' => $id,
            'ruleset' => $ruleset,
            'position' => $id,
            'title' => 'Раздел ' . $id,
            'html' => '<p>Текст</p>',
            'active' => $active,
            'created_at' => DateTime::fromUnix(1),
            'updated_at' => DateTime::fromUnix(1),
        ]);
    }

    /**
     * Ожидает CARD_INVALID с details.field.
     *
     * @param callable(): void $action Действие.
     * @param string $field Поле.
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
