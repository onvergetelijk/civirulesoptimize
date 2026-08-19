<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\ConditionCost;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * An expensive condition evaluated before a cheap one that could rule it out.
 *
 * CiviRules evaluates conditions in weight order and stops at the first FALSE
 * in an AND chain. So the order is free to choose, and the cheapest, most
 * selective condition belongs at the front: everything behind it is then only
 * paid for on the writes that actually matter.
 *
 * The cost of getting this wrong is not theoretical. On the reference
 * installation twelve rules evaluated an API-calling condition (15.75 ms, four
 * queries) before a condition that reads the activity type straight from the
 * trigger data (0.001 ms). Since only 5.5% of activity writes had one of the
 * types those rules cared about, 94.5% of that work was thrown away — 218 ms
 * and 44 queries on every single activity edit.
 *
 * Only AND chains are reported. In a chain with an OR, reordering changes the
 * meaning rather than just the speed, and that is a decision for a human.
 */
class ExpensiveConditionFirst extends AbstractCheck {

  /**
   * Below this, reordering is not worth anybody's attention.
   *
   * Without a floor the check reports every rule where a condition costing
   * 0.1 ms sits in front of one costing 0.001 ms — technically true, worth
   * nothing, and enough of them to bury the cases that pay for themselves. On
   * the reference site the floor is the difference between 30 findings and the
   * handful that actually matter.
   */
  const MIN_SAVING_MS = 1.0;

  public function getName(): string {
    return 'expensive_condition_first';
  }

  public function getTitle(): string {
    return 'Cheap condition evaluated after an expensive one';
  }

  public function getDescription(): string {
    return 'CiviRules evaluates a rule\'s conditions in weight order and stops at the first one '
      . 'that fails. The order is yours to choose, and it decides how much work happens on every '
      . 'single save of that entity — not just on the saves where the rule actually fires.'
      . "\n\n"
      . 'The findings below are rules where a condition that calls the API is evaluated before a '
      . 'condition that could have ruled the rule out for a thousandth of the cost. Every write '
      . 'that the cheap condition rejects is currently paying for the expensive one first.'
      . "\n\n"
      . 'The fix swaps the weights of the two conditions, and nothing else. In a chain where every '
      . 'condition must be true, the order decides how soon evaluation stops, never the outcome — '
      . 'so the rule keeps behaving exactly as it does now. Rules containing an OR are left alone: '
      . 'there the order can change the answer, and that is a decision for a person.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_PERFORMANCE;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getWritePathRules() as $rule) {
      $conditions = Inventory::activeConditions($rule);
      if (count($conditions) < 2) {
        continue;
      }

      // Reordering an OR chain changes what the rule means. Leave it alone.
      foreach (array_slice($conditions, 1) as $condition) {
        if (strtoupper((string) $condition['condition_link']) !== 'AND') {
          continue 2;
        }
      }

      $first = $conditions[0];
      $firstTier = ConditionCost::tier((string) $first['class_name']);
      if ($firstTier === ConditionCost::TIER_FREE) {
        continue;
      }

      // Is there a cheaper condition further down that could have ruled this
      // rule out before the expensive one ran?
      $cheaper = NULL;
      $cheaperPosition = NULL;
      foreach (array_slice($conditions, 1) as $position => $condition) {
        if (ConditionCost::tier((string) $condition['class_name']) < $firstTier) {
          $cheaper = $condition;
          $cheaperPosition = $position + 2;
          break;
        }
      }
      if (!$cheaper) {
        continue;
      }

      $saving = ConditionCost::milliseconds((string) $first['class_name'])
        - ConditionCost::milliseconds((string) $cheaper['class_name']);
      if ($saving < self::MIN_SAVING_MS) {
        continue;
      }

      $findings[] = $this->finding(Finding::SEVERITY_WARNING, $rule, sprintf(
        '%s (%s) is evaluated first, before %s (%s) which could rule the rule out for a fraction of the cost.',
        $first['label'] ?: $this->shortClass((string) $first['class_name']),
        ConditionCost::describe((string) $first['class_name']),
        $cheaper['label'] ?: $this->shortClass((string) $cheaper['class_name']),
        ConditionCost::describe((string) $cheaper['class_name'])
      ))
        ->withHint(sprintf('Swap the two so the cheap condition runs first. Every write on this '
          . 'trigger that the cheap condition rejects then skips the expensive one — at least %.1f ms '
          . 'per write for each rejection, and more where the expensive condition loads a whole '
          . 'entity. The rule keeps behaving exactly the same: in an AND chain the order decides how '
          . 'soon evaluation stops, not the outcome.', max($saving, 0)))
        ->withDetails([
          'Trigger'            => $rule['trigger_label'],
          'Evaluated first'    => sprintf('%s — %s',
            $this->shortClass((string) $first['class_name']), ConditionCost::describe((string) $first['class_name'])),
          'Cheaper condition'  => sprintf('%s — %s (position %d)',
            $this->shortClass((string) $cheaper['class_name']), ConditionCost::describe((string) $cheaper['class_name']),
            $cheaperPosition),
          'Estimated saving'   => sprintf('at least %.1f ms per write that the cheap condition rejects', max($saving, 0)),
          'Conditions in rule' => count($conditions),
        ])
        ->withSaving($saving)
        ->withFix('swap_condition_weights', [
          'rule_id'        => (int) $rule['id'],
          'expensive_id'   => $first['id'],
          'cheap_id'       => $cheaper['id'],
        ], sprintf('Swap the weights of these two conditions so "%s" is evaluated first. '
          . 'No other rule is touched.',
          $cheaper['label'] ?: $this->shortClass((string) $cheaper['class_name'])));
    }

    return $findings;
  }

}
