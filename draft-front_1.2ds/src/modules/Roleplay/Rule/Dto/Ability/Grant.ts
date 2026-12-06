import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { Formula } from '@/modules/Roleplay/Rule/Dto/Ability/Formula';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { MagicStudyScope } from '@/modules/Roleplay/Rule/Enum/Ability/MagicStudyScope';
import type { SenseStatus } from '@/modules/Roleplay/Rule/Enum/SenseStatus';
import type { LightingLevel } from '@/modules/Roleplay/Rule/Enum/LightingLevel';
import type { MaimThresholdKey } from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';
import type { StateModify } from '@/modules/Roleplay/Rule/Dto/State/StateModify';

export type Grant =
  | { type: 'characteristic'; characteristic_code: string; value: DimensionalNumberValue; permanent?: boolean }
  | {
      /** Дать характеристику значением параметра «X»: база = X (напр. «Врождённая Магия X»). */
      type: 'characteristic_parameter';
      characteristic_code: string;
      parameter_code: string;
      per_unit: number;
      permanent?: boolean;
    }
  | {
      type: 'characteristic_modify';
      characteristic_code: string;
      amount: ScalarFormula;
      source_code: string;
      /** Ограничивает модификатор указанными кодами проверок вместо обычного значения характеристики. */
      check_codes?: string[];
      /** Ограничивает модификатор указанными кодами типов урона. */
      damage_type_codes?: string[];
      /** Ограничивает модификатор группами типов урона, объявленными в карточках типов. */
      damage_type_groups?: string[];
      permanent?: boolean;
    }
  | { type: 'resource'; resource_code: string; limit: DimensionalNumberValue | number; permanent?: boolean }
  | {
      type: 'resource_limit_change';
      resource_code: string;
      amount: ScalarFormula;
      source_code: string;
      permanent?: boolean;
    }
  | { type: 'ability'; ability_code: string; level?: number; permanent?: boolean }
  | { type: 'keyword'; keyword_code: string; remove?: boolean; permanent?: boolean }
  | {
      type: 'item';
      item_code: string;
      quantity?: number;
      /** Параметры экземпляра: код экземпляра → код параметра способности. */
      parameters?: Record<string, string>;
      /** Поля payload экземпляра: код поля → код параметра способности (напр. Объём кристалла). */
      payload?: Record<string, string>;
      permanent?: boolean;
    }
  | {
      /** Модификатор предмета из способности: врождённая или расовая правка чужого предмета. */
      type: 'item_modification';
      item_code: string;
      modifier_code: string;
      permanent?: boolean;
    }
  | {
      /** Запись заклинания в предмет: доспех носит простейшее волшебство как кристалл. */
      type: 'item_recorded_spell';
      item_code: string;
      spell_code: string;
      permanent?: boolean;
    }
  | { type: 'magic_path'; path_code: string; permanent?: boolean }
  | {
      type: 'magic_study';
      /** Пути, на которых грант открывает изучение: `any` или список кодов. */
      paths?: 'any' | string[];
      max_cost: number | ScalarFormula;
      /** Прежнее поле ревизий до 46: не используется новой логикой. */
      scope?: MagicStudyScope;
      /** Прежнее одиночное поле путей ревизий до 46. */
      path_code?: string;
      /** Сколько способностей этот грант может открыть; без поля — без лимита. */
      max_instances?: number;
      /** Оплата изучения вместо каталожной стоимости; 0 — бесплатно. */
      paid_cost?: number;
      permanent?: boolean;
    }
  | {
      type: 'skill_study';
      ability_codes: string[];
      max_level: number;
      paid_cost: number;
      max_instances?: number;
      permanent?: boolean;
    }
  | {
      type: 'resistance';
      damage_type_code: string;
      /**
       * Размерное число (напр. «20 сопротивления отравлению») или формула параметра
       * «X»: {type:'parameter', per_unit} → per_unit × X способности.
       */
      value: DimensionalNumberValue | Formula;
      source_code: string;
      permanent?: boolean;
      /** Сопротивление держит и внутренний урон. */
      protects_internal?: boolean;
    }
  | {
      /** Модификатор чувства: добавляет вклад к значению чувства (модификатор к Внимательности). */
      type: 'sense_modify';
      sense_code: string;
      amount: ScalarFormula;
      source_code: string;
      /** Если задан — перекрывает статус из спеки чувства (глухота: absent). */
      status?: SenseStatus;
      /**
       * Худшее освещение, при котором это чувство работает как при хорошем.
       * Нет поля — как обычное зрение (нужен свет). `minimal` — ночное зрение, не полная тьма.
       */
      treat_as_good_down_to?: LightingLevel;
      permanent?: boolean;
    }
  | {
      /** Множитель дистанции шагов процесса (напр. бег ×2). */
      type: 'process_distance_multiplier';
      ability_code: string;
      multiplier: number;
      permanent?: boolean;
    }
  | ({ type: 'state_modify' } & StateModify & { permanent?: boolean })
  | {
      type: 'check_advantage';
      amount: number;
      check_codes: string[];
      source_code?: string;
      permanent?: boolean;
    }
  | {
      /** Сдвиг эффективности проверки (грань успеха), не преимущество куба. */
      type: 'check_efficiency';
      amount: number;
      check_codes: string[];
      source_code?: string;
      permanent?: boolean;
    }
  | {
      /** Сдвиг порога последствий увечья: имя порога из `maim_thresholds`. */
      type: 'injury_threshold_adjust';
      threshold: MaimThresholdKey;
      amount: number;
      permanent?: boolean;
    }
  | {
      /**
       * Продление покупки способности за счёт дополнительного бюджета: разрешает зоне
       * платить вне расового потолка. Без `extra_levels` потолок из карточки правила.
       */
      type: 'purchase_extension';
      ability_code: string;
      parameter_code: string;
      zone_code: string;
      extra_levels?: number;
      per_unit: number;
      permanent?: boolean;
    }
  | {
      /**
       * Стартовый капитал от особенности богатства: значение = apply(fixed, percent% от лимита денег игры).
       * max — берётся больший из двух (Обеспеченный/Преуспевающий/Богатый), min — меньший (Нищий).
       * При отсутствии лимита денег (moneyBudget = null) учитывается только fixed.
       */
      type: 'money';
      fixed: number;
      percent: number;
      apply: 'max' | 'min';
      permanent?: boolean;
    }
  | {
      /** Доступ к кодам каталога `effects_by_code` состояния родословной. */
      type: 'lineage_access';
      codes: string[];
      permanent?: boolean;
    }
  | {
      /** Скидка на покупку карточек указанных групп; несколько грантов не складываются. */
      type: 'purchase_discount';
      /** Коды группирующих правил (spec.type='group'). */
      group_codes: string[];
      /** Применять только к карточкам с положительной ценой. */
      positive_only: boolean;
      /** Доля скидки (0, 1] (0.5 = 50%). */
      fraction: number;
      permanent?: boolean;
    }
  | {
      /** Переопределяет параметры способности родословной и добавляет доступные коды. */
      type: 'lineage_modify';
      /** Переопределение числа выбираемых эффектов. */
      x?: number;
      /** Переопределение длительности состояния в ходах. */
      n?: number;
      /** Переопределение отката в ходах. */
      t?: number;
      /** Прибавка к числу выбираемых эффектов (суммируется). */
      x_add?: number;
      /** Множитель длительности (перемножается). */
      n_factor?: number;
      /** Дополнительные доступные коды каталога. */
      codes?: string[];
      permanent?: boolean;
    };
