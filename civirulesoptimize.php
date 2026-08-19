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
  _civirulesoptimize_register_templates();
}

/**
 * Put this extension's templates/ directory on Smarty's search path.
 *
 * Civix writes `<mixin>smarty@1.0.3</mixin>` into info.xml and leaves it at
 * that, which is fine on a site that has the mixin — but that mixin is not part
 * of CiviCRM core, it is a file the extension is expected to ship in mixin/.
 * When it is absent, the classes still load, the page callback still runs, and
 * the failure only appears at the very last step, as
 * "Unable to load 'file:CRM/Civirulesoptimize/Page/Dashboard.tpl'" — a 500 that
 * says nothing about its cause.
 *
 * Registering the directory here removes that dependency entirely. It costs an
 * array merge per request and works on every version this extension supports.
 */
function _civirulesoptimize_register_templates(): void {
  $dir = __DIR__ . DIRECTORY_SEPARATOR . 'templates';
  if (!is_dir($dir)) {
    return;
  }

  $smarty = CRM_Core_Smarty::singleton();
  // Smarty 2 kept the directories in a property; 3 and later use accessors.
  $isSmarty2 = isset($smarty->_version) && version_compare($smarty->_version, 3, '<');
  $dirs = (array) ($isSmarty2 ? $smarty->template_dir : $smarty->getTemplateDir());

  // Ours first, so an extension can override a core template if it ever needs to.
  array_unshift($dirs, $dir);
  $dirs = array_unique(array_map(function ($path) {
    return rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $path), '/') . '/';
  }, $dirs));

  if ($isSmarty2) {
    $smarty->template_dir = $dirs;
  }
  else {
    $smarty->setTemplateDir($dirs);
  }
}

/**
 * Implements hook_civicrm_alterSettingsFolders().
 *
 * Same reasoning as the template directory above: civix declares
 * `<mixin>setting-php@1.0.0</mixin>` and expects the extension to ship that
 * mixin, and when it is not there the settings silently resolve to NULL instead
 * of their declared defaults. Registering the folder here makes
 * settings/*.setting.php work regardless.
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_alterSettingsFolders/
 */
function civirulesoptimize_civicrm_alterSettingsFolders(&$metaDataFolders = NULL): void {
  $settingsDir = __DIR__ . DIRECTORY_SEPARATOR . 'settings';
  if (is_dir($settingsDir) && !in_array($settingsDir, (array) $metaDataFolders, TRUE)) {
    $metaDataFolders[] = $settingsDir;
  }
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
