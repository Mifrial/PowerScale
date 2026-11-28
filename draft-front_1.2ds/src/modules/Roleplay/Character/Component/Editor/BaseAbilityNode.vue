<script setup lang="ts">
import EditorAbilityRow from '@/modules/Roleplay/Character/Component/Editor/EditorAbilityRow.vue';
import type { EditorAbility } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbility';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const props = defineProps<{
  ability: EditorAbility;
  childrenByParentKey: Map<string, EditorAbility[]>;
  keywords: Keyword[];
  rules?: Rule[];
  lockedRuleCodes?: Set<string>;
  surchargeByRuleCode?: Map<string, number>;
  openSet: Set<string>;
}>();

const emit = defineEmits<{
  'update:open': [ruleCode: string, open: boolean];
  'set-level': [ruleCode: string, level: number];
  'set-parameter': [ruleCode: string, code: string, value: number | { base: number; size: number }];
  'add-instance': [ruleCode: string, domain: string, domainCode: string | null];
  'set-instance-level': [ruleCode: string, domain: string, level: number];
  'set-instance-domain': [ruleCode: string, oldDomain: string, newDomain: string, domainCode: string | null];
  'remove-instance': [ruleCode: string, domain: string, domainCode?: string | null];
  'set-ability-domain': [ruleCode: string, domain: string, domainCode: string | null];
}>();

function childrenOf(ability: EditorAbility): EditorAbility[] {
  return props.childrenByParentKey.get(ability.ruleCode) ?? [];
}
</script>

<template>
  <div class="base-ability-node">
    <EditorAbilityRow
      :ability="ability"
      :keywords="keywords"
      :rules="rules"
      :locked-rule-codes="lockedRuleCodes"
      zone-code="os"
      zone-label="ОС"
      :surcharge-amount="surchargeByRuleCode?.get(ability.ruleCode)"
      :open="openSet.has(ability.ruleCode)"
      @update:open="(open) => emit('update:open', ability.ruleCode, open)"
      @set-parameter="(ruleCode, code, value) => emit('set-parameter', ruleCode, code, value)"
      @set-level="(ruleCode, level) => emit('set-level', ruleCode, level)"
      @add-instance="(ruleCode, domain, code) => emit('add-instance', ruleCode, domain, code)"
      @set-instance-level="(ruleCode, domain, level) => emit('set-instance-level', ruleCode, domain, level)"
      @set-instance-domain="
        (ruleCode, oldDomain, newDomain, code) => emit('set-instance-domain', ruleCode, oldDomain, newDomain, code)
      "
      @remove-instance="(ruleCode, domain, code) => emit('remove-instance', ruleCode, domain, code)"
      @set-ability-domain="(ruleCode, domain, code) => emit('set-ability-domain', ruleCode, domain, code)"
    >
      <template v-if="childrenOf(ability).length" #nested>
        <div class="base-ability-node__nested">
          <BaseAbilityNode
            v-for="child in childrenOf(ability)"
            :key="child.ruleCode"
            :ability="child"
            :children-by-parent-key="childrenByParentKey"
            :keywords="keywords"
            :rules="rules"
            :locked-rule-codes="lockedRuleCodes"
            :surcharge-by-rule-code="surchargeByRuleCode"
            :open-set="openSet"
            @update:open="(ruleCode, open) => emit('update:open', ruleCode, open)"
            @set-parameter="(ruleCode, code, value) => emit('set-parameter', ruleCode, code, value)"
            @set-level="(ruleCode, level) => emit('set-level', ruleCode, level)"
            @add-instance="(ruleCode, domain, code) => emit('add-instance', ruleCode, domain, code)"
            @set-instance-level="(ruleCode, domain, level) => emit('set-instance-level', ruleCode, domain, level)"
            @set-instance-domain="
              (ruleCode, oldDomain, newDomain, code) =>
                emit('set-instance-domain', ruleCode, oldDomain, newDomain, code)
            "
            @remove-instance="(ruleCode, domain, code) => emit('remove-instance', ruleCode, domain, code)"
            @set-ability-domain="(ruleCode, domain, code) => emit('set-ability-domain', ruleCode, domain, code)"
          />
        </div>
      </template>
    </EditorAbilityRow>
  </div>
</template>

<style scoped>
.base-ability-node__nested {
  margin-top: 12px;
}

.base-ability-node__nested > .base-ability-node:first-child > :deep(.ability-row) {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
</style>
