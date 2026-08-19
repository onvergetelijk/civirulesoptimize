<?php

namespace Civi\Civirulesoptimize\Fixer;

use Civi\Civirulesoptimize\UndoLog;

/**
 * Base class for repairs.
 *
 * WHY EVERY FIXER USES DIRECT SQL AND NOT APIv4.
 *
 * This looks wrong for CiviCRM code, so it needs saying plainly.
 * CRM_Civirules_BAO_CiviRulesRuleCondition::self_hook_civicrm_post() runs on
 * every save of a rule condition and calls
 * CRM_Utils_Weight::correctDuplicateWeights() over the ENTIRE table, not just
 * the rule being edited. Measured on a site with 1,356 conditions
 * (2026-08-19): changing the weight of two conditions through APIv4 renumbered
 * more than 300 rows belonging to unrelated rules, and in one rule that
 * renumbering changed the evaluation order — the exact thing the fix was
 * supposed to make safe.
 *
 * A tool that repairs one rule must not quietly rewrite two hundred others. So
 * fixers write the specific rows they mean to write, and take on the two jobs
 * that hook would otherwise have done:
 *
 *  - keep `weight` unique table-wide (the swap strategy does this by
 *    construction: it puts no new numbers into circulation);
 *  - keep `condition_link` valid, i.e. NULL on the first condition of a rule
 *    and AND/OR on every one after it.
 *
 * Both are verified after every fix by verify().
 */
abstract class AbstractFixer implements FixerInterface {

  /**
   * @var array the rows changed so far, for the undo log
   */
  protected $changes = [];

  /**
   * The rule this fix belongs to.
   *
   * Not every fixer is handed a rule_id — the condition-link fixer only gets a
   * rule_condition_id — so it is resolved from whatever the fixer does know,
   * and the verification below then has a rule to check.
   *
   * @var int|null
   */
  protected $ruleId;

  /**
   * Duplicate weights present before the fix, so verify() can tell an existing
   * problem from one this fix would create.
   *
   * @var int|null
   */
  private $duplicateWeightsBefore;

  /**
   * Record and apply one column change.
   *
   * Everything a fixer writes goes through here, so the undo log is complete
   * by construction rather than by the author remembering to add to it.
   */
  protected function setColumn(string $table, int $id, string $column, $newValue): void {
    $old = \CRM_Core_DAO::singleValueQuery(
      sprintf('SELECT `%s` FROM `%s` WHERE id = %%1', $column, $table),
      [1 => [$id, 'Integer']]
    );

    if ($newValue === NULL) {
      \CRM_Core_DAO::executeQuery(
        sprintf('UPDATE `%s` SET `%s` = NULL WHERE id = %%1', $table, $column),
        [1 => [$id, 'Integer']]
      );
    }
    else {
      \CRM_Core_DAO::executeQuery(
        sprintf('UPDATE `%s` SET `%s` = %%1 WHERE id = %%2', $table, $column),
        [
          1 => [$newValue, is_int($newValue) ? 'Integer' : 'String'],
          2 => [$id, 'Integer'],
        ]
      );
    }

    $this->changes[] = [
      'table'  => $table,
      'id'     => $id,
      'column' => $column,
      'old'    => $old,
      'new'    => $newValue,
    ];
  }

  /**
   * @return array
   */
  public function getChanges(): array {
    return $this->changes;
  }

  /**
   * Run the fix inside a transaction, log it, and verify the result.
   *
   * @throws \CRM_Core_Exception when the fix or its verification fails; the
   *   transaction is rolled back and nothing is logged.
   */
  public function run(array $params, string $description, ?string $checkName = NULL, ?string $batch = NULL): int {
    $this->validateParams($params);
    $this->ruleId = $this->resolveRuleId($params);
    $this->duplicateWeightsBefore = $this->countDuplicateWeights();

    $transaction = new \CRM_Core_Transaction();
    try {
      $this->apply($params);
      $problems = $this->verify($params);
      if ($problems) {
        throw new \CRM_Core_Exception(
          'Refusing to keep this change — verification failed: ' . implode('; ', $problems));
      }
    }
    catch (\Throwable $e) {
      $transaction->rollback();
      throw new \CRM_Core_Exception($e->getMessage(), 0, [], $e);
    }

    $undoId = UndoLog::record(
      $this->getName(),
      $checkName,
      $this->ruleId,
      $description,
      $this->changes,
      $batch
    );
    $transaction->commit();

    // The engine caches trigger objects per request, so nothing needs flushing
    // for the next request to see this. Clear it anyway: a long-running CLI
    // process that applies several fixes in a row would otherwise keep reading
    // the configuration it had at the start.
    unset(\Civi::$statics['CRM_Civirules_BAO_CiviRulesRule']);
    unset(\Civi::$statics['CRM_Civirules_BAO_Rule']);

    return $undoId;
  }

  /**
   * Check that the parameters are the ones this fixer expects.
   *
   * @throws \CRM_Core_Exception
   */
  abstract protected function validateParams(array $params): void;

  /**
   * Do the work. Called inside a transaction.
   */
  abstract protected function apply(array $params): void;

  /**
   * Which rule does this fix concern?
   *
   * Either the caller says so, or it follows from the condition being changed.
   */
  protected function resolveRuleId(array $params): ?int {
    if (!empty($params['rule_id'])) {
      return (int) $params['rule_id'];
    }
    foreach (['rule_condition_id', 'expensive_id', 'cheap_id'] as $key) {
      if (empty($params[$key])) {
        continue;
      }
      $ruleId = \CRM_Core_DAO::singleValueQuery(
        'SELECT rule_id FROM civirule_rule_condition WHERE id = %1',
        [1 => [(int) $params[$key], 'Integer']]);
      if ($ruleId) {
        return (int) $ruleId;
      }
    }
    return NULL;
  }

  /**
   * Confirm the end state is sane.
   *
   * Runs inside the same transaction as apply(), so returning a problem here
   * rolls the fix back. Every fixer at minimum re-checks the two invariants the
   * bypassed post-hook would have maintained.
   *
   * @return string[] empty when everything is in order
   */
  protected function verify(array $params): array {
    $problems = [];

    if ($this->ruleId) {
      $ruleId = $this->ruleId;

      // Invariant 1: no non-first condition without AND/OR — the silent-death case.
      $dead = (int) \CRM_Core_DAO::singleValueQuery('
        SELECT COUNT(*) FROM civirule_rule_condition rc
        WHERE rc.rule_id = %1 AND rc.is_active = 1
          AND (rc.condition_link IS NULL OR rc.condition_link NOT IN (\'AND\', \'OR\'))
          AND EXISTS (
            SELECT 1 FROM civirule_rule_condition p
            WHERE p.rule_id = rc.rule_id AND p.is_active = 1
              AND (p.weight < rc.weight OR (p.weight = rc.weight AND p.id < rc.id))
          )', [1 => [$ruleId, 'Integer']]);
      if ($dead > 0) {
        $problems[] = sprintf('%d condition(s) in rule %d would be left without an AND/OR link, '
          . 'which would stop the rule from ever firing', $dead, $ruleId);
      }
    }

    // Invariant 2: this fix introduced no NEW duplicate weights.
    //
    // Not "no duplicates at all": a site can already have two conditions
    // sharing a weight — CiviRules only enforces uniqueness on save, so any row
    // written outside the UI can leave one behind. Refusing to fix a rule
    // because of a duplicate somewhere else in the table would make the tool
    // useless on exactly the sites that need it. What matters is that this fix
    // does not add one, which a weight swap guarantees by construction.
    $duplicatesAfter = $this->countDuplicateWeights();
    if ($this->duplicateWeightsBefore !== NULL && $duplicatesAfter > $this->duplicateWeightsBefore) {
      $problems[] = sprintf('this would create %d new duplicate weight(s)',
        $duplicatesAfter - $this->duplicateWeightsBefore);
    }

    return $problems;
  }

  /**
   * How many weight values are shared by more than one condition, table-wide.
   */
  private function countDuplicateWeights(): int {
    return (int) \CRM_Core_DAO::singleValueQuery(
      'SELECT COUNT(*) FROM (
         SELECT weight FROM civirule_rule_condition GROUP BY weight HAVING COUNT(*) > 1
       ) duplicates');
  }

}
