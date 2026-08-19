<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * Two conditions in one rule sharing a weight.
 *
 * Conditions are read with ORDER BY weight ASC, id ASC, so equal weights leave
 * the order to be decided by the row id. That works, but it is fragile: it
 * makes the evaluation order depend on the sequence in which the conditions
 * happened to be created, and it means the first condition — the one allowed to
 * have no AND/OR link — is not necessarily the one the editor thinks it is.
 *
 * Harmless in a pure AND chain, so this is a warning rather than an error. In a
 * chain containing an OR it can change the outcome, and the check says so.
 */
class DuplicateWeights extends AbstractCheck {

  public function getName(): string {
    return 'duplicate_condition_weights';
  }

  public function getTitle(): string {
    return 'Conditions with the same weight';
  }

  public function getDescription(): string {
    return 'Equal weights leave the evaluation order to the row id. Give each condition its own '
      . 'weight so the order is explicit and stable.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_CORRECTNESS;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getActiveRules() as $rule) {
      $conditions = Inventory::activeConditions($rule);
      if (count($conditions) < 2) {
        continue;
      }

      $byWeight = [];
      $hasOr = FALSE;
      foreach ($conditions as $condition) {
        $byWeight[(int) $condition['weight']][] = $condition;
        if (strtoupper((string) $condition['condition_link']) === 'OR') {
          $hasOr = TRUE;
        }
      }

      foreach ($byWeight as $weight => $sharing) {
        if (count($sharing) < 2) {
          continue;
        }

        $labels = array_map(function ($condition) {
          return $condition['label'] ?: $this->shortClass((string) $condition['class_name']);
        }, $sharing);

        $findings[] = $this->finding($hasOr ? Finding::SEVERITY_ERROR : Finding::SEVERITY_WARNING, $rule, sprintf(
          '%d conditions share weight %d, so their order depends on their row id: %s.',
          count($sharing), $weight, implode(', ', $labels)
        ))
          ->withHint($hasOr
            ? 'This rule mixes AND and OR, so the evaluation order decides the outcome. Give each '
              . 'condition an explicit weight and check that the result is still what you intend.'
            : 'Give each condition its own weight. In an all-AND rule the outcome does not change, '
              . 'but the order becomes explicit — and the condition that is allowed to have no '
              . 'AND/OR link becomes unambiguous.')
          ->withDetails([
            'Trigger'    => $rule['trigger_label'],
            'Weight'     => $weight,
            'Conditions' => implode(', ', $labels),
            'Chain'      => $hasOr ? 'contains OR — order affects the outcome' : 'all AND',
          ]);
      }
    }

    return $findings;
  }

}
