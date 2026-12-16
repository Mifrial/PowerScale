<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests;

use Mifrial\Cards\Card\Service\CardHtmlSanitizer;
use PHPUnit\Framework\TestCase;

final class CardHtmlSanitizerTest extends TestCase
{
    /**
     * Сохраняет разрешённые теги, атрибуты, таблицы, details/aside/class и inline-данные.
     *
     * @return void
     */
    public function testKeepsAllowedMarkupAndLinks(): void
    {
        $sanitizer = new CardHtmlSanitizer();
        $html = '<h2>Заголовок</h2><p><strong>Сила</strong> <em>важна</em> <s>старое</s> <code>код</code> '
            . '<span class="note" data-inline-type="character" data-inline-value="3" data-inline-label="Гаррик">'
            . 'Гаррик</span></p><ul><li>Пункт</li></ul><blockquote>Цитата</blockquote><pre>код</pre><hr>'
            . '<table><thead><tr><th colspan="2">Х</th></tr></thead><tbody><tr><td rowspan="1">1</td></tr></tbody></table>'
            . '<details class="description-expanded-block"><summary>Контроль</summary><div class="body"><p>Текст</p></div></details>'
            . '<aside class="description-example">Пример</aside>'
            . '<p><a href="/cards/rules?ruleset=dki#section-5">Правила</a> '
            . '<a href="#section-5">Якорь</a> <a href="https://example.test/a">Сайт</a> '
            . '<a href="mailto:test@example.test">Почта</a> <a href="tel:+100">Звонок</a></p>';

        $clean = $sanitizer->sanitize($html);

        self::assertStringContainsString('<h2>Заголовок</h2>', $clean);
        self::assertStringContainsString('<strong>Сила</strong>', $clean);
        self::assertStringContainsString('<em>важна</em>', $clean);
        self::assertStringContainsString('<s>старое</s>', $clean);
        self::assertStringContainsString('<code>код</code>', $clean);
        self::assertStringContainsString('class="note"', $clean);
        self::assertStringContainsString('data-inline-type="character"', $clean);
        self::assertStringContainsString('data-inline-value="3"', $clean);
        self::assertStringContainsString('data-inline-label="Гаррик"', $clean);
        self::assertStringContainsString('<table>', $clean);
        self::assertStringContainsString('colspan="2"', $clean);
        self::assertStringContainsString('rowspan="1"', $clean);
        self::assertStringContainsString('<details class="description-expanded-block">', $clean);
        self::assertStringContainsString('<summary>Контроль</summary>', $clean);
        self::assertStringContainsString('<div class="body">', $clean);
        self::assertStringContainsString('<aside class="description-example">Пример</aside>', $clean);
        self::assertStringContainsString('href="/cards/rules?ruleset=dki#section-5"', $clean);
        self::assertStringContainsString('href="#section-5"', $clean);
        self::assertStringContainsString('href="https://example.test/a"', $clean);
        self::assertStringContainsString('href="mailto:test@example.test"', $clean);
        self::assertStringContainsString('href="tel:+100"', $clean);
    }

    /**
     * Удаляет опасные теги с содержимым, обработчики, style/src/id/name/target/rel.
     *
     * @return void
     */
    public function testRemovesDangerousTagsAndAttributes(): void
    {
        $sanitizer = new CardHtmlSanitizer();
        $html = '<script>alert(1)</script><style>body{display:none}</style><iframe src="https://evil"></iframe>'
            . '<object data="x">Объект</object><embed src="x"><form><input name="x"><button>Кнопка</button></form>'
            . '<p onclick="evil()" onerror="evil()" style="color:red" id="x" name="y" target="_blank" rel="noopener">'
            . 'Текст</p><span src="x" href="https://evil" xlink:href="javascript:alert(1)">Сссылка</span>';

        $clean = $sanitizer->sanitize($html);

        foreach ([
            '<script',
            'alert',
            '<style',
            'display:none',
            '<iframe',
            '<object',
            'Объект',
            '<embed',
            '<form',
            '<input',
            '<button',
            'Кнопка',
            'onclick',
            'onerror',
            'style=',
            'id="x"',
            'name="y"',
            'target=',
            'rel=',
            'src=',
            'xlink',
            'href=',
        ] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $clean, $forbidden);
        }
        self::assertStringContainsString('Текст', $clean);
        self::assertStringContainsString('Сссылка', $clean);
    }

    /**
     * Режет javascript:/data:/vbscript:, обфускации, //evil и href не на a.
     *
     * @return void
     */
    public function testRejectsUnsafeHrefObfuscations(): void
    {
        $sanitizer = new CardHtmlSanitizer();
        $html = '<a href="javascript:alert(1)">1</a>'
            . '<a href="JaVaScRiPt:alert(1)">2</a>'
            . '<a href="java script:alert(1)">3</a>'
            . '<a href="java&#x09;script:alert(1)">4</a>'
            . '<a href="&#106;avascript:alert(1)">5</a>'
            . '<a href="data:text/html,<script>alert(1)</script>">6</a>'
            . '<a href="vbscript:msgbox(1)">7</a>'
            . '<a href="//evil.test">8</a>'
            . '<a href="file:///etc/passwd">9</a>'
            . '<span href="https://example.test">10</span>';

        $clean = $sanitizer->sanitize($html);

        self::assertStringNotContainsString('href=', $clean);
        self::assertStringNotContainsString('javascript', strtolower($clean));
        self::assertStringNotContainsString('vbscript', strtolower($clean));
        self::assertStringNotContainsString('data:text', strtolower($clean));
        self::assertStringNotContainsString('evil.test', $clean);
        self::assertStringContainsString('>10</span>', $clean);
    }

    /**
     * Неизвестные теги разворачивает, комментарии удаляет, пустой и битый HTML обрабатывает.
     *
     * @return void
     */
    public function testUnwrapsUnknownAndHandlesEmptyBrokenHtml(): void
    {
        $sanitizer = new CardHtmlSanitizer();
        $clean = $sanitizer->sanitize('<custom-wrap><p>Внутри<strong>текст</strong></p></custom-wrap><!-- comment -->');
        self::assertStringNotContainsString('custom-wrap', $clean);
        self::assertStringNotContainsString('comment', $clean);
        self::assertStringContainsString('<p>Внутри<strong>текст</strong></p>', $clean);

        self::assertSame('', $sanitizer->sanitize(''));
        self::assertSame('', $sanitizer->sanitize('   '));
        self::assertTrue($sanitizer->isEmpty('<p>   </p>'));
        self::assertTrue($sanitizer->isEmpty('<script>alert(1)</script>'));
        self::assertTrue($sanitizer->isEmpty('<p>&nbsp;</p>'));
        self::assertFalse($sanitizer->isEmpty('<p>Текст</p>'));
        self::assertStringContainsString('Текст', $sanitizer->sanitize('<p>Текст</p>'));
        self::assertSame('<p></p>', $sanitizer->sanitize('<p'));
        self::assertSame('', $sanitizer->sanitize('<script'));
        self::assertSame('&lt;&lt;&lt;', $sanitizer->sanitize('<<<'));
    }

    /**
     * details/summary/aside не теряются из-за HTML5-предупреждений libxml.
     *
     * @return void
     */
    public function testHtml5TagsSurviveLibxmlWarnings(): void
    {
        $sanitizer = new CardHtmlSanitizer();
        $clean = $sanitizer->sanitize('<details><summary>Заголовок</summary><aside>Заметка</aside></details>');

        self::assertStringContainsString('<details>', $clean);
        self::assertStringContainsString('<summary>Заголовок</summary>', $clean);
        self::assertStringContainsString('<aside>Заметка</aside>', $clean);
    }
}
