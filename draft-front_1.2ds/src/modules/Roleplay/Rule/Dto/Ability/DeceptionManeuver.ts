/** Узел maneuver: обманная атака с совместной проверкой и меткой. */
export interface DeceptionManeuver {
  trigger: string;
  window: string;
  attack: string;
  check: {
    attacker: { check: string; characteristic: string }[];
    target: { check: string; characteristic: string }[];
  };
  outcome: {
    on_target_passed: string;
    on_target_failed: {
      kind: string;
      value: number;
      source_code: string;
      scope: string;
      consumes?: string;
      expires?: string;
    }[];
  };
}
