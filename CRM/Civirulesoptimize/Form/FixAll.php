<?php

use Civi\Civirulesoptimize\BulkFix;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Confirm a bulk fix, then apply it.
 *
 * The screen exists to make the size of the action visible before it happens:
 * how many rules, which checks, what it is expected to save, and — where the
 * list is short enough to matter — which rules by name.
 */
class CRM_Civirulesoptimize_Form_FixAll extends CRM_Core_Form {

  /**
   * @var string
   */
  private $scope;

  /**
   * @var string|null
   */
  private $target;

  /**
   * @var array
   */
  private $plan;

  public function preProcess() {
    $this->scope = CRM_Utils_Request::retrieve('scope', 'String', $this, TRUE);
    $this->target = CRM_Utils_Request::retrieve('target', 'String', $this, FALSE);

    if (!in_array($this->scope, [BulkFix::SCOPE_ALL, BulkFix::SCOPE_GROUP, BulkFix::SCOPE_CHECK], TRUE)) {
      CRM_Core_Session::setStatus(E::ts('Unknown selection.'), E::ts('Nothing to fix'), 'error');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }

    $this->plan = BulkFix::plan($this->scope, $this->target);

    if (!$this->plan['findings']) {
      CRM_Core_Session::setStatus(
        E::ts('Nothing here can be fixed automatically any more — someone may have got there first.'),
        E::ts('Nothing to fix'), 'info');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }

    CRM_Utils_System::setTitle(E::ts('Fix %1 finding(s)', [1 => count($this->plan['findings'])]));

    $this->assign('planTitle', $this->plan['title']);
    $this->assign('total', count($this->plan['findings']));
    $this->assign('perCheck', $this->plan['per_check']);
    $this->assign('saving', BulkFix::formatSaving($this->plan['saving_ms']));
    $this->assign('rules', array_slice($this->plan['rules'], 0, 25, TRUE));
    $this->assign('moreRules', max(0, count($this->plan['rules']) - 25));
    $this->assign('ruleCount', count($this->plan['rules']));
  }

  public function buildQuickForm() {
    $this->addButtons([
      [
        'type'      => 'submit',
        'name'      => E::ts('Apply %1 fixes', [1 => count($this->plan['findings'])]),
        'isDefault' => TRUE,
      ],
      ['type' => 'cancel', 'name' => E::ts('Cancel')],
    ]);
    parent::buildQuickForm();
  }

  public function postProcess() {
    // Deliberately re-planned inside apply(): between rendering this screen and
    // pressing the button, somebody else may have changed a rule. What gets
    // fixed is what the checks report now, not what this page listed a minute ago.
    $result = BulkFix::apply($this->scope, $this->target);

    if ($result['applied'] > 0) {
      $saving = BulkFix::formatSaving($result['saving_ms']);
      CRM_Core_Session::setStatus(
        E::ts('%1 rules fixed%2. The whole run can be undone from the change log at the bottom of '
          . 'the dashboard.', [
            1 => $result['applied'],
            2 => $saving ? ' — ' . $saving : '',
          ]),
        E::ts('Done'), 'success');
    }

    if ($result['failed']) {
      $namen = [];
      foreach (array_slice($result['failed'], 0, 5) as $mislukt) {
        $namen[] = sprintf('%s (%s)', $mislukt['rule_label'] ?: $mislukt['rule_id'], $mislukt['reason']);
      }
      if (count($result['failed']) > 5) {
        $namen[] = E::ts('…and %1 more', [1 => count($result['failed']) - 5]);
      }
      CRM_Core_Session::setStatus(
        E::ts('%1 were skipped and left exactly as they were: %2', [
          1 => count($result['failed']),
          2 => implode('; ', $namen),
        ]),
        E::ts('Skipped'), 'alert');
    }

    CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
  }

}
