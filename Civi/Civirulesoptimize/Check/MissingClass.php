<?php

namespace Civi\Civirulesoptimize\Check;

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;

/**
 * A condition or action pointing at a class that no longer exists.
 *
 * Happens after an extension that provided conditions or actions is removed or
 * renamed. The rule survives the removal and keeps looking healthy in the UI,
 * but the engine cannot instantiate the missing class.
 */
class MissingClass extends AbstractCheck {

  public function getName(): string {
    return 'missing_class';
  }

  public function getTitle(): string {
    return 'Condition or action class does not exist';
  }

  public function getDescription(): string {
    return 'The class that implements this condition or action cannot be loaded — usually because '
      . 'the extension that provided it has been removed or renamed.';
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
          $className = (string) $component['class_name'];
          if ($className === '') {
            $findings[] = $this->finding(Finding::SEVERITY_CRITICAL, $rule, sprintf(
              'A %s in this rule has no class name at all, so it cannot be evaluated.', $noun
            ))->withHint(sprintf('Open the rule and re-select the %s, or remove it.', $noun));
            continue;
          }
          if (class_exists($className)) {
            continue;
          }

          $findings[] = $this->finding(Finding::SEVERITY_CRITICAL, $rule, sprintf(
            'The %s "%s" points at class %s, which does not exist on this site.',
            $noun, $component['label'] ?: $component['name'], $className
          ))
            ->withHint('Either re-install the extension that provided it, or open the rule and '
              . 'replace it. Until then the rule cannot do what it says it does.')
            ->withDetails([
              'Trigger' => $rule['trigger_label'],
              'Class'   => $className,
              'Type'    => ucfirst($noun),
            ]);
        }
      }
    }

    return $findings;
  }

}
