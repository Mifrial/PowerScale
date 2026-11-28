/** Пара состава: персонаж или NPC. */
export interface GameSceneRosterEntry {
  kind: 'character' | 'npc';
  id: number;
}
