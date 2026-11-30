import { computed, watch, type Ref } from 'vue';
import { useRouter } from 'vue-router';
import { useCurrentUser } from '@/modules/Core/User/init';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { useGameStore } from '@/modules/Roleplay/Game/Store/games';
import { gameAccessService } from '@/modules/Roleplay/Game/Service/Instance/gameAccessService';

/**
 * Загрузка игры для полноэкранной сессии и охрана входа: игра видна участнику
 * и сессия запущена; иначе возвращаем в карточку игры.
 */
export function useGameSessionPage(gameId: Ref<number>) {
  const router = useRouter();
  const store = useGameStore();
  const { currentUser } = useCurrentUser();
  const { signal } = useAbortable();

  const detail = computed(() => store.currentGame);
  const loading = computed(() => store.detailLoading);
  const error = computed(() => store.detailError);

  function toGameCard(): void {
    void router.replace({ name: 'GameDetail', params: { id: gameId.value } });
  }

  async function load(): Promise<void> {
    const id = gameId.value;
    if (!Number.isFinite(id) || id <= 0) {
      void router.replace({ name: 'NotFound' });

      return;
    }

    store.clearCurrent();
    const loaded = await store.fetchGame(id, signal.value);
    if (loaded === null) return;

    const memberIds = loaded.members.map((member) => member.userId);
    if (!gameAccessService.canViewGame(currentUser.value, loaded.game, memberIds)) {
      void router.replace({ name: 'NotFound' });

      return;
    }
    if (!gameAccessService.isGameParticipant(currentUser.value, loaded) || !loaded.game.sessionRunning) {
      toGameCard();
    }
  }

  watch(gameId, () => void load(), { immediate: true });
  watch(
    () => detail.value?.game.sessionRunning,
    (running) => {
      if (running === false) toGameCard();
    },
  );

  return { detail, loading, error, retry: load };
}
