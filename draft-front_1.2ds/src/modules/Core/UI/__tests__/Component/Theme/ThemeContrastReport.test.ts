import { createApp, defineComponent, h } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { ThemeSeedAdjustment } from '@/modules/Core/UI/Dto/Theme/ThemeSeedAdjustment';
import type { ThemeSeedIssue } from '@/modules/Core/UI/Dto/Theme/ThemeSeedIssue';
import ThemeContrastReport from '@/modules/Core/UI/Component/Theme/ThemeContrastReport.vue';

const VBtnStub = defineComponent({
  props: { disabled: { type: Boolean, default: false } },
  emits: ['click'],
  setup(props, { emit, slots }) {
    return () =>
      h('button', { type: 'button', disabled: props.disabled, onClick: () => emit('click') }, slots.default?.());
  },
});

const VIconStub = defineComponent({
  setup(_, { slots }) {
    return () => h('i', slots.default?.());
  },
});

const ERROR: ThemeSeedIssue = {
  code: 'contrast',
  severity: 'error',
  field: 'primary',
  message: 'primary/surface: 3.10 < 4.5',
  pair: 'primary/surface',
  actual: 3.1,
  required: 4.5,
};

const WARNING: ThemeSeedIssue = {
  code: 'near-threshold',
  severity: 'warning',
  field: null,
  message: 'Близко к порогу',
  pair: 'on-surface/surface',
  actual: 7.1,
  required: 7,
};

const FEEDBACK_WARNING: ThemeSeedIssue = {
  code: 'feedback-text',
  severity: 'warning',
  field: null,
  message: 'Как текст error/surface',
  pair: 'error/surface',
  actual: 2.9,
  required: 4.5,
};

const ADJUSTMENTS: ThemeSeedAdjustment[] = [{ field: 'primary', from: '#b0b0b0', to: '#6f6f6f' }];

let app: App | null = null;
let root: HTMLElement | null = null;

function mountReport(
  props: { issues?: ThemeSeedIssue[]; adjustments?: ThemeSeedAdjustment[]; disabled?: boolean } = {},
  onAdjust = vi.fn(),
): HTMLElement {
  app = createApp(ThemeContrastReport, {
    issues: [],
    adjustments: [],
    disabled: false,
    ...props,
    onAdjust,
  });
  app.component('v-btn', VBtnStub);
  app.component('v-icon', VIconStub);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return root;
}

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
  vi.restoreAllMocks();
});

describe('ThemeContrastReport', () => {
  it('разделяет ошибки и предупреждения', () => {
    const container = mountReport({ issues: [ERROR, WARNING] });

    const groups = Array.from(container.querySelectorAll('.contrast-report__group'));
    expect(groups).toHaveLength(2);
    expect(groups[0]?.textContent).toContain('Ошибки контраста');
    expect(groups[0]?.textContent).toContain(ERROR.message);
    expect(groups[1]?.textContent).toContain('Предупреждения');
    expect(groups[1]?.textContent).toContain(WARNING.message);
  });

  it('показывает пару и числа текстом: ≥ для проходящего порога и < для недотягивающего', () => {
    const container = mountReport({ issues: [WARNING, FEEDBACK_WARNING] });

    expect(container.textContent).toContain('on-surface/surface: 7.10 ≥ 7');
    expect(container.textContent).toContain('error/surface: 2.90 < 4.5');
  });

  it('не дублирует пару и числа, уже содержащиеся в сообщении ошибки', () => {
    const container = mountReport({ issues: [ERROR] });

    const occurrences = container.textContent?.split('primary/surface: 3.10').length ?? 1;
    expect(occurrences - 1).toBe(1);
  });

  it('ошибки объявляются role=alert, отчёт — aria-live=polite', () => {
    const container = mountReport({ issues: [ERROR, WARNING] });

    expect(container.querySelector('.contrast-report')?.getAttribute('aria-live')).toBe('polite');
    expect(container.querySelector('[role="alert"]')?.textContent).toContain(ERROR.message);
  });

  it('кнопка «Подстроить» доступна только при ошибках и эмитит событие', () => {
    const onAdjust = vi.fn();
    const warningsOnly = mountReport({ issues: [WARNING] }, onAdjust);
    expect(warningsOnly.querySelector('button')).toBeNull();

    app?.unmount();
    root?.remove();
    const withError = mountReport({ issues: [ERROR] }, onAdjust);
    const button = withError.querySelector<HTMLButtonElement>('button');
    expect(button?.textContent?.trim()).toBe('Подстроить');
    button?.click();

    expect(onAdjust).toHaveBeenCalledTimes(1);
  });

  it('disabled скрывает кнопку подстройки', () => {
    const container = mountReport({ issues: [ERROR], disabled: true });

    expect(container.querySelector('button')).toBeNull();
  });

  it('показывает список изменений из → в', () => {
    const container = mountReport({ issues: [ERROR], adjustments: ADJUSTMENTS });

    expect(container.textContent).toContain('primary: #b0b0b0 → #6f6f6f');
  });
});
