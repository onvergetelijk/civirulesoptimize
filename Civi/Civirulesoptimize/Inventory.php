<?php

namespace Civi\Civirulesoptimize;

/**
 * The CiviRules configuration, loaded once and handed to every check.
 *
 * Three queries, no N+1: one for the rules with their trigger, one for all
 * conditions and one for all actions. On a site with 300 rules that is the
 * difference between three queries and nine hundred.
 *
 * Conditions arrive sorted the way the engine reads them —
 * `ORDER BY weight ASC, id ASC`, matching CRM_Civirules_BAO_CiviRulesRuleCondition —
 * so a check can rely on `$rule['conditions'][0]` being the one that is always
 * evaluated first.
 */
class Inventory {

  /**
   * @var array rule id => rule, each with 'conditions' and 'actions'
   */
  private $rules;

  /**
   * @var array rule id => rule, only the ones that CiviRules will actually load
   */
  private $activeRules;

  /**
   * @var array class_name => number of times a firing has been logged, lazily loaded
   */
  private $fireCounts;

  public static function build(): self {
    $self = new static();
    $self->rules = $self->loadRules();
    $self->activeRules = array_filter($self->rules, function ($rule) {
      return !empty($rule['is_active']);
    });
    return $self;
  }

  /**
   * Every rule, active or not.
   *
   * @return array
   */
  public function getRules(): array {
    return $this->rules;
  }

  /**
   * Only the rules CiviRules loads on a write.
   *
   * Inactive rules cost nothing at runtime: findRulesByObjectNameAndOp() filters
   * on `is_active = 1 AND cron = 0` before it builds a single trigger object.
   * Most checks therefore only care about these.
   *
   * @return array
   */
  public function getActiveRules(): array {
    return $this->activeRules;
  }

  /**
   * Active rules that hang off a post-trigger, i.e. the ones that run inside a
   * write and make it slower. Cron rules run on their own time.
   *
   * @return array
   */
  public function getWritePathRules(): array {
    return array_filter($this->activeRules, function ($rule) {
      return empty($rule['trigger_cron']);
    });
  }

  /**
   * Rules sharing a trigger, keyed by trigger id. Useful for "how crowded is
   * this trigger" style checks.
   *
   * @return array
   */
  public function getRulesByTrigger(): array {
    $byTrigger = [];
    foreach ($this->getWritePathRules() as $rule) {
      $byTrigger[$rule['trigger_id']][] = $rule;
    }
    return $byTrigger;
  }

  /**
   * How often each rule has fired, ever, from civirule_rule_log.
   *
   * @return array rule id => ['count' => int, 'last' => string|null]
   */
  public function getFireStats(): array {
    if ($this->fireCounts === NULL) {
      $this->fireCounts = [];
      $dao = \CRM_Core_DAO::executeQuery('
        SELECT rule_id, COUNT(*) AS n, MAX(log_date) AS last_fired
        FROM civirule_rule_log
        GROUP BY rule_id');
      while ($dao->fetch()) {
        $this->fireCounts[(int) $dao->rule_id] = [
          'count' => (int) $dao->n,
          'last'  => $dao->last_fired,
        ];
      }
    }
    return $this->fireCounts;
  }

  /**
   * @return array ['count' => int, 'last' => string|null]
   */
  public function getFireStatsForRule(int $ruleId): array {
    $stats = $this->getFireStats();
    return $stats[$ruleId] ?? ['count' => 0, 'last' => NULL];
  }

  private function loadRules(): array {
    $rules = [];
    $dao = \CRM_Core_DAO::executeQuery('
      SELECT r.id, r.name, r.label, r.is_active, r.created_date, r.trigger_id,
             t.label AS trigger_label, t.name AS trigger_name, t.object_name, t.op,
             t.cron AS trigger_cron, t.class_name AS trigger_class, t.is_active AS trigger_is_active
      FROM civirule_rule r
      LEFT JOIN civirule_trigger t ON t.id = r.trigger_id
      ORDER BY r.id');
    while ($dao->fetch()) {
      $rules[(int) $dao->id] = [
        'id'                => (int) $dao->id,
        'name'              => $dao->name,
        'label'             => $dao->label,
        'is_active'         => (int) $dao->is_active,
        'created_date'      => $dao->created_date,
        'trigger_id'        => (int) $dao->trigger_id,
        'trigger_label'     => $dao->trigger_label,
        'trigger_name'      => $dao->trigger_name,
        'trigger_object'    => $dao->object_name,
        'trigger_op'        => $dao->op,
        'trigger_cron'      => (int) $dao->trigger_cron,
        'trigger_class'     => $dao->trigger_class,
        'trigger_is_active' => $dao->trigger_is_active === NULL ? NULL : (int) $dao->trigger_is_active,
        'conditions'        => [],
        'actions'           => [],
      ];
    }

    // Same ordering the engine uses, so position 0 really is the first condition.
    $dao = \CRM_Core_DAO::executeQuery('
      SELECT rc.id, rc.rule_id, rc.condition_id, rc.condition_link, rc.condition_params,
             rc.is_active, rc.weight,
             c.label AS condition_label, c.name AS condition_name, c.class_name,
             c.is_active AS condition_is_active
      FROM civirule_rule_condition rc
      LEFT JOIN civirule_condition c ON c.id = rc.condition_id
      ORDER BY rc.rule_id, rc.weight ASC, rc.id ASC');
    while ($dao->fetch()) {
      if (!isset($rules[(int) $dao->rule_id])) {
        continue;
      }
      $rules[(int) $dao->rule_id]['conditions'][] = [
        'id'                  => (int) $dao->id,
        'condition_id'        => (int) $dao->condition_id,
        'condition_link'      => $dao->condition_link,
        'condition_params'    => $dao->condition_params,
        'is_active'           => (int) $dao->is_active,
        'weight'              => (int) $dao->weight,
        'label'               => $dao->condition_label,
        'name'                => $dao->condition_name,
        'class_name'          => $dao->class_name,
        'condition_is_active' => $dao->condition_is_active === NULL ? NULL : (int) $dao->condition_is_active,
      ];
    }

    $dao = \CRM_Core_DAO::executeQuery('
      SELECT ra.id, ra.rule_id, ra.action_id, ra.action_params, ra.delay,
             ra.ignore_condition_with_delay, ra.is_active, ra.weight,
             a.label AS action_label, a.name AS action_name, a.class_name,
             a.is_active AS action_is_active
      FROM civirule_rule_action ra
      LEFT JOIN civirule_action a ON a.id = ra.action_id
      ORDER BY ra.rule_id, ra.weight ASC, ra.id ASC');
    while ($dao->fetch()) {
      if (!isset($rules[(int) $dao->rule_id])) {
        continue;
      }
      $rules[(int) $dao->rule_id]['actions'][] = [
        'id'                          => (int) $dao->id,
        'action_id'                   => (int) $dao->action_id,
        'action_params'               => $dao->action_params,
        'delay'                       => $dao->delay,
        'ignore_condition_with_delay' => (int) $dao->ignore_condition_with_delay,
        'is_active'                   => (int) $dao->is_active,
        'weight'                      => (int) $dao->weight,
        'label'                       => $dao->action_label,
        'name'                        => $dao->action_name,
        'class_name'                  => $dao->class_name,
        'action_is_active'            => $dao->action_is_active === NULL ? NULL : (int) $dao->action_is_active,
      ];
    }

    return $rules;
  }

  /**
   * Only the conditions the engine will evaluate, in engine order.
   *
   * @return array
   */
  public static function activeConditions(array $rule): array {
    return array_values(array_filter($rule['conditions'], function ($condition) {
      return !empty($condition['is_active']);
    }));
  }

  /**
   * @return array
   */
  public static function activeActions(array $rule): array {
    return array_values(array_filter($rule['actions'], function ($action) {
      return !empty($action['is_active']);
    }));
  }

  /**
   * CiviRules stores condition and action parameters as a PHP-serialized array.
   * Older rows can hold something else entirely, so never let a broken value
   * take the dashboard down with it.
   */
  public static function unserializeParams($params): array {
    if (is_array($params)) {
      return $params;
    }
    if (empty($params) || !is_string($params)) {
      return [];
    }
    $result = @unserialize($params, ['allowed_classes' => FALSE]);
    return is_array($result) ? $result : [];
  }

}
