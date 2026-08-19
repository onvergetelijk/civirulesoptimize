<?php

/**
 * Put the dashboard next to the CiviRules entries in the navigation menu,
 * where somebody looking after rules will already be.
 */

use CRM_Civirulesoptimize_ExtensionUtil as E;

return [
  [
    'name'   => 'CiviRulesOptimize_Navigation',
    'entity' => 'Navigation',
    'params' => [
      'version'    => 4,
      'values'     => [
        'label'      => E::ts('CiviRules Optimize'),
        'name'       => 'civirulesoptimize',
        'url'        => 'civicrm/civirulesoptimize',
        'permission' => ['administer CiviRules'],
        'parent_id.name' => 'CiviRules',
        'is_active'  => TRUE,
        'weight'     => 90,
      ],
      'match'      => ['name'],
    ],
  ],
];
