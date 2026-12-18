import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';
import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import type { CardTableCardTileField } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardTileField';
import type { CardTableCardTileImage } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardTileImage';

export interface CardTableCardTileModel {
  cardId: number;
  faceVisible: boolean;
  name: string;
  form: CardForm | null;
  image: CardTableCardTileImage | null;
  statblock: CardTableCardTileField[];
  counterStats: CardTableCardTileField[];
  typeIcons: string[];
  rotated: boolean;
  isToken: boolean;
  destroyMarked: boolean;
  counters: Counter[];
  overrideCount: number;
}
