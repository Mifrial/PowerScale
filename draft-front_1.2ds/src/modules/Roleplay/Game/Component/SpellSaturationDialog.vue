<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import SpellSaturationPanel from '@/modules/Roleplay/Game/Component/SpellSaturationPanel.vue';
import SpellBurstTargetPicker from '@/modules/Roleplay/Game/Component/SpellBurstTargetPicker.vue';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GamePhpPendingSpellCast } from '@/modules/Roleplay/Game/Dto/GamePhpPendingSpellCast';
import type { SpellBurstTarget } from '@/modules/Roleplay/Game/Dto/Spell/SpellBurstTarget';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { findRuleByRef } from '@/modules/Roleplay/Game/Utils/combatActions';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { gamePhpBattleContext } from '@/modules/Roleplay/Game/Service/Instance/gamePhpBattleContext';
import { toBurstTargetRequest } from '@/modules/Roleplay/Game/Utils/spellBurstTargets';
import type { ISpatialResolver } from '@/modules/Roleplay/Game/Interface/ISpatialResolver';
import { GAME_SPELL_ERROR_MESSAGES } from '@/modules/Roleplay/Game/Constant/Spell/GAME_SPELL_ERROR_MESSAGES';

const props = defineProps<{
  open: boolean;
  pending: GamePhpPendingSpellCast | null;
  gameId: number;
  rules: Rule[];
  characters: GameCharacterMembership[];
  npcs: GameNpc[];
  initiativeKeys?: string[];
  canResolve: boolean;
  canAbort: boolean;
  /** Дистанция целей взрыва по сцене. */
  spatialResolver?: ISpatialResolver | null;
}>();

const emit = defineEmits<{
  (event: 'update:open', value: boolean): void;
  (event: 'resolved'): void;
  (event: 'aborted'): void;
}>();

const steps = ref(0);
const burstTargets = ref<SpellBurstTarget[]>([]);
const busy = ref(false);
const error = ref<string | null>(null);
const stale = ref(false);

const saturation = computed(() => {
  const value = props.pending?.saturation ?? null;

  return value && (value.maxSteps ?? 0) > 0 ? value : null;
});
const abortAllowed = computed(() => props.canAbort || stale.value);
const sourceName = computed(() => {
  const code = saturation.value?.sourceCode;
  if (!code) return 'Энергонасыщение';

  return findRuleByRef(props.rules, code)?.name ?? code;
});
const title = computed(() => (saturation.value ? sourceName.value : 'Магическое отклонение'));
const burstRadius = computed(() => props.pending?.deviation?.burst?.radius ?? 0);
/** Текущий бой идёт в проверяемой сцене: ручные дистанции взрыва скрыты. */
const spellSceneActive = computed(() => props.spatialResolver?.isSpellSceneActive?.() ?? false);
const casterKey = computed<CombatEntityKey | null>(() => {
  const actor = props.pending?.actor;
  if (!actor) {
    return null;
  }

  return `${actor.type}:${actor.id}` as CombatEntityKey;
});
const casterName = computed(() => {
  const actor = props.pending?.actor;
  if (!actor) {
    return '';
  }

  if (actor.type === 'npc') {
    return props.npcs.find((npc) => npc.id === actor.id)?.name ?? `НПС ${actor.id}`;
  }

  return props.characters.find((entry) => entry.characterId === actor.id)?.characterName ?? `Персонаж ${actor.id}`;
});

/** Дистанция цели взрыва от кастера по сцене. */
function burstDistanceOf(key: CombatEntityKey): { distance: number | null; reason: string | null } | null {
  const caster = casterKey.value;
  if (!caster) return null;
  const resolution = props.spatialResolver?.resolveSpellDistance?.(caster, key) ?? null;
  if (resolution === null) return null;

  return {
    distance: resolution.distance ? Math.round(DimensionalNumber.from(resolution.distance.ipari).toNumber()) : null,
    reason: resolution.reason ? GAME_SPELL_ERROR_MESSAGES[resolution.reason] : null,
  };
}

watch(
  () => [props.open, props.pending?.castId],
  () => {
    steps.value = 0;
    burstTargets.value = [];
    error.value = null;
    stale.value = false;
  },
);

async function apply(stepsToSend: number | null = null): Promise<void> {
  const pending = props.pending;
  const battleId = gamePhpBattleContext.battleId;
  if (!pending || !props.canResolve || busy.value || battleId === null) return;
  const burstProblem = spellSceneActive.value
    ? burstTargets.value.find((target) => burstDistanceOf(target.key)?.reason)
    : undefined;
  if (burstProblem) {
    error.value = burstDistanceOf(burstProblem.key)?.reason ?? 'Дистанция цели взрыва недоступна';

    return;
  }
  const chosen = Math.min(stepsToSend ?? steps.value, saturation.value?.maxSteps ?? 0);
  const burstTargetsToSend = toBurstTargetRequest(burstTargets.value);
  busy.value = true;
  error.value = null;
  try {
    await getGameApi().resolveSpellCast({
      gameId: props.gameId,
      battleId,
      idempotencyKey: `${pending.castId}:resolve`,
      expectedVersion: gamePhpBattleContext.battleVersion,
      castId: pending.castId,
      saturationSteps: Math.max(0, Math.trunc(chosen)),
      ...(pending.deviation?.burst && burstTargetsToSend.length ? { burstTargets: burstTargetsToSend } : {}),
    });
    emit('resolved');
    emit('update:open', false);
  } catch (caught) {
    error.value = caught instanceof Error ? caught.message : 'Не удалось завершить сотворение';
    if ((caught as { code?: unknown } | null)?.code === 'GAME_CONFLICT') {
      stale.value = true;
    }
  } finally {
    busy.value = false;
  }
}

async function abort(): Promise<void> {
  const pending = props.pending;
  const battleId = gamePhpBattleContext.battleId;
  if (!pending || !abortAllowed.value || busy.value || battleId === null) return;
  busy.value = true;
  error.value = null;
  try {
    await getGameApi().abortSpellCast({
      gameId: props.gameId,
      battleId,
      idempotencyKey: `${pending.castId}:abort`,
      expectedVersion: gamePhpBattleContext.battleVersion,
      castId: pending.castId,
    });
    emit('aborted');
    emit('update:open', false);
  } catch (caught) {
    error.value = caught instanceof Error ? caught.message : 'Не удалось прервать сотворение';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog
    :model-value="open"
    :persistent="Boolean(pending) && canResolve"
    max-width="520"
    @update:model-value="emit('update:open', $event)"
  >
    <v-card>
      <v-card-title class="text-body-1">{{ title }}</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">{{ error }}</v-alert>
        <v-alert
          v-if="pending?.deviation"
          :type="pending.deviation.hasEffect ? 'warning' : 'info'"
          variant="tonal"
          density="compact"
          class="mb-3"
        >
          <div>
            2d6: {{ pending.deviation.faceSum }} —
            {{ pending.deviation.hasEffect ? `сила ${pending.deviation.strength}` : 'отклонения нет' }}.
          </div>
          <div v-if="pending.deviation.burst" class="mt-1">
            Взрыв: радиус {{ pending.deviation.burst.radius ?? 0 }} ипари, РУ
            {{ pending.deviation.burst.successRating }}.
          </div>
        </v-alert>
        <SpellBurstTargetPicker
          v-if="pending?.deviation?.burst"
          v-model="burstTargets"
          :characters="characters"
          :npcs="npcs"
          :initiative-keys="initiativeKeys"
          :caster-key="casterKey"
          :caster-name="casterName"
          :radius="burstRadius"
          :distance-of="burstDistanceOf"
          :scene-mode="spellSceneActive"
          class="mb-3"
        />
        <SpellSaturationPanel
          v-if="saturation"
          v-model="steps"
          :rating="saturation.rating ?? 0"
          :max-steps="saturation.maxSteps ?? 0"
          :rating-per-step="saturation.ratingPerStep ?? 0"
          :power-per-step="saturation.powerPerStep ?? 0"
          :source-name="sourceName"
          :busy="busy"
        />
        <div v-else class="text-body-2">Сотворение ждёт завершения.</div>
      </v-card-text>
      <v-card-actions>
        <v-btn v-if="abortAllowed" variant="text" color="error" :disabled="busy" @click="abort">Прервать</v-btn>
        <v-spacer />
        <v-btn v-if="canResolve" variant="text" :disabled="busy" @click="apply(0)">
          {{ saturation ? 'Без насыщения' : 'Завершить' }}
        </v-btn>
        <v-btn v-if="canResolve" color="primary" :loading="busy" @click="apply()">Применить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
