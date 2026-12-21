import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import { colorMathService } from '@/modules/Core/UI/Service/Instance/colorMathService';
import { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';

export const themeCompiler = new ThemeCompiler(colorMathService, THEME_COMPILER_CONFIG, CONTRAST_THRESHOLDS);
