import type { StateFieldEntry } from '@/modules/Roleplay/Character/Dto/State/StateFieldEntry';

/** Эффективная проекция состояний листа, считается только из спек и строк. */
export type StateFields = Record<string, StateFieldEntry>;
