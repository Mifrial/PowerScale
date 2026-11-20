/** НПС, который массовый перевод не тронул, и причина. */
export interface NpcMassTranslateSkip {
  npcId: number;
  name: string;
  reason: string;
  details: string[];
}
