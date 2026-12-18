import type { InjectionKey } from 'vue';
import type { Ref } from 'vue';

/** Флаг переключения активного стула страницы: блокирует мутации и закрывает диалоги. */
export const CARD_TABLE_SWITCHING_KEY: InjectionKey<Readonly<Ref<boolean>>> = Symbol('cardTableSwitching');
