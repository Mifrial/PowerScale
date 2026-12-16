import { createApp, defineComponent, h, nextTick, type App, type Component } from 'vue';
import { createMemoryHistory, createRouter, RouterView, type Router } from 'vue-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { ICardRulesetsApi } from '@/modules/Cards/Card/Interface/ICardRulesetsApi';
import { registerCardRulesetsApi } from '@/modules/Cards/Card/init';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';
import { mockCardGuidesAdminApi } from '@/modules/Cards/CardRules/Mock/mockCardGuidesAdminApi';
import { mockCardGuidesApi } from '@/modules/Cards/CardRules/Mock/mockCardGuidesApi';
import { resetMockCardGuides } from '@/modules/Cards/CardRules/Mock/cardGuideStore';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { registerCardGuidesAdminApi, registerCardGuidesApi } from '@/modules/Cards/CardRules/init';
import CardGuideAdminPage from '@/modules/Cards/CardRules/Page/CardGuideAdminPage.vue';
import CardGuidePage from '@/modules/Cards/CardRules/Page/CardGuidePage.vue';

vi.mock('@/modules/Cards/CardRules/Component/CardGuideSectionEditor.vue', async () => {
  const { defineComponent: define, h: render, onMounted } = await import('vue');

  return {
    default: define({
      name: 'StubGuideSectionEditor',
      emits: ['saved', 'cancel', 'dirty-change'],
      setup(_, { emit }) {
        onMounted(() => emit('dirty-change', true));

        return () => render('div', { class: 'guide-editor-stub' });
      },
    }),
  };
});

let app: App | null = null;
let root: HTMLElement | null = null;
let editorActions: HTMLElement | null = null;

async function flush(): Promise<void> {
  for (let index = 0; index < 10; index += 1) {
    await Promise.resolve();
    await nextTick();
  }
}

function stubComponents(target: App): void {
  for (const name of [
    'v-container',
    'v-row',
    'v-col',
    'v-card',
    'v-card-title',
    'v-list',
    'v-list-item-title',
    'v-list-item-subtitle',
    'v-chip',
    'v-progress-linear',
    'v-alert',
    'v-spacer',
  ]) {
    target.component(
      name,
      defineComponent({
        setup(_, { slots }) {
          return () => h('div', [slots.default?.(), slots.append?.(), slots.prepend?.()]);
        },
      }),
    );
  }
  target.component(
    'v-list-item',
    defineComponent({
      emits: ['click'],
      setup(_, { emit, slots }) {
        return () =>
          h(
            'div',
            {
              class: 'v-list-item',
              onClick: (event: MouseEvent) => emit('click', event),
            },
            [slots.prepend?.(), slots.default?.(), slots.append?.()],
          );
      },
    }),
  );
  target.component(
    'v-btn',
    defineComponent({
      emits: ['click'],
      setup(_, { emit, slots }) {
        return () =>
          h(
            'button',
            {
              class: 'v-btn',
              onClick: (event: MouseEvent) => emit('click', event),
            },
            slots.default?.(),
          );
      },
    }),
  );
  target.component(
    'v-select',
    defineComponent({
      props: {
        items: { type: Array, default: () => [] },
        modelValue: { default: null },
      },
      setup(props) {
        return () =>
          h(
            'div',
            { class: 'v-select-stub' },
            (props.items as { title: string; value: string }[]).map((item) =>
              h('span', { class: 'v-select-option', 'data-value': item.value }, item.title),
            ),
          );
      },
    }),
  );
}

async function mountAt(component: Component, path: string): Promise<Router> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/admin/card-guide', name: 'CardGuideAdmin', component },
      { path: '/cards/rules', name: 'CardRules', component },
      { path: '/other', name: 'Other', component: defineComponent({ render: () => h('div', 'other') }) },
    ],
  });
  await router.push(path);
  await router.isReady();
  editorActions = document.createElement('div');
  editorActions.id = 'editor-actions';
  document.body.append(editorActions);
  root = document.createElement('div');
  document.body.append(root);
  const mounted = createApp(defineComponent({ render: () => h(RouterView) }));
  app = mounted;
  mounted.use(router);
  stubComponents(mounted);
  mounted.mount(root);
  await flush();

  return router;
}

beforeEach(() => {
  serviceLocator.reset();
  resetMockCardGuides();
  resetMockRulesets();
  registerCardGuidesApi(mockCardGuidesApi);
  registerCardGuidesAdminApi(mockCardGuidesAdminApi);
  registerCardRulesetsApi({
    getRulesets: async () =>
      rulesetManifests.filter((record) => record.code === 'dki').map((record) => ({ ...record, active: true })),
    getRulesetByCode: async (code: string): Promise<RuleSetRecord> => {
      if (code === 'duel') {
        const duel = rulesetManifests.find((record) => record.code === 'duel');
        if (duel) return { ...duel, active: false };
      }
      throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');
    },
  } as unknown as ICardRulesetsApi);
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  editorActions?.remove();
  app = null;
  root = null;
  editorActions = null;
  vi.restoreAllMocks();
});

describe('CardGuideAdminPage: подтверждение несохранённых правок', () => {
  it('не уходит со страницы без подтверждения и спрашивает один раз', async () => {
    const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
    const router = await mountAt(CardGuideAdminPage, '/admin/card-guide?ruleset=dki');
    root?.querySelector<HTMLElement>('.v-list-item')?.click();
    await flush();
    expect(root?.querySelector('.guide-editor-stub')).not.toBeNull();

    await router.push('/other');
    await flush();
    expect(confirmSpy).toHaveBeenCalledTimes(1);
    expect(router.currentRoute.value.path).toBe('/admin/card-guide');

    confirmSpy.mockReturnValue(true);
    await router.push('/other');
    await flush();
    expect(confirmSpy).toHaveBeenCalledTimes(2);
    expect(router.currentRoute.value.path).toBe('/other');
  });

  it('смена ruleset в query подтверждается guard-ом и не спрашивает повторно в watcher', async () => {
    const getList = vi.fn((ruleset: string, signal?: AbortSignal) => mockCardGuidesAdminApi.getList(ruleset, signal));
    registerCardGuidesAdminApi({ ...mockCardGuidesAdminApi, getList });
    const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(true);
    const router = await mountAt(CardGuideAdminPage, '/admin/card-guide?ruleset=dki');
    root?.querySelector<HTMLElement>('.v-list-item')?.click();
    await flush();
    expect(root?.querySelector('.guide-editor-stub')).not.toBeNull();

    await router.push({ path: '/admin/card-guide', query: { ruleset: 'duel' } });
    await flush();
    expect(confirmSpy).toHaveBeenCalledTimes(1);
    expect(router.currentRoute.value.query.ruleset).toBe('duel');
    expect(getList).toHaveBeenCalledWith('duel');
  });
});

describe('CardGuidePage: выключенная система в селекторе', () => {
  it('показывает выбранную выключенную систему отдельной опцией и предупреждением', async () => {
    await mountAt(CardGuidePage, '/cards/rules?ruleset=duel');
    const options = Array.from(root?.querySelectorAll<HTMLElement>('.v-select-option') ?? []);
    expect(options.map((option) => option.dataset.value)).toEqual(['dki', 'duel']);
    expect(options[1]?.textContent).toContain('(выключена)');
    expect(root?.textContent).toContain('Система правил «duel» выключена');
    expect(root?.textContent).toContain('Дуэль');
  });
});
