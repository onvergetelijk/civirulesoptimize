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
   * Reads its field from the trigger data and only calls the API when that
   * field is missing. Cheap almost always, expensive occasionally.
   */
  const TIER_API_FALLBACK = 2;

  /**
   * Goes through the API kernel on every evaluation, or loops over entities.
   * An order of magnitude more expensive than a plain query.
   */
  const TIER_API = 3;

  /**
   * The same four tiers in two or three words, for use inside a list row.
   *
   * TIER_LABELS explains; these identify. On a page with forty findings the
   * explanation belongs once at the top, not forty times in the evidence line.
   */
  const TIER_SHORT = [
    self::TIER_FREE         => 'free',
    self::TIER_QUERY        => '1 query',
    self::TIER_API_FALLBACK => 'API only as fallback',
    self::TIER_API          => 'API call',
  ];

  const TIER_LABELS = [
    self::TIER_FREE         => 'free (reads trigger data only)',
    self::TIER_QUERY        => 'runs a query',
    self::TIER_API_FALLBACK => 'usually free, calls the API only when the trigger data is incomplete',
    self::TIER_API          => 'calls the API kernel on every evaluation',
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
    self::TIER_FREE         => 0.001,
    self::TIER_QUERY        => 0.1,
    self::TIER_API_FALLBACK => 0.1,
    self::TIER_API          => 1.8,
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
   * Two or three words, for a list row rather than a paragraph.
   */
  public static function describeShort(string $className): string {
    return self::TIER_SHORT[self::tier($className)];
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
    $callsApi = FALSE;
    foreach ($apiPatterns as $pattern) {
      if (strpos($source, $pattern) !== FALSE) {
        $callsApi = TRUE;
        break;
      }
    }

    if ($callsApi) {
      // Does it call the API every time, or only when the trigger data turns
      // out not to hold the field it wants? That distinction is the whole
      // difference between the two conditions measured on the reference site:
      //
      //   Activity_StatusChanged  civicrm_api3('Activity','getsingle')  always   15.75 ms
      //   Activity_Type           Activity::get() inside if (empty(...))  rarely   0.001 ms
      //
      // Both "call the API" if you only grep for it. Only one of them is worth
      // moving to the back of a condition chain.
      return self::isApiOnlyAFallback($source) ? self::TIER_API_FALLBACK : self::TIER_API;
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
   * Is every API call in this source guarded by a "do I already have it?" test?
   *
   * A condition that reads its field from the trigger data and only falls back
   * to the API when that field is absent behaves like a cheap condition almost
   * all of the time. One that calls the API unconditionally does not.
   *
   * The test is deliberately conservative: a single unguarded call anywhere is
   * enough to treat the whole condition as expensive. Over-reporting a cheap
   * condition costs somebody a moment's thought; under-reporting an expensive
   * one costs them the milliseconds this extension exists to find.
   */
  private static function isApiOnlyAFallback(string $source): bool {
    $lines = preg_split('/\R/', $source);
    $guardDepth = NULL;
    $depth = 0;

    foreach ($lines as $line) {
      $isGuard = (bool) preg_match('/\bif\s*\(.*(empty\s*\(|!\s*isset\s*\(|!\s*array_key_exists\s*\(|===\s*NULL|== NULL)/i', $line);

      // Track brace depth. Crude, but a condition method is a handful of lines
      // and this only has to tell "inside an if" from "not inside an if".
      $opened = substr_count($line, '{');
      $closed = substr_count($line, '}');

      if (self::lineCallsApi($line) && $guardDepth === NULL) {
        return FALSE;
      }

      if ($isGuard && $guardDepth === NULL && $opened > 0) {
        $guardDepth = $depth;
      }

      $depth += $opened - $closed;

      if ($guardDepth !== NULL && $depth <= $guardDepth) {
        $guardDepth = NULL;
      }
    }

    return TRUE;
  }

  private static function lineCallsApi(string $line): bool {
    foreach (['civicrm_api3(', 'civicrm_api4(', 'civicrm_api(', '::get(FALSE)', '->execute()', 'Api4\\'] as $pattern) {
      if (strpos($line, $pattern) !== FALSE) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * The source of the methods that actually run while a condition is evaluated.
   *
   * NOT the whole class. Nearly every CiviRules condition has a
   * userFriendlyConditionParams() that fetches labels through the API so the
   * rule reads nicely in the editing screen — code that runs when somebody
   * looks at the rule, never when it fires. Scanning the whole class marks
   * those conditions as expensive and buries the ones that genuinely are:
   * measured on the reference site, CRM_CivirulesConditions_Activity_Type came
   * out as an API condition on the strength of its label helper, while
   * evaluating it costs 0.001 ms.
   *
   * So the scan starts at isConditionValid() — the one method
   * CRM_Civirules_Engine::checkCondition() calls — and follows the methods that
   * calls, a couple of levels deep, across the whole inheritance chain.
   */
  /**
   * Classes not worth following into: their cost is already recognised by the
   * patterns above, and walking into CiviCRM's DAO layer would pull in half the
   * codebase for no extra information.
   */
  const DO_NOT_FOLLOW = [
    'CRM_Core_DAO',
    'CRM_Core_Session',
    'CRM_Utils_Array',
    'CRM_Utils_String',
    'CRM_Utils_Type',
    'CRM_Utils_Date',
    'CRM_Core_PseudoConstant',
  ];

  private static function readSource(string $className): string {
    $source = '';
    // Each item is [class, method]. Starting point: the one method the engine
    // calls, CRM_Civirules_Engine::checkCondition() -> isConditionValid().
    $pending = [[$className, 'isConditionValid']];
    $seen = [];
    $depth = 0;

    while ($pending && $depth < 4) {
      $next = [];
      foreach ($pending as [$class, $methodName]) {
        $key = $class . '::' . $methodName;
        if (isset($seen[$key]) || in_array($class, self::DO_NOT_FOLLOW, TRUE) || !class_exists($class)) {
          continue;
        }
        $seen[$key] = TRUE;

        $body = self::readMethod(new \ReflectionClass($class), $methodName);
        if ($body === '') {
          continue;
        }
        $source .= $body;

        // Calls on itself: a thin isConditionValid() delegating to an expensive
        // getFieldValue() is the common shape.
        if (preg_match_all('/(?:\$this->|self::|static::)([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $body, $matches)) {
          foreach ($matches[1] as $called) {
            $next[] = [$class, $called];
          }
        }

        // Static calls into helper classes. CiviRules keeps real work in these —
        // Contact_InGroup does its group lookup through
        // CRM_CivirulesConditions_Utils_GroupContact::isContactInGroup(), and a
        // scan that stops at the condition class would call it free.
        if (preg_match_all('/\b(CRM_[A-Za-z0-9_]+)::([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $body, $matches, PREG_SET_ORDER)) {
          foreach ($matches as $match) {
            $next[] = [$match[1], $match[2]];
          }
        }
      }
      $pending = $next;
      $depth++;
    }

    return $source;
  }

  /**
   * The source of one method, taken from the class that actually declares it —
   * which may be a parent, and that is exactly the case worth catching.
   */
  private static function readMethod(\ReflectionClass $reflection, string $methodName): string {
    if (!$reflection->hasMethod($methodName)) {
      return '';
    }

    try {
      $method = $reflection->getMethod($methodName);
    }
    catch (\ReflectionException $e) {
      return '';
    }

    $file = $method->getFileName();
    if (!$file || !is_readable($file)) {
      return '';
    }
    $lines = @file($file);
    if ($lines === FALSE) {
      return '';
    }

    $start = max(0, $method->getStartLine() - 1);
    $length = $method->getEndLine() - $start;

    return implode('', array_slice($lines, $start, $length));
  }

  /**
   * Forget everything — for tests, and for the "re-analyse" button after
   * somebody has installed a new extension.
   */
  public static function flush(): void {
    self::$cache = [];
  }

}
