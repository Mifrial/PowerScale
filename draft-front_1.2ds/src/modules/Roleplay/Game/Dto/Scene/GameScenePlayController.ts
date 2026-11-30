import type { UnwrapNestedRefs } from 'vue';
import type { useGameScenePlay } from '@/modules/Roleplay/Game/Composables/useGameScenePlay';

/** Реактивное состояние и операции просмотра игровой сцены. */
export type GameScenePlayController = UnwrapNestedRefs<ReturnType<typeof useGameScenePlay>>;
