import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardImageDisplay } from '@/modules/Cards/CardSet/Dto/CardImageDisplay';
import type { CardStartingCard } from '@/modules/Cards/CardSet/Dto/CardStartingCard';
import type { CardStartingCounter } from '@/modules/Cards/CardSet/Dto/CardStartingCounter';

export interface CardDefinition {
  id: number;
  setId: number;
  ruleset: string;
  form: CardForm;
  types: string[];
  name: string;
  fields: Record<string, JsonValue>;
  imageId: number | null;
  imageDisplay?: CardImageDisplay;
  startingCards?: CardStartingCard[];
  startingCounters?: CardStartingCounter[];
  requiredCards?: number[];
  deckable?: boolean;
  active: boolean;
  createdAt: number;
  updatedAt: number;
  image?: CardFileSummary | null;
  files?: Record<string, CardFileSummary>;
}
