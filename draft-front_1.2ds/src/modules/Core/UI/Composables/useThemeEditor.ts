import { computed, ref, toRaw, toValue, watch } from 'vue';
import type { MaybeRefOrGetter } from 'vue';
import { THEME_ACCOUNT_LIMITS } from '@/modules/Core/UI/Constant/Theme/Account/THEME_ACCOUNT_LIMITS';
import { THEME_EDITOR_DEFAULTS } from '@/modules/Core/UI/Constant/Theme/Editor/THEME_EDITOR_DEFAULTS';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { ThemeSeedAdjustment } from '@/modules/Core/UI/Dto/Theme/ThemeSeedAdjustment';
import type { ThemeSeedCheck } from '@/modules/Core/UI/Dto/Theme/ThemeSeedCheck';
import type { ThemeSeedIssue } from '@/modules/Core/UI/Dto/Theme/ThemeSeedIssue';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import type { UserThemePatch } from '@/modules/Core/UI/Dto/Theme/UserThemePatch';
import type { SeedField } from '@/modules/Core/UI/Enum/Theme/SeedField';
import type { ThemeMode } from '@/modules/Core/UI/Enum/Theme/ThemeMode';
import { themeSeedAdvisor } from '@/modules/Core/UI/Service/Instance/themeSeedAdvisor';

/** Каноническая строка seed для сравнения дублей: режим и цвета в нижнем регистре. */
function seedKey(value: ThemeSeeds): string {
  return [value.mode, value.primary, value.surface, value.secondary ?? '', value.tint ?? '']
    .map((part) => part.toLowerCase())
    .join('|');
}

/** Убирает пустые опциональные ключи, чтобы авто-поле не записывалось в seed. */
function withoutEmptyOptional(value: ThemeSeeds): ThemeSeeds {
  return {
    schemaVersion: value.schemaVersion,
    mode: value.mode,
    primary: value.primary,
    surface: value.surface,
    ...(value.secondary === undefined ? {} : { secondary: value.secondary }),
    ...(value.tint === undefined ? {} : { tint: value.tint }),
  };
}

/**
 * Черновик редактора темы: стартовый seed для create/edit, диагностика advisor-а,
 * название с уникальностью, дубли seed, готовность к сохранению и одна
 * авто-подстройка с откатом.
 */
export function useThemeEditor(options: {
  isOpen: MaybeRefOrGetter<boolean>;
  mode: MaybeRefOrGetter<'create' | 'edit'>;
  theme: MaybeRefOrGetter<UserTheme | null>;
  sourceTheme: MaybeRefOrGetter<AppTheme | null>;
  themes: MaybeRefOrGetter<readonly UserTheme[]>;
}) {
  const title = ref('');
  const seeds = ref<ThemeSeeds>(structuredClone(THEME_EDITOR_DEFAULTS));
  const initialTitle = ref('');
  const initialSeeds = ref<ThemeSeeds>(structuredClone(THEME_EDITOR_DEFAULTS));
  const adjustment = ref<ThemeSeedAdjustment[] | null>(null);
  const undoSeeds = ref<ThemeSeeds | null>(null);
  const editorIssues = ref<ThemeSeedIssue[]>([]);

  const check = computed<ThemeSeedCheck>(() => themeSeedAdvisor.check(seeds.value));
  const issues = computed<ThemeSeedIssue[]>(() => [...check.value.issues, ...editorIssues.value]);
  const errors = computed<ThemeSeedIssue[]>(() => issues.value.filter((issue) => issue.severity === 'error'));
  const warnings = computed<ThemeSeedIssue[]>(() => issues.value.filter((issue) => issue.severity === 'warning'));
  const palette = computed(() => check.value.palette);
  const compiled = computed(() => check.value.compiled);

  const isSecondaryAuto = computed(() => seeds.value.secondary === undefined);
  const isTintAuto = computed(() => seeds.value.tint === undefined);
  const derivedSecondary = computed(() => palette.value?.secondary ?? '');
  const derivedTint = computed(() => palette.value?.background ?? '');

  const maxReached = computed(
    () => toValue(options.mode) === 'create' && toValue(options.themes).length >= THEME_ACCOUNT_LIMITS.maxThemesPerUser,
  );

  /** Темы для проверки названия: исключается только редактируемая (§7.3). */
  const titleThemes = computed<readonly UserTheme[]>(() => {
    const list = toValue(options.themes);
    const edited = toValue(options.theme);
    if (toValue(options.mode) !== 'edit' || edited === null) {
      return list;
    }

    return list.filter((item) => item.id !== edited.id);
  });

  /** Темы для дубля seed: дополнительно исключается источник клона в create (§7.3). */
  const seedThemes = computed<readonly UserTheme[]>(() => {
    const list = titleThemes.value;
    if (toValue(options.mode) !== 'create') {
      return list;
    }
    const source = toValue(options.sourceTheme);
    const sourceTheme = source === null ? undefined : list.find((item) => item.ref === source.ref);
    if (sourceTheme === undefined) {
      return list;
    }

    return list.filter((item) => item.id !== sourceTheme.id);
  });

  const titleError = computed<string | null>(() => {
    const value = title.value.trim();
    if (value.length === 0) {
      return 'Введите название темы';
    }
    if ([...value].length > THEME_ACCOUNT_LIMITS.titleMaxLength) {
      return `Название не длиннее ${THEME_ACCOUNT_LIMITS.titleMaxLength} символов`;
    }
    if (titleThemes.value.some((item) => item.title.trim() === value)) {
      return 'Тема с таким названием уже есть';
    }

    return null;
  });

  const titleWarning = computed<string | null>(() => {
    if (titleError.value !== null) {
      return null;
    }
    const value = title.value.trim().toLocaleLowerCase('ru');
    const match = titleThemes.value.find((item) => item.title.trim().toLocaleLowerCase('ru') === value);

    return match === undefined
      ? null
      : `Название совпадает с темой «${match.title}» без учёта регистра: сервер может отклонить дубль`;
  });

  const duplicateTheme = computed<UserTheme | null>(() => {
    const key = seedKey(seeds.value);

    return seedThemes.value.find((item) => seedKey(item.seeds) === key) ?? null;
  });

  const sanitizedSeeds = computed<ThemeSeeds | null>(() => {
    try {
      return themeSeedAdvisor.sanitize(seeds.value);
    } catch {
      return null;
    }
  });

  const isDirty = computed(
    () => title.value.trim() !== initialTitle.value || seedKey(seeds.value) !== seedKey(initialSeeds.value),
  );

  const canSave = computed(
    () =>
      titleError.value === null &&
      duplicateTheme.value === null &&
      errors.value.length === 0 &&
      sanitizedSeeds.value !== null &&
      !maxReached.value,
  );

  const savePayload = computed<{ title: string; seeds: ThemeSeeds } | null>(() =>
    sanitizedSeeds.value === null ? null : { title: title.value.trim(), seeds: sanitizedSeeds.value },
  );

  const patch = computed<UserThemePatch>(() => {
    const next: UserThemePatch = {};
    const nextTitle = title.value.trim();
    if (nextTitle !== initialTitle.value) {
      next.title = nextTitle;
    }
    const normalized = sanitizedSeeds.value;
    if (normalized !== null && seedKey(normalized) !== seedKey(initialSeeds.value)) {
      next.seeds = normalized;
    }

    return next;
  });

  const canUndoAdjust = computed(() => undoSeeds.value !== null);

  /** Сбрасывает черновик при открытии: edit берёт свою тему, create — клон источника. */
  function reset(): void {
    const edited = toValue(options.theme);
    const source = toValue(options.sourceTheme);
    const startSeeds = structuredClone(toRaw(edited?.seeds ?? source?.seeds ?? THEME_EDITOR_DEFAULTS));
    title.value = edited?.title ?? '';
    seeds.value = startSeeds;
    initialTitle.value = title.value.trim();
    initialSeeds.value = structuredClone(startSeeds);
    adjustment.value = null;
    undoSeeds.value = null;
    editorIssues.value = [];
  }

  /** Запись seed без сброса диагностики: для собственных операций подстройки. */
  function applySeeds(next: ThemeSeeds): void {
    seeds.value = withoutEmptyOptional(next);
  }

  /** Ручная правка делает прошлую подстройку неактуальной: «из → в» и откат сбрасываются. */
  function clearAdjustmentState(): void {
    adjustment.value = null;
    editorIssues.value = [];
    undoSeeds.value = null;
  }

  function setMode(mode: ThemeMode): void {
    setSeeds({ ...seeds.value, mode });
  }

  function setSeeds(next: ThemeSeeds): void {
    applySeeds(next);
    clearAdjustmentState();
  }

  function setField(field: SeedField, value: string | undefined): void {
    if (field === 'mode') {
      if (value === 'light' || value === 'dark') {
        setMode(value);
      }

      return;
    }
    const next: ThemeSeeds = { ...seeds.value };
    if (field === 'primary' || field === 'surface') {
      if (value !== undefined) {
        next[field] = value;
      }
    } else if (value === undefined) {
      delete next[field];
    } else {
      next[field] = value;
    }
    setSeeds(next);
  }

  /** Применяет детерминированную подстройку или добавляет диагностику `adjust-failed`. */
  function adjust(): void {
    const suggestion = themeSeedAdvisor.suggest(seeds.value);
    if (suggestion === null) {
      editorIssues.value = [
        ...editorIssues.value.filter((issue) => issue.code !== 'adjust-failed'),
        {
          code: 'adjust-failed',
          severity: 'warning',
          field: null,
          message: 'Не удалось подобрать цвета автоматически: измените фон, оттенок или режим вручную',
        },
      ];

      return;
    }
    undoSeeds.value = structuredClone(toRaw(seeds.value));
    applySeeds(suggestion.seeds);
    adjustment.value = suggestion.adjustments;
    editorIssues.value = [];
  }

  /** Один откат последней авто-подстройки. */
  function undoAdjust(): void {
    if (undoSeeds.value === null) {
      return;
    }
    applySeeds(structuredClone(toRaw(undoSeeds.value)));
    clearAdjustmentState();
  }

  watch(
    () => toValue(options.isOpen),
    (open) => {
      if (open) {
        reset();
      }
    },
    { immediate: true },
  );

  return {
    title,
    seeds,
    check,
    issues,
    errors,
    warnings,
    palette,
    compiled,
    isSecondaryAuto,
    isTintAuto,
    derivedSecondary,
    derivedTint,
    maxReached,
    titleError,
    titleWarning,
    duplicateTheme,
    isDirty,
    canSave,
    savePayload,
    patch,
    adjustment,
    canUndoAdjust,
    setMode,
    setSeeds,
    setField,
    adjust,
    undoAdjust,
    reset,
  };
}
