<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Shared plumbing for checks: the rule inventory and a few query helpers.
 *
 * Every check needs roughly the same picture of the CiviRules configuration —
 * rules with their trigger, conditions and actions — and running that query
 * once per check would be wasteful on a site with hundreds of rules. The
 * inventory is therefore built once and handed to every check.
 *
 * Note on table names: the CiviRules tables have NO `civicrm_` prefix. They are
 * `civirule_rule`, `civirule_rule_condition`, `civirule_rule_action`,
 * `civirule_condition`, `civirule_action`, `civirule_trigger`, `civirule_rule_log`.
 */
abstract class AbstractCheck implements CheckInterface {

  /**
   * @var \Civi\Civirulesoptimize\Inventory
   */
  protected $inventory;

  public function __construct(\Civi\Civirulesoptimize\Inventory $inventory) {
    $this->inventory = $inventory;
  }

  public function getGroup(): string {
    return Analyzer::GROUP_CORRECTNESS;
  }

  public function getDescription(): string {
    return '';
  }

  /**
   * Convenience: build a finding that is already tied to a rule.
   */
  protected function finding(string $severity, array $rule, string $message): Finding {
    return Finding::create($this->getName(), $severity, $message)
      ->forRule((int) $rule['id'], $rule['label']);
  }

  /**
   * The link an administrator needs to go and look at the rule themselves.
   */
  protected function ruleUrl(int $ruleId): string {
    return \CRM_Utils_System::url('civicrm/civirule/form/rule', ['action' => 'update', 'id' => $ruleId]);
  }

  /**
   * Human-readable class name: strips the CiviRules namespace prefixes that
   * make every line in the dashboard start with the same 25 characters.
   */
  protected function shortClass(string $className): string {
    return preg_replace('/^CRM_(CivirulesConditions|CivirulesActions|Civirules)_/', '', $className);
  }

  /**
   * @param string $singular
   * @param string $plural
   * @param int $count
   */
  protected function pluralize(int $count, string $singular, string $plural): string {
    return $count === 1 ? E::ts($singular, [1 => $count]) : E::ts($plural, [1 => $count]);
  }

}
