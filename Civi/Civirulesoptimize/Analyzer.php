<?php

namespace Civi\Civirulesoptimize;

use Civi\Civirulesoptimize\Check\CheckInterface;

/**
 * Runs every registered check and returns the findings.
 *
 * The analyzer is read-only. Nothing here writes to the database; repairs live
 * in Civi\Civirulesoptimize\Fixer and only ever run when someone presses a
 * button and confirms.
 */
class Analyzer {

  const GROUP_CORRECTNESS = 'correctness';
  const GROUP_PERFORMANCE = 'performance';
  const GROUP_HYGIENE     = 'hygiene';

  const GROUP_LABELS = [
    self::GROUP_CORRECTNESS => 'Rules that do not work as intended',
    self::GROUP_PERFORMANCE => 'Rules that make writes slower than needed',
    self::GROUP_HYGIENE     => 'Housekeeping',
  ];

  /**
   * The checks shipped with this extension, in the order they are declared.
   *
   * Other extensions add their own through hook_civicrmoptimize_checks().
   */
  const CORE_CHECKS = [
    // Correctness — these rules are broken, usually silently.
    Check\MissingConditionLink::class,
    Check\UnknownConditionLink::class,
    Check\DuplicateWeights::class,
    Check\MissingClass::class,
    Check\InactiveComponent::class,
    Check\MissingMessageTemplate::class,
    Check\NoActiveActions::class,
    Check\InactiveTrigger::class,
    // Performance — these rules work, but cost more than they need to.
    Check\ExpensiveConditionFirst::class,
    Check\CrowdedTrigger::class,
    // Hygiene — nothing is broken, but somebody should look.
    Check\NoConditions::class,
    Check\NeverFired::class,
    Check\DormantRule::class,
    Check\DuplicateRule::class,
  ];

  /**
   * @var Inventory
   */
  private $inventory;

  /**
   * @var CheckInterface[]
   */
  private $checks;

  public function __construct(?Inventory $inventory = NULL) {
    $this->inventory = $inventory ?: Inventory::build();
  }

  /**
   * @return CheckInterface[]
   */
  public function getChecks(): array {
    if ($this->checks === NULL) {
      $classes = self::CORE_CHECKS;

      // Let other extensions contribute checks. Passing the class names rather
      // than instances keeps the hook cheap for implementors.
      \CRM_Utils_Hook::singleton()->invoke(
        ['checks'], $classes, \CRM_Utils_Hook::$_nullObject, \CRM_Utils_Hook::$_nullObject,
        \CRM_Utils_Hook::$_nullObject, \CRM_Utils_Hook::$_nullObject, \CRM_Utils_Hook::$_nullObject,
        'civicrm_civirulesoptimize_checks'
      );

      $this->checks = [];
      foreach ($classes as $class) {
        if (!class_exists($class) || !is_subclass_of($class, CheckInterface::class)) {
          \Civi::log()->warning('CiviRules Optimize: ignoring unusable check class {class}', ['class' => $class]);
          continue;
        }
        /** @var CheckInterface $check */
        $check = new $class($this->inventory);
        $this->checks[$check->getName()] = $check;
      }
    }
    return $this->checks;
  }

  /**
   * Names of the checks an administrator has switched off.
   *
   * @return string[]
   */
  public static function getDisabledChecks(): array {
    $disabled = \Civi::settings()->get('civirulesoptimize_disabled_checks');
    return is_array($disabled) ? $disabled : [];
  }

  /**
   * Run everything.
   *
   * @param string|null $onlyCheck
   *   Run a single check by name — used by the fix screen to re-verify one
   *   finding without paying for the whole analysis.
   *
   * @return Finding[] sorted most severe first, then by rule
   */
  public function run(?string $onlyCheck = NULL): array {
    $disabled = self::getDisabledChecks();
    $findings = [];

    foreach ($this->getChecks() as $name => $check) {
      if ($onlyCheck !== NULL && $name !== $onlyCheck) {
        continue;
      }
      if ($onlyCheck === NULL && in_array($name, $disabled, TRUE)) {
        continue;
      }
      try {
        foreach ($check->run() as $finding) {
          $findings[] = $finding;
        }
      }
      catch (\Throwable $e) {
        // One broken check must not take the dashboard down: report it as a
        // finding of its own so the failure is visible rather than silent.
        \Civi::log()->error('CiviRules Optimize: check {check} failed: {message}', [
          'check'   => $name,
          'message' => $e->getMessage(),
        ]);
        $findings[] = Finding::create($name, Finding::SEVERITY_ERROR,
          sprintf('The check "%s" could not run: %s', $check->getTitle(), $e->getMessage()))
          ->withHint('This is a problem with CiviRules Optimize itself, not with your rules. '
            . 'Please report it, including the message above.');
      }
    }

    usort($findings, function (Finding $a, Finding $b) {
      $severity = (Finding::SEVERITY_ORDER[$a->severity] ?? 9) <=> (Finding::SEVERITY_ORDER[$b->severity] ?? 9);
      if ($severity !== 0) {
        return $severity;
      }
      return [$a->checkName, $a->ruleId ?? 0] <=> [$b->checkName, $b->ruleId ?? 0];
    });

    return $findings;
  }

  /**
   * Findings grouped for the dashboard: group => check name => findings.
   *
   * @param Finding[] $findings
   *
   * @return array
   */
  public function groupFindings(array $findings): array {
    $checks = $this->getChecks();
    $grouped = [];
    foreach ($findings as $finding) {
      $check = $checks[$finding->checkName] ?? NULL;
      $group = $check ? $check->getGroup() : self::GROUP_CORRECTNESS;
      $grouped[$group][$finding->checkName]['title'] = $check ? $check->getTitle() : $finding->checkName;
      $grouped[$group][$finding->checkName]['description'] = $check ? $check->getDescription() : '';
      $grouped[$group][$finding->checkName]['findings'][] = $finding;
    }
    return $grouped;
  }

  /**
   * @param Finding[] $findings
   *
   * @return array severity => count
   */
  public function summarise(array $findings): array {
    $counts = array_fill_keys(array_keys(Finding::SEVERITY_ORDER), 0);
    foreach ($findings as $finding) {
      $counts[$finding->severity] = ($counts[$finding->severity] ?? 0) + 1;
    }
    return $counts;
  }

  public function getInventory(): Inventory {
    return $this->inventory;
  }

  /**
   * Handle a "re-analyse" request, and say whether one was made.
   *
   * WHAT THIS DOES AND DOES NOT DO. The findings themselves are never cached:
   * every page load runs every check against the current rules, so a plain
   * refresh already shows the truth. What *is* cached is the cost estimate per
   * condition class, which is derived by reading source files — that survives
   * for the life of the request, and across requests it is recomputed anyway.
   *
   * So the button is worth having for two honest reasons: it clears that
   * estimate, which matters after installing an extension that adds conditions
   * of its own, and it gives somebody who has just applied a fix a way to ask
   * the question again without wondering whether they are looking at a stale
   * page. It does not pretend to refresh something that was stale.
   */
  public static function handleRescanRequest(): bool {
    if (empty($_GET['rescan'])) {
      return FALSE;
    }

    ConditionCost::flush();
    unset(\Civi::$statics['CRM_Civirules_BAO_CiviRulesRule']);
    unset(\Civi::$statics['CRM_Civirules_BAO_Rule']);

    return TRUE;
  }

}
