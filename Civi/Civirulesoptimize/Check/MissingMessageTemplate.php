<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use Civi\Civirulesoptimize\Inventory;

/**
 * A mail action pointing at a message template that is gone or disabled.
 *
 * Send Email actions keep the template id in their serialized parameters. When
 * the template is later deleted or reverted, nothing updates the rule: the
 * action stays configured and fails at send time, long after whoever deleted
 * the template has moved on.
 */
class MissingMessageTemplate extends AbstractCheck {

  public function getName(): string {
    return 'missing_message_template';
  }

  public function getTitle(): string {
    return 'Mail action points at a message template that is gone';
  }

  public function getDescription(): string {
    return 'The template id stored in the action no longer resolves to an active message template, '
      . 'so the mail cannot be rendered when the rule fires.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_CORRECTNESS;
  }

  public function run(): array {
    $findings = [];

    $templates = [];
    $dao = \CRM_Core_DAO::executeQuery('SELECT id, msg_title, is_active FROM civicrm_msg_template');
    while ($dao->fetch()) {
      $templates[(int) $dao->id] = ['title' => $dao->msg_title, 'is_active' => (int) $dao->is_active];
    }

    foreach ($this->inventory->getActiveRules() as $rule) {
      foreach (Inventory::activeActions($rule) as $action) {
        $params = Inventory::unserializeParams($action['action_params']);
        $templateId = $this->extractTemplateId($params);
        if ($templateId === NULL) {
          continue;
        }

        if (!isset($templates[$templateId])) {
          $findings[] = $this->finding(Finding::SEVERITY_ERROR, $rule, sprintf(
            'The action "%s" sends message template %d, which does not exist.',
            $action['label'] ?: $action['name'], $templateId
          ))
            ->withHint('Point the action at an existing template. Until then the rule fires and the '
              . 'mail does not arrive — and CiviRules does not report that back to anyone.')
            ->withDetails([
              'Trigger'     => $rule['trigger_label'],
              'Action'      => $action['label'] ?: $action['name'],
              'Template id' => $templateId,
            ]);
          continue;
        }

        if (empty($templates[$templateId]['is_active'])) {
          $findings[] = $this->finding(Finding::SEVERITY_WARNING, $rule, sprintf(
            'The action "%s" sends message template %d (%s), which is disabled.',
            $action['label'] ?: $action['name'], $templateId, $templates[$templateId]['title']
          ))
            ->withHint('Re-enable the template or choose another one.')
            ->withDetails([
              'Trigger'  => $rule['trigger_label'],
              'Action'   => $action['label'] ?: $action['name'],
              'Template' => sprintf('%d (%s)', $templateId, $templates[$templateId]['title']),
            ]);
        }
      }
    }

    return $findings;
  }

  /**
   * Dig the template id out of the action parameters.
   *
   * Different mail actions use different keys for the same thing, and some
   * store the id as a string. Anything that is not a positive integer is
   * treated as "no template configured" rather than as a broken reference.
   */
  private function extractTemplateId(array $params): ?int {
    foreach (['template_id', 'msg_template_id', 'message_template_id'] as $key) {
      if (!isset($params[$key])) {
        continue;
      }
      $value = $params[$key];
      if (is_numeric($value) && (int) $value > 0) {
        return (int) $value;
      }
    }
    return NULL;
  }

}
