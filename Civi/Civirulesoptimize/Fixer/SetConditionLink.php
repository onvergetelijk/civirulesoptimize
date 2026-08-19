<?php

namespace Civi\Civirulesoptimize\Fixer;

use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Give a condition the AND/OR link it is missing.
 *
 * This is the repair for the silent-death case: a condition after the first one
 * whose empty or unrecognised link makes the engine abandon the whole rule.
 *
 * AND is the safe default and the only value offered. It restores the reading
 * the rule almost certainly had when it was built — every condition must hold —
 * and it cannot make a rule fire where it did not fire before: an AND can only
 * ever narrow. Choosing OR would widen the rule, and widening is a decision for
 * a person, not for a repair button.
 */
class SetConditionLink extends AbstractFixer {

  public function getName(): string {
    return 'set_condition_link';
  }

  public function getLabel(): string {
    return E::ts('Set link to AND');
  }

  public function preview(array $params): array {
    $row = $this->loadCondition((int) ($params['rule_condition_id'] ?? 0));
    return [
      sprintf('civirule_rule_condition %d (rule %d, %s): condition_link %s → %s',
        $row['id'], $row['rule_id'], $row['condition_label'] ?: $row['class_name'],
        $row['condition_link'] === NULL ? 'NULL' : '"' . $row['condition_link'] . '"',
        '"' . ($params['condition_link'] ?? 'AND') . '"'),
    ];
  }

  protected function validateParams(array $params): void {
    if (empty($params['rule_condition_id'])) {
      throw new \CRM_Core_Exception('rule_condition_id is required');
    }
    $link = strtoupper((string) ($params['condition_link'] ?? 'AND'));
    if (!in_array($link, ['AND', 'OR'], TRUE)) {
      throw new \CRM_Core_Exception('condition_link must be AND or OR');
    }

    $row = $this->loadCondition((int) $params['rule_condition_id']);

    // Refuse to put a link on the first condition: the engine expects NULL
    // there, and writing one would be a change with no purpose.
    $earlier = (int) \CRM_Core_DAO::singleValueQuery('
      SELECT COUNT(*) FROM civirule_rule_condition
      WHERE rule_id = %1 AND is_active = 1 AND (weight < %2 OR (weight = %2 AND id < %3))',
      [
        1 => [(int) $row['rule_id'], 'Integer'],
        2 => [(int) $row['weight'], 'Integer'],
        3 => [(int) $row['id'], 'Integer'],
      ]);
    if ($earlier === 0) {
      throw new \CRM_Core_Exception(
        'This is the first condition of its rule. The engine always evaluates that one and ignores '
        . 'its link, so there is nothing to fix here.');
    }
  }

  protected function apply(array $params): void {
    $link = strtoupper((string) ($params['condition_link'] ?? 'AND'));
    $this->setColumn('civirule_rule_condition', (int) $params['rule_condition_id'], 'condition_link', $link);
  }

  private function loadCondition(int $id): array {
    $dao = \CRM_Core_DAO::executeQuery('
      SELECT rc.id, rc.rule_id, rc.weight, rc.condition_link, c.label AS condition_label, c.class_name
      FROM civirule_rule_condition rc
      LEFT JOIN civirule_condition c ON c.id = rc.condition_id
      WHERE rc.id = %1', [1 => [$id, 'Integer']]);
    if (!$dao->fetch()) {
      throw new \CRM_Core_Exception(sprintf('Rule condition %d does not exist', $id));
    }
    return [
      'id'              => (int) $dao->id,
      'rule_id'         => (int) $dao->rule_id,
      'weight'          => (int) $dao->weight,
      'condition_link'  => $dao->condition_link,
      'condition_label' => $dao->condition_label,
      'class_name'      => $dao->class_name,
    ];
  }

}
