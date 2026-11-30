<script setup lang="ts">
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import type { GameScenePlayController } from '@/modules/Roleplay/Game/Dto/Scene/GameScenePlayController';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';
import type { GameSceneState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneState';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import GameSceneGridSettings from '@/modules/Roleplay/Game/Component/Scene/GameSceneGridSettings.vue';
import GameSceneParticipantsPanel from '@/modules/Roleplay/Game/Component/Scene/GameSceneParticipantsPanel.vue';
import GameScenePieceList from '@/modules/Roleplay/Game/Component/Scene/GameScenePieceList.vue';

const props = defineProps<{
  play: GameScenePlayController;
  geometry: GameSceneGeometry;
  state: GameSceneState;
  gameId: number;
  phaseLabel: string;
  sceneStatusLabel: string;
  activeBoardName: string;
  openPanels: string[];
  warningOpen: boolean;
}>();

const emit = defineEmits<{
  'update:openPanels': [value: string[]];
  'update:warningOpen': [value: boolean];
  requestPhase: [phase: GameScenePhase];
  cancelPhase: [];
  confirmPhase: [];
  updateGridOptions: [patch: { showGrid?: boolean; snapToGrid?: boolean }];
  makeCurrent: [];
  clearMoveTarget: [];
  setActionMode: [value: unknown];
  addParticipants: [entries: GameSceneRosterEntry[]];
  selectPiece: [piece: GamePiece];
  removeParticipant: [piece: GamePiece];
  startPlacement: [piece: GamePiece];
  cancelPlacement: [];
  toggleVisibility: [piece: GamePiece];
  removePiece: [piece: GamePiece];
}>();

function cannotPlace(): boolean {
  return false;
}

function onPanelsChange(value: unknown): void {
  if (!Array.isArray(value)) return;
  emit(
    'update:openPanels',
    value.filter((panel): panel is string => typeof panel === 'string'),
  );
}

function onWarningChange(value: unknown): void {
  emit('update:warningOpen', value === true);
}

function onActionModeChange(value: unknown): void {
  emit('setActionMode', value);
}
</script>

<template>
  <v-expansion-panels :model-value="props.openPanels" multiple variant="accordion" @update:model-value="onPanelsChange">
    <v-expansion-panel value="actions">
      <v-expansion-panel-title>Действия</v-expansion-panel-title>
      <v-expansion-panel-text>
        <v-btn-toggle
          :model-value="props.play.actionMode"
          mandatory
          density="compact"
          variant="outlined"
          divided
          @update:model-value="onActionModeChange"
        >
          <v-btn value="select" prepend-icon="mdi-cursor-default">Выделение</v-btn>
          <v-btn value="move" prepend-icon="mdi-translate" :disabled="props.play.selectedPiece === null"
            >Движение</v-btn
          >
        </v-btn-toggle>
        <div class="text-caption text-medium-emphasis mt-2">
          ЛКМ по фигуре — выделить; ПКМ по фигуре — выделить и включить движение. При выделенной фигуре ЛКМ или ПКМ по
          карте ставят точку, повторный клик по ней подтверждает перенос. Выбор зоны вкладкой не сбрасывает фигуру. В
          freeform маршрут информационный: расстояние и линия не ограничивают перенос.
        </div>
        <v-alert v-if="props.play.moveTarget !== null" type="info" variant="tonal" density="compact" class="mt-2">
          <div>Точка выбрана — повторный клик по ней подтверждает перенос.</div>
          <div v-if="props.play.isFreeform" class="mt-1">
            <template v-if="props.play.routeDistance !== null">Маршрут: {{ props.play.routeDistance }}</template>
            <template v-else>Маршрут не найден — перенос в freeform не ограничен</template>
          </div>
          <template #append>
            <v-btn size="small" variant="text" @click="emit('clearMoveTarget')">Сбросить</v-btn>
          </template>
        </v-alert>
      </v-expansion-panel-text>
    </v-expansion-panel>

    <v-expansion-panel value="scene">
      <v-expansion-panel-title>Сцена</v-expansion-panel-title>
      <v-expansion-panel-text>
        <div class="d-flex flex-column ga-2 text-body-2">
          <div class="d-flex justify-space-between ga-2">
            <span>Статус</span><strong class="text-right">{{ props.sceneStatusLabel }}</strong>
          </div>
          <div class="d-flex justify-space-between ga-2">
            <span>Фаза</span><strong class="text-right">{{ props.phaseLabel }}</strong>
          </div>
          <div class="d-flex justify-space-between ga-2">
            <span>Политика</span><strong class="text-right">{{ props.geometry.battlegroundPolicy }}</strong>
          </div>
          <div class="d-flex justify-space-between ga-2">
            <span>Текущая</span><strong class="text-right">{{ props.state.isCurrent ? 'да' : 'нет' }}</strong>
          </div>
          <div class="d-flex justify-space-between ga-2">
            <span>Поле</span><strong class="text-right">{{ props.activeBoardName }}</strong>
          </div>
          <div class="d-flex justify-space-between ga-2">
            <span>Геометрия</span><strong class="text-right">{{ props.state.geometryVersion }}</strong>
          </div>
          <div class="d-flex justify-space-between ga-2">
            <span>Состояние</span><strong class="text-right">{{ props.state.stateVersion }}</strong>
          </div>
        </div>

        <v-divider class="my-3" />

        <GameSceneGridSettings
          :show-grid="props.geometry.showGrid"
          :snap-to-grid="props.geometry.snapToGrid"
          :disabled="!props.play.canEdit || props.play.actionLoading"
          @change="(patch) => emit('updateGridOptions', patch)"
        />

        <v-divider class="my-3" />

        <div class="text-caption text-medium-emphasis mb-2">Временный сценарий для тестов: переходы фаз.</div>
        <div class="d-flex flex-wrap ga-2">
          <v-btn
            v-for="action in props.play.phaseActions"
            :key="action.phase"
            size="small"
            :color="action.color"
            variant="tonal"
            :loading="props.play.actionLoading"
            @click="emit('requestPhase', action.phase)"
          >
            {{ action.label }}
          </v-btn>
          <v-btn
            v-if="props.play.canSetCurrent"
            size="small"
            variant="tonal"
            :loading="props.play.actionLoading"
            @click="emit('makeCurrent')"
          >
            Сделать текущей
          </v-btn>
        </div>
      </v-expansion-panel-text>
    </v-expansion-panel>

    <v-expansion-panel value="participants">
      <v-expansion-panel-title>Участники</v-expansion-panel-title>
      <v-expansion-panel-text>
        <div v-if="!props.play.canManageParticipants" class="text-caption text-medium-emphasis mb-2">
          {{
            props.state.status === 'draft'
              ? 'Добавление и предрасстановка — в редакторе сцены.'
              : 'Состав сцены зафиксирован.'
          }}
        </div>
        <GameSceneParticipantsPanel
          :pieces="props.play.pieces"
          :characters="props.play.characters"
          :game-id="props.gameId"
          :can-manage="props.play.canManageParticipants"
          :can-place="props.play.placementAllowed"
          :placing-piece-id="props.play.placingPieceId"
          :saving="props.play.actionLoading"
          :error="null"
          @add="(entries) => emit('addParticipants', entries)"
          @select="(piece) => emit('selectPiece', piece)"
          @remove="(piece) => emit('removeParticipant', piece)"
          @place="(piece) => emit('startPlacement', piece)"
          @cancel-placement="emit('cancelPlacement')"
        />
      </v-expansion-panel-text>
    </v-expansion-panel>

    <v-expansion-panel v-if="props.play.objectPieces.length > 0" value="objects">
      <v-expansion-panel-title>Объекты</v-expansion-panel-title>
      <v-expansion-panel-text>
        <GameScenePieceList
          :pieces="props.play.objectPieces"
          :can-edit="props.play.canEdit"
          :can-place="props.play.placementAllowed"
          :saving="props.play.actionLoading"
          @visibility="(piece) => emit('toggleVisibility', piece)"
          @remove="(piece) => emit('removePiece', piece)"
          @place="(piece) => emit('startPlacement', piece)"
        />
      </v-expansion-panel-text>
    </v-expansion-panel>
  </v-expansion-panels>

  <v-dialog :model-value="props.warningOpen" max-width="520" @update:model-value="onWarningChange">
    <v-card>
      <v-card-title>Начать расстановку?</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-alert v-if="props.play.phaseWarnings.length > 0" type="warning" variant="tonal" density="compact">
          <div class="font-weight-medium mb-1">Проверьте сцену перед расстановкой:</div>
          <ul class="text-body-2">
            <li v-for="warning in props.play.phaseWarnings" :key="warning">{{ warning }}</li>
          </ul>
        </v-alert>

        <GameSceneParticipantsPanel
          :pieces="props.play.pieces"
          :characters="props.play.characters"
          :game-id="props.gameId"
          :can-manage="props.play.canEdit"
          :can-place="cannotPlace"
          :placing-piece-id="null"
          :saving="props.play.actionLoading"
          :error="props.play.actionError"
          @add="(entries) => emit('addParticipants', entries)"
          @remove="(piece) => emit('removeParticipant', piece)"
          @cancel-placement="emit('cancelPlacement')"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('cancelPhase')">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" @click="emit('confirmPhase')">Продолжить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
