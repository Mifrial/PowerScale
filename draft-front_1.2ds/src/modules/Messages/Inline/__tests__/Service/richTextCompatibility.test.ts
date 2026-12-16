import { describe, expect, it } from 'vitest';
import { generateHTML, generateJSON } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { TableKit } from '@tiptap/extension-table';
import { ruleLinkExtension } from '@/modules/Core/UI/Service/Description/RuleLinkExtension';
import { safeLinkExtension } from '@/modules/Messages/Inline/Service/Description/SafeLinkExtension';
import { inlineEntityExtension } from '@/modules/Messages/Inline/Service/Description/InlineEntityExtension';
import { RichTextCompatibilityService } from '@/modules/Messages/Inline/Service/Description/RichTextCompatibilityService';
import { inlineHtmlContentService } from '@/modules/Messages/Inline/Service/Instance/inlineHtmlContentService';

const service = new RichTextCompatibilityService();

function visualExtensions() {
  return [
    StarterKit.configure({ link: false }),
    ruleLinkExtension.configure({ openOnClick: false }),
    safeLinkExtension,
    TableKit,
    inlineEntityExtension,
  ];
}

describe('RichTextCompatibilityService', () => {
  const html =
    '<div class="wrapper"><details class="description-expanded-block"><summary>Заголовок</summary>' +
    '<aside class="description-example">Заметка</aside><p class="text">Текст</p></details></div>';

  it('детектирует details/summary/aside/div/class и отсутствие проблем на обычном HTML', () => {
    expect(service.detect(html)).toEqual(expect.arrayContaining(['details', 'summary', 'aside', 'div', 'class']));
    expect(service.hasUnsupported(html)).toBe(true);
    expect(service.detect('<p><strong>Обычный</strong> <em>текст</em></p>')).toEqual([]);
    expect(service.detect('')).toEqual([]);
  });

  it('фиксирует потерю неподдерживаемых тегов визуальным TipTap и сохранение через HTML-режим', () => {
    const extensions = visualExtensions();
    const visualHtml = generateHTML(generateJSON(html, extensions), extensions);
    expect(service.hasUnsupported(visualHtml)).toBe(false);
    expect(visualHtml).not.toContain('<details');
    expect(visualHtml).not.toContain('<summary');
    expect(visualHtml).not.toContain('<aside');
    expect(visualHtml).not.toContain('class=');
    expect(service.wouldLoseUnsupported(html, visualHtml)).toBe(true);
    expect(service.wouldLoseUnsupported('<p>Обычный</p>', visualHtml)).toBe(false);

    const htmlMode = inlineHtmlContentService.sanitize(html);
    expect(htmlMode).toContain('<details');
    expect(htmlMode).toContain('<summary>Заголовок</summary>');
    expect(htmlMode).toContain('<aside class="description-example">Заметка</aside>');
    expect(service.wouldLoseUnsupported(html, htmlMode)).toBe(false);
  });

  it('stripUnsupported убирает только неподдерживаемые теги/атрибуты, сохраняя текст', () => {
    const stripped = service.stripUnsupported(html);
    expect(stripped).not.toContain('<details');
    expect(stripped).not.toContain('<summary');
    expect(stripped).not.toContain('<aside');
    expect(stripped).not.toContain('<div');
    expect(stripped).not.toContain('class=');
    expect(stripped).toContain('Заголовок');
    expect(stripped).toContain('Заметка');
    expect(stripped).toContain('<p>Текст</p>');
  });
});
