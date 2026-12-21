import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import ThemeOptionCard from '@/modules/Core/UI/Component/Theme/ThemeOptionCard.vue';

const VIconStub = defineComponent({
  setup(_, { slots }) {
    return () => h('i', { class: 'icon-stub' }, slots.default?.());
  },
});

let app: App | null = null;
let root: HTMLElement | null = null;

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

function mountCard(themeRef: string, selected: boolean, onSelect = vi.fn(), disabled = false): HTMLElement {
  const theme = BUILTIN_THEMES.find((item) => item.ref === themeRef);
  if (!theme) {
    throw new Error(`Нет темы «${themeRef}»`);
  }
  app = createApp(ThemeOptionCard, { theme, selected, disabled, onSelect });
  app.component('v-icon', VIconStub);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return root;
}

describe('ThemeOptionCard', () => {
  it('рендерится настоящей кнопкой с aria-pressed и доступным именем', () => {
    const container = mountCard('fairy', false);
    const button = container.querySelector<HTMLButtonElement>('button.theme-option');
    expect(button?.type).toBe('button');
    expect(button?.getAttribute('aria-pressed')).toBe('false');
    expect(button?.getAttribute('aria-label')).toBe('Тема Фейская, светлая');

    button?.focus();
    expect(document.activeElement).toBe(button);
    expect(button?.tabIndex).toBe(0);
  });

  it('Enter и Space не перехватываются: кнопка активируется нативно', () => {
    const container = mountCard('fairy', false);
    const button = container.querySelector<HTMLButtonElement>('button.theme-option');
    for (const key of ['Enter', ' ']) {
      const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
      button?.dispatchEvent(event);
      expect(event.defaultPrevented).toBe(false);
    }
  });

  it('показывает название, режим и полоски seed-цветов', () => {
    const container = mountCard('shasui', false);
    expect(container.textContent).toContain('Шасуи');
    expect(container.textContent).toContain('тёмная');

    const swatches = Array.from(container.querySelectorAll<HTMLElement>('.theme-option__swatch'));
    expect(swatches).toHaveLength(4);
    expect(swatches.map((swatch) => swatch.title)).toEqual([
      'Основной цвет',
      'Поверхность',
      'Дополнительный цвет',
      'Оттенок',
    ]);
    expect(swatches.every((swatch) => swatch.style.backgroundColor !== '')).toBe(true);
  });

  it('выбранное состояние дублируется иконкой и текстом', () => {
    const container = mountCard('gobus', true);
    const button = container.querySelector<HTMLButtonElement>('button.theme-option');
    expect(button?.getAttribute('aria-pressed')).toBe('true');
    expect(button?.textContent).toContain('Выбрана');
    expect(container.querySelector('.icon-stub')?.textContent).toBe('mdi-check-circle');
  });

  it('клик отдаёт ref темы наружу', async () => {
    const onSelect = vi.fn();
    const container = mountCard('orkhan', false, onSelect);
    container.querySelector<HTMLButtonElement>('button.theme-option')?.dispatchEvent(new Event('click'));
    await nextTick();
    expect(onSelect).toHaveBeenCalledWith('orkhan');
  });

  it('disabled помечает кнопку и не отдаёт клик', async () => {
    const onSelect = vi.fn();
    const container = mountCard('fairy', false, onSelect, true);
    const button = container.querySelector<HTMLButtonElement>('button.theme-option');
    expect(button?.disabled).toBe(true);
    expect(button?.getAttribute('aria-disabled')).toBe('true');

    button?.dispatchEvent(new Event('click'));
    await nextTick();
    expect(onSelect).not.toHaveBeenCalled();
  });
});
