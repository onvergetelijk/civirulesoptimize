<?php

namespace Civi\Civirulesoptimize\Fixer;

/**
 * A repair that can be applied from the dashboard.
 *
 * Fixers are deliberately narrow: one fixer does one kind of change, validates
 * its own parameters, verifies its own result and is reversible. Anything that
 * cannot meet those four conditions belongs in a hint for a human, not in a
 * button.
 */
interface FixerInterface {

  /**
   * Machine name, matching the value a check puts in Finding::$fixer.
   */
  public function getName(): string;

  /**
   * Short label for the button, e.g. "Set link to AND".
   */
  public function getLabel(): string;

  /**
   * Apply the fix, verify it and log it so it can be undone.
   *
   * @param string|null $batch
   *   Groups this change with the others of a bulk run, so the whole run can be
   *   undone in one go.
   *
   * @return int the id of the undo record
   *
   * @throws \CRM_Core_Exception when anything goes wrong; nothing is committed.
   */
  public function run(array $params, string $description, ?string $checkName = NULL, ?string $batch = NULL): int;

  /**
   * A human-readable preview of what run() would do, shown on the confirmation
   * screen. Must not change anything.
   *
   * @return string[] one line per row that would change
   */
  public function preview(array $params): array;

}
