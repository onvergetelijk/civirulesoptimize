{*
  CiviRules Optimize — the dashboard.

  Findings are grouped by check, and checks by what they are about: rules that
  are broken, rules that are slow, and housekeeping. Within a group the most
  severe check comes first, because the order in which somebody reads this page
  should be the order in which they act on it.
*}

<div class="crm-block crm-content-block civirulesoptimize-dashboard">

  <div class="help">
    <p>
      {ts}This page looks at every CiviRules rule on this site and reports what would stop it
      working, slow your site down, or is simply worth knowing about.{/ts}
      {ts}Nothing here changes anything on its own: fixes are applied one at a time, after a
      preview, and every one of them can be undone.{/ts}
    </p>
    <p>
      {ts 1=$ruleStats.total 2=$ruleStats.active 3=$ruleStats.write_path}%1 rules configured, %2 enabled, %3 of those evaluated during writes.{/ts}
    </p>
  </div>

  {if $totalFindings eq 0}
    <div class="messages status no-popup">
      <i class="crm-i fa-check-circle" aria-hidden="true"></i>
      {ts}No findings. Every enabled rule can fire, and none of them is doing obviously
      unnecessary work.{/ts}
    </div>
  {else}

    {* Summary strip: how much of each severity, so the size of the job is visible at a glance. *}
    <div class="civirulesoptimize-summary">
      {foreach from=$severityOrder item=severity}
        {if $summary.$severity gt 0}
          <span class="civirulesoptimize-badge civirulesoptimize-severity-{$severity}">
            <strong>{$summary.$severity}</strong> {$severity}
          </span>
        {/if}
      {/foreach}
    </div>

    {foreach from=$grouped key=group item=checks}
      <h2>{$groupLabels.$group}</h2>

      {foreach from=$checks item=check}
        <div class="civirulesoptimize-check civirulesoptimize-severity-{$check.severity}">
          <h3>
            {$check.title}
            <span class="civirulesoptimize-count">{$check.count}</span>
          </h3>
          {if $check.description}
            <p class="description">{$check.description}</p>
          {/if}

          <table class="civirulesoptimize-findings">
            <thead>
              <tr>
                <th>{ts}Rule{/ts}</th>
                <th>{ts}What was found{/ts}</th>
                <th>{ts}Action{/ts}</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$check.findings item=finding}
                <tr>
                  <td class="civirulesoptimize-rule">
                    {if $finding.rule_url}
                      <a href="{$finding.rule_url}" title="{ts}Open this rule{/ts}">{$finding.rule_label}</a>
                      <span class="civirulesoptimize-id">#{$finding.rule_id}</span>
                    {else}
                      &mdash;
                    {/if}
                  </td>
                  <td>
                    <div class="civirulesoptimize-message">{$finding.message}</div>
                    {if $finding.hint}
                      <div class="civirulesoptimize-hint">{$finding.hint}</div>
                    {/if}
                    {if $finding.details}
                      <table class="civirulesoptimize-details">
                        {foreach from=$finding.details key=label item=value}
                          <tr><th>{$label}</th><td>{$value}</td></tr>
                        {/foreach}
                      </table>
                    {/if}
                  </td>
                  <td class="civirulesoptimize-action">
                    {if $finding.fix_url}
                      <a class="button" href="{$finding.fix_url}">
                        <span><i class="crm-i fa-wrench" aria-hidden="true"></i> {ts}Fix this{/ts}</span>
                      </a>
                    {else}
                      <span class="civirulesoptimize-manual">{ts}By hand{/ts}</span>
                    {/if}
                  </td>
                </tr>
              {/foreach}
            </tbody>
          </table>
        </div>
      {/foreach}
    {/foreach}

  {/if}

  {* The change log: what this extension has done to your rules, and the way back. *}
  {if $undoEntries}
    <h2>{ts}Changes applied from this page{/ts}</h2>
    <table class="civirulesoptimize-undo">
      <thead>
        <tr>
          <th>{ts}When{/ts}</th>
          <th>{ts}Rule{/ts}</th>
          <th>{ts}What was done{/ts}</th>
          <th>{ts}By{/ts}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$undoEntries item=entry}
          <tr{if $entry.is_undone} class="civirulesoptimize-undone"{/if}>
            <td>{$entry.applied_date|crmDate}</td>
            <td>
              {if $entry.rule_id}{$entry.rule_label} <span class="civirulesoptimize-id">#{$entry.rule_id}</span>{else}&mdash;{/if}
            </td>
            <td>{$entry.description}</td>
            <td>{$entry.applied_by_name|default:'&mdash;'}</td>
            <td>
              {if $entry.is_undone}
                <span class="civirulesoptimize-manual">{ts}undone{/ts}</span>
              {else}
                <a href="{$undoUrl}&amp;id={$entry.id}">{ts}Undo{/ts}</a>
              {/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {/if}

</div>

{literal}
<style>
  .civirulesoptimize-summary { margin: 1em 0; }
  .civirulesoptimize-badge {
    display: inline-block; padding: 0.2em 0.7em; margin-right: 0.5em;
    border-radius: 1em; background: #eee; font-size: 0.9em;
  }
  .civirulesoptimize-check { margin: 1.5em 0; border-left: 4px solid #ccc; padding-left: 1em; }
  .civirulesoptimize-check h3 { margin-bottom: 0.2em; }
  .civirulesoptimize-count {
    display: inline-block; margin-left: 0.5em; padding: 0 0.6em;
    border-radius: 1em; background: #eee; font-size: 0.8em; vertical-align: middle;
  }
  .civirulesoptimize-severity-critical { border-left-color: #b32; }
  .civirulesoptimize-severity-critical > h3 .civirulesoptimize-count,
  .civirulesoptimize-badge.civirulesoptimize-severity-critical { background: #f6d5d5; }
  .civirulesoptimize-severity-error { border-left-color: #d73; }
  .civirulesoptimize-severity-error > h3 .civirulesoptimize-count,
  .civirulesoptimize-badge.civirulesoptimize-severity-error { background: #fae3d0; }
  .civirulesoptimize-severity-warning { border-left-color: #db3; }
  .civirulesoptimize-severity-warning > h3 .civirulesoptimize-count,
  .civirulesoptimize-badge.civirulesoptimize-severity-warning { background: #faf0cd; }
  .civirulesoptimize-severity-notice { border-left-color: #59b; }
  .civirulesoptimize-severity-info { border-left-color: #999; }
  table.civirulesoptimize-findings { width: 100%; }
  table.civirulesoptimize-findings > tbody > tr > td { vertical-align: top; padding: 0.6em 0.4em; }
  .civirulesoptimize-message { font-weight: 600; }
  .civirulesoptimize-hint { margin-top: 0.3em; color: #555; }
  table.civirulesoptimize-details { margin-top: 0.5em; font-size: 0.9em; background: #fafafa; }
  table.civirulesoptimize-details th { text-align: left; padding-right: 1em; font-weight: normal; color: #666; width: 12em; }
  .civirulesoptimize-id { color: #999; font-size: 0.85em; }
  .civirulesoptimize-manual { color: #999; font-style: italic; }
  .civirulesoptimize-action { white-space: nowrap; }
  tr.civirulesoptimize-undone td { opacity: 0.55; }
</style>
{/literal}
