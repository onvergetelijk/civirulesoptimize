<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * An enabled rule with actions but no conditions.
 *
 * Perfectly legal, and sometimes exactly right — "on every new contribution,
 * do X". But it does mean the actions run on every single event of that type,
 * so it is worth a look rather than a shrug, especially on a busy trigger.
 */
class NoConditions extends AbstractCheck {

  public function getName(): string {
    return 'no_conditions';
  }

  public function getTitle(): string {
    return 'Rule fires on every event of its trigger';
  }

  public function getDescription(): string {
    return 'A rule without conditions runs its actions on every event of its trigger. That may be '
      . 'intentional; this check simply makes sure you know about it.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_HYGIENE;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getActiveRules() as $rule) {
      if (Inventory::activeConditions($rule)) {
        continue;
      }
      $actions = Inventory::activeActions($rule);
      if (!$actions) {
        // Covered by no_active_actions, and reporting it twice helps nobody.
        continue;
      }

      $stats = $this->inventory->getFireStatsForRule((int) $rule['id']);
      $findings[] = $this->finding(Finding::SEVERITY_NOTICE, $rule, sprintf(
        'No conditions: %d action%s run on every "%s" event.',
        count($actions), count($actions) === 1 ? '' : 's', $rule['trigger_label']
      ))
        ->withHint('If that is what you want, nothing to do. If not, add the condition that was '
          . 'meant to narrow it down.')
        ->withDetails([
          'Trigger'          => $rule['trigger_label'],
          'Actions'          => implode(', ', array_map(function ($action) {
            return $action['label'] ?: $action['name'];
          }, $actions)),
          'Times fired ever' => $stats['count'],
        ]);
    }

    return $findings;
  }

}
