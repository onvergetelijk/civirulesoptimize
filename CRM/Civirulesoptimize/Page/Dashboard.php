<?php

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\UndoLog;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * The dashboard: what is wrong with your rules, worst first.
 */
class CRM_Civirulesoptimize_Page_Dashboard extends CRM_Core_Page {

  public function run() {
    CRM_Utils_System::setTitle(E::ts('CiviRules Optimize'));

    if (!UndoLog::tableExists()) {
      CRM_Core_Session::setStatus(
        E::ts('The undo table is missing, so fixes are unavailable. Reinstall the extension to '
          . 'create it; the analysis below works either way.'),
        E::ts('CiviRules Optimize'), 'alert');
    }

    $analyzer = new Analyzer();
    $findings = $analyzer->run();

    $this->assign('grouped', $this->renderGroups($analyzer, $findings));
    $this->assign('groupLabels', Analyzer::GROUP_LABELS);
    $this->assign('summary', $analyzer->summarise($findings));
    $this->assign('totalFindings', count($findings));
    $this->assign('severityOrder', array_keys(Finding::SEVERITY_ORDER));

    $inventory = $analyzer->getInventory();
    $this->assign('ruleStats', [
      'total'      => count($inventory->getRules()),
      'active'     => count($inventory->getActiveRules()),
      'write_path' => count($inventory->getWritePathRules()),
    ]);

    $this->assign('undoEntries', UndoLog::tableExists() ? UndoLog::getEntries(20) : []);
    $this->assign('undoUrl', CRM_Utils_System::url('civicrm/civirulesoptimize/undo'));

    return parent::run();
  }

  /**
   * Shape the findings for the template, and pre-compute everything Smarty
   * should not have to work out: URLs, counts, and the fix link per finding.
   */
  private function renderGroups(Analyzer $analyzer, array $findings): array {
    $grouped = $analyzer->groupFindings($findings);
    $rendered = [];

    foreach ([Analyzer::GROUP_CORRECTNESS, Analyzer::GROUP_PERFORMANCE, Analyzer::GROUP_HYGIENE] as $group) {
      if (empty($grouped[$group])) {
        continue;
      }
      foreach ($grouped[$group] as $checkName => $block) {
        $items = [];
        foreach ($block['findings'] as $finding) {
          /** @var Finding $finding */
          $item = $finding->toArray();
          $item['rule_url'] = $finding->ruleId
            ? CRM_Utils_System::url('civicrm/civirule/form/rule', ['action' => 'update', 'id' => $finding->ruleId])
            : NULL;
          // The link carries the check and the finding's key, not the fix
          // parameters. The confirmation screen re-runs that one check and
          // looks the finding up again, so a fix can only ever be applied to
          // something the analysis still reports — and nobody can hand the
          // fixer parameters of their own by editing the URL.
          $item['fix_url'] = $finding->isFixable()
            ? CRM_Utils_System::url('civicrm/civirulesoptimize/fix', [
              'check' => $finding->checkName,
              'key'   => $finding->getKey(),
            ])
            : NULL;
          $items[] = $item;
        }
        $rendered[$group][] = [
          'name'        => $checkName,
          'title'       => $block['title'],
          'description' => $block['description'],
          'count'       => count($items),
          'severity'    => $items[0]['severity'] ?? Finding::SEVERITY_INFO,
          'findings'    => $items,
        ];
      }
    }

    return $rendered;
  }

}
