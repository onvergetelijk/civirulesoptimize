<?php

use Civi\Civirulesoptimize\UndoLog;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Reverse a change that was applied from the dashboard.
 */
class CRM_Civirulesoptimize_Form_Undo extends CRM_Core_Form {

  /**
   * @var array|null
   */
  private $entry;

  public function preProcess() {
    $undoId = (int) CRM_Utils_Request::retrieve('id', 'Positive', $this, TRUE);

    foreach (UndoLog::getEntries(500) as $candidate) {
      if ($candidate['id'] === $undoId) {
        $this->entry = $candidate;
        break;
      }
    }

    if (!$this->entry) {
      CRM_Core_Session::setStatus(E::ts('That change is not in the log.'), E::ts('Not found'), 'error');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }
    if ($this->entry['is_undone']) {
      CRM_Core_Session::setStatus(E::ts('That change has already been undone.'), E::ts('Nothing to do'), 'info');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }

    CRM_Utils_System::setTitle(E::ts('Undo this change'));
    $this->assign('entry', $this->entry);
  }

  public function buildQuickForm() {
    $this->addButtons([
      ['type' => 'submit', 'name' => E::ts('Undo'), 'isDefault' => TRUE],
      ['type' => 'cancel', 'name' => E::ts('Cancel')],
    ]);
    parent::buildQuickForm();
  }

  public function postProcess() {
    try {
      UndoLog::undo($this->entry['id']);
      CRM_Core_Session::setStatus(
        E::ts('The rule is back the way it was.'), E::ts('Change undone'), 'success');
    }
    catch (Exception $e) {
      CRM_Core_Session::setStatus(
        E::ts('Nothing was changed: %1', [1 => $e->getMessage()]),
        E::ts('Undo not applied'), 'error');
    }

    CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
  }

}
