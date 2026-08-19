<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * A condition link that is neither AND nor OR.
 *
 * The sibling of MissingConditionLink: same default branch in
 * CRM_Civirules_Engine::areConditionsValid(), same silent death, but here the
 * value is present and simply not one the engine understands — usually the
 * result of a hand-edited database row or an import from another site.
 */
class UnknownConditionLink extends AbstractCheck {

  public function getName(): string {
    return 'unknown_condition_link';
  }

  public function getTitle(): string {
    return 'Rule can never fire: unrecognised AND/OR value';
  }

  public function getDescription(): string {
    return 'The engine only understands AND and OR. Any other value takes the same path as a '
      . 'missing link: the rule is set to FALSE and never fires.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_CORRECTNESS;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getActiveRules() as $rule) {
      $conditions = Inventory::activeConditions($rule);
      foreach (array_slice($conditions, 1) as $position => $condition) {
        $link = $condition['condition_link'];
        if (empty($link) || in_array(strtoupper((string) $link), ['AND', 'OR'], TRUE)) {
          continue;
        }

        $findings[] = $this->finding(Finding::SEVERITY_CRITICAL, $rule, sprintf(
          'Condition %d has link "%s", which the engine does not recognise. The rule never fires.',
          $position + 2, $link
        ))
          ->withHint('Set the link to AND or OR. Anything else is treated as an error.')
          ->withDetails([
            'Trigger'   => $rule['trigger_label'],
            'Condition' => $condition['label'] ?: $this->shortClass((string) $condition['class_name']),
            'Link value' => var_export($link, TRUE),
          ])
          ->withFix('set_condition_link', [
            'rule_condition_id' => $condition['id'],
            'condition_link'    => 'AND',
          ], 'Replace the unrecognised value with AND.');
      }
    }

    return $findings;
  }

}
