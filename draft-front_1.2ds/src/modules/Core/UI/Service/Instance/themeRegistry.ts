import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { RESERVED_THEME_REFS } from '@/modules/Core/UI/Constant/Theme/Registry/RESERVED_THEME_REFS';
import { ThemeRegistry } from '@/modules/Core/UI/Service/Theme/ThemeRegistry';

export const themeRegistry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
