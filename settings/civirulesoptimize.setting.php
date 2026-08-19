<?php

use CRM_Civirulesoptimize_ExtensionUtil as E;

return [
  'civirulesoptimize_disabled_checks' => [
    'name'        => 'civirulesoptimize_disabled_checks',
    'type'        => 'Array',
    'default'     => [],
    'title'       => E::ts('Disabled checks'),
    'description' => E::ts('Machine names of checks that should not run. Use this for a check that '
      . 'reports something you have consciously decided to live with, so the dashboard keeps '
      . 'showing you only what you still want to act on.'),
    'is_domain'   => 1,
    'is_contact'  => 0,
    'html_type'   => 'text',
    'settings_pages' => [],
  ],
  'civirulesoptimize_status_check' => [
    'name'        => 'civirulesoptimize_status_check',
    'type'        => 'Boolean',
    'default'     => TRUE,
    'title'       => E::ts('Report broken rules on the status page'),
    'description' => E::ts('Adds a message to CiviCRM\'s system status page when rules are enabled '
      . 'but cannot fire. Only critical findings are reported there.'),
    'is_domain'   => 1,
    'is_contact'  => 0,
    'html_type'   => 'checkbox',
    'settings_pages' => [],
  ],
];
