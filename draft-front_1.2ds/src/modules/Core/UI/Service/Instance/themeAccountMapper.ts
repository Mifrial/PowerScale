import { themeSeedsValidator } from '@/modules/Core/UI/Service/Instance/themeSeedsValidator';
import { ThemeAccountMapper } from '@/modules/Core/UI/Service/Theme/ThemeAccountMapper';

export const themeAccountMapper = new ThemeAccountMapper(themeSeedsValidator);
