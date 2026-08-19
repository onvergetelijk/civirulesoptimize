<?php

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\BulkFix;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\UndoLog;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * The dashboard: three categories, what each one costs you, and one way in.
 *
 * Overview only. The findings themselves live one click away, per check — a
 * site with a hundred rules produces hundreds of findings, and putting them all
 * on one page makes the thing you should act on first indistinguishable from
 * the thing you can safely ignore.
 */
class CRM_Civirulesoptimize_Page_Dashboard extends CRM_Core_Page {

  /**
   * What each category is for, in the reader's terms rather than the code's.
   */
  const GROUP_INTRO = [
    Analyzer::GROUP_CORRECTNESS =>
      'Rules that are enabled but do not do what they say. Most of these fail silently: the rule '
      . 'looks healthy in the rules screen, nothing is logged where anyone would see it, and '
      . 'whatever it was supposed to do simply has not happened. Start here — a broken rule costs '
      . 'you more than a slow one.',
    Analyzer::GROUP_PERFORMANCE =>
      'Rules that work, but make every save of their entity slower than it needs to be. CiviRules '
      . 'evaluates every enabled rule on every matching write, whether it fires or not, so this is '
      . 'work your users wait for on saves where nothing happens at all.',
    Analyzer::GROUP_HYGIENE =>
      'Nothing is broken here. These are rules nobody appears to be using, rules that fire on '
      . 'everything, and duplicates — worth a look when you have a moment, and worth removing from '
      . 'the write path if they are genuinely obsolete.',
  ];

  public function run() {
    CRM_Utils_System::setTitle(E::ts('CiviRules Optimize'));

    if (!UndoLog::tableExists()) {
      CRM_Core_Session::setStatus(
        E::ts('The undo table is missing, so fixes are unavailable. Reinstall the extension to '
          . 'create it; the analysis below works either way.'),
        E::ts('CiviRules Optimize'), 'alert');
    }

    if (Analyzer::handleRescanRequest()) {
      CRM_Core_Session::setStatus(
        E::ts('Analysed again just now.'), E::ts('Up to date'), 'success');
    }

    $analyzer = new Analyzer();
    $findings = $analyzer->run();

    $groups = $this->summariseByGroup($analyzer, $findings);
    $this->assign('groups', $groups);

    $fixable = array_filter($findings, function (Finding $f) {
      return $f->isFixable();
    });
    $totalSaving = 0.0;
    foreach ($fixable as $finding) {
      $totalSaving += (float) $finding->savingMs;
    }

    $this->assign('totalFindings', count($findings));
    $this->assign('totalFixable', count($fixable));
    $this->assign('totalSaving', BulkFix::formatSaving($totalSaving));
    $this->assign('summary', array_filter($analyzer->summarise($findings)));
    $this->assign('fixAllUrl', CRM_Utils_System::url('civicrm/civirulesoptimize/fixall',
      ['scope' => BulkFix::SCOPE_ALL]));

    $inventory = $analyzer->getInventory();
    $this->assign('ruleStats', [
      'total'      => count($inventory->getRules()),
      'active'     => count($inventory->getActiveRules()),
      'write_path' => count($inventory->getWritePathRules()),
    ]);

    $this->assign('undoEntries', UndoLog::tableExists() ? UndoLog::getGroupedEntries(8) : []);
    $this->assign('undoUrl', CRM_Utils_System::url('civicrm/civirulesoptimize/undo'));

    $this->assign('rescanUrl', CRM_Utils_System::url('civicrm/civirulesoptimize', ['rescan' => 1]));

    return parent::run();
  }

  /**
   * One block per category, one row per check inside it.
   *
   * Checks that found nothing are listed too, quietly: knowing a check ran and
   * came back clean is worth as much as knowing one did not.
   */
  private function summariseByGroup(Analyzer $analyzer, array $findings): array {
    $byCheck = [];
    foreach ($findings as $finding) {
      $byCheck[$finding->checkName][] = $finding;
    }

    $groups = [];
    foreach ($analyzer->getChecks() as $name => $check) {
      $own = $byCheck[$name] ?? [];
      $group = $check->getGroup();

      $severity = NULL;
      $fixable = 0;
      $saving = 0.0;
      foreach ($own as $finding) {
        if ($severity === NULL
          || (Finding::SEVERITY_ORDER[$finding->severity] ?? 9) < (Finding::SEVERITY_ORDER[$severity] ?? 9)) {
          $severity = $finding->severity;
        }
        if ($finding->isFixable()) {
          $fixable++;
          $saving += (float) $finding->savingMs;
        }
      }

      $groups[$group]['checks'][] = [
        'name'     => $name,
        'title'    => $check->getTitle(),
        'count'    => count($own),
        'fixable'  => $fixable,
        'severity' => $severity ?: 'clean',
        'url'      => CRM_Utils_System::url('civicrm/civirulesoptimize/check', ['name' => $name]),
      ];

      $groups[$group]['findings'] = ($groups[$group]['findings'] ?? 0) + count($own);
      $groups[$group]['fixable'] = ($groups[$group]['fixable'] ?? 0) + $fixable;
      $groups[$group]['saving_ms'] = ($groups[$group]['saving_ms'] ?? 0.0) + $saving;
    }

    $ordered = [];
    foreach ([Analyzer::GROUP_CORRECTNESS, Analyzer::GROUP_PERFORMANCE, Analyzer::GROUP_HYGIENE] as $group) {
      if (empty($groups[$group])) {
        continue;
      }
      $blok = $groups[$group];

      // Checks that found something first, worst at the top.
      usort($blok['checks'], function ($a, $b) {
        if (($a['count'] > 0) !== ($b['count'] > 0)) {
          return $b['count'] <=> $a['count'];
        }
        $order = (Finding::SEVERITY_ORDER[$a['severity']] ?? 9) <=> (Finding::SEVERITY_ORDER[$b['severity']] ?? 9);
        return $order !== 0 ? $order : $b['count'] <=> $a['count'];
      });

      $blok['key'] = $group;
      $blok['label'] = Analyzer::GROUP_LABELS[$group];
      $blok['intro'] = self::GROUP_INTRO[$group] ?? '';
      $blok['saving'] = BulkFix::formatSaving($blok['saving_ms']);
      $blok['fix_url'] = CRM_Utils_System::url('civicrm/civirulesoptimize/fixall',
        ['scope' => BulkFix::SCOPE_GROUP, 'target' => $group]);
      $blok['report_url'] = CRM_Utils_System::url('civicrm/civirulesoptimize/category',
        ['name' => $group]);
      $ordered[] = $blok;
    }

    return $ordered;
  }

}
