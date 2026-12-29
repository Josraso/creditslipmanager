<div class="tab-pane{if $csm_new_theme} fade{/if}" id="creditSlipManager"{if $csm_new_theme} role="tabpanel"{/if}>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>{l s='Abono' mod='creditslipmanager'}</th>
          <th>{l s='Fecha' mod='creditslipmanager'}</th>
          <th>{l s='Productos' mod='creditslipmanager'}</th>
          <th class="text-right">{l s='Total devuelto' mod='creditslipmanager'}</th>
          <th>{l s='Estado' mod='creditslipmanager'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$csm_slips item=slip}
          <tr>
            <td>{$slip.number|escape:'html':'UTF-8'}</td>
            <td>{$slip.date|escape:'html':'UTF-8'}</td>
            <td>
              {foreach from=$slip.products item=product}
                <div>{$product.quantity|intval} × {$product.name|escape:'html':'UTF-8'}</div>
              {/foreach}
              {if $slip.broken}<div class="text-danger">{l s='Descuadrado: ábrelo para repararlo' mod='creditslipmanager'}</div>{/if}
            </td>
            <td class="text-right">{$slip.total|escape:'html':'UTF-8'}</td>
            <td>
              {if $slip.status}<span class="badge badge-{if $slip.status == 'paid'}success{else}warning{/if}">{$slip.status_label|escape:'html':'UTF-8'}</span>{else}-{/if}
              {if $slip.reason}<div>{$slip.reason|escape:'html':'UTF-8'}</div>{/if}
              {if $slip.fs_code}<div>{$slip.fs_code|escape:'html':'UTF-8'}</div>{/if}
            </td>
            <td class="text-right">
              <a class="btn btn-default btn-outline-secondary btn-sm" href="{$slip.url|escape:'html':'UTF-8'}">{l s='Gestionar' mod='creditslipmanager'}</a>
              <a class="btn btn-default btn-outline-secondary btn-sm" href="{$slip.pdf_url|escape:'html':'UTF-8'}">PDF</a>
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>
</div>
