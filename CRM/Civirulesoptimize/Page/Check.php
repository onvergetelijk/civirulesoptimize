<?php

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\BulkFix;
use Civi\Civirulesoptimize\Finding;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Everything one check found, with the explanation in front of it.
 *
 * The explanation comes first on purpose. A list of forty rules means nothing
 * until you know what is wrong with them, why it matters and what pressing the
 * button would do — and that is the same for all forty, so it belongs at the
 * top rather than repeated in every row.
 */
class CRM_Civirulesoptimize_Page_Check extends CRM_Core_Page {

  public function run() {
    $name = CRM_Utils_Request::retrieve('name', 'String', $this, TRUE);

    if (Analyzer::handleRescanRequest()) {
      CRM_Core_Session::setStatus(
        E::ts('Analysed again just now.'), E::ts('Up to date'), 'success');
    }

    $analyzer = new Analyzer();
    $checks = $analyzer->getChecks();
    if (!isset($checks[$name])) {
      CRM_Core_Session::setStatus(E::ts('No such check.'), E::ts('Not found'), 'error');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }
    $check = $checks[$name];

    CRM_Utils_System::setTitle($check->getTitle());

    $findings = $analyzer->run($name);
    $items = [];
    $fixable = 0;
    $saving = 0.0;
    foreach ($findings as $finding) {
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
    }

    $this->assign('checkName', $name);
    $this->assign('checkTitle', $check->getTitle());
    // The description is written as paragraphs separated by blank lines.
    $this->assign('checkIntro', array_values(array_filter(
      preg_split('/\n\s*\n/', $check->getDescription()))));
    $this->assign('groupLabel', Analyzer::GROUP_LABELS[$check->getGroup()] ?? '');
    $this->assign('findings', $items);
    $this->assign('fixableCount', $fixable);
    $this->assign('totalSaving', BulkFix::formatSaving($saving));
    $this->assign('severity', $items[0]['severity'] ?? 'clean');
    $this->assign('fixAllUrl', CRM_Utils_System::url('civicrm/civirulesoptimize/fixall',
      ['scope' => BulkFix::SCOPE_CHECK, 'target' => $name]));
    $this->assign('dashboardUrl', CRM_Utils_System::url('civicrm/civirulesoptimize'));

    $this->assign('rescanUrl', CRM_Utils_System::url('civicrm/civirulesoptimize/check', ['name' => $name, 'rescan' => 1]));

    return parent::run();
  }

}
