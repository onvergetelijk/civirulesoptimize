<?php

namespace Civi\Civirulesoptimize\Fixer;

use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Switch off a rule that has nothing to do.
 *
 * Only offered where a rule has no enabled action: disabling it then removes
 * work from the write path without removing behaviour, because there is no
 * behaviour left to remove. The fixer re-checks that itself rather than
 * trusting the finding it came from — findings are rendered from a snapshot,
 * and somebody may have enabled an action in the meantime.
 *
 * Inactive rules are never loaded by the engine
 * (findRulesByObjectNameAndOp() filters on is_active = 1), so this genuinely
 * takes the condition evaluation off every write of that entity.
 */
class DisableRule extends AbstractFixer {

  public function getName(): string {
    return 'disable_rule';
  }

  public function getLabel(): string {
    return E::ts('Disable this rule');
  }

  public function preview(array $params): array {
    $rule = $this->loadRule((int) ($params['rule_id'] ?? 0));
    return [
      sprintf('civirule_rule %d (%s): is_active 1 → 0', $rule['id'], $rule['label']),
    ];
  }

  protected function validateParams(array $params): void {
    $rule = $this->loadRule((int) ($params['rule_id'] ?? 0));
    if (empty($rule['is_active'])) {
      throw new \CRM_Core_Exception('This rule is already disabled.');
    }

    $activeActions = (int) \CRM_Core_DAO::singleValueQuery(
      'SELECT COUNT(*) FROM civirule_rule_action WHERE rule_id = %1 AND is_active = 1',
      [1 => [$rule['id'], 'Integer']]);
    if ($activeActions > 0) {
      throw new \CRM_Core_Exception(sprintf(
        'This rule now has %d enabled action(s), so disabling it would change what your site does. '
        . 'Re-run the analysis and decide again.', $activeActions));
    }
  }

  protected function apply(array $params): void {
    $this->setColumn('civirule_rule', (int) $params['rule_id'], 'is_active', 0);
  }

  private function loadRule(int $id): array {
    $dao = \CRM_Core_DAO::executeQuery(
      'SELECT id, label, is_active FROM civirule_rule WHERE id = %1', [1 => [$id, 'Integer']]);
    if (!$dao->fetch()) {
      throw new \CRM_Core_Exception(sprintf('Rule %d does not exist', $id));
    }
    return ['id' => (int) $dao->id, 'label' => $dao->label, 'is_active' => (int) $dao->is_active];
  }

}
