# CiviRules Optimize

A health dashboard for [CiviRules](https://lab.civicrm.org/extensions/civirules).

It answers three questions about the rules on your site:

1. **Which rules cannot fire?** Some ways of breaking a CiviRules rule leave no trace at
   all — the rule stays enabled, the screen looks right, and it silently never runs again.
2. **Which rules make every write slower than it needs to be?** Conditions are evaluated in
   order and the chain stops at the first failure, so the order you happen to have put them
   in decides how much work happens on every single save.
3. **Which rules is nobody using?** Rules that have never fired, rules that stopped firing a
   year ago, rules that are exact duplicates of each other.

## How it is laid out

Three levels, because a site with a hundred rules produces hundreds of findings and they do
not all deserve the same attention:

1. **The dashboard** — three categories, how many findings each holds, what fixing them is
   estimated to save per write, and a **Fix all in this category** button. Plus one button
   that fixes everything safely fixable across all three.
2. **The category report** — every finding in one category, check by check, each with its own
   explanation above its findings. This is the page to read end to end, or print, or send to
   whoever has to decide.
3. **The check page** — one kind of problem at a time, for when you are working through it.

Findings that can be repaired safely have a **Fix this** button. Everything else comes with
an explanation of what to do by hand. Every fix — single or bulk — shows a preview first,
runs in a transaction, verifies its own result, and can be undone afterwards. A bulk run is
undone in one go.

## Why this exists

CiviRules is doing more work on your site than it looks like. Every enabled rule on a
trigger is loaded and evaluated on every matching write, whether it fires or not — and the
cost of a rule that never fires is exactly the same as the cost of one that does.

On the installation this extension was written for, measured on CiviCRM 6.17 with CiviRules
3.41:

| write | rules on the trigger | attributable to CiviRules |
|---|---|---|
| `Activity.update` | 41 | **+390 ms, +412 queries — 98% of the write** |
| `Contribution.update` | 3, cascading to 44 | +530 ms, +638 queries |
| `Participant.update` | 10 | +101 ms, +116 queries |
| `Contact.update` | 0 | +3.8 ms, +4 queries |

Not one rule fired during those measurements. All of it was condition evaluation — and
more than half of it came from a single condition class that calls the API kernel to read
one field, evaluated twelve times per write because twelve rules had it in first position.
Moving the cheap condition in front of it took 218 ms and 44 queries off every activity
edit, without changing what a single rule does.

That is the kind of thing this extension looks for.

## Requirements

* CiviCRM 5.75 or later
* CiviRules 3.x

No configuration is needed. The dashboard is read-only until you press a button.

## Installation

```bash
cv ext:download civirulesoptimize@https://github.com/magnolia61/civirulesoptimize/archive/main.zip
cv en civirulesoptimize
```

Or clone into your extensions directory and enable it:

```bash
git clone https://github.com/magnolia61/civirulesoptimize.git
cv en civirulesoptimize
```

The dashboard appears under **Administer → Automation → CiviRules Optimize**, and requires
the `administer CiviRules` permission — the same one the rules themselves need.

## The checks

### Rules that do not work as intended

| Check | What it finds | Severity | Fixable |
|---|---|---|---|
| `missing_condition_link` | A condition after the first with no AND/OR. The engine's default branch sets the whole rule to FALSE, so **the rule never fires** and nothing says so. | critical | yes |
| `unknown_condition_link` | A link that is neither AND nor OR — same silent death, usually from a hand-edited row or an import. | critical | yes |
| `inactive_trigger` | An enabled rule on a trigger that is disabled or gone. The engine only selects rules whose trigger is active. | critical | no |
| `missing_class` | A condition or action whose PHP class no longer exists, typically after removing an extension. | critical | no |
| `missing_message_template` | A mail action pointing at a message template that has been deleted or disabled. The rule fires, the mail does not arrive. | error / warning | no |
| `duplicate_condition_weights` | Two conditions with the same weight, so their order depends on their row id. | warning (error if the rule contains an OR) | no |
| `inactive_component` | A rule using a condition or action type that has been disabled system-wide. | warning | no |
| `no_active_actions` | An enabled rule with no enabled action: it evaluates its conditions on every write and then does nothing. | warning | yes |

### Rules that make writes slower than needed

| Check | What it finds | Severity | Fixable |
|---|---|---|---|
| `expensive_condition_first` | A condition that calls the API or runs a query, evaluated before a cheaper one that could have ruled the rule out first. | warning | yes |
| `crowded_trigger` | Ten or more rules on one write-path trigger — where write time accumulates. Informational. | warning / notice | no |

### Housekeeping

| Check | What it finds | Severity | Fixable |
|---|---|---|---|
| `no_conditions` | A rule whose actions run on every event of its trigger. Sometimes exactly right; worth knowing. | notice | no |
| `never_fired` | An enabled rule that has never fired, and is at least 90 days old. | notice | no |
| `dormant_rule` | A rule with a real firing history that stopped more than a year ago. | info | no |
| `duplicate_rule` | Two enabled rules with the same trigger, conditions and actions, so both do the same work. | warning | no |

## How condition cost is estimated

The reordering advice needs to know which conditions are expensive. Timing them for real
would mean firing writes against a live database, which is not something a dashboard should
do — so `Civi\Civirulesoptimize\ConditionCost` reads the condition's source instead and
sorts it into one of four tiers:

| Tier | Recognised by | Measured cost on the reference site |
|---|---|---|
| free | answers from the trigger data | ~0.001 ms |
| query | runs its own SQL or a DAO lookup | ~0.1 ms |
| API as fallback | reads the trigger data, calls the API only when the field is missing | ~0.001 ms in practice |
| API | calls `civicrm_api3`/`civicrm_api4` on every evaluation | 1.8 ms – 15.8 ms |

Three things make the estimate more careful than a grep for `civicrm_api`:

* **It follows the evaluation path, not the whole class.** Nearly every condition has a
  `userFriendlyConditionParams()` that fetches labels through the API so the rule reads
  nicely in the editing screen — code that runs when somebody *looks* at the rule, never
  when it fires. The scan starts at `isConditionValid()` and follows what that calls,
  including into helper classes: `Contact_InGroup` does its real work in
  `CRM_CivirulesConditions_Utils_GroupContact`, and a scan stopping at the condition class
  would call it free.
* **It distinguishes an unconditional API call from a fallback.** `Activity_StatusChanged`
  calls `civicrm_api3('Activity', 'getsingle')` every single time (15.75 ms).
  `Activity_Type` reads the type from the trigger data and only calls the API when that
  field is absent (0.001 ms). Both "call the API" if you only grep; only one is worth
  moving.
* **It has a floor.** A reordering is only reported when it saves at least 1 ms per
  avoided evaluation. Without that the dashboard reports every 0.1 ms condition sitting in
  front of a 0.001 ms one — true, worthless, and numerous enough to bury the findings that
  pay for themselves.

Reading the source rather than keeping a list of known-expensive classes means this works
for conditions from any extension, including your own. When a class cannot be loaded or
read, it is treated as free: advice to reorder somebody's rules should never rest on an
estimate we cannot substantiate.

## Fixes, and what makes them safe

Three repairs are automated. Each one is narrow enough to state exactly what it does.

**Set link to AND** (`set_condition_link`) — gives a condition the AND it is missing.
AND is the only value offered: it restores the reading the rule almost certainly had when
it was built, and it can only ever narrow a rule, never widen one. Widening is a decision
for a person. The fixer refuses to touch the first condition of a rule, where the engine
ignores the link anyway.

**Evaluate the cheap condition first** (`swap_condition_weights`) — swaps the weights of
two conditions. Only offered for chains where every link after the first is AND: there, the
order decides how quickly evaluation stops and never the outcome. If the expensive
condition was in first position it had no AND/OR link and now needs one, so the fixer adds
it in the same transaction — otherwise the reordering would silently kill the rule, which
is precisely what this extension exists to catch.

**Disable this rule** (`disable_rule`) — only offered where a rule has no enabled action,
so switching it off removes work without removing behaviour. The fixer re-checks that for
itself rather than trusting the finding, because someone may have enabled an action in the
meantime.

### Fixing in bulk

**Fix all** exists at three levels: one check, one category, or everything. It is built to be
boring:

* **The plan is recomputed when you confirm**, not taken from the page you were looking at.
  What gets fixed is what the checks report at that moment.
* **Each fix still goes through its own fixer** — its own validation, its own transaction, its
  own verification. There is no bulk shortcut that skips what a single fix would check.
* **One failure does not take the rest down.** A rule somebody edited while the page was open
  is skipped, reported by name, and the other thirty-nine are still repaired.
* **The whole run shares one entry in the change log**, and undoing it reverses every change
  in it.
* Only findings a check has already marked as fixable are included. The bulk path can never
  repair something the single path would not.

Four things are true of every fix:

* **It is previewed.** The confirmation screen lists the exact rows that will change, with
  their old and new values.
* **It is verified before it is kept.** Inside the same transaction, the fixer re-checks
  that no condition has been left without an AND/OR link and that no duplicate weights have
  been introduced. If either is wrong, nothing is written.
* **It is recorded.** Every changed row goes into `civirulesoptimize_undo` with its value
  before and after.
* **It can be undone** from the dashboard — and the undo refuses if a row has been changed
  by something else since, rather than overwriting that change.

### Estimated saving

The dashboard puts a millisecond figure next to the categories where one can honestly be
given: the performance findings, where the saving is the cost of the condition evaluations
that stop happening on every write, and the rules-with-no-actions findings, where it is the
conditions that leave the write path entirely.

There is deliberately no figure on the correctness findings. A rule that cannot fire is worth
repairing because it does not work, not because of the milliseconds — putting a number there
would invite the reader to weigh the wrong thing.

### Why the fixers use direct SQL

This is unusual for CiviCRM code, so it is worth explaining rather than leaving as a smell.

`CRM_Civirules_BAO_CiviRulesRuleCondition::self_hook_civicrm_post()` runs on every save of
a rule condition and calls `CRM_Utils_Weight::correctDuplicateWeights()` **over the entire
table**, not just the rule being edited. On a site with 1,356 conditions, changing the
weight of two conditions through APIv4 renumbered more than 300 rows belonging to unrelated
rules — and in one of those rules the renumbering changed the evaluation order. A tool that
repairs one rule must not quietly rewrite two hundred others.

So the fixers write the rows they mean to write, and take on the two jobs that hook would
otherwise have done: keeping `weight` unique table-wide (the swap does this by construction,
since it puts no new numbers into circulation) and keeping `condition_link` valid. Both are
re-checked after every fix.

## Using it from the command line

Findings are available as an APIv4 entity, computed fresh on every call:

```bash
cv api4 CivirulesOptimizeFinding.get +w severity=critical
cv api4 CivirulesOptimizeFinding.get +s rule_id,rule_label,check_name,message
```

Applying a fix is deliberately **not** an API action. A repair should be previewed and
confirmed by a person; making it scriptable would make it far too easy to "fix" three
hundred rules at once and find out afterwards.

## System status integration

Critical findings — the rules that cannot fire — are also reported on CiviCRM's own system
status page, rolled up into a single message. Sites where nobody opens this dashboard still
get told. Turn it off with the `civirulesoptimize_status_check` setting.

## Adding your own checks

Implement `Civi\Civirulesoptimize\Check\CheckInterface` (or extend `AbstractCheck`, which
hands you the rule inventory) and register the class:

```php
function myextension_civicrm_civirulesoptimize_checks(array &$checks): void {
  $checks[] = \Civi\Myextension\Check\OurNamingConvention::class;
}
```

A check receives a `Civi\Civirulesoptimize\Inventory` — every rule with its trigger,
conditions and actions, loaded in three queries — and returns `Finding` objects. Checks must
not write to the database. If a check throws, the dashboard reports that as a finding of its
own rather than failing silently.

Fixers work the same way, through
`myextension_civicrm_civirulesoptimize_fixers(array &$fixers)`. Fixer names are resolved
from that list only, never from the request.

## Silencing a check

A check that reports something you have consciously decided to live with can be switched
off, so the dashboard keeps showing only what you still want to act on:

```bash
cv api4 Setting.set +v civirulesoptimize_disabled_checks='["dormant_rule","never_fired"]'
```

## Development

### Running the tests

The suite in `tests/phpunit` runs **end-to-end**: it uses the site that is already
configured, and `TransactionalInterface` rolls every test back afterwards. That needs no
special environment and cannot wipe anything — unlike a headless suite, which rebuilds the
database from scratch and therefore needs a dedicated test database and
`CIVICRM_UF=UnitTests`, which a normal site's `civicrm.settings.php` does not offer.

Run it from the site's web root, so `cv` can find `civicrm.settings.php`:

```bash
cd /path/to/web
phpunit9 --configuration /path/to/civirulesoptimize/phpunit.xml.dist --group e2e
```

The tests cover what matters most: that each check notices the state it is meant to notice,
that each fixer produces the expected rows, that an OR chain is never reordered, that a
first condition is never "repaired", and that undo restores the original values and refuses
when the row has moved on since.

### Layout

```
Civi/Civirulesoptimize/
├── Analyzer.php          runs the checks, groups and sorts the findings
├── Inventory.php         every rule with its trigger, conditions and actions, in 3 queries
├── ConditionCost.php     what a condition costs, estimated from its source
├── Finding.php           one observation about one rule
├── UndoLog.php           what was changed, and the way back
├── FixerRegistry.php     name → fixer, as a closed list
├── Check/                one class per diagnosis
└── Fixer/                one class per repair
```

## Known limitations

* **Condition cost is estimated, not measured.** See above. The tiers are reliable; the
  millisecond figures are illustrative.
* **`never_fired` is not proof of a defect.** A rule can be waiting for a season or a
  campaign. The check reports the rule's age so you can judge that yourself, and stays
  quiet for the first 90 days.
* **Firing history depends on `civirule_rule_log`.** If that table has been pruned, rules
  will look less used than they are.
* **Only post-triggers are counted as being on the write path.** Cron rules are excluded
  from the performance checks, since they do not slow down anybody's save.

## License

AGPL-3.0. See `LICENSE.txt`.

---

<sub>Powered by <a href="https://termius.com/"><img src="https://www.onvergetelijk.nl/sites/default/files/ozkimages/logospartners/termius.png" alt="Termius" height="14" align="absmiddle"></a>, the SSH client for teams we use to manage our servers. <a href="https://www.onvergetelijk.nl/overons/sponsoren">Our sponsors</a></sub>
