<form method="post" action="{$csm_action|escape:'html':'UTF-8'}">
  <div class="panel">
    <div class="panel-heading"><i class="icon-warning-sign"></i> {l s='Abonos descuadrados' mod='creditslipmanager'} <span class="badge">{$csm_broken|count}</span></div>
    <div class="alert alert-warning">
      {l s='En estas líneas, el precio por la cantidad no da el total del abono. Lo causó la versión 1.2.0 al cambiar precios sin actualizar los totales. Reparar devuelve la línea a su precio y cantidad originales; el total del abono no cambia.' mod='creditslipmanager'}
    </div>
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Abono' mod='creditslipmanager'}</th>
            <th>{l s='Pedido' mod='creditslipmanager'}</th>
            <th>{l s='Producto' mod='creditslipmanager'}</th>
            <th>{l s='Ahora pone' mod='creditslipmanager'}</th>
            <th>{l s='Total de la línea' mod='creditslipmanager'}</th>
            <th>{l s='Quedará' mod='creditslipmanager'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$csm_broken item=row}
            <tr>
              <td><a href="{$row.url|escape:'html':'UTF-8'}">{$row.number|escape:'html':'UTF-8'}</a></td>
              <td>{$row.reference|escape:'html':'UTF-8'}</td>
              <td>{$row.product|escape:'html':'UTF-8'}</td>
              <td>{$row.now|escape:'html':'UTF-8'}</td>
              <td>{$row.total|escape:'html':'UTF-8'}</td>
              <td>{if $row.fix}{$row.fix|escape:'html':'UTF-8'}{else}<span class="text-danger">{l s='No está en el historial: hay que revisarlo a mano' mod='creditslipmanager'}</span>{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
    {if $csm_fixable}
      <div class="panel-footer">
        <button type="submit" name="csm_repair" value="{$csm_repair_id|intval}" class="btn btn-primary"><i class="icon-wrench"></i> {if $csm_repair_id}{l s='Reparar este abono' mod='creditslipmanager'}{else}{l s='Reparar todos los que se pueden' mod='creditslipmanager'}{/if}</button>
      </div>
    {/if}
  </div>
</form>
