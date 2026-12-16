import { describe, expect, it } from 'vitest';
import { Editor, generateHTML, generateJSON } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { TableKit } from '@tiptap/extension-table';
import { ruleLinkExtension } from '@/modules/Core/UI/Service/Description/RuleLinkExtension';
import { safeLinkExtension } from '@/modules/Messages/Inline/Service/Description/SafeLinkExtension';
import { inlineEntityExtension } from '@/modules/Messages/Inline/Service/Description/InlineEntityExtension';
import { inlineHtmlContentService } from '@/modules/Messages/Inline/Service/Instance/inlineHtmlContentService';

function visualExtensions() {
  return [
    StarterKit.configure({ link: false }),
    ruleLinkExtension.configure({ openOnClick: false }),
    safeLinkExtension,
    TableKit,
    inlineEntityExtension,
  ];
}

function roundTrip(html: string): string {
  return generateHTML(generateJSON(html, visualExtensions()), visualExtensions());
}

describe('safeLinkExtension и RichTextEditor allow-links', () => {
  it('round-trip безопасных ссылок сохраняет href после getHTML и санитайзера', () => {
    const html = roundTrip(
      '<p><a href="/cards/rules?ruleset=dki#section-5">Правила</a> ' +
        '<a href="#section-2">Якорь</a> <a href="https://example.test">Сайт</a></p>',
    );
    expect(html).toContain('href="/cards/rules?ruleset=dki#section-5"');
    expect(html).toContain('href="#section-2"');
    expect(html).toContain('href="https://example.test"');
    expect(html).not.toContain('target=');
    expect(html).not.toContain('rel=');

    const clean = inlineHtmlContentService.sanitize(html);
    expect(clean).toContain('href="/cards/rules?ruleset=dki#section-5"');
    expect(clean).toContain('href="#section-2"');
    expect(clean).toContain('href="https://example.test"');
  });

  it('опасные ссылки и href не на a не проходят round-trip', () => {
    const html = roundTrip(
      '<p><a href="javascript:alert(1)">1</a><a href="//evil.test">2</a>' +
        '<a href="java&#x09;script:alert(1)">3</a><span href="https://ok.test">4</span></p>',
    );
    expect(html).not.toContain('javascript');
    expect(html).not.toContain('//evil.test');
    expect(html).not.toContain('href=');
    const clean = inlineHtmlContentService.sanitize(html);
    expect(clean).not.toContain('href=');
  });

  it('data-rule-code остаётся за ruleLinkExtension и не получает href', () => {
    const html = roundTrip('<p><a data-rule-code="electricity">Электричество</a></p>');
    expect(html).toContain('data-rule-code="electricity"');
    expect(html).not.toContain('href=');
  });

  it('команды редактора ставят, меняют и снимают безопасную ссылку', () => {
    const editor = new Editor({
      element: document.createElement('div'),
      extensions: visualExtensions(),
      content: '<p>Текст ссылки</p>',
    });
    editor.commands.selectAll();
    expect(editor.commands.setLink({ href: '/cards/rules?ruleset=dki#section-5' })).toBe(true);
    const linked = editor.getHTML();
    expect(linked).toContain('href="/cards/rules?ruleset=dki#section-5"');
    expect(linked).not.toContain('target=');
    expect(linked).not.toContain('rel=');

    editor.commands.selectAll();
    expect(editor.commands.setLink({ href: '#section-2' })).toBe(true);
    expect(editor.getHTML()).toContain('href="#section-2"');
    expect(editor.getHTML()).not.toContain('section-5');

    editor.commands.selectAll();
    expect(editor.commands.setLink({ href: 'javascript:alert(1)' })).toBe(false);
    expect(editor.getHTML()).not.toContain('javascript');

    editor.commands.selectAll();
    expect(editor.commands.unsetLink()).toBe(true);
    expect(editor.getHTML()).not.toContain('href=');
    editor.destroy();
  });

  it('визуальный round-trip сохраняет разрешённые теги, таблицы, inline-сущности и ссылку', () => {
    const html = roundTrip(
      '<h1>H1</h1><h2>H2</h2><h3>H3</h3>' +
        '<p><strong>Ж</strong> <em>К</em> <s>З</s> <code>к</code> ' +
        '<a href="/cards/rules?ruleset=dki#section-5">Ссылка</a> ' +
        '<span data-inline-type="character" data-inline-value="3" data-inline-label="Гаррик">Гаррик</span></p>' +
        '<blockquote><p>Цитата</p></blockquote><pre><code>код</code></pre>' +
        '<ul><li>Список</li></ul><ol><li>Номер</li></ol><hr>' +
        '<table><thead><tr><th colspan="2">H</th></tr></thead>' +
        '<tbody><tr><td rowspan="1">C</td></tr></tbody></table>',
    );
    const clean = inlineHtmlContentService.sanitize(html);
    for (const fragment of [
      '<h1>H1</h1>',
      '<h2>H2</h2>',
      '<h3>H3</h3>',
      '<strong>Ж</strong>',
      '<em>К</em>',
      '<s>З</s>',
      '<code>к</code>',
      'href="/cards/rules?ruleset=dki#section-5"',
      'data-inline-type="character"',
      '<blockquote>',
      '<pre>',
      '<ul>',
      '<ol>',
      '<hr>',
      '<table>',
      'colspan="2"',
      'rowspan="1"',
    ]) {
      expect(clean).toContain(fragment);
    }
  });
});
