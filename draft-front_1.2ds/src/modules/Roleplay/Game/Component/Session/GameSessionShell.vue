<script setup lang="ts">
import { computed, ref, toRef } from 'vue';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import { useGameSessionShell } from '@/modules/Roleplay/Game/Composables/useGameSessionShell';
import { combatCardModelService } from '@/modules/Roleplay/Game/Service/Instance/combatCardModelService';
import CombatConditionMarks from '@/modules/Roleplay/Game/Component/CombatConditionMarks.vue';
import GameChatPanel from '@/modules/Roleplay/Game/Component/Detail/GameChatPanel.vue';
import GameCombatPanel from '@/modules/Roleplay/Game/Component/Detail/GameCombatPanel.vue';
import GameMapPanel from '@/modules/Roleplay/Game/Component/Session/GameMapPanel.vue';
import SessionMapManager from '@/modules/Roleplay/Game/Component/Map/SessionMapManager.vue';
import GameSceneActorMenu from '@/modules/Roleplay/Game/Component/Scene/GameSceneActorMenu.vue';
import GameScenePolicyDialog from '@/modules/Roleplay/Game/Component/Scene/GameScenePolicyDialog.vue';
import GameSceneWorkspace from '@/modules/Roleplay/Game/Component/Scene/GameSceneWorkspace.vue';
import SessionRail from '@/modules/Roleplay/Game/Component/Session/SessionRail.vue';
import SessionSceneManager from '@/modules/Roleplay/Game/Component/Session/SessionSceneManager.vue';
import SessionWorkspace from '@/modules/Roleplay/Game/Component/Session/SessionWorkspace.vue';

const props = defineProps<{ gameId: number; detail: GameDetail }>();

const gameId = toRef(props, 'gameId');
const detail = toRef(props, 'detail');

const {
  canEdit,
  combat,
  chat,
  combatPanel,
  scenes,
  sceneFolders,
  scenesLoading,
  scenesBusy,
  scenesError,
  sceneId,
  previewSceneId,
  previewActive,
  currentScene,
  combatSceneId,
  battleRoster,
  movementBridge,
  scenePieceStatuses,
  turnName,
  turnKey,
  turnMetrics,
  actorMenu,
  sceneWorkspace,
  managerOpen,
  mapManagerOpen,
  selectedScene,
  panels,
  lifecycleCommands,
  gameCommands,
  sceneCommands,
  panelToggles,
  previewScene,
  setScenePhase,
  updateSceneGrid,
  setScenePolicy,
  updateSceneFog,
  resetSceneFog,
  policyConflicts,
  policyDialogOpen,
  saveSceneFolders,
  moveSceneToFolder,
  startScene,
  onInitiativeLaunched,
  onBattleEnded,
  onTurn,
  onSceneChangeRequest,
  onActorClick,
  onActorMenuSelect,
  closeActorMenu,
  exit,
  reloadScenes,
} = useGameSessionShell(gameId, detail);

const { layout: panelLayout, startResize } = panels;

/** Карта грузится только когда её панель открыта. */
const mapPanelVisible = computed(() => panelLayout.value.some((panel) => panel.id === 'map' && panel.visible));

const mapPanel = ref<{
  open: (worldMapId: number) => Promise<void>;
  reload: () => Promise<void>;
  returnToCurrent: () => Promise<void>;
} | null>(null);

/** Открыть карту у себя: панель карты вытесняет сцену и грузит выбранную строку. */
async function onMapManagerView(worldMapId: number): Promise<void> {
  if (!mapPanelVisible.value) panels.toggle('map');
  await mapPanel.value?.open(worldMapId);
}

/** Мутации набора в менеджере: панель перечитывает список и текущую. */
function onMapManagerChanged(): void {
  void mapPanel.value?.reload();
}

/** Плашка сцены вместо шапки панели: название и фаза, без интерактива. */
const scenePhase = computed(() => sceneWorkspace.value?.phase ?? null);
const scenePhaseLabel = computed(() => sceneWorkspace.value?.phaseLabel ?? '');
const scenePhaseColor = computed(() => {
  if (scenePhase.value === 'active') return 'success';
  if (scenePhase.value === 'finished') return 'secondary';

  return 'info';
});

/** Во время игры плашка показывает ход, вне игры — статус и название локации. */
const turnBadge = computed(() => scenePhase.value === 'active' && turnName.value !== '');
const badgeLabel = computed(() => (turnBadge.value ? 'Ходит' : scenePhaseLabel.value));
const badgeName = computed(() => (turnBadge.value ? turnName.value : (selectedScene.value?.name ?? '')));

/** Карточка ходящего: плашка кликабельна только если она открывается. */
const turnCardKey = computed(() => (turnBadge.value ? turnKey.value : null));
const turnCardAvailable = computed(() => {
  const key = turnCardKey.value;
  if (key === null) return false;

  return combatCardModelService.combatCardCanEdit(
    key,
    combat.model.canEdit,
    combat.model.currentUserId,
    combat.model.memberships,
  );
});

function openTurnCard(): void {
  const key = turnCardKey.value;
  if (key === null || !turnCardAvailable.value) return;
  void combat.actions.onOpenCard(key);
}
</script>

<template>
  <div class="game-session-shell">
    <SessionRail
      :lifecycle-commands="lifecycleCommands"
      :game-commands="gameCommands"
      :scene-commands="sceneCommands"
      :panel-toggles="panelToggles"
      @reorder-panel="panels.movePanel"
      @exit="exit"
    />

    <SessionWorkspace :panels="panelLayout" @resize-start="startResize">
      <template #initiative>
        <GameCombatPanel
          ref="combatPanel"
          :model="combat.model"
          :actions="combat.actions"
          :topbar-target="null"
          :on-turn="onTurn"
          :on-initiative-launched="onInitiativeLaunched"
          :on-battle-ended="onBattleEnded"
          :scene-id="combatSceneId"
          embedded
        />
      </template>

      <template #map>
        <GameMapPanel ref="mapPanel" :game-id="gameId" :active="mapPanelVisible" />
      </template>

      <template #chat>
        <GameChatPanel :model="chat.model.value" :actions="chat.actions" :active="true" embedded />
      </template>

      <template #scene>
        <div class="session-scene">
          <div
            v-if="selectedScene"
            class="session-scene__badge"
            :class="{ 'session-scene__badge--link': turnCardAvailable }"
            @click="openTurnCard"
          >
            <v-chip v-if="badgeLabel" size="x-small" variant="tonal" :color="scenePhaseColor">
              {{ badgeLabel }}
            </v-chip>
            <span class="session-scene__name">{{ badgeName }}</span>
            <CombatConditionMarks v-if="turnBadge" :exhaustion="turnMetrics.exhaustion" :maim="turnMetrics.maim" />
            <v-chip v-if="previewActive" size="x-small" variant="tonal" color="warning">просмотр</v-chip>
          </div>

          <v-progress-linear v-if="scenesLoading" indeterminate />
          <v-alert v-if="scenesError" type="error" variant="tonal" density="compact" class="ma-2">
            {{ scenesError }}
            <template #append>
              <v-btn size="small" variant="text" @click="reloadScenes">Повторить</v-btn>
            </template>
          </v-alert>
          <GameSceneWorkspace
            v-if="sceneId !== null"
            ref="sceneWorkspace"
            :game-id="gameId"
            :scene-id="sceneId"
            :on-state-changed="reloadScenes"
            :on-battle-changed="combat.actions.refreshAfterAction"
            :on-movement-begin="combat.actions.beginMovement"
            :on-movement-end="combat.actions.endMovement"
            :battle-roster="battleRoster"
            :movement-bridge="movementBridge"
            :piece-statuses="scenePieceStatuses"
            embedded
            @scene-change-request="onSceneChangeRequest"
            @actor-click="onActorClick"
          />
          <v-alert v-else-if="!scenesLoading" type="info" variant="tonal" density="compact" class="ma-2">
            Сцена не выбрана.
          </v-alert>
        </div>
      </template>
    </SessionWorkspace>

    <SessionSceneManager
      v-model:open="managerOpen"
      :scenes="scenes"
      :folders="sceneFolders"
      :preview-scene-id="previewSceneId"
      :active-scene-id="sceneId"
      :current-scene="currentScene"
      :can-edit="canEdit"
      :busy="scenesBusy"
      :error="scenesError"
      @preview="previewScene"
      @start="startScene"
      @set-phase="setScenePhase"
      @update-grid="updateSceneGrid"
      @set-policy="setScenePolicy"
      @update-fog="updateSceneFog"
      @reset-fog="resetSceneFog"
      @save-folders="saveSceneFolders"
      @move-scene="moveSceneToFolder"
      @refresh="reloadScenes"
    />

    <SessionMapManager
      v-model:open="mapManagerOpen"
      :game-id="gameId"
      :owner-id="detail.game.ownerId"
      :can-manage="canEdit"
      @view="onMapManagerView"
      @changed="onMapManagerChanged"
    />

    <GameScenePolicyDialog v-model:open="policyDialogOpen" :conflicts="policyConflicts" />

    <GameSceneActorMenu
      :open="actorMenu !== null"
      :x="actorMenu?.summary.clientX ?? 0"
      :y="actorMenu?.summary.clientY ?? 0"
      :title="actorMenu?.summary.name ?? ''"
      :items="actorMenu?.items ?? []"
      @select="onActorMenuSelect"
      @close="closeActorMenu"
    />
  </div>
</template>

<style scoped>
/* Полноэкранная оболочка не прокручивается: убираем полосу справа от карты. */
:global(html.game-session-active) {
  overflow-y: hidden;
}

.game-session-shell {
  display: flex;
  align-items: stretch;
  width: 100%;
  height: 100vh;
  min-height: 0;
  overflow: hidden;
  background: rgb(var(--v-theme-background));
}

.session-scene {
  position: relative;
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  min-height: 0;
}

.session-scene__badge {
  position: absolute;
  bottom: 12px;
  left: 12px;
  z-index: 3;
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: calc(100% - 120px);
  padding: 4px 6px 4px 10px;
  border-radius: 10px;
  background: rgba(var(--v-theme-surface), 0.92);
  box-shadow: 0 4px 16px rgba(var(--v-theme-scrim), 0.24);
  /* Плашка не заслоняет поле: как и кнопки, она приглушена. */
  opacity: 0.75;
  pointer-events: none;
}

/* Плашка ходящего кликабельна только при доступе к его карточке. */
.session-scene__badge--link {
  pointer-events: auto;
  cursor: pointer;
}

.session-scene__badge:hover {
  opacity: 1;
}

.session-scene__name {
  overflow: hidden;
  font-size: 0.8125rem;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
