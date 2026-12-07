<script setup lang="ts">
import CheckLaunchDialog from '@/modules/Roleplay/Game/Component/CheckLaunchDialog.vue';
import ActionLaunchDialog from '@/modules/Roleplay/Game/Component/ActionLaunchDialog.vue';
import AttackLaunchDialog from '@/modules/Roleplay/Game/Component/AttackLaunchDialog.vue';
import HitLaunchDialog from '@/modules/Roleplay/Game/Component/HitLaunchDialog.vue';
import InjuryLaunchDialog from '@/modules/Roleplay/Game/Component/InjuryLaunchDialog.vue';
import ReactionLaunchDialog from '@/modules/Roleplay/Game/Component/ReactionLaunchDialog.vue';
import SpellCastDialog from '@/modules/Roleplay/Game/Component/SpellCastDialog.vue';
import SpellSaturationDialog from '@/modules/Roleplay/Game/Component/SpellSaturationDialog.vue';
import GameCombatStrikeWindows from '@/modules/Roleplay/Game/Component/Detail/Combat/GameCombatStrikeWindows.vue';
import type { GameCombatPanelModel } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel';
import type { GameCombatPanelActions } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelActions';

const props = defineProps<{
  model: GameCombatPanelModel;
  actions: GameCombatPanelActions;
}>();
</script>

<template>
  <CheckLaunchDialog
    :open="props.model.checkOpen"
    :game-id="props.model.gameId"
    :space-id="props.model.spaceId"
    :chat-id="props.model.chatId"
    :characters="props.model.eligibleMemberships"
    :npcs="props.model.npcs"
    :rules="props.model.revisionRules"
    :mechanics="props.model.mechanics"
    :can-edit="props.model.canEdit"
    :current-user-id="props.model.currentUserId"
    :active-speaker-key="props.model.activeSpeakerKey"
    :initiative-keys="props.model.initiativeKeys"
    :resume-offer="props.model.resumeOffer"
    :default-initiator-key="props.model.checkInitiatorKey"
    :default-opponent-key="props.model.checkOpponentKey"
    :runtime-projections="props.model.runtimeByKey"
    :ensure-runtime-projection="props.model.ensureRuntimeProjection"
    @update:open="props.actions.onCheckClosed"
    @offer-bound="props.actions.onCheckOfferBound"
    @settled="props.actions.refreshPendingOffers"
  />

  <ActionLaunchDialog
    :open="props.model.actionOpen"
    :game-id="props.model.gameId"
    :chat-id="props.model.chatId"
    :characters="props.model.eligibleMemberships"
    :npcs="props.model.npcs"
    :rules="props.model.revisionRules"
    :mechanics="props.model.mechanics"
    :can-edit="props.model.canEdit"
    :current-user-id="props.model.currentUserId"
    :active-speaker-key="props.model.activeSpeakerKey"
    :launch-hint="props.model.actionLaunchHint"
    :runtime-projections="props.model.runtimeByKey"
    :movement-from-map="props.model.movementFromMap"
    @launch-process-step="props.actions.onLaunchProcessStep"
    @update:open="props.actions.onActionClosed"
    @settled="props.actions.onOverlayChanged"
    @overlay-changed="props.actions.onOverlayChanged"
    @process-aborted="props.actions.onProcessAborted"
  />

  <AttackLaunchDialog
    :open="props.model.attackOpen"
    :game-id="props.model.gameId"
    :chat-id="props.model.chatId"
    :characters="props.model.eligibleMemberships"
    :npcs="props.model.npcs"
    :rules="props.model.revisionRules"
    :mechanics="props.model.mechanics"
    :active-speaker-key="props.model.activeSpeakerKey"
    :actor-key="props.model.attackActorKey"
    :initiative-keys="props.model.initiativeKeys"
    :runtime-projections="props.model.runtimeByKey"
    :battle-marks="props.model.battleMarks"
    @update:open="props.actions.onAttackClosed"
    @launch-attack="props.actions.onLaunchAttack"
    @overlay-changed="props.actions.onOverlayChanged"
    @process-aborted="props.actions.onProcessAborted"
  />

  <HitLaunchDialog
    :open="props.model.hitOpen"
    :game-id="props.model.gameId"
    :chat-id="props.model.chatId"
    :characters="props.model.eligibleMemberships"
    :strike-memberships="props.model.memberships"
    :npcs="props.model.npcs"
    :rules="props.model.revisionRules"
    :mechanics="props.model.mechanics"
    :can-edit="props.model.canEdit"
    :can-write-strike="props.model.canWriteStrike"
    :has-reaction="props.model.hasReaction"
    :reaction-action-label="props.model.reactionLabel"
    :current-user-id="props.model.currentUserId"
    :user-names="props.model.userNames"
    :active-speaker-key="props.model.activeSpeakerKey"
    :attacker-key="props.model.hitAttackerKey"
    :attack="props.model.hitAttack"
    :attack-action="props.model.attackAction"
    :resume-offer="props.model.hitResumeOffer"
    :resume-php-strike="props.model.hitResumePhpStrike"
    :open-wide-strike="props.model.openWideStrike"
    :php-open-strike="props.model.phpOpenStrike"
    :php-defender-key="props.model.hitPhpDefenderKey"
    :php-spell-cast="props.model.hitPhpSpellCast"
    :process-context="props.model.processActionContext"
    :initiative-keys="props.model.initiativeKeys"
    :runtime-projections="props.model.runtimeByKey"
    :spatial-resolver="props.model.spatialResolver"
    @update:open="props.actions.onHitClosed"
    @settled="props.actions.onHitSettled"
    @overlay-changed="props.actions.onOverlayChanged"
    @strike-refresh="props.actions.onStrikeRefresh"
    @php-answer-strike="props.actions.onAnswerPhpStrike"
    @reaction="props.actions.openReactionFromMenu"
  />

  <ReactionLaunchDialog
    :open="props.model.reactionOpen"
    :offers="props.model.reactionOptions"
    :busy="props.model.reactionBusy"
    :error="props.model.reactionError"
    @update:open="props.actions.onReactionClosed"
    @refuse="props.actions.onReactionRefused"
    @submit="props.actions.onReactionSubmit"
  />

  <GameCombatStrikeWindows :model="props.model" :actions="props.actions" />

  <InjuryLaunchDialog
    :open="props.model.injuryOpen"
    :game-id="props.model.gameId"
    :chat-id="props.model.chatId"
    :characters="props.model.eligibleMemberships"
    :npcs="props.model.npcs"
    :rules="props.model.revisionRules"
    :mechanics="props.model.mechanics"
    :target-key="props.model.cardKey"
    @update:open="props.actions.setInjuryOpen"
    @overlay-changed="props.actions.onOverlayChanged"
  />

  <SpellCastDialog
    :open="props.model.spellOpen"
    :caster-key="props.model.spellCasterKey"
    :launch-context="props.model.spellLaunchContext"
    :target-kind="props.model.spellTargetKind"
    :active-speaker-key="props.model.activeSpeakerKey"
    :game-id="props.model.gameId"
    :chat-id="props.model.chatId"
    :characters="props.model.eligibleMemberships"
    :npcs="props.model.npcs"
    :rules="props.model.revisionRules"
    :mechanics="props.model.mechanics"
    :can-edit="props.model.canEdit"
    :current-user-id="props.model.currentUserId"
    :initiative-keys="props.model.initiativeKeys"
    :runtime-projections="props.model.runtimeByKey"
    :ensure-runtime-projection="props.model.ensureRuntimeProjection"
    :spatial-resolver="props.model.spatialResolver"
    @update:open="props.actions.setSpellOpen"
    @overlay-changed="props.actions.onOverlayChanged"
    @settled="props.actions.onSpellSettled"
    @touch-cast="props.actions.onLaunchTouchCast"
  />

  <SpellSaturationDialog
    :open="props.model.saturationDialogOpen"
    :pending="props.model.pendingSpellCast"
    :game-id="props.model.gameId"
    :rules="props.model.revisionRules"
    :characters="props.model.eligibleMemberships"
    :npcs="props.model.npcs"
    :initiative-keys="props.model.initiativeKeys"
    :spatial-resolver="props.model.spatialResolver"
    :can-resolve="props.model.canResolvePendingSpell"
    :can-abort="props.model.canEdit"
    @update:open="props.actions.setSaturationDialogOpen"
    @resolved="props.actions.refreshAfterSpellCast"
    @aborted="props.actions.refreshAfterSpellCast"
  />
</template>
