<?php

namespace Civi\Civirulesoptimize;

/**
 * The record of every change this extension has made, and the way back.
 *
 * A fix is only as safe as its reversal. Each entry holds the exact rows that
 * were written, with their values before and after, so undoing is a matter of
 * putting the old values back — no guessing, no reconstruction from a diff, and
 * no dependency on whoever applied it still being around to remember.
 */
class UndoLog {

  const TABLE = 'civirulesoptimize_undo';

  /**
   * @param string $fixer machine name of the fixer
   * @param string|null $checkName check that reported the finding
   * @param int|null $ruleId
   * @param string $description in the words shown to the user who confirmed it
   * @param array $changes rows written: table, id, column, old, new
   *
   * @return int id of the undo record
   */
  public static function record(string $fixer, ?string $checkName, ?int $ruleId, string $description, array $changes): int {
    $label = $ruleId
      ? \CRM_Core_DAO::singleValueQuery('SELECT label FROM civirule_rule WHERE id = %1', [1 => [$ruleId, 'Integer']])
      : NULL;

    \CRM_Core_DAO::executeQuery('
      INSERT INTO `' . self::TABLE . '` (fixer, check_name, rule_id, rule_label, description, changes, applied_by)
      VALUES (%1, %2, %3, %4, %5, %6, %7)', [
        1 => [$fixer, 'String'],
        2 => [$checkName ?: '', 'String'],
        3 => [$ruleId ?: 0, 'Integer'],
        4 => [$label ?: '', 'String'],
        5 => [$description, 'String'],
        6 => [json_encode($changes), 'String'],
        7 => [(int) \CRM_Core_Session::getLoggedInContactID(), 'Integer'],
      ]);

    return (int) \CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
  }

  /**
   * Everything that has been applied, most recent first.
   *
   * @return array
   */
  public static function getEntries(int $limit = 50): array {
    $entries = [];
    $dao = \CRM_Core_DAO::executeQuery('
      SELECT u.*, c.display_name AS applied_by_name
      FROM `' . self::TABLE . '` u
      LEFT JOIN civicrm_contact c ON c.id = u.applied_by
      ORDER BY u.applied_date DESC, u.id DESC
      LIMIT %1', [1 => [$limit, 'Integer']]);
    while ($dao->fetch()) {
      $entries[] = [
        'id'              => (int) $dao->id,
        'fixer'           => $dao->fixer,
        'check_name'      => $dao->check_name,
        'rule_id'         => (int) $dao->rule_id,
        'rule_label'      => $dao->rule_label,
        'description'     => $dao->description,
        'changes'         => json_decode($dao->changes, TRUE) ?: [],
        'applied_date'    => $dao->applied_date,
        'applied_by_name' => $dao->applied_by_name,
        'undone_date'     => $dao->undone_date,
        'is_undone'       => !empty($dao->undone_date),
      ];
    }
    return $entries;
  }

  /**
   * Put the old values back.
   *
   * Refuses when a row has changed since the fix was applied: that means
   * something else has touched it, and blindly restoring an old value would
   * silently throw away whatever that was.
   *
   * @throws \CRM_Core_Exception
   */
  public static function undo(int $undoId): void {
    $dao = \CRM_Core_DAO::executeQuery(
      'SELECT * FROM `' . self::TABLE . '` WHERE id = %1', [1 => [$undoId, 'Integer']]);
    if (!$dao->fetch()) {
      throw new \CRM_Core_Exception(sprintf('Undo record %d does not exist', $undoId));
    }
    if (!empty($dao->undone_date)) {
      throw new \CRM_Core_Exception('This change has already been undone.');
    }

    $changes = json_decode($dao->changes, TRUE) ?: [];
    if (!$changes) {
      throw new \CRM_Core_Exception('This record holds no changes to undo.');
    }

    $transaction = new \CRM_Core_Transaction();
    try {
      // Reverse order: a swap that went A→temp→B must be walked back the same way.
      foreach (array_reverse($changes) as $change) {
        $current = \CRM_Core_DAO::singleValueQuery(
          sprintf('SELECT `%s` FROM `%s` WHERE id = %%1', $change['column'], $change['table']),
          [1 => [(int) $change['id'], 'Integer']]);

        if ((string) $current !== (string) $change['new']) {
          throw new \CRM_Core_Exception(sprintf(
            'Row %d of %s no longer holds the value this fix wrote (expected "%s", found "%s"). '
            . 'Something else has changed it since. Undo it by hand so you can see what you are '
            . 'overwriting.',
            $change['id'], $change['table'], $change['new'], $current));
        }

        if ($change['old'] === NULL) {
          \CRM_Core_DAO::executeQuery(
            sprintf('UPDATE `%s` SET `%s` = NULL WHERE id = %%1', $change['table'], $change['column']),
            [1 => [(int) $change['id'], 'Integer']]);
        }
        else {
          \CRM_Core_DAO::executeQuery(
            sprintf('UPDATE `%s` SET `%s` = %%1 WHERE id = %%2', $change['table'], $change['column']),
            [
              1 => [$change['old'], is_numeric($change['old']) ? 'Integer' : 'String'],
              2 => [(int) $change['id'], 'Integer'],
            ]);
        }
      }

      \CRM_Core_DAO::executeQuery('
        UPDATE `' . self::TABLE . '` SET undone_date = NOW(), undone_by = %2 WHERE id = %1', [
          1 => [$undoId, 'Integer'],
          2 => [(int) \CRM_Core_Session::getLoggedInContactID(), 'Integer'],
        ]);
    }
    catch (\Throwable $e) {
      $transaction->rollback();
      throw new \CRM_Core_Exception($e->getMessage(), 0, [], $e);
    }
    $transaction->commit();

    unset(\Civi::$statics['CRM_Civirules_BAO_CiviRulesRule']);
    unset(\Civi::$statics['CRM_Civirules_BAO_Rule']);
  }

  /**
   * Has the table been created yet? Used by the dashboard so a half-installed
   * extension reports something better than a SQL error.
   */
  public static function tableExists(): bool {
    return (bool) \CRM_Core_DAO::singleValueQuery(
      'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %1',
      [1 => [self::TABLE, 'String']]);
  }

}
