{*
  Dashboard — three categories, what each costs, and one way into each.

  No findings on this page: it exists so somebody can see in five seconds where
  the work is. The findings live behind the category links.
*}

<div class="crm-block crm-content-block civirulesoptimize">

  <div class="cro-hero">
    <div class="cro-hero-tekst">
      <p class="cro-lead">
        {ts}Every enabled CiviRules rule is loaded and evaluated on every matching write, whether it
        fires or not. This page finds the rules that cannot fire, the ones that make those writes
        slower than they need to be, and the ones nobody is using any more.{/ts}
      </p>
      <p class="cro-stats">
        <strong>{$ruleStats.total}</strong> {ts}rules configured{/ts} &middot;
        <strong>{$ruleStats.active}</strong> {ts}enabled{/ts} &middot;
        <strong>{$ruleStats.write_path}</strong> {ts}evaluated during writes{/ts}
        &middot; <a class="cro-rescan" href="{$rescanUrl}" title="{ts}The analysis runs fresh on every visit; this also clears the cached condition-cost estimates.{/ts}"><i class="crm-i fa-refresh" aria-hidden="true"></i> {ts}Analyse again{/ts}</a>
      </p>
    </div>

    {if $totalFindings}
      <div class="cro-hero-actie">
        <div class="cro-cijfer">{$totalFindings}</div>
        <div class="cro-cijfer-label">{ts}findings{/ts}</div>
        {if $totalFixable}
          <a class="button cro-knop-primair" href="{$fixAllUrl}">
            <span><i class="crm-i fa-wrench" aria-hidden="true"></i>
            {ts 1=$totalFixable}Fix all %1 safely fixable{/ts}</span>
          </a>
          {if $totalSaving}<div class="cro-besparing">{$totalSaving}</div>{/if}
        {/if}
      </div>
    {/if}
  </div>

  {if !$totalFindings}
    <div class="messages status no-popup">
      <i class="crm-i fa-check-circle" aria-hidden="true"></i>
      {ts}No findings. Every enabled rule can fire, and none of them is doing obviously
      unnecessary work.{/ts}
    </div>
  {/if}

  {foreach from=$groups item=group}
    <section class="cro-cat cro-sev-{$group.checks.0.severity|default:'clean'}">
      <header class="cro-cat-kop">
        <div>
          <h2>{$group.label}</h2>
          <p class="cro-cat-intro">{$group.intro}</p>
        </div>
        <div class="cro-cat-meta">
          <div class="cro-cat-cijfer">{$group.findings}</div>
          <div class="cro-cijfer-label">{ts}findings{/ts}</div>
          {if $group.saving}<div class="cro-besparing">{$group.saving}</div>{/if}
          {if $group.findings}
            <div><a class="cro-rapportlink" href="{$group.report_url}">{ts}Full report{/ts} &rarr;</a></div>
          {/if}
          {if $group.fixable}
            <a class="button" href="{$group.fix_url}">
              <span><i class="crm-i fa-wrench" aria-hidden="true"></i>
              {ts 1=$group.fixable}Fix all %1 in this category{/ts}</span>
            </a>
          {/if}
        </div>
      </header>

      <ul class="cro-checks">
        {foreach from=$group.checks item=check}
          <li class="cro-check cro-sev-{$check.severity}{if !$check.count} cro-schoon{/if}">
            <a href="{$check.url}">
              <span class="cro-check-titel">{$check.title}</span>
              <span class="cro-check-telling">
                {if $check.count}
                  <span class="cro-badge">{$check.count}</span>
                  {if $check.fixable}<span class="cro-fixbaar">{ts 1=$check.fixable}%1 fixable{/ts}</span>{/if}
                {else}
                  <span class="cro-ok"><i class="crm-i fa-check" aria-hidden="true"></i> {ts}clean{/ts}</span>
                {/if}
              </span>
            </a>
          </li>
        {/foreach}
      </ul>
    </section>
  {/foreach}

  {if $undoEntries}
    <section class="cro-cat cro-log">
      <header class="cro-cat-kop">
        <div>
          <h2>{ts}Changes applied from here{/ts}</h2>
          <p class="cro-cat-intro">
            {ts}Every fix records the rows it changed, with their values before and after. Undoing
            puts those values back, and refuses if something else has changed the row since.{/ts}
          </p>
        </div>
      </header>

      <table class="cro-tabel">
        <thead>
          <tr>
            <th>{ts}When{/ts}</th>
            <th>{ts}What was done{/ts}</th>
            <th>{ts}By{/ts}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$undoEntries item=entry}
            <tr{if $entry.is_undone} class="cro-ongedaan"{/if}>
              <td class="cro-nowrap">{$entry.applied_date|crmDate}</td>
              <td>
                {if $entry.is_batch}
                  <strong>{ts 1=$entry.count}Bulk fix: %1 rules{/ts}</strong>
                  <div class="cro-klein">{$entry.description}</div>
                {else}
                  {if $entry.rule_label}<strong>{$entry.rule_label}</strong>
                    <span class="cro-id">#{$entry.rule_id}</span><br>{/if}
                  <span class="cro-klein">{$entry.description}</span>
                {/if}
              </td>
              <td class="cro-nowrap">{$entry.applied_by_name|default:'&mdash;'}</td>
              <td class="cro-nowrap">
                {if $entry.is_undone}
                  <span class="cro-grijs">{ts}undone{/ts}</span>
                {elseif $entry.is_batch}
                  <a href="{$undoUrl}&amp;batch={$entry.batch}">{ts}Undo all{/ts}</a>
                {else}
                  <a href="{$undoUrl}&amp;id={$entry.id}">{ts}Undo{/ts}</a>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </section>
  {/if}

</div>

{include file="CRM/Civirulesoptimize/stijl.tpl"}
