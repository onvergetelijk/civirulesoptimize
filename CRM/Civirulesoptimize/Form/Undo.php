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

  /**
   * Set when a whole bulk run is being reversed rather than a single change.
   *
   * @var string|null
   */
  private $batch;

  public function preProcess() {
    $this->batch = CRM_Utils_Request::retrieve('batch', 'String', $this, FALSE);
    if ($this->batch) {
      $this->preProcessBatch();
      return;
    }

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

  /**
   * A bulk run: one confirmation for the whole batch.
   */
  private function preProcessBatch(): void {
    $entries = array_values(array_filter(UndoLog::getEntries(2000), function ($entry) {
      return $entry['batch'] === $this->batch && !$entry['is_undone'];
    }));

    if (!$entries) {
      CRM_Core_Session::setStatus(
        E::ts('That run has already been undone, or is not in the log.'), E::ts('Nothing to do'), 'info');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }

    $regels = [];
    foreach ($entries as $entry) {
      if ($entry['rule_label']) {
        $regels[$entry['rule_id']] = $entry['rule_label'];
      }
    }

    CRM_Utils_System::setTitle(E::ts('Undo %1 changes', [1 => count($entries)]));
    $this->assign('isBatch', TRUE);
    $this->assign('batchCount', count($entries));
    $this->assign('batchRules', array_slice($regels, 0, 25, TRUE));
    $this->assign('batchMore', max(0, count($regels) - 25));
    $this->assign('entry', $entries[0]);
  }

  public function buildQuickForm() {
    $this->addButtons([
      ['type' => 'submit', 'name' => E::ts('Undo'), 'isDefault' => TRUE],
      ['type' => 'cancel', 'name' => E::ts('Cancel')],
    ]);
    parent::buildQuickForm();
  }

  public function postProcess() {
    if ($this->batch) {
      $result = UndoLog::undoBatch($this->batch);
      if ($result['undone']) {
        CRM_Core_Session::setStatus(
          E::ts('%1 changes reversed.', [1 => $result['undone']]), E::ts('Undone'), 'success');
      }
      if ($result['failed']) {
        CRM_Core_Session::setStatus(
          E::ts('%1 could not be reversed and were left alone — most likely because something '
            . 'else has changed those rows since.', [1 => count($result['failed'])]),
          E::ts('Partly undone'), 'alert');
      }
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/civirulesoptimize'));
    }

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
