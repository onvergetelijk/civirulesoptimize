<?php

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\BulkFix;
use Civi\Civirulesoptimize\Finding;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * The full report for one category: every finding in it, check by check.
 *
 * Sits between the dashboard, which says how much there is, and the check page,
 * which shows one kind of problem at a time. This is the page you read end to
 * end, or print, or send to whoever has to decide — so it opens with what the
 * category is about and then keeps each check's own explanation above its
 * findings.
 */
class CRM_Civirulesoptimize_Page_Category extends CRM_Core_Page {

  public function run() {
    $name = CRM_Utils_Request::retrieve('name', 'String', $this, TRUE);

    if (!isset(Analyzer::GROUP_LABELS[$name])) {
      CRM_Core_Session::setStatus(E::ts('No such category.'), E::ts('Not found'), 'error');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }

    CRM_Utils_System::setTitle(Analyzer::GROUP_LABELS[$name]);

    if (Analyzer::handleRescanRequest()) {
      CRM_Core_Session::setStatus(
        E::ts('Analysed again just now.'), E::ts('Up to date'), 'success');
    }

    $analyzer = new Analyzer();
    $checks = $analyzer->getChecks();
    $findings = $analyzer->run();

    $blocks = [];
    $totalFindings = 0;
    $totalFixable = 0;
    $totalSaving = 0.0;

    foreach ($checks as $checkName => $check) {
      if ($check->getGroup() !== $name) {
        continue;
      }

      $own = array_values(array_filter($findings, function (Finding $f) use ($checkName) {
        return $f->checkName === $checkName;
      }));

      $items = [];
      $fixable = 0;
      $saving = 0.0;
      $severity = NULL;
      foreach ($own as $finding) {
        $item = $finding->toArray();
        $item['rule_url'] = $finding->ruleId
          ? CRM_Utils_System::url('civicrm/civirule/form/rule', ['action' => 'update', 'id' => $finding->ruleId])
          : NULL;
        $item['fix_url'] = $finding->isFixable()
          ? CRM_Utils_System::url('civicrm/civirulesoptimize/fix', [
            'check' => $finding->checkName,
            'key'   => $finding->getKey(),
          ])
          : NULL;
        $item['saving'] = BulkFix::formatSaving($finding->savingMs);
        $items[] = $item;

        if ($finding->isFixable()) {
          $fixable++;
          $saving += (float) $finding->savingMs;
        }
        if ($severity === NULL
          || (Finding::SEVERITY_ORDER[$finding->severity] ?? 9) < (Finding::SEVERITY_ORDER[$severity] ?? 9)) {
          $severity = $finding->severity;
        }
      }

      $blocks[] = [
        'name'     => $checkName,
        'title'    => $check->getTitle(),
        'intro'    => array_values(array_filter(preg_split('/\n\s*\n/', $check->getDescription()))),
        'findings' => $items,
        'count'    => count($items),
        'fixable'  => $fixable,
        'saving'   => BulkFix::formatSaving($saving),
        'severity' => $severity ?: 'clean',
        'url'      => CRM_Utils_System::url('civicrm/civirulesoptimize/check', ['name' => $checkName]),
        'fix_url'  => CRM_Utils_System::url('civicrm/civirulesoptimize/fixall',
          ['scope' => BulkFix::SCOPE_CHECK, 'target' => $checkName]),
      ];

      $totalFindings += count($items);
      $totalFixable += $fixable;
      $totalSaving += $saving;
    }

    // Checks that found something first; the clean ones are listed at the end
    // as a short line, so the reader can see they ran.
    usort($blocks, function ($a, $b) {
      if (($a['count'] > 0) !== ($b['count'] > 0)) {
        return $b['count'] <=> $a['count'];
      }
      return (Finding::SEVERITY_ORDER[$a['severity']] ?? 9) <=> (Finding::SEVERITY_ORDER[$b['severity']] ?? 9);
    });

    $this->assign('categoryName', $name);
    $this->assign('categoryLabel', Analyzer::GROUP_LABELS[$name]);
    $this->assign('categoryIntro', CRM_Civirulesoptimize_Page_Dashboard::GROUP_INTRO[$name] ?? '');
    $this->assign('blocks', array_values(array_filter($blocks, function ($b) {
      return $b['count'] > 0;
    })));
    $this->assign('cleanChecks', array_values(array_filter($blocks, function ($b) {
      return $b['count'] === 0;
    })));
    $this->assign('totalFindings', $totalFindings);
    $this->assign('totalFixable', $totalFixable);
    $this->assign('totalSaving', BulkFix::formatSaving($totalSaving));
    $this->assign('fixAllUrl', CRM_Utils_System::url('civicrm/civirulesoptimize/fixall',
      ['scope' => BulkFix::SCOPE_GROUP, 'target' => $name]));
    $this->assign('dashboardUrl', CRM_Utils_System::url('civicrm/civirulesoptimize'));

    $this->assign('rescanUrl', CRM_Utils_System::url('civicrm/civirulesoptimize/category', ['name' => $name, 'rescan' => 1]));

    return parent::run();
  }

}
