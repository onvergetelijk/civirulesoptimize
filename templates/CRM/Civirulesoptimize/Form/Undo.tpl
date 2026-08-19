{*
  Confirmation before reversing a change.
*}

<div class="crm-block crm-form-block civirulesoptimize-undo-form">

  <div class="help">
    <p>{ts}This puts the rule back the way it was before the change below was applied.{/ts}</p>
  </div>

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
