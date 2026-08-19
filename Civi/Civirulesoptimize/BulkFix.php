<?php

namespace Civi\Civirulesoptimize;

use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Applying many fixes in one go, and the plan that precedes it.
 *
 * A "fix all" is the one place where this extension could do real damage, so it
 * is built to be boring:
 *
 *  - It reruns the analysis. The plan is never based on what a form field says
 *    should be fixed, only on what the checks report at the moment you confirm.
 *  - Each fix goes through its own fixer, with its own validation, its own
 *    transaction and its own verification. There is no bulk shortcut that skips
 *    the checks a single fix would make.
 *  - One failing fix does not take the others down. It is skipped, reported by
 *    name, and the run continues.
 *  - Everything in one run shares a batch id, so the whole run has one undo.
 *
 * What it deliberately does not do is decide anything. Only findings that a
 * check has already marked as fixable are included; the bulk path can never
 * repair something the single path would not.
 */
class BulkFix {

  const SCOPE_ALL   = 'all';
  const SCOPE_GROUP = 'group';
  const SCOPE_CHECK = 'check';

  /**
   * What a bulk run would do, without doing any of it.
   *
   * @param string $scope one of the SCOPE_* constants
   * @param string|null $target group name or check name, depending on scope
   *
   * @return array{findings: Finding[], per_check: array, saving_ms: float, rules: array, title: string}
   */
  public static function plan(string $scope, ?string $target = NULL): array {
    $analyzer = new Analyzer();
    $checks = $analyzer->getChecks();

    // One check? Then only run that one — no point analysing the other thirteen.
    $findings = $scope === self::SCOPE_CHECK
      ? $analyzer->run($target)
      : $analyzer->run();

    $selected = [];
    foreach ($findings as $finding) {
      if (!$finding->isFixable()) {
        continue;
      }
      $check = $checks[$finding->checkName] ?? NULL;
      if ($scope === self::SCOPE_CHECK && $finding->checkName !== $target) {
        continue;
      }
      if ($scope === self::SCOPE_GROUP && (!$check || $check->getGroup() !== $target)) {
        continue;
      }
      $selected[] = $finding;
    }

    $perCheck = [];
    $rules = [];
    $saving = 0.0;
    foreach ($selected as $finding) {
      $check = $checks[$finding->checkName] ?? NULL;
      $name = $finding->checkName;
      if (!isset($perCheck[$name])) {
        $perCheck[$name] = [
          'title'     => $check ? $check->getTitle() : $name,
          'count'     => 0,
          'saving_ms' => 0.0,
        ];
      }
      $perCheck[$name]['count']++;
      $perCheck[$name]['saving_ms'] += (float) $finding->savingMs;
      $saving += (float) $finding->savingMs;
      if ($finding->ruleId) {
        $rules[$finding->ruleId] = $finding->ruleLabel;
      }
    }

    return [
      'findings'  => $selected,
      'per_check' => $perCheck,
      'saving_ms' => $saving,
      'rules'     => $rules,
      'title'     => self::describeScope($scope, $target, $checks),
    ];
  }

  /**
   * Apply the plan.
   *
   * @return array{batch: string, applied: int, failed: array, saving_ms: float}
   */
  public static function apply(string $scope, ?string $target = NULL): array {
    $plan = self::plan($scope, $target);
    $batch = substr(md5(uniqid('civirulesoptimize', TRUE)), 0, 24);

    $applied = 0;
    $failed = [];
    $saving = 0.0;

    foreach ($plan['findings'] as $finding) {
      try {
        $fixer = FixerRegistry::get($finding->fixer);
        $fixer->run($finding->fixParams, $finding->fixDescription, $finding->checkName, $batch);
        $applied++;
        $saving += (float) $finding->savingMs;
      }
      catch (\Throwable $e) {
        // Skipped, not fatal: a rule somebody edited while this page was open
        // should not stop the other thirty-nine from being repaired.
        $failed[] = [
          'rule_id'    => $finding->ruleId,
          'rule_label' => $finding->ruleLabel,
          'check'      => $finding->checkName,
          'reason'     => $e->getMessage(),
        ];
        \Civi::log()->warning('CiviRules Optimize: bulk fix skipped rule {rule}: {reason}', [
          'rule'   => $finding->ruleId,
          'reason' => $e->getMessage(),
        ]);
      }
    }

    return [
      'batch'     => $batch,
      'applied'   => $applied,
      'failed'    => $failed,
      'saving_ms' => $saving,
    ];
  }

  /**
   * Human-readable name of what is being fixed.
   */
  private static function describeScope(string $scope, ?string $target, array $checks): string {
    if ($scope === self::SCOPE_CHECK) {
      return isset($checks[$target]) ? $checks[$target]->getTitle() : (string) $target;
    }
    if ($scope === self::SCOPE_GROUP) {
      return Analyzer::GROUP_LABELS[$target] ?? (string) $target;
    }
    return E::ts('Everything that can be fixed safely');
  }

  /**
   * "≈ 12.4 ms per write" — or nothing at all where no honest estimate exists.
   *
   * Returning an empty string rather than "0 ms" matters: a category whose fixes
   * are about correctness has no time saving to report, and printing a zero
   * would read as "not worth doing".
   */
  public static function formatSaving(?float $ms): string {
    if (!$ms) {
      return '';
    }
    return $ms >= 10
      ? E::ts('≈ %1 ms per write', [1 => number_format($ms, 0)])
      : E::ts('≈ %1 ms per write', [1 => number_format($ms, 1)]);
  }

}
