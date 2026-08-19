<?php

namespace Civi\Civirulesoptimize;

use Civi\Civirulesoptimize\Fixer\FixerInterface;

/**
 * Looks up a fixer by the name a finding refers to.
 *
 * Deliberately a closed list rather than a class-name lookup: the fixer name
 * travels through a form submission, and turning a submitted string into a
 * class to instantiate is how a dashboard becomes an arbitrary-code endpoint.
 */
class FixerRegistry {

  const FIXERS = [
    'set_condition_link'     => Fixer\SetConditionLink::class,
    'swap_condition_weights' => Fixer\SwapConditionWeights::class,
    'disable_rule'           => Fixer\DisableRule::class,
  ];

  /**
   * @throws \CRM_Core_Exception when the name is not one we ship
   */
  public static function get(string $name): FixerInterface {
    $classes = self::FIXERS;

    // Other extensions may add fixers, but only through the hook — never
    // through the request.
    \CRM_Utils_Hook::singleton()->invoke(
      ['fixers'], $classes, \CRM_Utils_Hook::$_nullObject, \CRM_Utils_Hook::$_nullObject,
      \CRM_Utils_Hook::$_nullObject, \CRM_Utils_Hook::$_nullObject, \CRM_Utils_Hook::$_nullObject,
      'civicrm_civirulesoptimize_fixers'
    );

    if (!isset($classes[$name])) {
      throw new \CRM_Core_Exception(sprintf('Unknown fixer "%s"', $name));
    }
    $class = $classes[$name];
    if (!class_exists($class) || !is_subclass_of($class, FixerInterface::class)) {
      throw new \CRM_Core_Exception(sprintf('Fixer "%s" is not usable', $name));
    }

    return new $class();
  }

  public static function exists(string $name): bool {
    try {
      self::get($name);
      return TRUE;
    }
    catch (\CRM_Core_Exception $e) {
      return FALSE;
    }
  }

}
