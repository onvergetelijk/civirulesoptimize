{*
  Confirmation before a repair is applied.

  The preview lists the exact rows that will change, with their old and new
  values, so nobody has to take the button's word for it.
*}

<div class="crm-block crm-form-block civirulesoptimize-fix">

  <div class="help">
    <p><strong>{$finding.message}</strong></p>
    {if $finding.hint}<p>{$finding.hint}</p>{/if}
  </div>

  <table class="form-layout-compressed">
    {if $finding.rule_label}
      <tr>
        <td class="label">{ts}Rule{/ts}</td>
        <td>
          {if $ruleUrl}<a href="{$ruleUrl}">{$finding.rule_label}</a>{else}{$finding.rule_label}{/if}
          <span class="description">#{$finding.rule_id}</span>
        </td>
      </tr>
    {/if}
    <tr>
      <td class="label">{ts}What this does{/ts}</td>
      <td>{$finding.fix_description}</td>
    </tr>
    <tr>
      <td class="label">{ts}Rows that change{/ts}</td>
      <td>
        <ul class="civirulesoptimize-preview">
          {foreach from=$preview item=line}
            <li><code>{$line}</code></li>
          {/foreach}
        </ul>
      </td>
    </tr>
  </table>

  <div class="messages status no-popup">
    <i class="crm-i fa-info-circle" aria-hidden="true"></i>
    {ts}This change is recorded and can be undone from the dashboard afterwards. It is applied in a
    single transaction and checked before it is kept: if the result would leave the rule unable to
    fire, nothing is written at all.{/ts}
  </div>

  <div class="crm-submit-buttons">{include file="CRM/common/formButtons.tpl" location="bottom"}</div>
</div>

{literal}
<style>
  ul.civirulesoptimize-preview { margin: 0; padding-left: 1.2em; }
  ul.civirulesoptimize-preview li { margin-bottom: 0.3em; }
  ul.civirulesoptimize-preview code { font-size: 0.9em; }
</style>
{/literal}
