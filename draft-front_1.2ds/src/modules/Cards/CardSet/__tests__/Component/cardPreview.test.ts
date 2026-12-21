import { createApp, h } from 'vue';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { ICardSetsApi } from '@/modules/Cards/CardSet/Interface/ICardSetsApi';
import { registerCardSetsApi } from '@/modules/Cards/CardSet/init';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';
import CardPreview from '@/modules/Cards/CardSet/Component/CardPreview.vue';

const manifest: RuleSetManifest = rulesetManifests[0].manifest;
const summary: CardFileSummary = {
  id: 7,
  publicId: 'a'.repeat(32),
  width: 100,
  height: 150,
  contentBox: null,
};

let root: HTMLElement | null = null;

beforeEach(() => {
  serviceLocator.reset();
  registerCardSetsApi({
    getCardImageUrl: (fileId: number) => `/api/cards/image/${fileId}`,
  } as unknown as ICardSetsApi);
});

afterEach(() => {
  root?.remove();
  root = null;
});

function mountPreview(definition: CardDefinition, compact = false): void {
  const app = createApp(CardPreview, {
    definition,
    manifest,
    compact,
  });
  app.component('v-icon', { render: () => h('span') });
  root = document.createElement('div');
  app.mount(root);
}

function typedCreature(): CardDefinition {
  return {
    id: 1,
    setId: 1,
    ruleset: 'dki',
    form: 'typed',
    types: ['creature'],
    name: 'Могильный Вурдалак',
    fields: {
      mana_cost: '2',
      leadership_cost: '—',
      attack: '2',
      health: '2',
      tags: ['Нежить', 'Зомби'],
      unique: false,
      description: '<p><strong>Падальщик:</strong> уничтожьте существо.</p>',
    },
    imageId: null,
    active: true,
    createdAt: 1,
    updatedAt: 1,
  };
}

describe('CardPreview', () => {
  it('рисует лицо типизированной карты по блокам манифеста без служебных заголовков', () => {
    const definition: CardDefinition = {
      id: 1,
      setId: 1,
      ruleset: 'dki',
      form: 'typed',
      types: ['creature'],
      name: 'Могильный Вурдалак',
      fields: {
        mana_cost: '2',
        leadership_cost: '—',
        attack: '2',
        health: '2',
        tags: ['Нежить', 'Зомби'],
        unique: false,
        description: '<p><strong>Падальщик:</strong> уничтожьте существо.</p>',
      },
      imageId: null,
      active: true,
      createdAt: 1,
      updatedAt: 1,
    };
    mountPreview(definition, true);

    expect(root!.querySelector('.card-preview__title')?.textContent).toContain('Могильный Вурдалак');
    expect(root!.querySelector('.card-preview__typebar')?.textContent).toBe('Существо — Нежить, Зомби');
    expect(root!.querySelectorAll('.card-preview__header-stat')).toHaveLength(1);
    expect(root!.querySelectorAll('.card-preview__corner-stat')).toHaveLength(2);
    expect(root!.querySelector('.card-preview__body')?.textContent).toContain('Падальщик');
    expect(root!.querySelector('.card-preview')?.classList.contains('card-preview--compact')).toBe(true);
    expect(root!.textContent).not.toMatch(/\b(stats|body|header)\b/i);
    const headerIcon = root!.querySelector('.card-preview__header-stat .card-preview__stat-icon .mdi');
    expect(headerIcon?.classList.contains('mdi-star-four-points')).toBe(true);
    expect(headerIcon?.getAttribute('style')).toBeNull();
    const attackIcon = root!.querySelector('.card-preview__corner-stat .card-preview__stat-icon .mdi');
    expect(attackIcon?.classList.contains('mdi-sword')).toBe(true);
    expect(attackIcon?.parentElement?.getAttribute('style')).toContain('--card-stat-color');
  });

  it('в полноразмерном режиме ставит картинку фоном под поля и применяет трансформацию', () => {
    const definition = typedCreature();
    definition.imageId = 7;
    definition.image = summary;
    definition.imageDisplay = {
      mode: 'full',
      transforms: {
        full: { scale: 1.5, x: 0.1, y: -0.05 },
        art: { scale: 1, x: 0, y: 0 },
      },
    };
    mountPreview(definition);

    expect(root!.querySelector('.card-preview')?.classList.contains('card-preview--image-full')).toBe(true);
    expect(root!.querySelector('.card-preview__art .card-preview__image-layer')).toBeNull();
    expect(root!.querySelector('.card-preview__frame > .card-preview__image-layer')).not.toBeNull();
    const style = root!.querySelector('.card-preview__image-transform')?.getAttribute('style') ?? '';
    expect(style).toContain('scale(1.5)');
    expect(style).toContain('translate(10%');
  });

  it('в режиме зоны картинки помещает изображение только в окно art', () => {
    const definition = typedCreature();
    definition.imageId = 7;
    definition.image = summary;
    definition.imageDisplay = {
      mode: 'art',
      transforms: {
        full: { scale: 1, x: 0, y: 0 },
        art: { scale: 2, x: 0, y: 0 },
      },
    };
    mountPreview(definition);

    expect(root!.querySelector('.card-preview')?.classList.contains('card-preview--image-art')).toBe(true);
    expect(root!.querySelector('.card-preview__art .card-preview__image-layer')).not.toBeNull();
    expect(root!.querySelector('.card-preview__frame > .card-preview__image-layer')).toBeNull();
  });

  it('для формы image показывает карту целиком без текстовых блоков', () => {
    const definition: CardDefinition = {
      id: 2,
      setId: 1,
      ruleset: 'dki',
      form: 'image',
      types: [],
      name: 'Карта-картинка',
      fields: {},
      imageId: 7,
      active: true,
      createdAt: 1,
      updatedAt: 1,
      image: summary,
    };
    mountPreview(definition);

    expect(root!.querySelector('.card-preview__full-image img')?.getAttribute('src')).toBe('/api/cards/image/7');
    expect(root!.querySelector('.card-preview__panel')).toBeNull();
  });

  it('рисует фишки героя подписями с количеством', () => {
    const definition: CardDefinition = {
      ...typedCreature(),
      types: ['hero'],
      fields: {
        tokens: [
          { definitionId: 2, count: 1, name: 'Скелет' },
          { definitionId: 4, count: 3, name: 'Призрак' },
        ],
      },
    };
    mountPreview(definition);

    expect(root!.textContent).toContain('Скелет ×1');
    expect(root!.textContent).toContain('Призрак ×3');
  });
});
