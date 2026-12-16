import type { SenseReveal } from '@/modules/Roleplay/Rule/Enum/SenseReveal';

/** Подписи того, что раскрывает чувство. */
export const SENSE_REVEAL_OPTIONS: { title: string; value: SenseReveal }[] = [
  { title: 'Карта и статика', value: 'terrain' },
  { title: 'Персонажи и NPC', value: 'creatures' },
  { title: 'Объекты', value: 'objects' },
];
