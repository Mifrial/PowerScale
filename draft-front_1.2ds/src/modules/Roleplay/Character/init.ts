import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { defineAsyncComponent } from 'vue';
import type { ICharacterApi } from '@/modules/Roleplay/Character/Interface/ICharacterApi';
import type { SheetRole } from '@/modules/Roleplay/Character/Interface/SheetRole';
import type { CharacterCardExtension } from '@/modules/Roleplay/Character/Interface/CharacterCardExtension';
import type { IInGameSheetSource } from '@/modules/Roleplay/Character/Interface/IInGameSheetSource';
import type { ICharacterSessionRuntimePort } from '@/modules/Roleplay/Character/Interface/ICharacterSessionRuntimePort';
import { registerPermissionCategory, useCurrentUser } from '@/modules/Core/User/init';
import { registerMenuItem } from '@/modules/Core/UI/init';
import { CHARACTERS_MENU_ITEM } from '@/modules/Roleplay/Character/Constant/Navigation/CHARACTERS_MENU_ITEM';
import { registerChatTypes, registerChatTabs, registerChatRulesProvider } from '@/modules/Messages/Chat/init';
import { registerNoteHost } from '@/modules/Messages/Notes/init';
import { useSpaceRevision } from '@/modules/Roleplay/RuleSpace/init';
import { CHARACTER_PERMISSION_CATEGORY } from '@/modules/Roleplay/Character/Constant/permissions';
import { CHARACTER_CHAT_TYPES } from '@/modules/Roleplay/Character/Constant/Chat/CHARACTER_CHAT_TYPES';
import { CHARACTER_CHAT_TABS } from '@/modules/Roleplay/Character/Constant/Chat/CHARACTER_CHAT_TABS';
import { characterChatRulesProvider } from '@/modules/Roleplay/Character/Chat/characterChatRulesProvider';
import { sheetRoleRegistry } from '@/modules/Roleplay/Character/Service/Instance/sheetRoleRegistry';
import { characterNoteContextService } from '@/modules/Roleplay/Character/Service/Instance/characterNoteContextService';

export function registerCharacterApi(api: ICharacterApi): void {
  serviceLocator.set('Roleplay.Character.Service.CharacterApi', api);
}

export function getCharacterApi(): ICharacterApi {
  return serviceLocator.get('Roleplay.Character.Service.CharacterApi');
}

export { characterEditorService } from '@/modules/Roleplay/Character/Service/Instance/characterEditorService';
export { characterDiffService } from '@/modules/Roleplay/Character/Service/Instance/characterDiffService';
export { characterLineageGrantService } from '@/modules/Roleplay/Character/Service/Instance/characterLineageGrantService';
export { characterBuildService } from '@/modules/Roleplay/Character/Service/Instance/characterBuildService';
export { characterBodyService } from '@/modules/Roleplay/Character/Service/CharacterBodyService';
export { characterPatchService } from '@/modules/Roleplay/Character/Service/Instance/characterPatchService';
export { characterChangePort } from '@/modules/Roleplay/Character/Service/Instance/characterChangePort';
export { CharacterApiError } from '@/modules/Roleplay/Character/Service/CharacterApiError';
export { characterHttpViewService } from '@/modules/Roleplay/Character/Service/Instance/characterHttpViewService';
export { characterHttpSaveService } from '@/modules/Roleplay/Character/Service/Instance/characterHttpSaveService';
export { magicStudyUnlockService } from '@/modules/Roleplay/Character/Service/Instance/magicStudyUnlockService';
export { formulaEvaluationService } from '@/modules/Roleplay/Character/Service/Instance/formulaEvaluationService';
export { spellSourcePowerService } from '@/modules/Roleplay/Character/Service/Instance/spellSourcePowerService';
export { useAttackFavorites } from '@/modules/Roleplay/Character/Composables/useAttackFavorites';
export { useCharacterDraft } from '@/modules/Roleplay/Character/Composables/useCharacterDraft';
export { useCharacterCatalog } from '@/modules/Roleplay/Character/Composables/useCharacterCatalog';

// Публичный редактор листа (персонаж/НПС). Асинхронный — init.ts не тянет .vue/CSS
// при импорте в node-тестах (routes → store → init) и код-сплитится по месту использования.
export const CharacterSheetEditor = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Editor/CharacterSheetEditor.vue'),
);

export const SheetCard = defineAsyncComponent(() => import('@/modules/Roleplay/Character/Component/SheetCard.vue'));

export const CharacterSheetBody = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/CharacterSheetBody.vue'),
);

// Слайдеры деталки и её каркас: публичные точки для Game (игровой контекст персонажа/НПС).
export const CharacterDetailPanel = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/CharacterDetailPanel.vue'),
);

export const CharacterDetailSlider = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/CharacterDetailSlider.vue'),
);

export const CharacterCombatSheet = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Combat/CharacterCombatSheet.vue'),
);

export const RuleLink = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/RuleLink.vue'),
);

export const SensePopup = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/Characteristics/SensePopup.vue'),
);

export const MagicSourceTile = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/Characteristics/MagicSourceTile.vue'),
);

/** Строки хранилища в попапе характеристики — общие для деталки и боевой карточки. */
export const MagicStorageRows = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/Characteristics/MagicStorageRows.vue'),
);

export const AttackTile = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/Attacks/AttackTile.vue'),
);

export const AttackProfileOption = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/Attacks/AttackProfileOption.vue'),
);

export const UniqueRulesTab = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/Detail/UniqueRulesTab.vue'),
);

export const MigrationReport = defineAsyncComponent(
  () => import('@/modules/Roleplay/Character/Component/MigrationReport.vue'),
);

// Инъекция ролей видимости листа: сторонние модули (например Game) регистрируют
// generic-роли; Character не знает их семантики (см. SheetAccessService).
export function registerSheetRole(role: SheetRole): void {
  sheetRoleRegistry.register(role);
}

export function getSheetRoles(): SheetRole[] {
  return sheetRoleRegistry.list();
}

/** Сброс инжектированных ролей (тесты). */
export function resetSheetRoles(): void {
  sheetRoleRegistry.reset();
}

// Расширения карточки персонажа: модули-доноры регистрируют UI-блоки.
const characterCardExtensions: CharacterCardExtension[] = [];

export function registerCharacterCardExtension(extension: CharacterCardExtension): void {
  if (!characterCardExtensions.some((existing) => existing.id === extension.id)) {
    characterCardExtensions.push(extension);
  }
}

export function getCharacterCardExtensions(): CharacterCardExtension[] {
  return characterCardExtensions;
}

let inGameSheetSource: IInGameSheetSource | null = null;

export function registerInGameSheetSource(source: IInGameSheetSource): void {
  inGameSheetSource = source;
}

export function getInGameSheetSource(): IInGameSheetSource | null {
  return inGameSheetSource;
}

let characterSessionRuntimePort: ICharacterSessionRuntimePort | null = null;

export function registerCharacterSessionRuntimePort(runtimePort: ICharacterSessionRuntimePort): void {
  characterSessionRuntimePort = runtimePort;
}

export function getCharacterSessionRuntimePort(): ICharacterSessionRuntimePort | null {
  return characterSessionRuntimePort;
}

export function registerCharacterModule(): void {
  registerPermissionCategory(CHARACTER_PERMISSION_CATEGORY);
  registerMenuItem(CHARACTERS_MENU_ITEM);
  registerChatTypes(CHARACTER_CHAT_TYPES);
  registerChatTabs(CHARACTER_CHAT_TABS);
  // Правила обсуждения персонажа: ревизия персонажа (чипы/ссылки/броски в мессенджере).
  registerChatRulesProvider(characterChatRulesProvider);
  // Заметки о персонаже: общий слайдер и редактор на /notes получают контекст ревизии.
  registerNoteHost({
    type: 'character',
    label: 'Персонаж',
    icon: 'mdi-account',
    route: (id) => `/characters/${id}`,
    resolveEditorContext: async (id) => {
      const detail = await getCharacterApi().getCharacter(id);
      const revision = await useSpaceRevision().fetchRevision(detail.character.spaceId, detail.character.rulesRevision);

      return characterNoteContextService.build({
        rules: revision.rules,
        spaceId: detail.character.spaceId,
        spaceCode: detail.character.spaceCode,
        rulesRevision: detail.character.rulesRevision,
        viewer: useCurrentUser().currentUser.value,
        gameId: detail.character.gameId,
        entityContext: 'standalone',
      });
    },
  });
}

export { knowledgeInstanceService } from '@/modules/Roleplay/Character/Service/Instance/knowledgeInstanceService';
export { knowledgeCheckService } from '@/modules/Roleplay/Character/Service/Instance/knowledgeCheckService';
export { characterAccessService } from '@/modules/Roleplay/Character/Service/Instance/characterAccessService';
export { sheetAccessService } from '@/modules/Roleplay/Character/Service/Instance/sheetAccessService';
export { characterSheetValidationService } from '@/modules/Roleplay/Character/Service/Instance/characterSheetValidationService';
export { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/Service/Instance/stateRuntimeEffectsService';
export { stateParametersService } from '@/modules/Roleplay/Character/Service/Instance/stateParametersService';
export { stateInstanceViewService } from '@/modules/Roleplay/Character/Service/Instance/stateInstanceViewService';
export { stateEffectiveFieldsService } from '@/modules/Roleplay/Character/Service/Instance/stateEffectiveFieldsService';
export { itemCheckAdvantagesService } from '@/modules/Roleplay/Character/Service/Instance/itemCheckAdvantagesService';
export { grantedItemService } from '@/modules/Roleplay/Character/Service/GrantedItemService';
export { abilityCheckAdvantagesService } from '@/modules/Roleplay/Character/Service/Instance/abilityCheckAdvantagesService';
export { liveActionPointsLimitService } from '@/modules/Roleplay/Character/Service/Instance/liveActionPointsLimitService';
export { racialInnateGearService } from '@/modules/Roleplay/Character/Service/Instance/racialInnateGearService';
export { nativeLanguageService } from '@/modules/Roleplay/Character/Service/Instance/nativeLanguageService';
export { weaponProficiencyService } from '@/modules/Roleplay/Character/Service/Instance/weaponProficiencyService';
export { editorStatViewsService } from '@/modules/Roleplay/Character/Service/Instance/editorStatViewsService';
export { keywordExperienceService } from '@/modules/Roleplay/Character/Service/Instance/keywordExperienceService';
export { itemWeaponProfilesService } from '@/modules/Roleplay/Character/Service/Instance/itemWeaponProfilesService';
export { characterHandsService } from '@/modules/Roleplay/Character/Service/Instance/characterHandsService';
export { itemMasteryService } from '@/modules/Roleplay/Character/Service/Instance/itemMasteryService';
export { weaponAttackRangeService } from '@/modules/Roleplay/Character/Service/Instance/weaponAttackRangeService';
export { characterChatRulesContextService } from '@/modules/Roleplay/Character/Service/Instance/characterChatRulesContextService';
export { characterNoteContextService } from '@/modules/Roleplay/Character/Service/Instance/characterNoteContextService';
export { characterOverviewService } from '@/modules/Roleplay/Character/Service/Instance/characterOverviewService';
export { magicSourcePowerService } from '@/modules/Roleplay/Character/Service/Instance/magicSourcePowerService';
export { characterMigrationService } from '@/modules/Roleplay/Character/Service/Instance/characterMigrationService';
export { characterVersionIntegrityService } from '@/modules/Roleplay/Character/Service/Instance/characterVersionIntegrityService';
export { movementContextService } from '@/modules/Roleplay/Character/Service/Instance/movementContextService';
export { DEFAULT_FALLOFF } from '@/modules/Roleplay/Character/Constant/Weapon/DEFAULT_FALLOFF';
export { CHARACTERISTIC_BASE_RANGE } from '@/modules/Roleplay/Character/Constant/CHARACTERISTIC_BASE_RANGE';
export { CHARACTER_STATUS_OPTIONS } from '@/modules/Roleplay/Character/Constant/CHARACTER_STATUS_OPTIONS';
export { CHARACTER_STATUS_COLOR } from '@/modules/Roleplay/Character/Constant/CHARACTER_STATUS_COLOR';
export {
  SHEET_SECTION_LABELS,
  SHEET_VISIBLE_SECTIONS,
} from '@/modules/Roleplay/Character/Constant/Sheet/SHEET_SECTIONS';
export {
  SHEET_VISIBILITY_DEFAULT,
  SHEET_VISIBILITY_PRESETS,
  matchSheetVisibilityPreset,
} from '@/modules/Roleplay/Character/Constant/Sheet/SHEET_VISIBILITY_PRESETS';
