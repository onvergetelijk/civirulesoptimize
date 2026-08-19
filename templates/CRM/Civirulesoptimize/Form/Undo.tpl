{*
  Confirmation before reversing a change.
*}

<div class="crm-block crm-form-block civirulesoptimize-undo-form">

  <div class="help">
    {if $isBatch}
      <p>{ts 1=$batchCount}This reverses all %1 changes of one bulk fix, putting every rule back the
      way it was.{/ts}</p>
    {else}
      <p>{ts}This puts the rule back the way it was before the change below was applied.{/ts}</p>
    {/if}
  </div>

  {if $isBatch}
    <table class="form-layout-compressed">
      <tr>
        <td class="label">{ts}Applied{/ts}</td>
        <td>{$entry.applied_date|crmDate}{if $entry.applied_by_name} &mdash; {$entry.applied_by_name}{/if}</td>
      </tr>
      <tr>
        <td class="label">{ts}Changes{/ts}</td>
        <td>{ts 1=$batchCount}%1 fixes, still in place{/ts}</td>
      </tr>
      <tr>
        <td class="label">{ts}Rules{/ts}</td>
        <td>
          {foreach from=$batchRules key=id item=label name=b}{$label} <span class="description">#{$id}</span>{if !$smarty.foreach.b.last} &middot; {/if}{/foreach}
          {if $batchMore}<br>{ts 1=$batchMore}…and %1 more{/ts}{/if}
        </td>
      </tr>
    </table>

    <div class="messages status no-popup">
      <i class="crm-i fa-info-circle" aria-hidden="true"></i>
      {ts}Each change is reversed on its own. Any row that something else has changed since is left
      alone and reported, rather than being overwritten.{/ts}
    </div>

    <div class="crm-submit-buttons">{include file="CRM/common/formButtons.tpl" location="bottom"}</div>
  </div>
  {literal}<style>.civirulesoptimize-undo-form .description { color: #999; font-size: 0.85em; }</style>{/literal}
{else}

  <table class="form-layout-compressed">
    <tr>
      <td class="label">{ts}Applied{/ts}</td>
      <td>{$entry.applied_date|crmDate}{if $entry.applied_by_name} &mdash; {$entry.applied_by_name}{/if}</td>
    </tr>
    {if $entry.rule_label}
      <tr>
        <td class="label">{ts}Rule{/ts}</td>
        <td>{$entry.rule_label} <span class="description">#{$entry.rule_id}</span></td>
      </tr>
    {/if}
    <tr>
      <td class="label">{ts}What was done{/ts}</td>
      <td>{$entry.description}</td>
    </tr>
    <tr>
      <td class="label">{ts}Rows to restore{/ts}</td>
      <td>
        <ul class="civirulesoptimize-preview">
          {foreach from=$entry.changes item=change}
            <li><code>{$change.table} #{$change.id}: {$change.column} {$change.new|default:'NULL'} &rarr; {$change.old|default:'NULL'}</code></li>
          {/foreach}
        </ul>
      </td>
    </tr>
  </table>

  <div class="messages status no-popup">
    <i class="crm-i fa-info-circle" aria-hidden="true"></i>
    {ts}If any of these rows has been changed by something else since, the undo is refused rather
    than overwriting that change.{/ts}
  </div>

  <div class="crm-submit-buttons">{include file="CRM/common/formButtons.tpl" location="bottom"}</div>
</div>
{/if}
