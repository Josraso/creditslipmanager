<div class="panel">
  <div class="panel-heading"><i class="icon-search"></i> {l s='Rectificativas encontradas en FacturaScripts' mod='creditslipmanager'}</div>
  <p>{l s='Elige la que corresponde a este abono, de' mod='creditslipmanager'} <strong>{$csm_total|escape:'html':'UTF-8'}</strong>.</p>
  <table class="table">
    <tbody>
      {foreach from=$csm_found item=invoice}
        <tr>
          <td>{$invoice.code|escape:'html':'UTF-8'}</td>
          <td>{$invoice.date_label|escape:'html':'UTF-8'}</td>
          <td>{$invoice.total_label|escape:'html':'UTF-8'}{if $invoice.match} <span class="badge badge-success">{l s='Mismo importe' mod='creditslipmanager'}</span>{/if}</td>
          <td class="text-right">
            <form method="post" action="{$csm_action|escape:'html':'UTF-8'}">
              <input type="hidden" name="csm_fs_id" value="{$invoice.id|intval}">
              <input type="hidden" name="csm_fs_code" value="{$invoice.code|escape:'html':'UTF-8'}">
              <input type="hidden" name="csm_fs_date" value="{$invoice.date|escape:'html':'UTF-8'}">
              <button type="submit" name="csm_fs_save" value="1" class="btn btn-default">{l s='Enlazar' mod='creditslipmanager'}</button>
            </form>
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>
</div>
