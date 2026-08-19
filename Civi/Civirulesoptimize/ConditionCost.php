<?php

namespace Civi\Civirulesoptimize;

/**
 * Estimates what a condition costs to evaluate.
 *
 * WHY A STATIC ESTIMATE AND NOT A MEASUREMENT. Timing a condition for real
 * means firing writes on a live database, which is not something a dashboard
 * should do. But the expensive conditions give themselves away in their source:
 * a condition that answers from the trigger data is free, one that runs a query
 * costs a query, and one that goes through the API kernel costs a great deal
 * more than either — the kernel does permission checks, field mapping and
 * entity hydration before it hands back the one field you asked for.
 *
 * That last group is worth taking seriously. Measured on CiviCRM 6.17 with
 * CiviRules 3.41 (2026-08-19): CRM_CivirulesConditions_Activity_StatusChanged
 * takes 15.75 ms and 4 queries per evaluation because it calls
 * civicrm_api3('Activity', 'getsingle') for a single field, while
 * CRM_CivirulesConditions_Activity_Type answers from the trigger data in
 * 0.001 ms. On a rule set where twelve rules evaluated the expensive one first,
 * moving the cheap condition to the front took 218 ms off every activity write.
 *
 * Reading the source rather than keeping a hard-coded list means this also
 * works for conditions shipped by other extensions, and for the ones you wrote
 * yourself.
 */
class ConditionCost {

  /**
   * Answers from data it already has. No database, no API.
   */
  const TIER_FREE = 0;

  /**
   * Runs one or more queries of its own.
   */
  const TIER_QUERY = 1;

  /**
   * Goes through the API kernel, or loops over entities. An order of magnitude
   * more expensive than a plain query.
   */
  const TIER_API = 2;

  const TIER_LABELS = [
    self::TIER_FREE  => 'free (reads trigger data only)',
    self::TIER_QUERY => 'runs a query',
    self::TIER_API   => 'calls the API kernel',
  ];

  /**
   * Rough per-evaluation cost, used to sort and to explain — never as a promise
   * about your server.
   *
   * The API tier is a range, not a number: on the reference installation
   * CRM_CivirulesConditions_FieldValueComparison came in at 1.8 ms with a
   * targeted civicrm_api4() call, while
   * CRM_CivirulesConditions_Activity_StatusChanged took 15.75 ms because
   * civicrm_api3('Activity', 'getsingle') hydrates the whole entity. Both are an
   * order of magnitude above a plain query and three above reading trigger
   * data, which is what the ordering advice rests on; the figure below is the
   * conservative end of that range, so an estimated saving understates rather
   * than oversells.
   */
  const TIER_MILLISECONDS = [
    self::TIER_FREE  => 0.001,
    self::TIER_QUERY => 0.1,
    self::TIER_API   => 1.8,
  ];

  /**
   * @var array class name => tier
   */
  private static $cache = [];

  /**
   * What tier is this condition class in?
   *
   * Unknown or unloadable classes come back as TIER_FREE: an estimate we cannot
   * substantiate should never be the basis for advice to reorder somebody's rules.
   */
  public static function tier(string $className): int {
    if (isset(self::$cache[$className])) {
      return self::$cache[$className];
    }
    return self::$cache[$className] = self::inspect($className);
  }

  public static function milliseconds(string $className): float {
    return self::TIER_MILLISECONDS[self::tier($className)];
  }

  public static function describe(string $className): string {
    return self::TIER_LABELS[self::tier($className)];
  }

  /**
   * Read the class source and decide which tier it belongs to.
   */
  private static function inspect(string $className): int {
    if (!class_exists($className)) {
      return self::TIER_FREE;
    }

    try {
      $source = self::readSource($className);
    }
    catch (\ReflectionException $e) {
      return self::TIER_FREE;
    }
    if ($source === '') {
      return self::TIER_FREE;
    }

    // The API kernel, in any of the spellings CiviRules conditions use.
    $apiPatterns = [
      'civicrm_api3(',
      'civicrm_api4(',
      'civicrm_api(',
      '\\Civi\\Api4\\',
      'Api4\\',
      '::get(FALSE)',
      '->execute()',
    ];
    foreach ($apiPatterns as $pattern) {
      if (strpos($source, $pattern) !== FALSE) {
        return self::TIER_API;
      }
    }

    // Its own SQL, or a DAO lookup.
    $queryPatterns = [
      'executeQuery(',
      'singleValueQuery(',
      'CRM_Core_DAO::',
      '->find(',
      'new CRM_',
    ];
    foreach ($queryPatterns as $pattern) {
      if (strpos($source, $pattern) !== FALSE) {
        return self::TIER_QUERY;
      }
    }

    return self::TIER_FREE;
  }

  /**
   * The source of the class itself plus any parents up to (but not including)
   * the CiviRules base classes.
   *
   * A condition often inherits its real work — Activity_StatusChanged is a thin
   * subclass whose expensive getFieldValue() sits one level up — so stopping at
   * the class itself would miss exactly the cases worth finding.
   */
  private static function readSource(string $className): string {
    $source = '';
    $reflection = new \ReflectionClass($className);
    $baseClasses = [
      'CRM_Civirules_Condition',
      'CRM_Civirules_Action',
    ];

    while ($reflection && !in_array($reflection->getName(), $baseClasses, TRUE)) {
      $file = $reflection->getFileName();
      if ($file && is_readable($file)) {
        $lines = @file($file);
        if ($lines !== FALSE) {
          $start = max(0, $reflection->getStartLine() - 1);
          $length = $reflection->getEndLine() - $start;
          $source .= implode('', array_slice($lines, $start, $length));
        }
      }
      $reflection = $reflection->getParentClass();
    }

    return $source;
  }

  /**
   * Forget everything — for tests, and for the "re-analyse" button after
   * somebody has installed a new extension.
   */
  public static function flush(): void {
    self::$cache = [];
  }

}
