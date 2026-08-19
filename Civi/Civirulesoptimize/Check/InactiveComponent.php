<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;

/**
 * A rule using a condition or action whose definition has been disabled.
 *
 * civirule_condition and civirule_action have their own is_active flag,
 * separate from the one on the rule's use of them. Disabling a definition hides
 * it from the "add condition" list but leaves existing rules pointing at it.
 */
class InactiveComponent extends AbstractCheck {

  public function getName(): string {
    return 'inactive_component';
  }

  public function getTitle(): string {
    return 'Rule uses a disabled condition or action type';
  }

  public function getDescription(): string {
    return 'The condition or action type itself has been disabled system-wide, while this rule '
      . 'still refers to it.';
  }

  public function getGroup(): string {
    return Analyzer::GROUP_CORRECTNESS;
  }

  public function run(): array {
    $findings = [];

    foreach ($this->inventory->getActiveRules() as $rule) {
      foreach (['conditions' => 'condition', 'actions' => 'action'] as $key => $noun) {
        foreach ($rule[$key] as $component) {
          if (empty($component['is_active'])) {
            continue;
          }
          $definitionActive = $component[$noun . '_is_active'] ?? NULL;
          if ($definitionActive === NULL || $definitionActive === 1) {
            continue;
          }

          $findings[] = $this->finding(Finding::SEVERITY_WARNING, $rule, sprintf(
            'This rule uses the %s "%s", but that %s type is disabled system-wide.',
            $noun, $component['label'] ?: $component['name'], $noun
          ))
            ->withHint(sprintf('Either re-enable the %s type, or take it out of this rule. Leaving '
              . 'it as it is makes the rule harder to reason about than it needs to be.', $noun))
            ->withDetails([
              'Trigger' => $rule['trigger_label'],
              'Type'    => ucfirst($noun),
              'Class'   => $this->shortClass((string) $component['class_name']),
            ]);
        }
      }
    }

    return $findings;
  }

}
