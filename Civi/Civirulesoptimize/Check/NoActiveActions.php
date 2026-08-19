<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * An enabled rule with nothing left to do.
 *
 * The engine still evaluates every condition on every matching write, and still
 * writes a row to civirule_rule_log when they all pass — it just has no action
 * to run afterwards. Pure cost, on the write path, for no effect.
 *
 * On the reference installation one such rule had logged 4,397 firings without
 * ever doing anything.
 */
class NoActiveActions extends AbstractCheck {

  public function getName(): string {
    return 'no_active_actions';
  }

  public function getTitle(): string {
    return 'Enabled rule with no enabled actions';
  }

  public function getDescription(): string {
    return 'These rules are enabled, so CiviRules loads them and evaluates their conditions on '
      . 'every matching write — and then has nothing to run, because none of their actions is '
      . 'enabled. The work happens; the result is discarded.'
      . "\n\n"
      . 'It is worth checking each one before acting: a rule like this is usually either half-'
      . 'built or half-retired, and which of the two decides what you want to do with it. A rule '
      . 'that also logs thousands of firings is the clearest case — it has been passing its '
      . 'conditions for months and doing nothing each time.'
      . "\n\n"
      . 'The fix disables the rule. Inactive rules are never loaded by the engine, so the '
      . 'condition evaluation genuinely leaves the write path. Nothing else changes, because '
      . 'there is no action to lose, and re-enabling the rule later restores it exactly.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_CORRECTNESS;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getActiveRules() as $rule) {
      if (Inventory::activeActions($rule)) {
        continue;
      }

      $conditions = Inventory::activeConditions($rule);
      $stats = $this->inventory->getFireStatsForRule((int) $rule['id']);
      $inactiveActions = count($rule['actions']);

      // What comes off the write path: this rule's conditions, on every write
      // to its trigger. Cheap per condition, but paid on every single save.
      $saving = 0.0;
      foreach ($conditions as $condition) {
        $saving += \Civi\Civirulesoptimize\ConditionCost::milliseconds((string) $condition['class_name']);
      }

      $findings[] = $this->finding(Finding::SEVERITY_WARNING, $rule, sprintf(
        'This rule is enabled and evaluates %d condition%s on every matching write, but has no '
        . 'enabled action%s.',
        count($conditions), count($conditions) === 1 ? '' : 's',
        $inactiveActions ? sprintf(' (%d action%s configured but disabled)', $inactiveActions, $inactiveActions === 1 ? '' : 's') : ' at all'
      ))
        ->withHint($stats['count'] > 0
          ? sprintf('It has passed its conditions %d times and done nothing each time, writing a '
            . 'log row for each. If that log is not being used as an audit trail, disable the rule.', $stats['count'])
          : 'Disable the rule, or give it the action it was meant to have.')
        ->withDetails([
          'Trigger'           => $rule['trigger_label'],
          'Conditions'        => count($conditions),
          'Actions configured' => $inactiveActions,
          'Times fired ever'  => $stats['count'],
          'Last fired'        => $stats['last'] ?: 'never',
        ])
        ->withSaving($saving > 0 ? $saving : NULL)
        ->withFix('disable_rule', ['rule_id' => (int) $rule['id']],
          'Disable this rule. Its conditions stop being evaluated on every write; nothing else '
          . 'changes, because it has no action to run. Re-enabling it later restores it exactly.');
    }

    return $findings;
  }

}
