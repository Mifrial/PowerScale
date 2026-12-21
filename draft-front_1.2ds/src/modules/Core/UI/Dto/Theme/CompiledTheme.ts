import type { ThemeColors } from '@/modules/Core/UI/Dto/Theme/ThemeColors';

export interface CompiledTheme {
  dark: boolean;
  colors: ThemeColors;
  variables: {
    'border-color': string;
    'border-opacity': number;
    'focus-ring-color': string;
    'shadow-color': string;
  };
}
