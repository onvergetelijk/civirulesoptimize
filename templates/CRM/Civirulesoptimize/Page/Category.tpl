{*
  Full report for one category: every finding in it, check by check.

  Meant to be read end to end or printed, so each check keeps its own
  explanation above its findings rather than sending the reader elsewhere for it.
*}

<div class="crm-block crm-content-block civirulesoptimize">

  <p class="cro-kruimel">
    <a href="{$dashboardUrl}">&larr; {ts}CiviRules Optimize{/ts}</a>
    <a class="cro-rescan" href="{$rescanUrl}" title="{ts}The analysis runs fresh on every visit; this also clears the cached condition-cost estimates.{/ts}"><i class="crm-i fa-refresh" aria-hidden="true"></i> {ts}Analyse again{/ts}</a>
  </p>

  <div class="cro-uitleg">
    <p>{$categoryIntro}</p>
  </div>

  <div class="cro-balk">
    <div>
      <strong>{ts 1=$totalFindings}%1 findings{/ts}</strong>
      {if $totalFixable}
        <span class="cro-klein">&middot; {ts 1=$totalFixable}%1 can be fixed automatically{/ts}</span>
      {/if}
      {if $totalSaving}<span class="cro-klein">&middot; {$totalSaving}</span>{/if}
    </div>
    {if $totalFixable}
      <a class="button" href="{$fixAllUrl}">
        <span><i class="crm-i fa-wrench" aria-hidden="true"></i>
        {ts 1=$totalFixable}Fix all %1 in this category{/ts}</span>
      </a>
    {/if}
  </div>

  {if !$totalFindings}
    <div class="messages status no-popup">
      <i class="crm-i fa-check-circle" aria-hidden="true"></i>
      {ts}Nothing found in this category.{/ts}
    </div>
  {/if}

  {foreach from=$blocks item=block}
    <section class="cro-cat cro-sev-{$block.severity}">
      <header class="cro-cat-kop">
        <div>
          <h2>{$block.title}</h2>
          {foreach from=$block.intro item=alinea}
            <p class="cro-cat-intro">{$alinea}</p>
          {/foreach}
        </div>
        <div class="cro-cat-meta">
          <div class="cro-cat-cijfer">{$block.count}</div>
          <div class="cro-cijfer-label">{ts}findings{/ts}</div>
          {if $block.saving}<div class="cro-besparing">{$block.saving}</div>{/if}
          {if $block.fixable}
            <a class="button" href="{$block.fix_url}">
              <span><i class="crm-i fa-wrench" aria-hidden="true"></i>
              {ts 1=$block.fixable}Fix all %1{/ts}</span>
            </a>
          {/if}
        </div>
      </header>

      <table class="cro-tabel">
        <thead>
          <tr>
            <th>{ts}Rule{/ts}</th>
            <th>{ts}What was found{/ts}</th>
            <th>{ts}Action{/ts}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$block.findings item=finding}
            <tr>
              <td>
                {if $finding.rule_url}
                  <a href="{$finding.rule_url}"><strong>{$finding.rule_label}</strong></a>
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
    </section>
  {/foreach}

  {* Same action again at the bottom: after scrolling through fifty findings,
     nobody should have to travel back to the top to act on them. *}
  {if $totalFixable}
    <div class="cro-balk cro-balk-slot">
      <div>
        <strong>{ts 1=$categoryLabel}End of %1{/ts}</strong>
        <span class="cro-klein">&middot; {ts 1=$totalFixable}%1 of these can be fixed automatically{/ts}</span>
        {if $totalSaving}<span class="cro-klein">&middot; {$totalSaving}</span>{/if}
      </div>
      <a class="button" href="{$fixAllUrl}">
        <span><i class="crm-i fa-wrench" aria-hidden="true"></i>
        {ts 1=$totalFixable}Fix all %1 in this category{/ts}</span>
      </a>
    </div>
  {/if}

  {if $cleanChecks}
    <p class="cro-klein">
      {ts}Also checked, nothing found:{/ts}
      {foreach from=$cleanChecks item=block name=c}<a href="{$block.url}">{$block.title}</a>{if !$smarty.foreach.c.last} &middot; {/if}{/foreach}
    </p>
  {/if}

</div>

{include file="CRM/Civirulesoptimize/stijl.tpl"}
