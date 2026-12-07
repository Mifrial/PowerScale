<script setup lang="ts">
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import type { DamageTypeSpec } from '@/modules/Roleplay/Rule/Dto/Damage/DamageTypeSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import RuleEditorBase from '@/modules/Roleplay/Rule/Component/Editors/RuleEditorBase.vue';
import { damageTypeSpecService } from '@/modules/Roleplay/Rule/Service/Instance/damageTypeSpecService';
import { ref, watch } from 'vue';
import ClampedNumberField from '@/modules/Core/UI/Component/Input/ClampedNumberField.vue';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

const props = defineProps<{
  name: string;
  code: string;
  codeDisabled?: boolean;
  description: string;
  keywordIds: number[];
  spec: RuleSpec | null;
  keywordOptions: { title: string; value: number }[];
  rules: Rule[];
}>();

const emit = defineEmits<{
  'update:name': [value: string];
  'update:code': [value: string];
  'update:description': [value: string];
  'update:keywordIds': [value: number[]];
  'update:spec': [value: DamageTypeSpec];
}>();

const draft = ref<DamageTypeSpec>(cloneData(damageTypeSpecService.fromRuleSpec(props.spec, props.code)));

watch(draft, (value) => emit('update:spec', cloneData(value)), { deep: true, immediate: true });

function setMaxSuccessRatingEnabled(enabled: boolean): void {
  draft.value.max_success_rating = enabled ? 3 : null;
}
</script>

<template>
  <RuleEditorBase
    :name="name"
    @update:name="(v) => emit('update:name', v)"
    :code="code"
    @update:code="(v) => emit('update:code', v)"
    :code-disabled="codeDisabled"
    :description="description"
    @update:description="(v) => emit('update:description', v)"
    :keyword-ids="keywordIds"
    @update:keyword-ids="(v) => emit('update:keywordIds', v)"
    :keyword-options="keywordOptions"
  >
    <template #spec>
      <div class="text-subtitle-2 mb-2">Склонения в тексте правил</div>
      <v-text-field
        v-model="draft.forms.genitive"
        label="Родительный (сколько урона)"
        hint="«5 рубящего урона», «3 огня»"
        persistent-hint
        :rules="[(v) => !!v?.trim() || 'Обязательное поле']"
        hide-details="auto"
        class="mb-3"
      />
      <v-text-field
        v-model="draft.forms.dative"
        label="Дательный (сопротивление чему)"
        hint="«сопротивления магии», «сопротивление рубящему»"
        persistent-hint
        :rules="[(v) => !!v?.trim() || 'Обязательное поле']"
        hide-details="auto"
        class="mb-3"
      />
      <v-checkbox
        v-model="draft.defense_ignored"
        label="Защита не помогает"
        hint="Линии защиты не добавляются к сопротивлению этому типу урона."
        persistent-hint
        hide-details="auto"
        class="mb-3"
      />
      <v-checkbox
        :model-value="draft.max_success_rating != null"
        @update:model-value="(v) => setMaxSuccessRatingEnabled(!!v)"
        label="Ограничить множитель РУ"
        hint="Повреждения считают min(РУ, потолок), сам РУ попадания не режется."
        persistent-hint
        hide-details="auto"
        class="mb-3"
      />
      <ClampedNumberField
        v-if="draft.max_success_rating != null"
        v-model="draft.max_success_rating"
        label="Потолок множителя РУ"
        :min="1"
        class="mb-3"
      />
      <v-checkbox
        v-model="draft.modifies_spell_difficulty"
        label="Влияет на Сложность сотворения"
        hint="Сопротивление этому типу увеличивает Сложность сотворения волшебства."
        persistent-hint
        hide-details="auto"
        class="mb-3"
      />
      <v-combobox
        v-model="draft.groups"
        label="Группы типов урона"
        hint="Классы для scoped-модификаторов, например poison. Совпадение по любой группе включает модификатор."
        persistent-hint
        multiple
        chips
        clearable
        hide-details="auto"
        class="mb-3"
      />
    </template>
  </RuleEditorBase>
</template>
