<script setup lang="ts">
import { computed } from 'vue';
import ExpandableItem from '@/modules/Core/UI/Component/ExpandableItem.vue';
import LightChip from '@/modules/Core/UI/Component/light/LightChip.vue';
import LightButton from '@/modules/Core/UI/Component/light/LightButton.vue';
import { useRuleDetailSlider } from '@/modules/Roleplay/Character/Composables/useRuleDetailSlider';
import { itemWeaponProfilesService } from '@/modules/Roleplay/Character/Service/Instance/itemWeaponProfilesService';
import { characterHandsService } from '@/modules/Roleplay/Character/Service/Instance/characterHandsService';
import { itemMasteryService } from '@/modules/Roleplay/Character/Service/Instance/itemMasteryService';
import { splitParagraphs } from '@/modules/Core/UI/Utils/textParagraphs';
import type { WeaponProfileView } from '@/modules/Roleplay/Character/Dto/WeaponProfileView';
import type { ItemMasteryView } from '@/modules/Roleplay/Character/Dto/ItemMasteryView';
import type { InventoryModifierOption } from '@/modules/Roleplay/Character/Dto/Editor/InventoryModifierOption';
import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { ItemModifierSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import { itemModifierService } from '@/modules/Roleplay/Rule/init';
import type { InventoryCatalogItem } from '@/modules/Roleplay/Character/Dto/Editor/InventoryCatalogItem';
import type { InventoryRowMode } from '@/modules/Roleplay/Character/Enum/InventoryRowMode';
import type { ItemStorageValue } from '@/modules/Roleplay/Character/Dto/ItemStorageValue';
import ItemStorageEditor from '@/modules/Roleplay/Character/Component/Editor/ItemStorageEditor.vue';
import type { RecordedSpellEntry } from '@/modules/Roleplay/Character/Service/ItemStorageService';

const props = defineProps<{
  item: InventoryCatalogItem;
  /** Правила ревизии (для имён/семей в профилях и блоке владения). */
  rules: Rule[];
  /** Словарь признаков: ограничение записей кристалла. */
  keywords?: Keyword[];
  /** Значения характеристик по коду — для оценки профилей оружия. */
  characteristicValues: Map<string, DimensionalNumberValue>;
  /** Шаг перемещения расы — для перевода дистанции в шагах в ипари. */
  movementStep?: DimensionalNumberValue;
  /** Способности черновика — для уровня владения семьи. */
  abilities: CharacterAbility[];
  /** Количество в инвентаре (для степпера и кнопки экипировки). */
  ownedQty: number;
  /** Количество на базовой линии (ниже — отмена недоступна, R2). */
  baselineQty: number;
  /** Экипирован ли этот экземпляр (owned) или любой экземпляр (shop). */
  equipped: boolean;
  /** Раскрыта ли панель (управляемое состояние — переживает ремаунты виртуализации). */
  open: boolean;
  /** Применимые модификаторы (уже отфильтрованы по признакам предмета). */
  modifiers: InventoryModifierOption[];
  selectedModifierRuleIds: string[];
  /** Врождённые модификаторы от грантов способностей и расы: только показ. */
  grantedModifierRuleIds?: string[];
  displayCost: number;
  /** Коды признаков предмета (для applyStack: цена качества, keyword-ops). */
  keywordCodes: string[];
  /** shop — каталог; owned — экземпляр снаряжения. */
  mode: InventoryRowMode;
  occupyHands?: number;
  availableHands?: number;
  canAdjustHands?: boolean;
  /** Кнопки покупки/отмены. На карточке персонажа — выкл. */
  showPurchase?: boolean;
  /** Кнопка «Экип.» (владелец на карточке / редактор). */
  allowEquip?: boolean;
  /** Прокачка владения и выбор модов. На карточке в этом заходе — выкл. */
  allowAbilityEdit?: boolean;
  /** Рантайм предмета-хранилища: мана и Объём. */
  storage?: ItemStorageValue;
  /** Предельная мощь экземпляра-хранилища: запас маны под полный каст. */
  maxPower?: DimensionalNumberValue;
  /** `payload` экземпляра: Объём и записи заклинаний. */
  payload?: Record<string, unknown>;
}>();

const emit = defineEmits<{
  'update:open': [open: boolean];
  buy: [ruleCode: string];
  cancel: [ruleCode: string, quantity: number];
  'cancel-instance': [];
  'toggle-equipped': [];
  'set-occupy-hands': [occupyHands: number];
  train: [mastery: ItemMasteryView, level: number];
  'open-skills': [familyCode: string, keywordCode: string | null];
  'open-modifiers': [];
  'set-payload': [key: string, value: unknown];
}>();

const selectedEffects = computed(() =>
  props.modifiers.filter((modifier) => props.selectedModifierRuleIds.includes(modifier.ruleCode)),
);

/** Врождённые модификаторы: показываем отдельно, ручной выбор их не снимает. */
const grantedEffects = computed(() =>
  (props.grantedModifierRuleIds ?? []).flatMap((ruleCode) => {
    const rule = props.rules.find((entry) => entry.code === ruleCode);
    if (!rule) return [];
    const spec = rule.spec as ItemModifierSpec | undefined;

    return [
      {
        ruleCode,
        name: rule.name,
        category: spec?.type_code ? (props.rules.find((entry) => entry.code === spec.type_code)?.name ?? '') : '',
        effects: (spec?.effects ?? []).map((effect) =>
          effect.label ? `${effect.label}: ${effect.text}` : effect.text,
        ),
      },
    ];
  }),
);

const effectiveSpec = computed<ItemSpec | undefined>(() => {
  const spec = props.item.spec;
  if (!spec) return undefined;
  const codes = [...new Set([...(props.grantedModifierRuleIds ?? []), ...props.selectedModifierRuleIds])];
  const modifiers = codes
    .map((id) => props.rules.find((rule) => rule.code === id))
    .filter((rule): rule is Rule => rule !== undefined);

  return itemModifierService.applyStack(spec, modifiers, props.keywordCodes).spec;
});

const { openRule } = useRuleDetailSlider();

const showPurchase = computed(() => props.showPurchase !== false && !props.item.spec?.innate);
const allowEquip = computed(() => props.allowEquip !== false);
const allowAbilityEdit = computed(() => props.allowAbilityEdit !== false);
const isProjectile = computed(
  () =>
    Boolean(effectiveSpec.value?.projectile) ||
    props.keywordCodes.some(
      (code) => code === 'projectile' || code === 'arrow' || code === 'bolt' || code === 'bullet',
    ),
);
const canEquip = computed(
  () =>
    allowEquip.value &&
    !props.item.spec?.innate &&
    (isProjectile.value || Boolean(props.item.spec?.weapon || props.item.spec?.armor || props.item.spec?.shield)),
);

const canCancel = computed(() => showPurchase.value && props.ownedQty > props.baselineQty);

/** Параметры оружия/щита/доспеха (вес, мин. сила, прочность, блок, защита…) — над профилями. */
const params = computed(() =>
  itemWeaponProfilesService.itemParamsView(effectiveSpec.value, props.characteristicValues, props.rules),
);

/** Блок хранилища магии: Объём и записи заклинаний. */
const storageSpec = computed(() => effectiveSpec.value?.storage ?? null);

/** Состав записей пишется в `payload` ключом из спеки предмета. */
function setRecorded(recorded: RecordedSpellEntry[]): void {
  const key = storageSpec.value?.recorded_parameter;
  if (!key) return;

  emit('set-payload', key, recorded);
}

/** Записи заклинаний у предмета без блока `storage` — например, доспех-артефакт. */
const recordedSpellRows = computed(() => {
  const raw = props.payload?.recorded_spells;
  if (!Array.isArray(raw)) return [];

  return raw.flatMap((entry) => {
    if (!entry || typeof entry !== 'object') return [];
    const code = (entry as { ruleCode?: unknown }).ruleCode;
    if (typeof code !== 'string' || code === '') return [];
    const rule = props.rules.find((row) => row.code === code);
    const rawUpgrades = (entry as { upgrades?: unknown }).upgrades;
    const upgrades = Array.isArray(rawUpgrades)
      ? rawUpgrades
          .filter((upgrade): upgrade is string => typeof upgrade === 'string')
          .map((upgrade) => props.rules.find((row) => row.code === upgrade)?.name ?? upgrade)
      : [];

    return [{ code, name: rule?.name ?? code, upgrades }];
  });
});

const occupySpec = computed(() => characterHandsService.occupyHandsSpec(effectiveSpec.value));
const currentOccupyHands = computed(() => props.occupyHands ?? occupySpec.value?.min ?? 0);
const showHandsStepper = computed(
  () => Boolean(props.canAdjustHands) && occupySpec.value !== null && occupySpec.value.max > occupySpec.value.min,
);

/** Имя правила по коду — для человекочитаемых формул профилей. */
function resolveRuleName(code: string): string | null {
  return props.rules.find((rule) => rule.code === code)?.name ?? null;
}

/**
 * Контекст оценки профилей: только характеристики (профили оружия используют actionCharacteristic/
 * fixed/dimensional, abilityLevels им не нужен).
 */
const profileContext = computed<FormulaContext>(() => ({
  characteristicValues: props.characteristicValues,
  abilityLevels: new Map(),
}));

/** Профили атак оружия (значения от текущих характеристик); считаются лениво — только у видимых строк. */
const profiles = computed<WeaponProfileView[]>(() =>
  itemWeaponProfilesService.weaponProfileViews(
    effectiveSpec.value,
    profileContext.value,
    resolveRuleName,
    props.movementStep,
  ),
);

/** Блок «Владение оружием» (семья + лестница + уровень); null — у предмета нет семьи. */
const mastery = computed<ItemMasteryView | null>(() =>
  itemMasteryService.itemMasteryView(props.item.spec, props.abilities, props.rules),
);

/** Извлечь ключевое слово оружия из тэгов предмета. */
const weaponKeywordCode = computed<string | null>(() => {
  //Fallback: по familyName вычисляем тэг оружия.
  if (!mastery.value) return null;
  const famName = mastery.value.familyName.toLowerCase();
  if (famName.includes('кинж') || famName.includes('нож')) return 'dagger';
  if (famName.includes('меч') && !famName.includes('длинн')) return 'sword';
  if (famName.includes('сабл')) return 'saber';
  if (famName.includes('посох')) return 'staff';
  if (famName.includes('топор')) return 'simple-axe';
  if (famName.includes('копь')) return 'spear';
  if (famName.includes('молот')) return 'war-hammer';
  if (famName.includes('палиц') || famName.includes('булав')) return 'club';
  if (famName.includes('кнут')) return 'whip';
  if (famName.includes('секир') || famName.includes('алебар')) return 'poleaxe';
  if (famName.includes('меч') && famName.includes('длинн')) return 'longsword';
  if (famName.includes('фламберг')) return 'flamberge';
  if (famName.includes('гибки') && famName.includes('клинок')) return 'flexible-blade';
  if (famName.includes('пата')) return 'pata';
  if (famName.includes('рог')) return 'horns';
  if (famName.includes('уруми')) return 'urumi';
  if (famName.includes('текко')) return 'tekko-kagi';
  if (famName.includes('когот')) return 'claws';
  if (famName.includes('щит')) return 'small-shield';

  return null;
});

/** Разделитель перед описанием: есть инфо-блоки выше (параметры/защита/профили) и нет владения
 *  (у блока владения уже есть нижняя черта). */
const descriptionDivided = computed(() => !mastery.value && (params.value !== null || profiles.value.length > 0));

/** Абзацы описания (каждый перевод строки — заметный абзац); пустое описание → «—». */
const descriptionParagraphs = computed(() => {
  const paragraphs = splitParagraphs(props.item.description);

  return paragraphs.length > 0 ? paragraphs : ['—'];
});

// Управляемое раскрытие строки: геттер от пропа, сеттер — в эмит (переживает ремаунты виртуализации).
const open = computed({
  get: () => props.open,
  set: (value: boolean) => emit('update:open', value),
});
</script>

<template>
  <ExpandableItem v-model="open" class="item-row" :class="{ 'item-row--owned': mode === 'owned' || ownedQty > 0 }">
    <template #title>
      <div class="d-flex align-center ga-2 w-100">
        <LightButton
          v-if="item.ruleCode"
          class="item-row__slider-btn"
          title="Открыть правило"
          aria-label="Открыть правило"
          @click.stop="openRule(item.ruleCode)"
        >
          <i class="mdi mdi-open-in-new" aria-hidden="true" />
        </LightButton>
        <span class="font-weight-medium text-truncate">{{ item.name }}</span>
        <LightChip>{{ item.subtitle }}</LightChip>
        <LightChip v-if="item.section" variant="outlined">{{ item.section }}</LightChip>
        <LightChip v-if="item.spec?.innate" color="secondary">врождённое</LightChip>
        <LightChip v-if="mode === 'owned' && ownedQty > 1" variant="outlined">{{ ownedQty }} шт.</LightChip>
        <LightChip v-if="storage" variant="outlined">мана {{ storage.mana }} / {{ storage.manaMax }}</LightChip>
        <LightChip v-if="storage" variant="outlined">объём {{ storage.occupied }} / {{ storage.volume }}</LightChip>
        <LightChip v-if="equipped && mode === 'owned'" color="primary">
          экипировано{{ ownedQty > 1 ? `: ${ownedQty}` : '' }}
        </LightChip>

        <div class="item-row__spacer" />

        <LightChip v-for="name in selectedEffects.map((modifier) => modifier.name)" :key="name" variant="outlined">
          {{ name }}
        </LightChip>
        <LightChip v-if="!item.spec?.innate" variant="outlined">{{ displayCost }} гм</LightChip>
        <div class="d-flex align-center ga-1">
          <LightButton
            v-if="showPurchase"
            :disabled="!canCancel"
            title="Отменить покупку"
            aria-label="Отменить покупку"
            @click.stop="mode === 'owned' ? emit('cancel-instance') : emit('cancel', item.ruleCode, 1)"
          >
            <i class="mdi mdi-minus" aria-hidden="true" />
          </LightButton>
          <span v-if="showPurchase && mode === 'shop'" class="text-caption text-medium-emphasis">{{ ownedQty }}</span>
          <LightButton
            v-if="showPurchase && mode === 'shop'"
            title="Купить"
            aria-label="Купить"
            @click.stop="emit('buy', item.ruleCode)"
          >
            <i class="mdi mdi-plus" aria-hidden="true" />
          </LightButton>
          <LightButton
            v-if="canEquip && mode === 'owned'"
            :active="equipped"
            :title="equipped ? 'Снять экипировку' : 'Экипировать'"
            @click.stop="emit('toggle-equipped')"
          >
            <i class="mdi mdi-shield-outline" aria-hidden="true" /> Экип.
          </LightButton>
        </div>
      </div>
    </template>

    <div class="item-row__body">
      <div v-if="params" class="item-row__params">
        <div v-if="params.weightLabel" class="param-cell">
          <span class="param-cell__label">Вес:</span> {{ params.weightLabel }}
        </div>
        <div v-if="params.durabilityLabel" class="param-cell">
          <span class="param-cell__label">Прочность:</span> {{ params.durabilityLabel }}
        </div>
        <div v-if="params.minStrengthLabel" class="param-cell">
          <span class="param-cell__label">Минимальная сила:</span> {{ params.minStrengthLabel }}
        </div>
        <div v-if="params.occupyHandsLabel" class="param-cell">
          <span class="param-cell__label">Руки:</span> {{ params.occupyHandsLabel }}
        </div>
        <div v-if="showHandsStepper && occupySpec" class="param-cell param-cell--hands">
          <span class="param-cell__label">Занято рук:</span>
          <LightButton
            class="param-cell__step"
            title="Меньше рук"
            aria-label="Меньше рук"
            :disabled="currentOccupyHands <= occupySpec.min"
            @click.stop="emit('set-occupy-hands', currentOccupyHands - 1)"
          >
            <i class="mdi mdi-minus" aria-hidden="true" />
          </LightButton>
          <span>{{ currentOccupyHands }}</span>
          <LightButton
            class="param-cell__step"
            title="Больше рук"
            aria-label="Больше рук"
            :disabled="
              currentOccupyHands >= occupySpec.max || currentOccupyHands >= (props.availableHands ?? occupySpec.max)
            "
            @click.stop="emit('set-occupy-hands', currentOccupyHands + 1)"
          >
            <i class="mdi mdi-plus" aria-hidden="true" />
          </LightButton>
        </div>
        <div v-if="params.characteristicLimitsLabel" class="param-cell">{{ params.characteristicLimitsLabel }}</div>
        <div v-if="params.maxAgilityLabel" class="param-cell">
          <span class="param-cell__label">Макс. ловкость:</span> {{ params.maxAgilityLabel }}
        </div>
        <div v-if="params.strengthPenaltyLabel" class="param-cell">
          <span class="param-cell__label">Штраф к силе:</span> {{ params.strengthPenaltyLabel }}
        </div>
        <div v-if="params.blockDefenseLabel" class="param-cell-group">
          <div class="param-cell">
            <span class="param-cell__label">Защита блокирования:</span> {{ params.blockDefenseLabel }}
          </div>
          <div class="param-cell">
            <span class="param-cell__label">Эффективность блокирования:</span> {{ params.blockEfficiencyLabel }}
          </div>
        </div>
        <div v-for="resistance in params.resistanceLabels" :key="resistance" class="param-cell">
          {{ resistance }}
        </div>
      </div>

      <div v-if="storageSpec && mode === 'owned'" class="item-row__storage">
        <ItemStorageEditor
          :payload="payload"
          :storage="storageSpec"
          :max-power="maxPower"
          :rules="rules"
          :keywords="keywords"
          :can-edit="allowAbilityEdit"
          @update:recorded="setRecorded"
        />
      </div>

      <div v-if="!storageSpec && recordedSpellRows.length" class="item-row__storage">
        <div class="d-flex align-center ga-2 flex-wrap">
          <span class="text-caption text-medium-emphasis">Записано</span>
          <LightChip v-for="row in recordedSpellRows" :key="row.code" variant="outlined">
            {{ row.name }}
          </LightChip>
        </div>
        <div
          v-for="row in recordedSpellRows.filter((entry) => entry.upgrades.length > 0)"
          :key="`${row.code}-upgrades`"
          class="d-flex align-center ga-2 flex-wrap ps-3"
        >
          <span class="text-caption text-medium-emphasis">{{ row.name }}:</span>
          <LightChip v-for="upgrade in row.upgrades" :key="upgrade" variant="outlined">{{ upgrade }}</LightChip>
        </div>
      </div>

      <div v-if="params?.defenseLines.length" class="item-row__defense">
        <div v-for="line in params.defenseLines" :key="`${line.defense}_${line.durability}`" class="defense-cell">
          <span class="font-weight-medium">Защита: {{ line.defense }}</span>
          <span v-if="line.sourceLabel" class="text-medium-emphasis"> от {{ line.sourceLabel }}</span>
          <span class="text-medium-emphasis"> с надёжностью {{ line.durability }}</span>
        </div>
      </div>

      <div v-if="profiles.length" class="item-row__profiles">
        <div class="profile-header">
          <div class="profile-cell profile-cell--type">Тип</div>
          <div class="profile-cell">Урон</div>
          <div class="profile-cell">Пробитие</div>
          <div class="profile-cell">Точность</div>
          <div class="profile-cell">Сила удара</div>
          <div class="profile-cell">Дальность / Дальнобойность</div>
          <div class="profile-cell">Польза уклонения</div>
        </div>
        <div v-for="(profile, index) in profiles" :key="index" class="profile-line">
          <div class="profile-cell profile-cell--type">
            <span class="font-weight-medium">{{ profile.profileTypeLabel }}</span>
          </div>
          <div class="profile-cell">
            <span class="font-weight-medium">{{ profile.damageLabel }}</span>
            <span v-if="profile.damageFormula" class="profile-cell__formula">({{ profile.damageFormula }})</span>
          </div>
          <div class="profile-cell">
            <span class="font-weight-medium">{{ profile.penetrationLabel }}</span>
            <span v-if="profile.penetrationFormula" class="profile-cell__formula">
              ({{ profile.penetrationFormula }})
            </span>
          </div>
          <div class="profile-cell">
            <span class="font-weight-medium">{{ profile.accuracyLabel }}</span>
          </div>
          <div class="profile-cell">
            <span v-if="profile.actionCharacteristicsLabel.length" class="font-weight-medium">
              {{ profile.actionCharacteristicsLabel.join(', ') }}
            </span>
            <span v-else class="profile-cell__formula">—</span>
          </div>
          <div class="profile-cell">
            <span class="font-weight-medium">{{ profile.distanceLabel }}</span>
            <template v-if="profile.falloffLabel">
              <span class="profile-cell__sep">/</span>
              <span class="font-weight-medium">{{ profile.falloffLabel }}</span>
            </template>
          </div>
          <div class="profile-cell">
            <span v-if="profile.dodgeBenefitLabel" class="font-weight-medium">{{ profile.dodgeBenefitLabel }}</span>
          </div>
        </div>
      </div>
      <div v-if="mastery" class="item-row__mastery d-flex align-center ga-2 flex-wrap">
        <span class="mastery-label">Владение оружием — {{ mastery.familyName }}:</span>
        <div v-if="allowAbilityEdit" class="d-flex align-center ga-1 flex-wrap">
          <LightButton
            v-for="(cost, index) in mastery.ladder"
            :key="index"
            :active="index + 1 === mastery.level"
            @click="emit('train', mastery, index + 1 === mastery.level ? 0 : index + 1)"
          >
            {{ cost }} ОР
          </LightButton>
        </div>
        <span class="text-caption text-medium-emphasis">уровень {{ mastery.level }} из {{ mastery.maxLevel }}</span>
        <LightButton
          v-if="allowAbilityEdit && weaponKeywordCode"
          class="item-row__skills"
          @click.stop="emit('open-skills', mastery.familyCode, weaponKeywordCode)"
        >
          Навыки владения
        </LightButton>
      </div>
      <p
        v-for="(paragraph, index) in descriptionParagraphs"
        :key="index"
        class="body-description"
        :class="{ 'body-description--divided': descriptionDivided && index === 0 }"
      >
        {{ paragraph }}
      </p>
      <div v-if="mode === 'owned' && (modifiers.length || grantedEffects.length)" class="item-row__mods">
        <div class="d-flex align-center ga-2 flex-wrap">
          <span class="text-caption text-medium-emphasis">Модификаторы</span>
          <LightChip v-for="modifier in selectedEffects" :key="modifier.ruleCode" variant="outlined">
            {{ modifier.name }}
          </LightChip>
          <LightChip
            v-for="modifier in grantedEffects"
            :key="`granted-${modifier.ruleCode}`"
            variant="outlined"
            color="secondary"
          >
            {{ modifier.name }}
          </LightChip>
          <LightButton v-if="allowAbilityEdit" class="item-row__mods-btn" @click.stop="emit('open-modifiers')">
            {{ selectedEffects.length > 0 ? 'Изменить' : 'Выбрать' }}
          </LightButton>
        </div>
        <div
          v-for="modifier in [...selectedEffects, ...grantedEffects]"
          :key="`${modifier.ruleCode}-fx`"
          class="item-row__mod-effect"
        >
          <strong>{{ modifier.name }}</strong>
          <span v-if="modifier.category" class="text-medium-emphasis"> · {{ modifier.category }}</span>
          <span v-if="'priceLabel' in modifier && modifier.priceLabel" class="text-medium-emphasis">
            · {{ modifier.priceLabel }}
          </span>
          <div v-for="(text, index) in modifier.effects" :key="index">{{ text }}</div>
        </div>
      </div>
      <div v-if="item.featureKeywords.length" class="d-flex align-center ga-2 flex-wrap body-keywords">
        <span class="text-caption text-medium-emphasis">Признаки:</span>
        <LightChip v-for="keyword in item.featureKeywords" :key="keyword.id" variant="outlined">
          {{ keyword.name }}
        </LightChip>
      </div>
    </div>
  </ExpandableItem>
</template>

<style scoped>
.item-row {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

:deep(.expandable-item__trigger) {
  min-height: 48px;
  padding: 0 16px;
}

.item-row--owned {
  background-color: rgb(var(--v-theme-primaryLight));
}

.item-row__body {
  padding: 8px 16px 16px;
}

.item-row__spacer {
  flex: 1 1 auto;
}

/* Профили оружия: один под другим, между профилями — черта. */
.item-row__profiles {
  display: flex;
  flex-direction: column;
  margin-bottom: 4px;
}

/* Параметры оружия/щита над профилями: одиночные ячейки с пробелами между ними,
   две ячейки блокирования — одна группа без внутреннего пробела; ряд центрируется. */
.item-row__storage {
  margin-bottom: 8px;
}

.item-row__params {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 6px;
  font-size: 12px;
  margin-bottom: 4px;
}

.param-cell {
  display: inline-flex;
  align-items: center;
  min-height: 24px;
  padding: 2px 10px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  white-space: nowrap;
  line-height: 1.2;
}

.param-cell--hands {
  gap: 2px;
}

.param-cell--hands > .param-cell__step {
  height: 16px;
  min-height: 16px;
  padding: 0 2px;
}

.param-cell__step :deep(.mdi) {
  font-size: 12px;
}

.param-cell__label {
  color: rgba(var(--v-theme-on-surface), 0.72);
}

/* Группа блокирования: общий бордер, внутри — две ячейки через вертикальную черту. */
.param-cell-group {
  display: flex;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  overflow: hidden;
}

.param-cell-group .param-cell {
  border: none;
  border-radius: 0;
}

.param-cell-group .param-cell + .param-cell {
  border-left: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

/* Слои защиты доспеха: ячейки в одну строку (переносятся при нехватке места), как параметры. */
.item-row__defense {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 6px;
  font-size: 12px;
  margin-bottom: 4px;
}

.defense-cell {
  padding: 4px 10px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  white-space: nowrap;
}

/* Строка профиля и шапка — колонки с вертикальными границами
   (тип | урон | пробитие | точность | сила удара | дальность). */
.profile-line,
.profile-header {
  display: grid;
  grid-template-columns: 56px repeat(6, minmax(0, 1fr));
  font-size: 12px;
}

.profile-header {
  font-size: 11px;
  color: rgba(var(--v-theme-on-surface), 0.6);
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.profile-header .profile-cell {
  padding-top: 2px;
  padding-bottom: 2px;
}

.profile-line + .profile-line {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.profile-cell {
  min-width: 0;
  padding: 6px 10px;
  border-left: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.profile-cell:first-child {
  border-left: none;
  padding-left: 0;
}

.profile-cell__formula {
  color: rgba(var(--v-theme-on-surface), 0.72);
  white-space: nowrap;
  margin-left: 4px;
}

.profile-cell__sep {
  margin: 0 4px;
  color: rgba(var(--v-theme-on-surface), 0.5);
}

/* Описание после профилей отделяется чертой. */
.body-description--divided {
  margin-top: 0;
  padding-top: 10px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

/* Блок «Владение оружием» между профилями и описанием: черта сверху и снизу. */
.item-row__mastery {
  margin-top: 12px;
  padding: 10px 0;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.mastery-label {
  font-weight: 500;
}

.item-row__skills {
  margin-left: auto;
}

.item-row__mods {
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.item-row__mods-btn {
  margin-left: auto;
}

.item-row__mod-effect {
  margin-top: 10px;
  font-size: 13px;
  line-height: 1.4;
  white-space: pre-line;
}

.body-keywords {
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

/* Абзацы описания: перевод строки → заметное расстояние, строки не слипаются. */
.body-description + .body-description {
  margin-top: 8px;
}

.body-description {
  white-space: pre-line;
}

.item-row__slider-btn {
  min-width: 24px;
  padding: 0 4px;
}
</style>
