import type { ThemePalette } from '@/modules/Core/UI/Dto/Theme/ThemePalette';

export type ThemeColors = Omit<ThemePalette, 'focus-ring' | 'shadow-color'>;
