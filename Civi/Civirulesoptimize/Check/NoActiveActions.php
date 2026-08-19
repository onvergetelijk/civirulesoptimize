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
    return 'The rule evaluates its conditions on every matching write but has no action to run. '
      . 'Disabling it costs nothing and takes the evaluation off the write path.';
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
        ->withFix('disable_rule', ['rule_id' => (int) $rule['id']],
          'Disable this rule. Its conditions stop being evaluated on every write; nothing else '
          . 'changes, because it has no action to run. Re-enabling it later restores it exactly.');
    }

    return $findings;
  }

}
