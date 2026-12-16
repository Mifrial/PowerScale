import { describe, it, expect } from 'vitest';
import { richTextCompatibilityService, inlineHtmlContentService } from '@/modules/Messages/Inline/init';
import { CardGuideValidationService } from '@/modules/Cards/CardRules/Service/CardGuideValidationService';

const html =
  '<details class="description-expanded-block"><summary>Заголовок</summary>' +
  '<aside class="description-example">Заметка</aside><div class="body"><p>Текст</p></div></details>';

describe('совместимость HTML CardGuide с визуальным редактором', () => {
  it('детектирует details/summary/aside/div/class и выбирает HTML-режим', () => {
    const tokens = richTextCompatibilityService.detect(html);
    expect(tokens).toEqual(expect.arrayContaining(['details', 'summary', 'aside', 'div', 'class']));
    expect(richTextCompatibilityService.hasUnsupported(html)).toBe(true);
    expect(richTextCompatibilityService.hasUnsupported(html) ? 'html' : 'editor').toBe('html');
    expect(richTextCompatibilityService.hasUnsupported('<p>Обычный <strong>текст</strong></p>')).toBe(false);
  });

  it('предупреждает о потере при переходе в визуальный редактор и не теряет разметку в HTML-режиме', () => {
    const stripped = richTextCompatibilityService.stripUnsupported(html);
    expect(stripped).not.toContain('<details');
    expect(stripped).not.toContain('<aside');
    expect(stripped).not.toContain('<div');
    expect(stripped).not.toContain('class=');
    expect(stripped).toContain('Текст');
    expect(richTextCompatibilityService.wouldLoseUnsupported(html, stripped)).toBe(true);
    expect(inlineHtmlContentService.sanitize(html)).toContain('<details');
    expect(inlineHtmlContentService.sanitize(html)).toContain('class="description-example"');
    const saved = new CardGuideValidationService().validateSection('Раздел', html);
    expect(saved.payload?.html).toContain('<details');
    expect(saved.payload?.html).toContain('<aside');
  });
});
