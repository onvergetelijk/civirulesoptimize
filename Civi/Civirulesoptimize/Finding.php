<?php

namespace Civi\Civirulesoptimize;

/**
 * One observation about one rule.
 *
 * A finding is a value object: checks produce them, the dashboard renders them
 * and fixers consume them. It carries everything needed to explain the problem
 * to a human and, where a fix exists, everything the fixer needs to apply it.
 */
class Finding {

  /**
   * Severity levels, borrowed from PSR-3 so they line up with the levels
   * CiviCRM's own system checks use (CRM_Utils_Check_Message).
   */
  const SEVERITY_CRITICAL = 'critical';
  const SEVERITY_ERROR    = 'error';
  const SEVERITY_WARNING  = 'warning';
  const SEVERITY_NOTICE   = 'notice';
  const SEVERITY_INFO     = 'info';

  /**
   * Sort order for the dashboard: most severe first.
   */
  const SEVERITY_ORDER = [
    self::SEVERITY_CRITICAL => 0,
    self::SEVERITY_ERROR    => 1,
    self::SEVERITY_WARNING  => 2,
    self::SEVERITY_NOTICE   => 3,
    self::SEVERITY_INFO     => 4,
  ];

  /**
   * Machine name of the check that produced this finding, e.g. 'missing_condition_link'.
   *
   * @var string
   */
  public $checkName;

  /**
   * @var string one of the SEVERITY_* constants
   */
  public $severity = self::SEVERITY_WARNING;

  /**
   * Short human-readable summary of what is wrong with this particular rule.
   *
   * @var string
   */
  public $message = '';

  /**
   * What the administrator should do about it, in plain language.
   *
   * @var string
   */
  public $hint = '';

  /**
   * @var int|null
   */
  public $ruleId;

  /**
   * @var string|null
   */
  public $ruleLabel;

  /**
   * Extra rows shown when the finding is expanded: label => value.
   * Use it for the evidence (weights, class names, counts) rather than cramming
   * it all into the message.
   *
   * @var array
   */
  public $details = [];

  /**
   * Machine name of the fixer that can repair this finding, or NULL when there
   * is nothing safe to automate.
   *
   * @var string|null
   */
  public $fixer;

  /**
   * Everything the fixer needs. Kept deliberately small and explicit: ids and
   * scalars only, so it survives a round trip through the dashboard form.
   *
   * @var array
   */
  public $fixParams = [];

  /**
   * One-line description of what the fix would do, shown on the button's
   * confirmation screen. Written for someone who has not read the code.
   *
   * @var string
   */
  public $fixDescription = '';

  /**
   * Estimated milliseconds saved per write once this finding is fixed, or NULL
   * where no honest estimate exists.
   *
   * Only the performance checks fill this in. A rule that cannot fire is worth
   * fixing because it does not work, not because of the milliseconds — putting
   * a number there would invite the reader to weigh the wrong thing.
   *
   * @var float|null
   */
  public $savingMs;

  public function __construct(string $checkName, string $severity, string $message) {
    $this->checkName = $checkName;
    $this->severity = $severity;
    $this->message = $message;
  }

  /**
   * @return static
   */
  public static function create(string $checkName, string $severity, string $message): self {
    return new static($checkName, $severity, $message);
  }

  /**
   * @return $this
   */
  public function forRule(?int $ruleId, ?string $ruleLabel): self {
    $this->ruleId = $ruleId;
    $this->ruleLabel = $ruleLabel;
    return $this;
  }

  /**
   * @return $this
   */
  public function withHint(string $hint): self {
    $this->hint = $hint;
    return $this;
  }

  /**
   * @return $this
   */
  public function withDetails(array $details): self {
    $this->details = $details;
    return $this;
  }

  /**
   * @return $this
   */
  public function withFix(string $fixer, array $fixParams, string $fixDescription): self {
    $this->fixer = $fixer;
    $this->fixParams = $fixParams;
    $this->fixDescription = $fixDescription;
    return $this;
  }

  /**
   * @return $this
   */
  public function withSaving(?float $savingMs): self {
    $this->savingMs = $savingMs;
    return $this;
  }

  public function isFixable(): bool {
    return !empty($this->fixer);
  }

  /**
   * Stable identifier for this finding, so the dashboard can post a fix back
   * without us having to store findings anywhere between requests.
   */
  public function getKey(): string {
    return $this->checkName . ':' . ($this->ruleId ?? '0') . ':' . md5(serialize($this->fixParams));
  }

  public function toArray(): array {
    return [
      'check_name'      => $this->checkName,
      'severity'        => $this->severity,
      'message'         => $this->message,
      'hint'            => $this->hint,
      'rule_id'         => $this->ruleId,
      'rule_label'      => $this->ruleLabel,
      'details'         => $this->details,
      'fixer'           => $this->fixer,
      'fix_params'      => $this->fixParams,
      'fix_description' => $this->fixDescription,
      'saving_ms'       => $this->savingMs,
      'key'             => $this->getKey(),
    ];
  }

}
