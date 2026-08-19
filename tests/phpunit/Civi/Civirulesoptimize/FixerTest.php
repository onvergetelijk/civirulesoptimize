<?php

namespace Civi\Civirulesoptimize;

use Civi\Test\EndToEndInterface;
use Civi\Test\TransactionalInterface;
use PHPUnit\Framework\TestCase;

/**
 * The fixers, and the checks that produce their findings.
 *
 * Each test builds a rule in the state the check is meant to notice, confirms
 * the check notices it, applies the fix, confirms the finding is gone and the
 * database says what it should, and then undoes it.
 *
 * WHY END-TO-END AND NOT HEADLESS. A headless test rebuilds the database from
 * scratch, which means it can only be run against a dedicated test database —
 * and it needs CIVICRM_UF=UnitTests, which a normal site's civicrm.settings.php
 * does not offer. Running these tests then requires a buildkit, and running them
 * carelessly costs you a database.
 *
 * EndToEndInterface with TransactionalInterface runs against the site that is
 * already there and rolls every test back afterwards. It needs no special
 * environment, it cannot wipe anything, and the rules these tests create never
 * outlive the test. The trade-off is that the tests see whatever rules the site
 * already has, so every assertion below is scoped to the rule the test itself
 * created.
 *
 * @group e2e
 */
class FixerTest extends TestCase implements EndToEndInterface, TransactionalInterface {

  /**
   * @var int
   */
  private $ruleId;

  // No setUpBeforeClass: CiviTestListener (registered in phpunit.xml.dist) boots
  // CiviCRM for the interfaces above and wraps each test in the transaction that
  // TransactionalInterface asks for.

  public function tearDown(): void {
    ConditionCost::flush();
    parent::tearDown();
  }

  /**
   * A condition after the first one without an AND/OR is reported as critical
   * and can be repaired.
   */
  public function testMissingConditionLinkIsFoundAndFixed(): void {
    $conditions = $this->createRuleWithConditions([
      ['class' => 'CRM_CivirulesConditions_Activity_Type', 'weight' => 10, 'link' => NULL],
      ['class' => 'CRM_CivirulesConditions_Activity_Status', 'weight' => 20, 'link' => NULL],
    ]);

    $finding = $this->findOne('missing_condition_link');
    $this->assertNotNull($finding, 'The check should notice a second condition without a link');
    $this->assertSame(Finding::SEVERITY_CRITICAL, $finding->severity);
    $this->assertSame('set_condition_link', $finding->fixer);

    $undoId = FixerRegistry::get($finding->fixer)
      ->run($finding->fixParams, $finding->fixDescription, $finding->checkName);

    $this->assertSame('AND', $this->getColumn('civirule_rule_condition', $conditions[1], 'condition_link'));
    $this->assertNull($this->findOne('missing_condition_link'), 'The finding should be gone');

    UndoLog::undo($undoId);
    $this->assertNull($this->getColumn('civirule_rule_condition', $conditions[1], 'condition_link'),
      'Undo should restore the original NULL');
  }

  /**
   * The first condition of a rule is allowed to have no link, and the fixer
   * must refuse to "repair" it.
   */
  public function testFirstConditionIsNotReported(): void {
    $this->createRuleWithConditions([
      ['class' => 'CRM_CivirulesConditions_Activity_Type', 'weight' => 10, 'link' => NULL],
      ['class' => 'CRM_CivirulesConditions_Activity_Status', 'weight' => 20, 'link' => 'AND'],
    ]);

    $this->assertNull($this->findOne('missing_condition_link'),
      'A first condition without a link is correct, not a finding');
  }

  /**
   * An expensive condition in front of a cheap one is reported, and the swap
   * puts the cheap one first without introducing a duplicate weight.
   */
  public function testExpensiveConditionFirstIsSwapped(): void {
    // Activity_StatusChanged calls the API kernel; Activity_Type reads the
    // trigger data. That is the pairing the check is looking for.
    $conditions = $this->createRuleWithConditions([
      ['class' => 'CRM_CivirulesConditions_Activity_StatusChanged', 'weight' => 10, 'link' => NULL],
      ['class' => 'CRM_CivirulesConditions_Activity_Type', 'weight' => 20, 'link' => 'AND'],
    ]);

    $finding = $this->findOne('expensive_condition_first');
    $this->assertNotNull($finding, 'The check should notice the expensive condition in front');
    $this->assertSame('swap_condition_weights', $finding->fixer);

    $undoId = FixerRegistry::get($finding->fixer)
      ->run($finding->fixParams, $finding->fixDescription, $finding->checkName);

    $this->assertEquals(10, $this->getColumn('civirule_rule_condition', $conditions[1], 'weight'),
      'The cheap condition should now hold the lower weight');
    $this->assertEquals(20, $this->getColumn('civirule_rule_condition', $conditions[0], 'weight'),
      'The expensive condition should have taken the higher one');
    $this->assertSame('AND', $this->getColumn('civirule_rule_condition', $conditions[0], 'condition_link'),
      'Having moved off first position, the expensive condition needs a link — without it the rule '
      . 'would silently stop firing');

    UndoLog::undo($undoId);
    $this->assertEquals(10, $this->getColumn('civirule_rule_condition', $conditions[0], 'weight'));
    $this->assertEquals(20, $this->getColumn('civirule_rule_condition', $conditions[1], 'weight'));
  }

  /**
   * A chain containing an OR must never be reordered: there the order decides
   * the outcome, not just the speed.
   */
  public function testOrChainIsNotReported(): void {
    $this->createRuleWithConditions([
      ['class' => 'CRM_CivirulesConditions_Activity_StatusChanged', 'weight' => 10, 'link' => NULL],
      ['class' => 'CRM_CivirulesConditions_Activity_Type', 'weight' => 20, 'link' => 'OR'],
    ]);

    $this->assertNull($this->findOne('expensive_condition_first'),
      'Reordering an OR chain would change what the rule means');
  }

  /**
   * A rule with no enabled action is reported, and disabling it is offered.
   */
  public function testRuleWithoutActionsIsFound(): void {
    $this->createRuleWithConditions([
      ['class' => 'CRM_CivirulesConditions_Activity_Type', 'weight' => 10, 'link' => NULL],
    ]);

    $finding = $this->findOne('no_active_actions');
    $this->assertNotNull($finding);
    $this->assertSame('disable_rule', $finding->fixer);

    $undoId = FixerRegistry::get($finding->fixer)
      ->run($finding->fixParams, $finding->fixDescription, $finding->checkName);
    $this->assertEquals(0, $this->getColumn('civirule_rule', $this->ruleId, 'is_active'));

    UndoLog::undo($undoId);
    $this->assertEquals(1, $this->getColumn('civirule_rule', $this->ruleId, 'is_active'));
  }

  /**
   * The undo refuses when somebody else has changed the row in the meantime,
   * rather than overwriting whatever they did.
   */
  public function testUndoRefusesWhenTheRowHasMovedOn(): void {
    $conditions = $this->createRuleWithConditions([
      ['class' => 'CRM_CivirulesConditions_Activity_Type', 'weight' => 10, 'link' => NULL],
      ['class' => 'CRM_CivirulesConditions_Activity_Status', 'weight' => 20, 'link' => NULL],
    ]);

    $finding = $this->findOne('missing_condition_link');
    $undoId = FixerRegistry::get($finding->fixer)
      ->run($finding->fixParams, $finding->fixDescription, $finding->checkName);

    // Somebody edits the rule by hand afterwards.
    \CRM_Core_DAO::executeQuery('UPDATE civirule_rule_condition SET condition_link = %1 WHERE id = %2',
      [1 => ['OR', 'String'], 2 => [$conditions[1], 'Integer']]);

    $this->expectException(\CRM_Core_Exception::class);
    UndoLog::undo($undoId);
  }

  // ---------------------------------------------------------------------------
  // Helpers
  // ---------------------------------------------------------------------------

  /**
   * Build a rule on "Activity is changed" with the given conditions.
   *
   * Written with direct SQL on purpose: the point of these tests is what the
   * rows look like, and going through the API would let CiviRules' own
   * weight-correcting post hook rewrite the very values under test.
   *
   * @return int[] the rule_condition ids, in the order given
   */
  private function createRuleWithConditions(array $specs): array {
    $triggerId = (int) \CRM_Core_DAO::singleValueQuery(
      "SELECT id FROM civirule_trigger WHERE object_name = 'Activity' AND op = 'edit' LIMIT 1");
    $this->assertNotEmpty($triggerId, 'CiviRules should ship an "Activity is changed" trigger');

    \CRM_Core_DAO::executeQuery(
      "INSERT INTO civirule_rule (name, label, trigger_id, is_active, created_date)
       VALUES ('civirulesoptimize_test', 'CiviRules Optimize test rule', %1, 1, NOW())",
      [1 => [$triggerId, 'Integer']]);
    $this->ruleId = (int) \CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');

    $ids = [];
    foreach ($specs as $spec) {
      $conditionId = $this->getConditionId($spec['class']);
      \CRM_Core_DAO::executeQuery(
        'INSERT INTO civirule_rule_condition (rule_id, condition_id, condition_link, condition_params, is_active, weight)
         VALUES (%1, %2, %3, %4, 1, %5)',
        [
          1 => [$this->ruleId, 'Integer'],
          2 => [$conditionId, 'Integer'],
          3 => [$spec['link'], $spec['link'] === NULL ? 'Timestamp' : 'String'],
          4 => [serialize([]), 'String'],
          5 => [$spec['weight'], 'Integer'],
        ]);
      $ids[] = (int) \CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    }

    if ($specs && $specs[0]['link'] === NULL) {
      // The 'Timestamp' type above writes NULL; make sure it really is NULL.
      \CRM_Core_DAO::executeQuery('UPDATE civirule_rule_condition SET condition_link = NULL WHERE id = %1',
        [1 => [$ids[0], 'Integer']]);
    }

    return $ids;
  }

  private function getConditionId(string $className): int {
    $id = \CRM_Core_DAO::singleValueQuery(
      'SELECT id FROM civirule_condition WHERE class_name = %1', [1 => [$className, 'String']]);
    if (!$id) {
      \CRM_Core_DAO::executeQuery(
        "INSERT INTO civirule_condition (name, label, class_name, is_active)
         VALUES (%1, %1, %1, 1)", [1 => [$className, 'String']]);
      $id = \CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    }
    return (int) $id;
  }

  /**
   * The first finding of a given check that concerns the rule under test.
   */
  private function findOne(string $checkName): ?Finding {
    foreach ((new Analyzer())->run($checkName) as $finding) {
      if ($finding->ruleId === $this->ruleId) {
        return $finding;
      }
    }
    return NULL;
  }

  private function getColumn(string $table, int $id, string $column) {
    return \CRM_Core_DAO::singleValueQuery(
      sprintf('SELECT `%s` FROM `%s` WHERE id = %%1', $column, $table), [1 => [$id, 'Integer']]);
  }

}
