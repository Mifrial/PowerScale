import { MockCardTableRealtimePort } from '@/modules/Cards/CardTable/Mock/MockCardTableRealtimePort';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';

export const mockCardTableRealtime = new MockCardTableRealtimePort();
cardTableStore.registerResetHook(() => mockCardTableRealtime.reset());
