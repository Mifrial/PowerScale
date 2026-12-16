import { describe, it, expect } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { CardGuideValidationService } from '@/modules/Cards/CardRules/Service/CardGuideValidationService';
import { CardGuideViewService } from '@/modules/Cards/CardRules/Service/CardGuideViewService';
import { CardGuideLimits } from '@/modules/Cards/CardRules/Constant/CardGuideLimits';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';

const validation = new CardGuideValidationService();
const view = new CardGuideViewService();

describe('CardGuideValidationService', () => {
  it('title trim/пустота/длина и html sanitize/пустота/лимиты', () => {
    expect(validation.validateTitle('  Заголовок  ')).toBeNull();
    expect(validation.validateTitle('   ')).not.toBeNull();
    expect(validation.validateTitle('a'.repeat(CardGuideLimits.titleMax + 1))).not.toBeNull();

    const ok = validation.validateSection('  Раздел  ', '<p onclick="evil()">Текст</p><script>bad()</script>');
    expect(ok.errors).toEqual({});
    expect(ok.payload).toEqual({ title: 'Раздел', html: '<p>Текст</p>' });

    const empty = validation.validateSection('Раздел', '<script>bad()</script>');
    expect(empty.payload).toBeNull();
    expect(empty.errors.html).toBeDefined();
    const blankTitle = validation.validateSection('  ', '<p>Текст</p>');
    expect(blankTitle.errors.title).toBeDefined();
    const tooLong = validation.validateSection('Раздел', `<p>${'a'.repeat(CardGuideLimits.htmlMax)}</p>`);
    expect(tooLong.errors.html).toBeDefined();
  });

  it('санитайзер режет script/on*/javascript:/iframe/span href///evil/обфускации и сохраняет безопасные ссылки', () => {
    const dirty = validation.validateSection(
      'Раздел',
      '<p onclick="x()">Текст</p><iframe src="https://evil">Кадр</iframe>' +
        '<a href="javascript:alert(1)">1</a><a href="JaVaScRiPt:alert(1)">2</a>' +
        '<a href="java&#x09;script:alert(1)">3</a><a href="//evil.test">4</a>' +
        '<span href="https://ok.test">5</span>' +
        '<a href="/cards/rules?ruleset=dki#section-5">Правила</a><a href="#section-2">Якорь</a>',
    );
    expect(dirty.payload).not.toBeNull();
    const html = dirty.payload?.html ?? '';
    expect(html).not.toContain('<script');
    expect(html).not.toContain('onclick');
    expect(html).not.toContain('javascript');
    expect(html).not.toContain('<iframe');
    expect(html).not.toContain('Кадр');
    expect(html).not.toContain('//evil');
    expect(html).not.toContain('<span href');
    expect(html).toContain('href="/cards/rules?ruleset=dki#section-5"');
    expect(html).toContain('href="#section-2"');
  });

  it('mapServerError переносит details.field в ошибки формы', () => {
    expect(
      validation.mapServerError(new ActionFailure('CARD_INVALID', 'Плохой заголовок', { field: 'title' })),
    ).toEqual({ title: 'Плохой заголовок' });
    expect(validation.mapServerError(new ActionFailure('CARD_INVALID', 'Плохой HTML', { field: 'html' }))).toEqual({
      html: 'Плохой HTML',
    });
    expect(validation.mapServerError(new ActionFailure('CARD_INVALID', 'Плохой порядок', { field: 'ids' }))).toEqual({
      ids: 'Плохой порядок',
    });
    expect(validation.mapServerError(new ActionFailure('AUTH_DENIED', 'Нет прав'))).toEqual({ form: 'Нет прав' });
    expect(validation.mapServerError(new Error('Сбой'))).toEqual({ form: 'Сбой' });
  });
});

describe('CardGuideViewService', () => {
  it('строит якоря section-{id} и URL /cards/rules?ruleset=...#section-{id}', () => {
    expect(view.anchor(5)).toBe('section-5');
    expect(view.anchorUrl('dki', 5)).toBe('/cards/rules?ruleset=dki#section-5');
    expect(view.rulesetUrl('duel')).toBe('/cards/rules?ruleset=duel');
  });

  it('определяет inactive и сортирует по position, id', () => {
    const sections: CardGuideSection[] = [
      { id: 3, ruleset: 'dki', position: 2, title: 'В', html: '<p>В</p>', active: true },
      { id: 2, ruleset: 'dki', position: 1, title: 'А', html: '<p>А</p>', active: false },
      { id: 1, ruleset: 'dki', position: 1, title: 'А1', html: '<p>А1</p>', active: true },
    ];
    expect(view.isInactive(sections[1]!)).toBe(true);
    expect(view.isInactive(sections[0]!)).toBe(false);
    expect(view.sortSections(sections).map((section) => section.id)).toEqual([1, 2, 3]);
  });

  it('добавляет выбранную выключенную систему отдельной опцией селектора', () => {
    const dki = rulesetManifests.find((record) => record.code === 'dki');
    const duel = rulesetManifests.find((record) => record.code === 'duel');
    if (!dki || !duel) throw new Error('missing rulesets');
    const active = [{ ...dki, active: true }];
    const inactive = { ...duel, active: false };
    expect(view.rulesetOptions(active, inactive, 'dki')).toEqual([{ title: dki.manifest.title, value: 'dki' }]);
    expect(view.rulesetOptions(active, inactive, 'duel')).toEqual([
      { title: dki.manifest.title, value: 'dki' },
      { title: `${duel.manifest.title} (выключена)`, value: 'duel' },
    ]);
  });
});
