<?php

namespace Civi\Api4;

use Civi\Api4\Generic\AbstractEntity;
use Civi\Api4\Generic\BasicGetFieldsAction;
use Civi\Api4\Generic\BasicGetAction;
use Civi\Civirulesoptimize\Analyzer;

/**
 * Findings from the CiviRules Optimize analysis, as an API entity.
 *
 * Not stored anywhere: every call re-runs the analysis, so what you get back is
 * the state of the rules at that moment. That makes it usable from the command
 * line and from SearchKit without a synchronisation step to get wrong:
 *
 *   cv api4 CivirulesOptimizeFinding.get +w severity=critical
 *   cv api4 CivirulesOptimizeFinding.get +s rule_id,rule_label,message
 *
 * Applying a fix is deliberately not an API action. A repair should be preceded
 * by a preview and confirmed by a person; wiring it up for scripts would make it
 * far too easy to "fix" three hundred rules in one go and find out afterwards.
 *
 * @searchable none
 * @package Civi\Api4
 */
class CivirulesOptimizeFinding extends AbstractEntity {

  /**
   * @param bool $checkPermissions
   *
   * @return BasicGetAction
   */
  public static function get($checkPermissions = TRUE) {
    return (new BasicGetAction(static::getEntityName(), __FUNCTION__, function () {
      $rows = [];
      foreach ((new Analyzer())->run() as $finding) {
        $row = $finding->toArray();
        // Flatten for the API: a list of key => value pairs travels better than
        // a nested structure whose keys differ per finding.
        $row['details'] = json_encode($row['details']);
        $row['fix_params'] = json_encode($row['fix_params']);
        $rows[] = $row;
      }
      return $rows;
    }))->setCheckPermissions($checkPermissions);
  }

  /**
   * @param bool $checkPermissions
   *
   * @return BasicGetFieldsAction
   */
  public static function getFields($checkPermissions = TRUE) {
    return (new BasicGetFieldsAction(static::getEntityName(), __FUNCTION__, function () {
      return [
        ['name' => 'key', 'title' => 'Key', 'description' => 'Stable identifier for this finding'],
        ['name' => 'check_name', 'title' => 'Check', 'description' => 'Which check reported it'],
        ['name' => 'severity', 'title' => 'Severity', 'options' => [
          'critical' => 'Critical', 'error' => 'Error', 'warning' => 'Warning',
          'notice' => 'Notice', 'info' => 'Info',
        ]],
        ['name' => 'message', 'title' => 'Message'],
        ['name' => 'hint', 'title' => 'Hint', 'description' => 'What to do about it'],
        ['name' => 'rule_id', 'title' => 'Rule ID', 'data_type' => 'Integer'],
        ['name' => 'rule_label', 'title' => 'Rule'],
        ['name' => 'details', 'title' => 'Details', 'description' => 'Evidence, as JSON'],
        ['name' => 'fixer', 'title' => 'Fixer', 'description' => 'Machine name of the repair, if one exists'],
        ['name' => 'fix_params', 'title' => 'Fix parameters', 'description' => 'As JSON'],
        ['name' => 'fix_description', 'title' => 'What the fix would do'],
      ];
    }))->setCheckPermissions($checkPermissions);
  }

  public static function permissions() {
    return [
      'default' => ['administer CiviRules'],
    ];
  }

}
