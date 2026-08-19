{*
  Confirmation before a bulk fix.

  The point of this screen is that the size of the action is visible before it
  happens: how many rules, from which checks, and which rules by name.
*}

<div class="crm-block crm-form-block civirulesoptimize">

  <div class="cro-uitleg">
    <p>
      <strong>{$planTitle}</strong> &mdash;
      {ts 1=$total 2=$ruleCount}%1 findings across %2 rules will be repaired.{/ts}
      {if $saving} {ts 1=$saving}Estimated saving: %1.{/ts}{/if}
    </p>
    <p>
      {ts}Each fix is applied on its own: its own checks, its own transaction, its own verification.
      A fix that no longer applies is skipped and reported by name rather than stopping the rest.
      Everything in this run shares one entry in the change log, so it can be undone in one go.{/ts}
    </p>
  </div>

  <h3>{ts}What will be fixed{/ts}</h3>
  <ul class="cro-plan">
    {foreach from=$perCheck item=check}
      <li>
        <span>{$check.title}</span>
        <span class="cro-nowrap"><strong>{$check.count}</strong></span>
      </li>
    {/foreach}
  </ul>

  <h3>{ts}Rules affected{/ts}</h3>
  <p class="cro-klein">
    {foreach from=$rules key=id item=label name=r}{$label} <span class="cro-id">#{$id}</span>{if !$smarty.foreach.r.last} &middot; {/if}{/foreach}
    {if $moreRules}<br>{ts 1=$moreRules}…and %1 more{/ts}{/if}
  </p>

  <div class="crm-submit-buttons">{include file="CRM/common/formButtons.tpl" location="bottom"}</div>
</div>

{include file="CRM/Civirulesoptimize/stijl.tpl"}
