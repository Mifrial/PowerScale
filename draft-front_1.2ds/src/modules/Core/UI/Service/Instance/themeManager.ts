import { themeCompiler } from '@/modules/Core/UI/Service/Instance/themeCompiler';
import { themeRegistry } from '@/modules/Core/UI/Service/Instance/themeRegistry';
import { themeResolver } from '@/modules/Core/UI/Service/Instance/themeResolver';
import { themeStorage } from '@/modules/Core/UI/Service/Instance/themeStorage';
import { ThemeManager } from '@/modules/Core/UI/Service/Theme/ThemeManager';

export const themeManager = new ThemeManager(themeRegistry, themeStorage, themeCompiler, themeResolver);
