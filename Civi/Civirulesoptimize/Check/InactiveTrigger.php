<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;

/**
 * An enabled rule hanging off a trigger that is disabled or gone.
 *
 * findRulesByObjectNameAndOp() joins on `civirule_trigger` with
 * `t.is_active = 1`, so a rule on a disabled trigger is never selected. The
 * rule looks enabled everywhere in the UI and does nothing at all.
 */
class InactiveTrigger extends AbstractCheck {

  public function getName(): string {
    return 'inactive_trigger';
  }

  public function getTitle(): string {
    return 'Rule sits on a disabled or missing trigger';
  }

  public function getDescription(): string {
    return 'The engine only selects rules whose trigger is active. A rule on an inactive trigger '
      . 'never runs, however healthy it looks.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_CORRECTNESS;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getActiveRules() as $rule) {
      if ($rule['trigger_is_active'] === NULL) {
        $findings[] = $this->finding(Finding::SEVERITY_CRITICAL, $rule, sprintf(
          'This rule refers to trigger %d, which no longer exists.', $rule['trigger_id']
        ))->withHint('Pick an existing trigger, or disable the rule.');
        continue;
      }
      if ($rule['trigger_is_active'] === 0) {
        $findings[] = $this->finding(Finding::SEVERITY_CRITICAL, $rule, sprintf(
          'The trigger "%s" is disabled, so this rule never runs.', $rule['trigger_label']
        ))
          ->withHint('Re-enable the trigger, move the rule to another one, or disable the rule so '
            . 'the configuration says what actually happens.')
          ->withDetails([
            'Trigger'    => sprintf('%s (id %d)', $rule['trigger_label'], $rule['trigger_id']),
            'Entity'     => $rule['trigger_object'] . ' / ' . $rule['trigger_op'],
          ]);
      }
    }

    return $findings;
  }

}
