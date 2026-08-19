<?php

namespace Civi\Civirulesoptimize\Fixer;

use Civi\Civirulesoptimize\Inventory;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Move a cheap condition in front of an expensive one by swapping their weights.
 *
 * WHY A SWAP AND NOT "PUT IT AT WEIGHT n-1". Because weights are unique across
 * the whole table, and on a real site the number just below the expensive
 * condition almost always belongs to a different rule. Taking it would create a
 * duplicate, and a duplicate is what wakes up correctDuplicateWeights() and
 * renumbers half the table. A swap puts no new number into circulation: the two
 * conditions exchange values that were already there, so the invariant survives
 * untouched.
 *
 * The swap runs in three steps through a temporary weight, because for a moment
 * in the middle both rows would otherwise hold the same value.
 *
 * SAFETY. Only offered for chains where every link after the first is AND. In an
 * all-AND chain the order decides how quickly evaluation stops, never the
 * outcome. If the expensive condition was the first one, it had no link and now
 * needs one — the fixer adds AND in the same transaction, because without it the
 * rule would go silently dead, which is precisely the failure this extension
 * exists to find.
 */
class SwapConditionWeights extends AbstractFixer {

  public function getName(): string {
    return 'swap_condition_weights';
  }

  /**
   * A button says what pressing it does.
   *
   * "Evaluate the cheap condition first" describes the goal, and on a button
   * that reads as an instruction to go and check something before fixing
   * anything. What the button actually does is swap two weights.
   */
  public function getLabel(): string {
    return E::ts('Swap these two conditions');
  }

  public function preview(array $params): array {
    [$expensive, $cheap] = $this->loadPair($params);

    $lines = [
      sprintf('civirule_rule_condition %d (%s): weight %d → %d',
        $cheap['id'], $cheap['label'], $cheap['weight'], $expensive['weight']),
      sprintf('civirule_rule_condition %d (%s): weight %d → %d',
        $expensive['id'], $expensive['label'], $expensive['weight'], $cheap['weight']),
    ];
    if (empty($expensive['condition_link'])) {
      $lines[] = sprintf('civirule_rule_condition %d (%s): condition_link NULL → "AND" '
        . '(required once it is no longer the first condition)',
        $expensive['id'], $expensive['label']);
    }
    return $lines;
  }

  protected function validateParams(array $params): void {
    [$expensive, $cheap] = $this->loadPair($params);

    if ($expensive['rule_id'] !== $cheap['rule_id']) {
      throw new \CRM_Core_Exception('Both conditions must belong to the same rule');
    }
    if ($cheap['weight'] <= $expensive['weight']) {
      throw new \CRM_Core_Exception(
        'The cheap condition is already evaluated first — nothing to swap.');
    }

    // Re-read the chain: never reorder anything containing an OR.
    $dao = \CRM_Core_DAO::executeQuery('
      SELECT condition_link FROM civirule_rule_condition
      WHERE rule_id = %1 AND is_active = 1
      ORDER BY weight ASC, id ASC', [1 => [$expensive['rule_id'], 'Integer']]);
    $position = 0;
    while ($dao->fetch()) {
      $position++;
      if ($position === 1) {
        continue;
      }
      if (strtoupper((string) $dao->condition_link) !== 'AND') {
        throw new \CRM_Core_Exception(
          'This rule does not use AND for every condition. Reordering it could change what the '
          . 'rule means, so it has to be done by hand.');
      }
    }
  }

  protected function apply(array $params): void {
    [$expensive, $cheap] = $this->loadPair($params);

    // A temporary value that is certainly free, so the two rows never collide.
    $temporary = (int) \CRM_Core_DAO::singleValueQuery(
      'SELECT COALESCE(MAX(weight), 0) + 1000 FROM civirule_rule_condition');

    $this->setColumn('civirule_rule_condition', $expensive['id'], 'weight', $temporary);
    $this->setColumn('civirule_rule_condition', $cheap['id'], 'weight', $expensive['weight']);
    $this->setColumn('civirule_rule_condition', $expensive['id'], 'weight', $cheap['weight']);

    // The expensive condition is no longer first, so it needs a link. Without
    // this the rule would evaluate to FALSE for ever after.
    if (empty($expensive['condition_link'])) {
      $this->setColumn('civirule_rule_condition', $expensive['id'], 'condition_link', 'AND');
    }
  }

  /**
   * @return array{0: array, 1: array} the expensive condition and the cheap one
   */
  private function loadPair(array $params): array {
    foreach (['expensive_id', 'cheap_id'] as $key) {
      if (empty($params[$key])) {
        throw new \CRM_Core_Exception($key . ' is required');
      }
    }
    return [
      $this->loadCondition((int) $params['expensive_id']),
      $this->loadCondition((int) $params['cheap_id']),
    ];
  }

  private function loadCondition(int $id): array {
    $dao = \CRM_Core_DAO::executeQuery('
      SELECT rc.id, rc.rule_id, rc.weight, rc.condition_link, rc.is_active,
             c.label AS condition_label, c.class_name
      FROM civirule_rule_condition rc
      LEFT JOIN civirule_condition c ON c.id = rc.condition_id
      WHERE rc.id = %1', [1 => [$id, 'Integer']]);
    if (!$dao->fetch()) {
      throw new \CRM_Core_Exception(sprintf('Rule condition %d does not exist', $id));
    }
    if (empty($dao->is_active)) {
      throw new \CRM_Core_Exception(sprintf('Rule condition %d is disabled', $id));
    }
    return [
      'id'             => (int) $dao->id,
      'rule_id'        => (int) $dao->rule_id,
      'weight'         => (int) $dao->weight,
      'condition_link' => $dao->condition_link,
      'label'          => $dao->condition_label ?: $dao->class_name,
    ];
  }

}
