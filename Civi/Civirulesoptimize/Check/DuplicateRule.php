<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * Two enabled rules that are configured identically.
 *
 * Same trigger, same conditions with the same parameters, same actions with the
 * same parameters. Both fire, so whatever they do happens twice — two mails,
 * two status updates — and both are evaluated on every write.
 *
 * Usually the residue of a rule that was cloned to be modified, where the
 * modification never happened.
 */
class DuplicateRule extends AbstractCheck {

  public function getName(): string {
    return 'duplicate_rule';
  }

  public function getTitle(): string {
    return 'Two rules with identical configuration';
  }

  public function getDescription(): string {
    return 'These rules have the same trigger, conditions and actions, so both do the same work on '
      . 'the same events.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_HYGIENE;
  }

  public function run(): array {
    $findings = [];
    $seen = [];

    foreach ($this->inventory->getActiveRules() as $rule) {
      $fingerprint = $this->fingerprint($rule);
      if ($fingerprint === NULL) {
        continue;
      }
      if (!isset($seen[$fingerprint])) {
        $seen[$fingerprint] = $rule;
        continue;
      }

      $original = $seen[$fingerprint];
      $findings[] = $this->finding(Finding::SEVERITY_WARNING, $rule, sprintf(
        'Identical to rule %d (%s): same trigger, same conditions, same actions.',
        $original['id'], $original['label']
      ))
        ->withHint('Both rules fire, so their actions happen twice. Decide which one to keep and '
          . 'disable the other — check the firing history of both first, in case one was meant to '
          . 'have been changed and never was.')
        ->withDetails([
          'Trigger'        => $rule['trigger_label'],
          'Other rule'     => sprintf('%d (%s)', $original['id'], $original['label']),
          'This rule fired' => $this->inventory->getFireStatsForRule((int) $rule['id'])['count'] . ' times',
          'Other rule fired' => $this->inventory->getFireStatsForRule((int) $original['id'])['count'] . ' times',
        ]);
    }

    return $findings;
  }

  /**
   * A fingerprint of everything that decides what a rule does.
   *
   * Rules without conditions and actions are skipped: they would all fingerprint
   * the same and drown the real duplicates.
   */
  private function fingerprint(array $rule): ?string {
    $conditions = Inventory::activeConditions($rule);
    $actions = Inventory::activeActions($rule);
    if (!$conditions && !$actions) {
      return NULL;
    }

    $parts = ['trigger' => $rule['trigger_id']];
    foreach ($conditions as $condition) {
      $parts['conditions'][] = [
        $condition['condition_id'],
        strtoupper((string) $condition['condition_link']),
        Inventory::unserializeParams($condition['condition_params']),
      ];
    }
    foreach ($actions as $action) {
      $parts['actions'][] = [
        $action['action_id'],
        (string) $action['delay'],
        Inventory::unserializeParams($action['action_params']),
      ];
    }

    return md5(json_encode($parts));
  }

}
