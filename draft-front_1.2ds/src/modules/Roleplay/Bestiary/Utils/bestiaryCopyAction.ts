import type { BestiaryConflict } from '@/modules/Roleplay/Bestiary/Dto/BestiaryConflict';

/**
 * Пока есть конфликты, первичное создание заблокировано: доступен только повтор
 * с исправленными choices.
 */
export function bestiaryCopyAction(conflicts: readonly BestiaryConflict[]): 'create' | 'retry' {
  return conflicts.length > 0 ? 'retry' : 'create';
}
