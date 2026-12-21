import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import { THEME_EDITOR_CONFIG } from '@/modules/Core/UI/Constant/Theme/Editor/THEME_EDITOR_CONFIG';
import { colorMathService } from '@/modules/Core/UI/Service/Instance/colorMathService';
import { themeCompiler } from '@/modules/Core/UI/Service/Instance/themeCompiler';
import { themeSeedsValidator } from '@/modules/Core/UI/Service/Instance/themeSeedsValidator';
import { ThemeSeedAdvisor } from '@/modules/Core/UI/Service/Theme/ThemeSeedAdvisor';

export const themeSeedAdvisor = new ThemeSeedAdvisor(
  colorMathService,
  themeCompiler,
  themeSeedsValidator,
  CONTRAST_THRESHOLDS,
  THEME_EDITOR_CONFIG,
);
