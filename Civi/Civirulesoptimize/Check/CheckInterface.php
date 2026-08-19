<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Finding;

/**
 * A single diagnosis that can be run against the CiviRules configuration.
 *
 * Checks are read-only: they look at the rules and report. Repairing is the job
 * of a fixer (Civi\Civirulesoptimize\Fixer), which a check may point to.
 *
 * To add your own check from another extension, implement this interface and
 * register the class in hook_civicrmoptimize_checks(). See the README.
 */
interface CheckInterface {

  /**
   * Machine name, snake_case, unique across all checks.
   *
   * Also used as the settings key that disables the check, so keep it stable
   * once released.
   */
  public function getName(): string;

  /**
   * Short title for the dashboard, e.g. "Condition can never be reached".
   */
  public function getTitle(): string;

  /**
   * One paragraph explaining what this check looks for and why it matters.
   * Shown once per check group, so it does not have to repeat per finding.
   */
  public function getDescription(): string;

  /**
   * Which group the check belongs to, for grouping in the dashboard.
   *
   * @return string one of the Analyzer::GROUP_* constants
   */
  public function getGroup(): string;

  /**
   * Run the check.
   *
   * Implementations must not write to the database.
   *
   * @return Finding[]
   */
  public function run(): array;

}
