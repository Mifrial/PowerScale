import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

const globalDefault = BUILTIN_THEMES.find((theme) => theme.ref === GLOBAL_DEFAULT_THEME_REF);
if (!globalDefault) {
  throw new Error(`Нет встроенной темы «${GLOBAL_DEFAULT_THEME_REF}» для стартового черновика`);
}

/**
 * Стартовый seed редактора: копия глобальной дефолтной темы, а не второй список
 * канонических цветов. Потребители клонируют значение перед правкой (structuredClone).
 */
export const THEME_EDITOR_DEFAULTS: ThemeSeeds = structuredClone(globalDefault.seeds);
