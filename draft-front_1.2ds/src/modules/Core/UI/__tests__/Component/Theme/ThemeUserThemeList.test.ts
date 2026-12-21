import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import ThemeUserThemeList from '@/modules/Core/UI/Component/Theme/ThemeUserThemeList.vue';

const SEEDS: ThemeSeeds = {
  schemaVersion: 1,
  mode: 'light',
  primary: '#bd1577',
  surface: '#fdf2f8',
  secondary: '#7b4bb7',
  tint: '#f9dcec',
};

function userTheme(id: number, title = `Тема ${id}`): UserTheme {
  return { id, ref: `user-${id}`, title, seeds: SEEDS, createdAt: 1, updatedAt: 1 };
}

const VBtnStub = defineComponent({
  props: { disabled: { type: Boolean, default: false } },
  emits: ['click'],
  setup(props, { attrs, emit, slots }) {
    return () =>
      h(
        'button',
        {
          ...attrs,
          disabled: props.disabled,
          onClick: () => emit('click'),
        },
        slots.default?.(),
      );
  },
});

const VChipStub = defineComponent({
  setup(_, { attrs, slots }) {
    return () => h('span', { ...attrs, class: 'chip-stub' }, slots.default?.());
  },
});

let app: App | null = null;
let root: HTMLElement | null = null;

function mountList(
  props: Record<string, unknown> = {},
  handlers: Record<string, (...args: unknown[]) => void> = {},
): HTMLElement {
  app = createApp(ThemeUserThemeList, {
    themes: [],
    defaultRef: null,
    activeRef: 'fairy',
    maxReached: false,
    saving: false,
    actionsDisabled: false,
    ...props,
    ...handlers,
  });
  app.component('v-btn', VBtnStub);
  app.component('v-chip', VChipStub);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return root;
}

function buttonByText(container: HTMLElement, text: string): HTMLButtonElement {
  const button = Array.from(container.querySelectorAll<HTMLButtonElement>('button')).find(
    (item) => item.textContent?.trim() === text,
  );
  if (!button) {
    throw new Error(`Нет кнопки «${text}»`);
  }

  return button;
}

function buttonByLabel(container: HTMLElement, label: string): HTMLButtonElement {
  const button = container.querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`);
  if (!button) {
    throw new Error(`Нет кнопки «${label}»`);
  }

  return button;
}

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

describe('ThemeUserThemeList', () => {
  it('пустой список показывает подсказку и доступное создание', () => {
    const container = mountList();

    expect(container.textContent).toContain('У вас пока нет своих тем.');
    expect(buttonByText(container, 'Создать тему').disabled).toBe(false);
  });

  it('показывает темы, режим и метки default/active', () => {
    const container = mountList({
      themes: [userTheme(3, 'Моя тема'), userTheme(4, 'Вторая')],
      defaultRef: 'user-3',
      activeRef: 'user-4',
    });

    expect(container.textContent).toContain('Моя тема');
    expect(container.textContent).toContain('Вторая');
    expect(container.textContent).toContain('светлая');
    const chips = Array.from(container.querySelectorAll('.chip-stub')).map((chip) => chip.textContent?.trim());
    expect(chips).toEqual(['по умолчанию', 'активна']);
    expect(container.querySelectorAll('.user-themes__swatch')).toHaveLength(8);
  });

  it('эмитит действия с id и ref', async () => {
    const onSelect = vi.fn();
    const onEdit = vi.fn();
    const onDelete = vi.fn();
    const onCreate = vi.fn();
    const container = mountList({ themes: [userTheme(3, 'Моя тема')] }, { onSelect, onEdit, onDelete, onCreate });

    buttonByLabel(container, 'Применить тему Моя тема').click();
    buttonByLabel(container, 'Изменить тему Моя тема').click();
    buttonByLabel(container, 'Удалить тему Моя тема').click();
    buttonByText(container, 'Создать тему').click();
    await nextTick();

    expect(onSelect).toHaveBeenCalledWith('user-3');
    expect(onEdit).toHaveBeenCalledWith(3);
    expect(onDelete).toHaveBeenCalledWith(3);
    expect(onCreate).toHaveBeenCalled();
  });

  it('действия аккаунта disabled, когда аккаунт не загружен', () => {
    const container = mountList({ themes: [userTheme(3)], actionsDisabled: true });

    expect(buttonByText(container, 'Создать тему').disabled).toBe(true);
    expect(buttonByLabel(container, 'Изменить тему Тема 3').disabled).toBe(true);
    expect(buttonByLabel(container, 'Удалить тему Тема 3').disabled).toBe(true);
    expect(buttonByLabel(container, 'Применить тему Тема 3').disabled).toBe(false);
  });

  it('при лимите гаснет создание и показывается текст лимита', () => {
    const container = mountList({ maxReached: true });

    expect(buttonByText(container, 'Создать тему').disabled).toBe(true);
    expect(container.textContent).toContain('Достигнут лимит в 20 тем.');
  });

  it('saving блокирует все действия темы', () => {
    const container = mountList({ themes: [userTheme(3)], saving: true });

    expect(buttonByLabel(container, 'Применить тему Тема 3').disabled).toBe(true);
    expect(buttonByLabel(container, 'Изменить тему Тема 3').disabled).toBe(true);
    expect(buttonByLabel(container, 'Удалить тему Тема 3').disabled).toBe(true);
  });
});
