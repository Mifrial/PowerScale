import type { CardTableSeatLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableSeatLayout';
import type { CardTableTableLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableTableLayout';

export interface CardTableBoardLayout {
  activeSeat: CardTableSeatLayout | null;
  opponents: CardTableSeatLayout[];
  table: CardTableTableLayout;
  hasActiveSeat: boolean;
  isReadOnly: boolean;
  isHotSeat: boolean;
  isCurrentTurn: boolean;
  turnSeatId: number | null;
  turnLabel: string;
  activeSeatLabel: string;
  canPassTurn: boolean;
}
