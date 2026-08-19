<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\ConditionCost;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * Many rules on one write-path trigger.
 *
 * Every rule on a trigger costs something on every write to that entity, even
 * when it does nothing: CiviRules loads its conditions with one APIv4 call per
 * rule per write (CRM_Civirules_Trigger::getRuleConditions() — the trigger
 * objects are cached but handed out as clones, so the conditions are fetched
 * again every time), then evaluates until the chain fails.
 *
 * Measured on the reference installation: 41 rules on one trigger cost 88 ms
 * per write in condition loading alone, before a single condition was evaluated.
 * This check reports the trigger, not the individual rules, and is informational
 * — a crowded trigger is not wrong, it is just where the time goes.
 */
class CrowdedTrigger extends AbstractCheck {

  const THRESHOLD = 10;

  public function getName(): string {
    return 'crowded_trigger';
  }

  public function getTitle(): string {
    return 'Many rules on one trigger';
  }

  public function getDescription(): string {
    return 'Each rule on a trigger adds a condition lookup to every write of that entity, whether '
      . 'it fires or not. This is where write time accumulates.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_PERFORMANCE;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getRulesByTrigger() as $triggerId => $rules) {
      if (count($rules) < self::THRESHOLD) {
        continue;
      }

      $first = reset($rules);
      $expensiveFirst = 0;
      $neverFired = 0;
      foreach ($rules as $rule) {
        $conditions = Inventory::activeConditions($rule);
        if ($conditions && ConditionCost::tier((string) $conditions[0]['class_name']) === ConditionCost::TIER_API) {
          $expensiveFirst++;
        }
        if ($this->inventory->getFireStatsForRule((int) $rule['id'])['count'] === 0) {
          $neverFired++;
        }
      }

      $message = sprintf('%d rules are evaluated on every "%s" event.', count($rules), $first['trigger_label']);
      $severity = $expensiveFirst > 0 ? Finding::SEVERITY_WARNING : Finding::SEVERITY_NOTICE;

      $findings[] = Finding::create($this->getName(), $severity, $message)
        ->withHint($expensiveFirst > 0
          ? sprintf('%d of them start with a condition that calls the API. Those are the ones to '
            . 'reorder first — see the reordering findings below.', $expensiveFirst)
          : 'Nothing is wrong here, but this is the trigger where write time accumulates. Rules '
            . 'that never fire are the cheapest thing to remove from it.')
        ->withDetails([
          'Trigger'                        => sprintf('%s (id %d)', $first['trigger_label'], $triggerId),
          'Entity'                         => $first['trigger_object'] . ' / ' . $first['trigger_op'],
          'Active rules'                   => count($rules),
          'Starting with an API condition' => $expensiveFirst,
          'Never fired'                    => $neverFired,
        ]);
    }

    return $findings;
  }

}
