<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;

/**
 * A rule that used to fire regularly and then stopped.
 *
 * More interesting than a rule that never fired: something changed. Either the
 * work genuinely dried up, or a condition was edited, or the data it keys on
 * moved. A rule with hundreds of firings and nothing in the last year is worth
 * a minute of somebody's attention.
 */
class DormantRule extends AbstractCheck {

  const DORMANT_AFTER_DAYS = 365;

  public function getName(): string {
    return 'dormant_rule';
  }

  public function getTitle(): string {
    return 'Rule fired regularly in the past and then stopped';
  }

  public function getDescription(): string {
    return 'A rule with a firing history that has gone quiet. Often the work simply ended — but it '
      . 'is also what an edited condition looks like from the outside.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_HYGIENE;
  }

  public function run(): array {
    $findings = [];
    $now = new \DateTimeImmutable();

    foreach ($this->inventory->getActiveRules() as $rule) {
      $stats = $this->inventory->getFireStatsForRule((int) $rule['id']);
      if ($stats['count'] === 0 || empty($stats['last'])) {
        continue;
      }

      try {
        $silentDays = (int) $now->diff(new \DateTimeImmutable($stats['last']))->days;
      }
      catch (\Exception $e) {
        continue;
      }
      if ($silentDays < self::DORMANT_AFTER_DAYS) {
        continue;
      }

      $findings[] = $this->finding(Finding::SEVERITY_INFO, $rule, sprintf(
        'Fired %d times, most recently %d days ago.', $stats['count'], $silentDays
      ))
        ->withHint('If the work has ended, disabling the rule takes its conditions off the write '
          . 'path. If it should still be firing, compare its conditions with the data they key on.')
        ->withDetails([
          'Trigger'          => $rule['trigger_label'],
          'Times fired ever' => $stats['count'],
          'Last fired'       => $stats['last'],
          'Silent for'       => $silentDays . ' days',
        ]);
    }

    return $findings;
  }

}
