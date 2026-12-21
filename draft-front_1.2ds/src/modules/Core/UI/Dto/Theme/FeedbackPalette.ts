import type { FeedbackFamily } from '@/modules/Core/UI/Enum/Theme/FeedbackFamily';
import type { ThemeMode } from '@/modules/Core/UI/Enum/Theme/ThemeMode';

export type FeedbackPalette = Record<ThemeMode, Record<FeedbackFamily, string>>;
