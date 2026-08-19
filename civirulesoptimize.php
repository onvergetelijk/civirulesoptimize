<?php

require_once 'civirulesoptimize.civix.php';

use Civi\Civirulesoptimize\Analyzer;
use Civi\Civirulesoptimize\Finding;
use CRM_Civirulesoptimize_ExtensionUtil as E;

/**
 * Implements hook_civicrm_config().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_config/
 */
function civirulesoptimize_civicrm_config(&$config): void {
  _civirulesoptimize_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_install
 */
function civirulesoptimize_civicrm_install(): void {
  _civirulesoptimize_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_enable
 */
function civirulesoptimize_civicrm_enable(): void {
  _civirulesoptimize_civix_civicrm_enable();
}

/**
 * Implements hook_civicrm_check().
 *
 * Surfaces the findings that mean a rule is broken on CiviCRM's own status page,
 * so a site that nobody opens this dashboard on still gets told.
 *
 * Only critical findings are reported here, and they are rolled up into one
 * message per check. The status page is shared with every other extension;
 * filling it with two hundred rows about rule hygiene would make it useless for
 * everyone, this extension included.
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_check/
 */
function civirulesoptimize_civicrm_check(&$messages, $statusNames = [], $includeDisabled = FALSE): void {
  if ($statusNames && !in_array('civirulesoptimizeBrokenRules', $statusNames, TRUE)) {
    return;
  }
  if (!$includeDisabled && \Civi::settings()->get('civirulesoptimize_status_check') === FALSE) {
    return;
  }

  try {
    $findings = (new Analyzer())->run();
  }
  catch (Throwable $e) {
    // The status page must never be the thing that breaks.
    Civi::log()->error('CiviRules Optimize: status check failed: {message}', ['message' => $e->getMessage()]);
    return;
  }

  $critical = array_filter($findings, function (Finding $finding) {
    return $finding->severity === Finding::SEVERITY_CRITICAL;
  });
  if (!$critical) {
    return;
  }

  $lines = [];
  foreach (array_slice($critical, 0, 10) as $finding) {
    $lines[] = sprintf('<li>%s: %s</li>',
      htmlspecialchars((string) ($finding->ruleLabel ?? E::ts('Rule %1', [1 => $finding->ruleId]))),
      htmlspecialchars($finding->message));
  }
  if (count($critical) > 10) {
    $lines[] = sprintf('<li>%s</li>', E::ts('…and %1 more', [1 => count($critical) - 10]));
  }

  $messages[] = new CRM_Utils_Check_Message(
    'civirulesoptimizeBrokenRules',
    sprintf('<p>%s</p><ul>%s</ul><p><a href="%s">%s</a></p>',
      E::ts('%1 CiviRules rule(s) are enabled but cannot fire. They look healthy in the rules '
        . 'screen and do nothing at all.', [1 => count($critical)]),
      implode('', $lines),
      CRM_Utils_System::url('civicrm/civirulesoptimize'),
      E::ts('Open CiviRules Optimize')
    ),
    E::ts('CiviRules: rules that cannot fire'),
    \Psr\Log\LogLevel::CRITICAL,
    'fa-cogs'
  );
}
