{*
  One check: the explanation first, then what it found.

  The explanation is the same for every row below it, so it belongs here rather
  than repeated forty times — and a reader who lands on this page from the
  dashboard needs it before the list means anything.
*}

<div class="crm-block crm-content-block civirulesoptimize">

  <p class="cro-kruimel">
    <a href="{$dashboardUrl}">&larr; {ts}CiviRules Optimize{/ts}</a>
    <a class="cro-rescan" href="{$rescanUrl}" title="{ts}The analysis runs fresh on every visit; this also clears the cached condition-cost estimates.{/ts}"><i class="crm-i fa-refresh" aria-hidden="true"></i> {ts}Analyse again{/ts}</a>
    {if $groupLabel}<span class="cro-grijs"> &middot; {$groupLabel}</span>{/if}
  </p>

  <div class="cro-uitleg">
    {foreach from=$checkIntro item=alinea}
      <p>{$alinea}</p>
    {/foreach}
  </div>

  <div class="cro-balk">
    <div>
      <strong>{ts 1=$findings|@count}%1 findings{/ts}</strong>
      {if $fixableCount}
        <span class="cro-klein">&middot; {ts 1=$fixableCount}%1 can be fixed automatically{/ts}</span>
      {/if}
      {if $totalSaving}<span class="cro-klein">&middot; {$totalSaving}</span>{/if}
    </div>
    {if $fixableCount}
      <a class="button" href="{$fixAllUrl}">
        <span><i class="crm-i fa-wrench" aria-hidden="true"></i>
        {ts 1=$fixableCount}Fix all %1{/ts}</span>
      </a>
    {/if}
  </div>

  {if !$findings}
    <div class="messages status no-popup">
      <i class="crm-i fa-check-circle" aria-hidden="true"></i>
      {ts}This check found nothing.{/ts}
    </div>
  {else}
    <div class="cro-cat cro-sev-{$severity}">
      <table class="cro-tabel">
        <thead>
          <tr>
            <th>{ts}Rule{/ts}</th>
            <th>{ts}What was found{/ts}</th>
            <th>{ts}Action{/ts}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$findings item=finding}
            <tr>
              <td>
                {if $finding.rule_url}
                  <a href="{$finding.rule_url}" title="{ts}Open this rule{/ts}"><strong>{$finding.rule_label}</strong></a>
                  <div class="cro-id">#{$finding.rule_id}</div>
                {else}
                  &mdash;
                {/if}
              </td>
              <td>
                <p class="cro-bevinding-melding">{$finding.message}</p>
                {if $finding.details}
                  <p class="cro-feiten">
                    {foreach from=$finding.details key=label item=waarde name=d}<span class="cro-feit"><span class="cro-feit-label">{$label}</span> {$waarde}</span>{if !$smarty.foreach.d.last}<span class="cro-scheid">&middot;</span>{/if}{/foreach}
                  </p>
                {/if}
              </td>
              <td class="cro-nowrap">
                {if $finding.fix_url}
                  <a class="button" href="{$finding.fix_url}">
                    <span><i class="crm-i fa-wrench" aria-hidden="true"></i> {ts}Fix this{/ts}</span>
                  </a>
                  {if $finding.saving}<div class="cro-besparing">{$finding.saving}</div>{/if}
                {else}
                  <span class="cro-grijs">{ts}by hand{/ts}</span>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
    {if $fixableCount}
      <div class="cro-balk cro-balk-slot">
        <div>
          <strong>{ts}End of the list{/ts}</strong>
          <span class="cro-klein">&middot; {ts 1=$fixableCount}%1 can be fixed automatically{/ts}</span>
          {if $totalSaving}<span class="cro-klein">&middot; {$totalSaving}</span>{/if}
        </div>
        <a class="button" href="{$fixAllUrl}">
          <span><i class="crm-i fa-wrench" aria-hidden="true"></i>
          {ts 1=$fixableCount}Fix all %1{/ts}</span>
        </a>
      </div>
    {/if}
  {/if}

  <p class="cro-kruimel"><a href="{$dashboardUrl}">&larr; {ts}Back to CiviRules Optimize{/ts}</a></p>

</div>

{include file="CRM/Civirulesoptimize/stijl.tpl"}
