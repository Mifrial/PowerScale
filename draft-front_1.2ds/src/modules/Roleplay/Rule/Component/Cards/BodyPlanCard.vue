<script setup lang="ts">
import { computed } from 'vue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { BodyPlanSpec } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';

const props = defineProps<{
  rule: Rule;
  rules: Rule[];
}>();

const spec = computed<BodyPlanSpec | null>(() =>
  props.rule.type === 'body_plan' ? ((props.rule.spec as BodyPlanSpec | undefined) ?? null) : null,
);

const rulesByCode = computed(() => new Map(props.rules.map((rule) => [rule.code, rule])));

function itemName(code: string): string {
  return rulesByCode.value.get(code)?.name ?? code;
}
</script>

<template>
  <v-card v-if="spec" variant="tonal" class="mb-3">
    <v-card-text>
      <div class="text-subtitle-2 mb-1">Части тела</div>
      <div class="text-body-2 text-medium-emphasis mb-2">
        Шаблон выдаёт врождённые части тела. Вид или раса может наследовать его, заменить или отключить.
      </div>
      <div v-for="item in spec.items" :key="item.item_code" class="text-body-2">
        {{ itemName(item.item_code) }} × {{ item.quantity }}
      </div>
    </v-card-text>
  </v-card>
</template>
