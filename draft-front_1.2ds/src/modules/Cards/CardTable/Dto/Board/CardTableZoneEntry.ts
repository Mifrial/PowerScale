import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';

/**
 * Слот поля боя: одиночная карта, группа связей или стопка одинаковых токенов.
 * Карта-якорь занимает слот, участники группы показываются только при развороте.
 */
export interface CardTableZoneEntry {
  card: CardInstanceView;
  members: CardInstanceView[];
  kind: 'card' | 'links' | 'tokens';
  linkKinds: CardLinkKind[];
  groupOwnerId: number | null;
}
