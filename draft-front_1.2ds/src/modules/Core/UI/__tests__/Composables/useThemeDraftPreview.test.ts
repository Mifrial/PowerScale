import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, nextTick, ref } from 'vue';
import type { App, Ref } from 'vue';
import type { ThemeDefinition } from 'vuetify';
import { THEME_EDITOR_CONFIG } from '@/modules/Core/UI/Constant/Theme/Editor/THEME_EDITOR_CONFIG';
import { THEME_PREVIEW_REF } from '@/modules/Core/UI/Constant/Theme/Registry/THEME_PREVIEW_REF';
import type { CompiledTheme } from '@/modules/Core/UI/Dto/Theme/CompiledTheme';
import type { ThemeApplyPort } from '@/modules/Core/UI/Interface/Theme/ThemeApplyPort';
import { themeCompiler } from '@/modules/Core/UI/Service/Instance/themeCompiler';
import { useThemeDraftPreview } from '@/modules/Core/UI/Composables/useThemeDraftPreview';
import { CANON_THEME_FIXTURES } from '@/modules/Core/UI/__tests__/Service/Theme/canonThemeFixtures';

const VALID: CompiledTheme = themeCompiler.compile(CANON_THEME_FIXTURES[0].seeds);

function createPort(): { port: ThemeApplyPort; themes: Ref<Record<string, ThemeDefinition>> } {
  const themes = ref<Record<string, ThemeDefinition>>({
    light: { dark: false, colors: { background: '#FAFAFA', surface: '#FFFFFF' } },
    dark: { dark: true, colors: { background: '#121212', surface: '#212121' } },
  });
  const port: ThemeApplyPort = { name: ref('fairy'), themes, change: vi.fn() };

  return { port, themes };
}

let app: App | null = null;
let root: HTMLElement | null = null;

function mountPreview(
  isOpen: Ref<boolean>,
  compiled: Ref<CompiledTheme | null>,
  port: ThemeApplyPort,
): ReturnType<typeof useThemeDraftPreview> {
  let result!: ReturnType<typeof useThemeDraftPreview>;
  const Host = defineComponent({
    setup() {
      result = useThemeDraftPreview(isOpen, compiled, port);

      return () => null;
    },
  });
  app = createApp(Host);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return result;
}

beforeEach(() => {
  vi.useFakeTimers();
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('useThemeDraftPreview', () => {
  it('валидная компиляция регистрирует theme-preview один раз после debounce', async () => {
    const { port, themes } = createPort();
    const isOpen = ref(true);
    const compiled = ref<CompiledTheme | null>(null);
    const preview = mountPreview(isOpen, compiled, port);
    expect(preview.previewRef).toBe(THEME_PREVIEW_REF);

    compiled.value = VALID;
    await nextTick();
    expect(THEME_PREVIEW_REF in themes.value).toBe(false);
    expect(preview.hasPreview.value).toBe(false);

    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs);
    expect(themes.value[THEME_PREVIEW_REF]?.colors?.primary).toBe(VALID.colors.primary);
    expect(preview.hasPreview.value).toBe(true);
    expect(port.name.value).toBe('fairy');
  });

  it('серия изменений схлопывается в один вызов с последним значением', async () => {
    const { port, themes } = createPort();
    const isOpen = ref(true);
    const compiled = ref<CompiledTheme | null>(null);
    mountPreview(isOpen, compiled, port);
    const second = themeCompiler.compile(CANON_THEME_FIXTURES[3].seeds);

    compiled.value = VALID;
    await nextTick();
    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs - 10);
    compiled.value = second;
    await nextTick();
    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs);

    expect(themes.value[THEME_PREVIEW_REF]?.colors?.primary).toBe(second.colors.primary);
  });

  it('невалидная компиляция не трогает последний валидный предпросмотр', async () => {
    const { port, themes } = createPort();
    const isOpen = ref(true);
    const compiled = ref<CompiledTheme | null>(VALID);
    const preview = mountPreview(isOpen, compiled, port);
    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs);
    const applied = themes.value[THEME_PREVIEW_REF];

    compiled.value = null;
    await nextTick();
    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs);

    expect(themes.value[THEME_PREVIEW_REF]).toBe(applied);
    expect(preview.hasPreview.value).toBe(true);
  });

  it('закрытие отменяет отложенный вызов и удаляет предпросмотр', async () => {
    const { port, themes } = createPort();
    const isOpen = ref(true);
    const compiled = ref<CompiledTheme | null>(VALID);
    const preview = mountPreview(isOpen, compiled, port);
    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs);
    expect(THEME_PREVIEW_REF in themes.value).toBe(true);

    isOpen.value = false;
    await nextTick();

    expect(THEME_PREVIEW_REF in themes.value).toBe(false);
    expect(preview.hasPreview.value).toBe(false);
  });

  it('отложенный колбэк после закрытия не регистрирует theme-preview', async () => {
    const { port, themes } = createPort();
    const isOpen = ref(true);
    const compiled = ref<CompiledTheme | null>(null);
    mountPreview(isOpen, compiled, port);

    compiled.value = VALID;
    await nextTick();
    isOpen.value = false;
    await nextTick();
    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs * 2);

    expect(THEME_PREVIEW_REF in themes.value).toBe(false);
  });

  it('размонтирование снимает отложенный вызов и предпросмотр', async () => {
    const { port, themes } = createPort();
    const isOpen = ref(true);
    const compiled = ref<CompiledTheme | null>(VALID);
    const preview = mountPreview(isOpen, compiled, port);
    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs);
    expect(THEME_PREVIEW_REF in themes.value).toBe(true);

    app?.unmount();
    app = null;
    vi.advanceTimersByTime(THEME_EDITOR_CONFIG.previewDebounceMs);

    expect(THEME_PREVIEW_REF in themes.value).toBe(false);
    expect(preview.hasPreview.value).toBe(false);
  });
});
