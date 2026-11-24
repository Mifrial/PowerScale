<script setup lang="ts">
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { checkResolutionService } from '@/modules/Roleplay/Rule/Service/Instance/checkResolutionService';
import { checkLaunchService } from '@/modules/Roleplay/Rule/Service/Instance/checkLaunchService';
import { checkSpecService } from '@/modules/Roleplay/Rule/Service/Instance/checkSpecService';
import { computed } from 'vue';

const props = defineProps<{
  rule: Rule;
  rules: Rule[];
}>();

const spec = computed(() => checkResolutionService.asCheckSpec(props.rule));
const parent = computed(() => {
  const code = spec.value?.parent_check_code;
  if (!code) return undefined;

  return props.rules.find((candidate) => candidate.code === code);
});
const characteristic = computed(() => {
  const code = spec.value?.characteristic_code;
  if (!code) return undefined;

  return props.rules.find((candidate) => candidate.code === code);
});

const attachedRules = computed(() => {
  const codes = spec.value?.attached_rule_codes ?? [];

  return codes
    .map((code) => props.rules.find((candidate) => candidate.code === code))
    .filter((rule): rule is Rule => rule !== undefined);
});

const failureRules = computed(() => {
  const codes = spec.value?.failure_rule_codes ?? [];

  return codes
    .map((code) => props.rules.find((candidate) => candidate.code === code))
    .filter((rule): rule is Rule => rule !== undefined);
});

const versusLabel = computed(() => checkLaunchService.checkVersusLabel(props.rule, props.rules));
const outcomeRows = computed(() => checkSpecService.outcomeRows(spec.value?.outcomes, props.rules));

function difficultyLabel(): string {
  const current = spec.value;
  if (!current) return '—';
  const input = current.difficulty_input;
  if (input.kind === 'ask') return 'задаёт мастер (быстро — против 0)';
  if (input.kind === 'none') return 'нет своей (чужие итоги / порядок)';
  const state = props.rules.find((candidate) => candidate.code === input.state_code);

  return `из состояния «${state?.name ?? input.state_code}»`;
}

function modesLabel(): string {
  const current = spec.value;
  if (!current) return '—';
  if (current.allowed_modes === 'solo') return 'только одиночная';
  if (current.allowed_modes === 'joint') return 'только совместная';

  return 'одиночная и совместная';
}
</script>

<template>
  <v-card v-if="spec" variant="tonal" class="mb-4">
    <v-card-text>
      <div class="text-body-2">
        Системное имя: <strong>{{ rule.code }}</strong>
      </div>
      <div v-if="parent" class="text-body-2 mt-1">
        Наследует: <strong>{{ parent.name }}</strong> ({{ parent.code }})
      </div>
      <div v-if="characteristic && !spec.roll_pool" class="text-body-2 mt-1">
        Пул: <strong>{{ characteristic.name }}</strong>
      </div>
      <div v-if="versusLabel" class="text-body-2 mt-1">{{ versusLabel }}</div>
      <div class="text-body-2 mt-1">Сложность: {{ difficultyLabel() }}</div>
      <div class="text-body-2 mt-1">Режимы: {{ modesLabel() }}</div>
      <div class="text-body-2 mt-2">Исходы по рейтингу:</div>
      <div class="text-body-2 ml-4">0 и выше — чисто</div>
      <div v-for="(row, index) in outcomeRows" :key="index" class="text-body-2 ml-4">
        {{ row.condition }} — {{ row.stateName }}
      </div>
      <div v-if="spec.dialog_launch === false" class="text-body-2 mt-1">Не запускается из диалога</div>
      <div v-if="spec.ordinary_root === true" class="text-body-2 mt-1">Корень обычных проверок</div>
      <div v-if="spec.concentration_token === true" class="text-body-2 mt-1">Жетон концентрации</div>
      <div v-if="spec.willpower === true" class="text-body-2 mt-1">Проверка воли</div>
      <div v-if="spec.unstable_check === true" class="text-body-2 mt-1">Проверка ловкости при неустойчивости</div>
      <div v-if="spec.hit_check === true" class="text-body-2 mt-1">Проверка удара</div>
      <div v-if="spec.initiative === true" class="text-body-2 mt-1">Это инициатива</div>
      <div v-if="spec.default_efficiency != null" class="text-body-2 mt-1">
        Эффективность по умолчанию: <strong>{{ spec.default_efficiency }}</strong>
      </div>
      <div v-if="attachedRules.length" class="text-body-2 mt-1">
        Правила броска:
        <strong>{{ attachedRules.map((item) => item.name).join(', ') }}</strong>
      </div>
      <div v-else-if="spec.attached_rule_codes" class="text-body-2 mt-1">Правила броска: нет (не наследует)</div>
      <div v-if="failureRules.length" class="text-body-2 mt-1">
        При провале: <strong>{{ failureRules.map((item) => item.name).join(', ') }}</strong>
      </div>
      <div v-if="spec.roll_pool" class="text-body-2 mt-1">
        Пул карточки:
        <strong>{{ spec.roll_pool.dice_count }}к{{ spec.roll_pool.die_faces ?? '—' }}</strong>
        <span v-if="spec.roll_pool.size"> · размер {{ spec.roll_pool.size }}</span>
      </div>
      <div v-else-if="spec.characteristic_code" class="text-body-2 mt-1">
        Пул: из характеристики «{{ characteristic?.name ?? spec.characteristic_code }}».
      </div>
      <div v-if="spec.allow_characteristic_override" class="text-body-2 mt-1">
        На запуске можно подменить характеристику.
      </div>
    </v-card-text>
  </v-card>
</template>
