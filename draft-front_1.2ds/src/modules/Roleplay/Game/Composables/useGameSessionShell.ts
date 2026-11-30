import { computed, onMounted, reactive, ref, watch, type Ref } from 'vue';
import { useRouter } from 'vue-router';
import { useCurrentUser } from '@/modules/Core/User/init';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import { getGameSceneApi } from '@/modules/Roleplay/Game/init';
import { gameAccessService } from '@/modules/Roleplay/Game/Service/Instance/gameAccessService';
import { useGameCombatPanel } from '@/modules/Roleplay/Game/Composables/useGameCombatPanel';
import { useGameChatPanel } from '@/modules/Roleplay/Game/Composables/useGameChatPanel';
import { useGameSessionCommands } from '@/modules/Roleplay/Game/Composables/useGameSessionCommands';
import { useGameSessionPanels } from '@/modules/Roleplay/Game/Composables/useGameSessionPanels';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { GameSceneChangeRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChangeRequest';
import type { GameSceneWorkspaceHandle } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceHandle';

/**
 * Полноэкранная игровая сессия: боевая панель, чат, сцена, рейл команд и панели.
 * Логика загрузки сцен и выбора текущей локации живёт здесь, а не в SFC.
 */
export function useGameSessionShell(gameId: Ref<number>, detail: Ref<GameDetail>) {
  const router = useRouter();
  const scenesStore = useGameScenesStore();
  const { currentUser } = useCurrentUser();

  const canEdit = computed(() => gameAccessService.canEditGame(currentUser.value, detail.value));

  const combat = useGameCombatPanel(
    reactive({
      active: true,
      detail,
      canEdit,
      topbarTarget: null,
    }),
  );
  const chat = useGameChatPanel(
    reactive({
      active: true,
      detail,
      canEdit,
      combat: combat.bridge,
    }),
  );

  const panels = useGameSessionPanels(gameId);

  const scenes = ref<GameSceneSummary[]>([]);
  const sceneId = ref<number | null>(null);
  const scenesLoading = ref(false);
  const scenesError = ref<string | null>(null);
  const sceneWorkspace = ref<GameSceneWorkspaceHandle | null>(null);

  const selectedScene = computed(() => scenes.value.find((scene) => scene.id === sceneId.value) ?? null);

  function preferredScene(list: GameSceneSummary[]): GameSceneSummary | null {
    return (
      list.find((scene) => scene.isCurrent && scene.isEnabled) ??
      list.find((scene) => scene.status === 'active') ??
      list.find((scene) => scene.status === 'preparing') ??
      list[0] ??
      null
    );
  }

  async function loadScenes(): Promise<void> {
    scenesLoading.value = true;
    scenesError.value = null;
    try {
      const list = (await getGameSceneApi().listScenes(gameId.value)).scenes;
      scenes.value = list;
      if (sceneId.value === null || !list.some((scene) => scene.id === sceneId.value)) {
        sceneId.value = preferredScene(list)?.id ?? null;
      }
    } catch {
      scenesError.value = 'Не удалось загрузить сцены';
    } finally {
      scenesLoading.value = false;
    }
  }

  function selectScene(scene: GameSceneSummary): void {
    sceneId.value = scene.id;
  }

  async function makeCurrent(): Promise<void> {
    const id = sceneId.value;
    const scene = selectedScene.value;
    if (id === null || scene === null || !canEdit.value) return;
    try {
      await getGameSceneApi().setCurrent(id);
      await loadScenes();
      if (scenesStore.sceneId === id) await scenesStore.fetchState(id);
    } catch {
      scenesError.value = 'Не удалось сделать сцену текущей';
    }
  }

  function toggleRoof(): void {
    sceneWorkspace.value?.toggleRoof();
  }

  function onSceneChangeRequest(request: GameSceneChangeRequest): void {
    if (request.sceneId !== sceneId.value) sceneId.value = request.sceneId;
  }

  function exit(): void {
    void router.push({ name: 'GameDetail', params: { id: gameId.value } });
  }

  const commands = useGameSessionCommands({
    combatModel: combat.model,
    combatActions: combat.actions,
    scenes,
    sceneId,
    panelLayout: panels.layout,
    sceneWorkspace,
    selectScene,
    makeCurrent: () => void makeCurrent(),
    toggleRoof,
    togglePanel: panels.toggle,
  });

  watch(gameId, () => void loadScenes());
  onMounted(() => void loadScenes());

  return {
    canEdit,
    combat,
    chat,
    scenes,
    selectedScene,
    scenesLoading,
    scenesError,
    sceneId,
    sceneWorkspace,
    panels,
    lifecycleCommands: commands.lifecycleCommands,
    gameCommands: commands.gameCommands,
    sceneCommands: commands.sceneCommands,
    panelToggles: commands.panelToggles,
    onSceneChangeRequest,
    toggleRoof,
    exit,
    reloadScenes: loadScenes,
  };
}
