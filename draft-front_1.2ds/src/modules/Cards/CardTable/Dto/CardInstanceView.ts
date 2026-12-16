import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import type { Override } from '@/modules/Cards/CardTable/Dto/Override';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardInstance } from '@/modules/Cards/CardTable/Dto/CardInstance';

export interface CardInstanceView extends CardInstance {
  hidden: boolean;
  definition: CardDefinition | null;
  counters: Counter[];
  overrides: Override[];
}
