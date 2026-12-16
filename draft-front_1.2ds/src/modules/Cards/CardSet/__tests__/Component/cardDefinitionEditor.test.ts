import { createApp, reactive } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: vi.fn() }),
}));

vi.mock('@/modules/Cards/CardSet/Component/CardFieldEditor.vue', () => ({
  default: { name: 'CardFieldEditor', render: () => null },
}));

vi.mock('@/modules/Cards/CardSet/Component/CardImageUploadField.vue', () => ({
  default: { name: 'CardImageUploadField', render: () => null },
}));

vi.mock('@/modules/Cards/CardSet/Component/CardPreview.vue', () => ({
  default: { name: 'CardPreview', render: () => null },
}));

import CardDefinitionEditor from '@/modules/Cards/CardSet/Component/CardDefinitionEditor.vue';

let root: HTMLElement | null = null;

afterEach(() => {
  root?.remove();
  root = null;
});

describe('CardDefinitionEditor', () => {
  it('монтируется с реактивными definition и manifest без ошибки клонирования', () => {
    const definition = reactive<CardDefinition>({
      id: 1,
      setId: 1,
      ruleset: 'dki',
      form: 'typed',
      types: ['creature'],
      name: 'Карта',
      fields: {
        mana_cost: '2',
        leadership_cost: '—',
        attack: '2',
        health: '2',
        tags: ['Нежить'],
        unique: false,
        description: '<p>Текст</p>',
      },
      imageId: null,
      active: true,
      createdAt: 1,
      updatedAt: 1,
    });
    const manifest = reactive<RuleSetManifest>(
      JSON.parse(JSON.stringify(rulesetManifests[0]!.manifest)) as RuleSetManifest,
    );
    const app = createApp(CardDefinitionEditor, {
      setId: 1,
      definition,
      manifest,
    });
    root = document.createElement('div');

    expect(() => app.mount(root!)).not.toThrow();
    expect(root.querySelector('.card-definition-editor')).not.toBeNull();
    app.unmount();
  });
});
