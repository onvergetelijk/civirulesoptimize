<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * A condition after the first one that has no AND/OR link.
 *
 * This is the quietest way a CiviRules rule can die. The engine always
 * evaluates the first condition, then switches on `condition_link` for every
 * one after it (CRM_Civirules_Engine::areConditionsValid()). An empty link
 * falls through to the default branch, which logs
 * "has invalid condition_link operator" and sets the whole rule to FALSE.
 *
 * Nothing else shows it. The rule stays enabled, the UI looks normal, the
 * conditions look right — the rule simply never fires again. It typically
 * happens when conditions are added by cloning a rule or by a script that
 * leaves `weight` at 0 and `condition_link` empty.
 */
class MissingConditionLink extends AbstractCheck {

  public function getName(): string {
    return 'missing_condition_link';
  }

  public function getTitle(): string {
    return 'Rule can never fire: condition without AND/OR';
  }

  public function getDescription(): string {
    return 'This is the quietest way a CiviRules rule can die. The engine always evaluates the '
      . 'first condition, then switches on the AND/OR link for every condition after it. An empty '
      . 'link falls through to the default branch, which logs a message nobody reads and sets the '
      . 'whole rule to FALSE.'
      . "\n\n"
      . 'Nothing else shows it. The rule stays enabled, the rules screen looks normal, the '
      . 'conditions look right — and the rule has simply not fired since. It usually happens when '
      . 'conditions are added by cloning a rule, or by a script that leaves the link empty.'
      . "\n\n"
      . 'The fix sets the link to AND, which restores the reading the rule almost certainly had '
      . 'when it was built: every condition must hold. AND can only ever narrow a rule, so it '
      . 'cannot make one fire where it did not before. Do check what these rules were supposed to '
      . 'be doing in the meantime — whatever it was, it has not happened.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_CORRECTNESS;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getActiveRules() as $rule) {
      $conditions = Inventory::activeConditions($rule);
      // The first condition is allowed to have no link — it is always evaluated.
      foreach (array_slice($conditions, 1) as $position => $condition) {
        if (!empty($condition['condition_link'])) {
          continue;
        }

        $stats = $this->inventory->getFireStatsForRule((int) $rule['id']);
        $findings[] = $this->finding(Finding::SEVERITY_CRITICAL, $rule, sprintf(
          'Condition %d of %d (%s) has no AND/OR, so this rule always evaluates to FALSE and never fires.',
          $position + 2, count($conditions), $condition['label'] ?: $this->shortClass((string) $condition['class_name'])
        ))
          ->withHint('Set the link to AND if every condition has to be true (the usual case), or to OR '
            . 'if any of them may be. Check the rule afterwards: it has not been firing, so whatever it '
            . 'was supposed to do has not happened in the meantime.')
          ->withDetails([
            'Trigger'          => $rule['trigger_label'],
            'Condition'        => $condition['label'] ?: $this->shortClass((string) $condition['class_name']),
            'Position'         => sprintf('%d of %d (weight %d)', $position + 2, count($conditions), $condition['weight']),
            'Times fired ever' => $stats['count'],
            'Last fired'       => $stats['last'] ?: 'never',
          ])
          ->withFix('set_condition_link', [
            'rule_condition_id' => $condition['id'],
            'condition_link'    => 'AND',
          ], sprintf('Set the AND/OR link of this condition to AND, so the engine evaluates it '
            . 'together with the condition before it instead of aborting on it.'));
      }
    }

    return $findings;
  }

}
