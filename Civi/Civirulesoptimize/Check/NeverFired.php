<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * An enabled rule that has never fired.
 *
 * Not proof of a defect — a rule can be waiting for a season, a campaign or an
 * event that has not happened yet. But combined with its age it is the cheapest
 * way to find rules that were built, forgotten, and have been evaluated on
 * every write since.
 *
 * The check deliberately reports the age. A rule created last week that has not
 * fired is uninteresting; one created two years ago is a question.
 */
class NeverFired extends AbstractCheck {

  /**
   * Below this age a rule gets the benefit of the doubt.
   */
  const MIN_AGE_DAYS = 90;

  public function getName(): string {
    return 'never_fired';
  }

  public function getTitle(): string {
    return 'Enabled rule that has never fired';
  }

  public function getDescription(): string {
    return 'The rule has no entry in the CiviRules log at all. It may be waiting for something '
      . 'that has not happened yet — or it may be broken, or forgotten.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_HYGIENE;
  }

  public function run(): array {
    $findings = [];
    $now = new \DateTimeImmutable();

    foreach ($this->inventory->getActiveRules() as $rule) {
      if ($this->inventory->getFireStatsForRule((int) $rule['id'])['count'] > 0) {
        continue;
      }

      $ageDays = NULL;
      if (!empty($rule['created_date'])) {
        try {
          $ageDays = (int) $now->diff(new \DateTimeImmutable($rule['created_date']))->days;
        }
        catch (\Exception $e) {
          $ageDays = NULL;
        }
      }
      if ($ageDays !== NULL && $ageDays < self::MIN_AGE_DAYS) {
        continue;
      }

      $conditions = Inventory::activeConditions($rule);
      $findings[] = $this->finding(Finding::SEVERITY_NOTICE, $rule, sprintf(
        'Never fired%s, and evaluates %d condition%s on every "%s" event.',
        $ageDays !== NULL ? sprintf(' in the %d days since it was created', $ageDays) : '',
        count($conditions), count($conditions) === 1 ? '' : 's', $rule['trigger_label']
      ))
        ->withHint('Check whether it is waiting for something seasonal, or whether it was meant to '
          . 'have fired by now. Look at the correctness findings first: a rule that is silently '
          . 'broken also never fires. If it is genuinely obsolete, disabling it takes it off the '
          . 'write path.')
        ->withDetails([
          'Trigger'    => $rule['trigger_label'],
          'Created'    => $rule['created_date'] ?: 'unknown',
          'Age'        => $ageDays !== NULL ? $ageDays . ' days' : 'unknown',
          'Conditions' => count($conditions),
          'Actions'    => count(Inventory::activeActions($rule)),
        ]);
    }

    return $findings;
  }

}
