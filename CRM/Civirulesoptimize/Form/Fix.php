<?php

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\FixerRegistry;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Confirm one repair, then apply it.
 *
 * The form never trusts what the URL says should happen. It re-runs the check
 * that produced the finding, matches on the finding's key, and takes the fix
 * parameters from the freshly computed finding. That means:
 *
 *  - a fix cannot be applied to a problem that no longer exists;
 *  - the parameters cannot be tampered with in the address bar;
 *  - a stale browser tab from before somebody else's edit fails safely.
 */
class CRM_Civirulesoptimize_Form_Fix extends CRM_Core_Form {

  /**
   * @var Finding|null
   */
  private $finding;

  /**
   * @var \Civi\Civirulesoptimize\Fixer\FixerInterface|null
   */
  private $fixer;

  public function preProcess() {
    $checkName = CRM_Utils_Request::retrieve('check', 'String', $this, TRUE);
    $key = CRM_Utils_Request::retrieve('key', 'String', $this, TRUE);

    $analyzer = new Analyzer();
    foreach ($analyzer->run($checkName) as $candidate) {
      if ($candidate->getKey() === $key) {
        $this->finding = $candidate;
        break;
      }
    }

    if (!$this->finding) {
      CRM_Core_Session::setStatus(
        E::ts('That finding is no longer reported — someone may have fixed it already, or the '
          . 'rule has changed. Nothing has been done.'),
        E::ts('Nothing to fix'), 'info');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }

    if (!$this->finding->isFixable()) {
      CRM_Core_Session::setStatus(
        E::ts('This finding has no automatic fix.'), E::ts('Nothing to fix'), 'info');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }

    $this->fixer = FixerRegistry::get($this->finding->fixer);

    // The heading names the problem, the button names the action. Using the
    // fixer's label for both made the page ask a question and answer it with
    // the same words.
    $checks = $analyzer->getChecks();
    CRM_Utils_System::setTitle(isset($checks[$checkName])
      ? $checks[$checkName]->getTitle()
      : $this->fixer->getLabel());
    $this->assign('finding', $this->finding->toArray());
    $this->assign('fixLabel', $this->fixer->getLabel());
    $this->assign('preview', $this->fixer->preview($this->finding->fixParams));
    $this->assign('ruleUrl', $this->finding->ruleId
      ? CRM_Utils_System::url('civicrm/civirule/form/rule', ['action' => 'update', 'id' => $this->finding->ruleId])
      : NULL);
  }

  public function buildQuickForm() {
    $this->addButtons([
      [
        'type'      => 'submit',
        'name'      => $this->fixer->getLabel(),
        'isDefault' => TRUE,
      ],
      [
        'type' => 'cancel',
        'name' => E::ts('Cancel'),
      ],
    ]);

    parent::buildQuickForm();
  }

  public function postProcess() {
    try {
      $undoId = $this->fixer->run(
        $this->finding->fixParams,
        $this->finding->fixDescription,
        $this->finding->checkName
      );

      CRM_Core_Session::setStatus(
        E::ts('Done. This change is recorded as entry %1 in the change log at the bottom of the '
          . 'dashboard, where it can be undone.', [1 => $undoId]),
        E::ts('Rule updated'), 'success');
    }
    catch (Exception $e) {
      CRM_Core_Session::setStatus(
        E::ts('Nothing was changed: %1', [1 => $e->getMessage()]),
        E::ts('Fix not applied'), 'error');
    }

    // Back to the list this fix came from: the finding should visibly be gone.
    CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize/check',
      ['name' => $this->finding->checkName]));
  }

}
