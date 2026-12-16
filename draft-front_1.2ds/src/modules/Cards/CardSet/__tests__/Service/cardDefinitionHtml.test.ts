import { describe, it, expect } from 'vitest';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';
import { CardHtmlService } from '@/modules/Cards/CardSet/Service/CardHtmlService';
import { CardDefinitionFormService } from '@/modules/Cards/CardSet/Service/CardDefinitionFormService';

describe('CardHtmlService и санитизация html-полей', () => {
  const html = new CardHtmlService();

  it('убирает script, обработчики и javascript:', () => {
    const dirty = '<p onclick="evil()">Текст</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>';
    const clean = html.sanitize(dirty);
    expect(clean).not.toContain('<script');
    expect(clean).not.toContain('onclick');
    expect(clean).not.toContain('javascript:');
    expect(clean).toContain('Текст');
    expect(html.isEmpty('<p>   </p>')).toBe(true);
    expect(html.isEmpty('<p>ok</p>')).toBe(false);
  });

  it('сервис сохранения вызывает санитайзер и проверяет required по очищенному', () => {
    const duel = rulesetManifests.find((entry) => entry.code === 'duel');
    if (!duel) throw new Error('missing duel');
    const form = new CardDefinitionFormService(html);
    const result = form.validateCreate(duel.manifest, {
      setId: 1,
      form: 'typed',
      types: ['fighter'],
      name: 'Боец',
      fields: { might: 3, rules: '<p onclick="x()">Бой</p><script>bad()</script>' },
      imageId: null,
    });
    expect(result.errors).toEqual({});
    const rules = result.payload?.fields.rules;
    expect(typeof rules).toBe('string');
    expect(rules).not.toContain('<script');
    expect(rules).not.toContain('onclick');
    expect(rules).toContain('Бой');

    const emptyRequired = form.validateCreate(duel.manifest, {
      setId: 1,
      form: 'typed',
      types: ['fighter'],
      name: 'Боец',
      fields: { might: 3, rules: '<script>bad()</script>' },
      imageId: null,
    });
    expect(emptyRequired.errors['fields.rules']).toBeDefined();
  });

  it('безопасные ссылки в HTML-полях карт сохраняются, опасные и href не на a снимаются', () => {
    const duel = rulesetManifests.find((entry) => entry.code === 'duel');
    if (!duel) throw new Error('missing duel');
    const form = new CardDefinitionFormService(html);
    const result = form.validateCreate(duel.manifest, {
      setId: 1,
      form: 'typed',
      types: ['fighter'],
      name: 'Боец',
      fields: {
        might: 3,
        rules:
          '<p><a href="/cards/rules?ruleset=duel#section-2">Правила</a> ' +
          '<a href="#section-2" target="_blank" rel="noopener">Якорь</a> ' +
          '<a href="javascript:alert(1)">1</a><a href="//evil.test">2</a>' +
          '<span href="https://ok.test">3</span></p>',
      },
      imageId: null,
    });
    expect(result.errors).toEqual({});
    const rules = String(result.payload?.fields.rules ?? '');
    expect(rules).toContain('href="/cards/rules?ruleset=duel#section-2"');
    expect(rules).toContain('href="#section-2"');
    expect(rules).not.toContain('target=');
    expect(rules).not.toContain('rel=');
    expect(rules).not.toContain('javascript:');
    expect(rules).not.toContain('//evil.test');
    expect(rules).not.toContain('<span href');
  });

  it('предупреждает о потере details/summary/aside/div/class в HTML-полях карты (HTML-режима нет)', () => {
    const duel = rulesetManifests.find((entry) => entry.code === 'duel');
    if (!duel) throw new Error('missing duel');
    const form = new CardDefinitionFormService(html);
    const warning = form.htmlCompatibilityWarning(duel.manifest, {
      form: 'typed',
      types: ['fighter'],
      fields: {
        might: 3,
        rules:
          '<details class="description-expanded-block"><summary>Заголовок</summary>' +
          '<aside class="description-example">Заметка</aside><div>Текст</div></details>',
      },
    });
    expect(warning).not.toBeNull();
    for (const token of ['details', 'summary', 'aside', 'div', 'class']) {
      expect(warning).toContain(token);
    }
    expect(
      form.htmlCompatibilityWarning(duel.manifest, {
        form: 'typed',
        types: ['fighter'],
        fields: { might: 3, rules: '<p><strong>Обычный</strong> текст</p>' },
      }),
    ).toBeNull();
  });
});
