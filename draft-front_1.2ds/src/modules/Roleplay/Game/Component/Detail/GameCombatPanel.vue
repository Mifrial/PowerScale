<script setup lang="ts">
import { provide, ref } from 'vue';
import InitiativeTrack from '@/modules/Roleplay/Game/Component/InitiativeTrack.vue';
import CombatQuickRolls from '@/modules/Roleplay/Game/Component/CombatQuickRolls.vue';
import CombatCardPanel from '@/modules/Roleplay/Game/Component/Detail/CombatCardPanel.vue';
import GameCombatDialogs from '@/modules/Roleplay/Game/Component/Detail/Combat/GameCombatDialogs.vue';
import ConcentrationTokenAskDialog from '@/modules/Roleplay/Game/Component/ConcentrationTokenAskDialog.vue';
import { useConcentrationTokenAsk } from '@/modules/Roleplay/Game/Composables/useConcentrationTokenAsk';
import { CONCENTRATION_TOKEN_ASK_INJECT_KEY } from '@/modules/Roleplay/Game/Constant/CONCENTRATION_TOKEN_ASK_INJECT_KEY';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameActiveTurn } from '@/modules/Roleplay/Game/Dto/GameActiveTurn';
import type { GameCombatPanelModel } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel';
import type { GameCombatPanelActions } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelActions';

const props = defineProps<{
  model: GameCombatPanelModel;
  actions: GameCombatPanelActions;
  topbarTarget: string | null;
  onTurn: (participantId: string | null) => void;
  /** Инициатива сохранена: оболочка запускает сцену. */
  onInitiativeLaunched?: () => void;
  /** Бой завершён: оболочка перечитывает сцену. */
  onBattleEnded?: () => void;
  /** Панель встроена в оболочку: занимает высоту контейнера. */
  embedded?: boolean;
  /** Текущая сцена: бой привязывается к ней при старте. */
  sceneId?: number | null;
}>();

/** Что умеет шкала снаружи: состав боя меняет оболочка одним действием со сценой. */
interface InitiativeTrackHandle {
  openDialog: (keys: CombatEntityKey[]) => void;
  openJoinDialog: (keys: CombatEntityKey[]) => void;
  addBattleParticipants: (keys: CombatEntityKey[]) => Promise<boolean>;
  removeBattleParticipant: (key: CombatEntityKey) => Promise<boolean>;
  isBattleActive: () => boolean;
  activeScaleKeys: () => CombatEntityKey[];
  metricsOf: (key: CombatEntityKey) => { exhaustion: number | null; maim: number | null };
  activeTurn: () => GameActiveTurn | null;
  endBattle: () => Promise<void>;
}

const initiativeTrack = ref<InitiativeTrackHandle | null>(null);

/** Рейл открывает окно броска с составом сцены вместо кнопки внутри шкалы. */
defineExpose({
  openInitiative: (keys: CombatEntityKey[]) => initiativeTrack.value?.openDialog(keys),
  openJoinInitiative: (keys: CombatEntityKey[]) => initiativeTrack.value?.openJoinDialog(keys),
  addToBattle: async (keys: CombatEntityKey[]) => (await initiativeTrack.value?.addBattleParticipants(keys)) ?? false,
  removeFromBattle: async (key: CombatEntityKey) =>
    (await initiativeTrack.value?.removeBattleParticipant(key)) ?? false,
  isBattleActive: () => initiativeTrack.value?.isBattleActive() ?? false,
  activeScaleKeys: () => initiativeTrack.value?.activeScaleKeys() ?? [],
  combatMetrics: (key: CombatEntityKey) => initiativeTrack.value?.metricsOf(key) ?? { exhaustion: null, maim: null },
  activeTurn: () => initiativeTrack.value?.activeTurn() ?? null,
  endBattle: () => initiativeTrack.value?.endBattle() ?? Promise.resolve(),
});

const tokenAsk = useConcentrationTokenAsk();
provide(CONCENTRATION_TOKEN_ASK_INJECT_KEY, (input) => tokenAsk.askTokenSpend(input.maxSpend, input.remaining));

/**
 * Продолжение процесса из плашки.
 *
 * Всплывающее уведомление в чате живёт несколько секунд; здесь кнопка —
 * постоянная точка входа, пока шаг ждёт выбора.
 */
function continueProcess(): void {
  const hint = props.model.processAwaitingHint;
  if (!hint) return;
  props.actions.clearProcessNotice();
  props.actions.onContinueProcess(hint.entityKey);
}
</script>

<template>
  <Teleport v-if="props.topbarTarget" :to="props.topbarTarget" defer>
    <v-btn
      v-if="props.model.showStartGame"
      variant="tonal"
      color="success"
      size="small"
      prepend-icon="mdi-play"
      :loading="props.model.statusUpdating"
      @click="props.actions.startSession()"
    >
      Начать сессию
    </v-btn>
    <v-btn
      v-if="props.model.showStopSession"
      variant="tonal"
      color="warning"
      size="small"
      prepend-icon="mdi-stop"
      :loading="props.model.statusUpdating"
      @click="props.actions.stopSession()"
    >
      Остановить сессию
    </v-btn>
    <v-btn-group v-if="props.model.chatId !== null" class="check-split" variant="tonal" divided rounded="lg">
      <v-btn size="small" prepend-icon="mdi-shield-check-outline" @click="props.actions.openCheckLaunch()">
        Проверка
        <span v-if="props.model.actionableOfferCount > 0" class="check-split__count">
          {{ props.model.actionableOfferCount }}
        </span>
      </v-btn>
      <v-menu location="bottom end">
        <template #activator="{ props: menuProps }">
          <v-btn
            v-bind="menuProps"
            size="small"
            class="check-split__plus"
            aria-label="Другие броски"
            title="Другие броски"
          >
            <v-icon size="18">mdi-chevron-down</v-icon>
          </v-btn>
        </template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-plus" title="Новая проверка" @click="props.actions.openNewCheck()" />
          <v-list-item prepend-icon="mdi-sword-cross" title="Атака" @click="props.actions.openAttackLaunch()" />
          <v-list-item prepend-icon="mdi-auto-fix" title="Заклинание" @click="props.actions.openSpellLaunch()" />
          <v-list-item prepend-icon="mdi-run-fast" title="Действие" @click="props.actions.openActionLaunch()" />
          <v-list-item
            v-if="props.model.hasReaction"
            prepend-icon="mdi-account-multiple-plus"
            :title="props.model.reactionLabel"
            @click="props.actions.openReactionFromMenu()"
          />
        </v-list>
      </v-menu>
    </v-btn-group>
  </Teleport>

  <v-alert
    v-if="props.model.strikeAwaitingHint"
    type="warning"
    variant="tonal"
    density="compact"
    class="game-combat-panel__notice mb-3"
    data-test="strike-awaiting-hint"
  >
    <div class="d-flex flex-wrap align-center ga-2">
      <span class="text-body-2">{{ props.model.strikeAwaitingHint.text }}</span>
      <v-btn size="small" variant="flat" color="warning" @click="props.actions.onAnswerPhpStrike()">
        {{ props.model.strikeAwaitingHint.actionLabel }}
      </v-btn>
    </div>
  </v-alert>
  <v-alert
    v-if="props.model.maneuverHintOptions.length || props.model.processAwaitingHint"
    type="info"
    variant="tonal"
    density="compact"
    class="game-combat-panel__notice mb-3"
    data-test="combat-hint"
  >
    <div v-if="props.model.maneuverHintOptions.length" class="d-flex flex-wrap align-center ga-2">
      <span class="text-body-2 font-weight-medium">Можно совершить один из манёвров:</span>
      <v-btn
        v-for="option in props.model.maneuverHintOptions"
        :key="option.ruleCode"
        size="small"
        variant="tonal"
        @click="
          props.actions.onLaunchStateAction({
            actionCode: option.ruleCode,
            targetKey: option.targetKey,
            stateIndex: -1,
          })
        "
      >
        {{ option.name }}
        <v-tooltip activator="parent" location="bottom">{{ option.label }}</v-tooltip>
      </v-btn>
    </div>
    <div
      v-if="props.model.processAwaitingHint"
      class="d-flex flex-wrap align-center ga-2"
      :class="{ 'mt-2': props.model.maneuverHintOptions.length }"
    >
      <span class="text-body-2">{{ props.model.processAwaitingHint.text }}</span>
      <v-btn size="small" variant="tonal" @click="continueProcess()">
        {{ props.model.processAwaitingHint.actionLabel }}
      </v-btn>
    </div>
  </v-alert>
  <v-alert
    v-if="props.model.pendingSpellCast && (!props.model.spellOpen || props.model.pendingSpellCast.touch)"
    type="info"
    variant="tonal"
    density="compact"
    class="game-combat-panel__notice mb-3"
  >
    <div class="d-flex flex-wrap align-center ga-2">
      <span class="text-body-2">Незавершённое сотворение: {{ props.model.pendingSpellCastName }}</span>
      <v-spacer />
      <v-btn size="small" variant="tonal" @click="props.actions.setSaturationDialogOpen(true)">К насыщению</v-btn>
    </div>
  </v-alert>
  <v-alert
    v-if="props.model.statusError"
    type="error"
    variant="tonal"
    density="compact"
    class="game-combat-panel__notice mb-3"
  >
    {{ props.model.statusError }}
  </v-alert>

  <div class="game-chat-sidebar" :class="{ 'game-chat-sidebar--embedded': props.embedded }">
    <InitiativeTrack
      ref="initiativeTrack"
      :game-id="props.model.gameId"
      :space-id="props.model.spaceId"
      :chat-id="props.model.chatId"
      :can-edit="props.model.canEdit"
      :characters="props.model.eligibleMemberships"
      :npcs="props.model.npcs"
      :runtime-projections="props.model.runtimeByKey"
      :rules="props.model.revisionRules"
      :mechanics="props.model.mechanics"
      :overlay-revision="props.model.overlayRevision"
      :battle-revision="props.model.battleRevision"
      :ensure-session="props.model.ensureSessionForInitiative"
      :ensure-runtime-projections="props.model.ensureRuntimeProjectionsForInitiative"
      :session-running="props.model.sessionRunning"
      :on-launched="props.onInitiativeLaunched"
      :scene-id="props.sceneId"
      class="game-chat-sidebar__initiative"
      @turn="props.onTurn"
      @open-card="props.actions.onOpenCard"
      @overlay-changed="props.actions.onOverlayChanged"
      @strike-refresh="props.actions.onStrikeRefresh"
      @participants="props.actions.onInitiativeParticipants"
      @runtime-projections="props.actions.onInitiativeRuntimeProjections"
      @process-aborted="props.actions.onProcessAborted"
      @battle-ended="props.onBattleEnded"
    />
    <CombatQuickRolls
      :game-id="props.model.gameId"
      :chat-id="props.model.chatId"
      :can-edit="props.model.canEdit"
      :current-user-id="props.model.currentUserId"
      :memberships="props.model.eligibleMemberships"
      :npcs="props.model.npcs"
      :runtime-projections="props.model.runtimeByKey"
      :rules="props.model.revisionRules"
      :mechanics="props.model.mechanics"
      :quick-rolls="props.model.quickRolls"
      :active-entity-key="props.model.activeSpeakerKey"
      :overlay-revision="props.model.overlayRevision"
      class="game-chat-sidebar__quickrolls"
      @toggle-quick-roll="props.actions.toggleQuickRoll"
      @launch-hit="props.actions.onLaunchHit"
    />
  </div>

  <CombatCardPanel
    :open="props.model.cardOpen"
    :entity-key="props.model.cardKey"
    :game-id="props.model.gameId"
    :chat-id="props.model.chatId"
    :memberships="props.model.memberships"
    :npcs="props.model.npcs"
    :rules="props.model.revisionRules"
    :mechanics="props.model.mechanics"
    :can-edit="props.model.canEdit"
    :current-user-id="props.model.currentUserId"
    :quick-rolls="props.model.quickRolls"
    :space-id="props.model.spaceId"
    :rules-revision="props.model.rulesRevision"
    :overlay-revision="props.model.overlayRevision"
    :process-sessions="props.model.processSessionsByEntity"
    :runtime-projection="props.model.cardKey ? (props.model.runtimeByKey[props.model.cardKey] ?? null) : null"
    :live-version="props.model.cardKey ? (props.model.liveSheetByKey[props.model.cardKey] ?? null) : null"
    :battle-marks="props.model.battleMarks"
    :concomitant-riders="props.model.cardKey ? (props.model.concomitantByKey[props.model.cardKey] ?? []) : []"
    @update:open="props.actions.onCloseCard()"
    @toggle-quick-roll="props.actions.toggleQuickRoll"
    @overlay-changed="props.actions.onOverlayChanged"
    @launch-hit="props.actions.onLaunchHit"
    @launch-injury="props.actions.onLaunchInjury"
    @launch-charge-cast="props.actions.onLaunchChargeCast"
    @launch-action="props.actions.onLaunchStateAction"
    @continue-process="props.actions.onContinueProcess"
    @strike-refresh="props.actions.onStrikeRefresh"
    @process-aborted="props.actions.onProcessAborted"
  />

  <GameCombatDialogs :model="props.model" :actions="props.actions" />

  <ConcentrationTokenAskDialog
    :open="tokenAsk.open.value"
    :max-spend="tokenAsk.maxSpend.value"
    :remaining="tokenAsk.remaining.value"
    :amount="tokenAsk.amount.value"
    @update:amount="tokenAsk.amount.value = $event"
    @confirm="tokenAsk.confirm()"
    @skip="tokenAsk.skip()"
  />
</template>

<style scoped>
.game-chat-sidebar {
  flex: 21 1 0;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 12px;
  /* Высота всегда ровно как у блока чата (тот же calc, что у ChatThread). */
  height: calc(100vh - var(--v-layout-top) - 70px);
  min-height: 360px;
}
/*
 * `.session-panel__body` — flex-колонка, а у Vuetify `.v-alert` стоит
 * `flex: 1 1`. Без явного сброса плашка делит свободную высоту с блоками
 * инициативы и быстрых бросков и раздувается на всю панель.
 */
.game-combat-panel__notice {
  flex: 0 0 auto;
}
.game-chat-sidebar__initiative {
  flex: 1 1 55%;
  min-height: 0;
}
.game-chat-sidebar__quickrolls {
  flex: 1 1;
  min-height: 0;
}

.game-chat-sidebar--embedded {
  flex: 1 1 0;
  height: auto;
  min-height: 0;
}
</style>
