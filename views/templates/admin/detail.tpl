<p>
  <a class="btn btn-default" href="{$csm_url|escape:'html':'UTF-8'}"><i class="icon-arrow-left"></i> {l s='Volver al listado' mod='creditslipmanager'}</a>
  <a class="btn btn-default" href="{$csm_order_url|escape:'html':'UTF-8'}">{l s='Ver pedido' mod='creditslipmanager'}</a>
  <a class="btn btn-default" href="{$csm_slip.pdf_url|escape:'html':'UTF-8'}"><i class="icon-file-text"></i> {l s='Descargar PDF' mod='creditslipmanager'}</a>
</p>

<div class="panel">
  <div class="panel-heading"><i class="icon-file-text"></i> {l s='Abono' mod='creditslipmanager'} {$csm_slip.number|escape:'html':'UTF-8'}</div>
  <p>
    {l s='Fecha' mod='creditslipmanager'}: <strong>{$csm_slip.date|escape:'html':'UTF-8'}</strong> ·
    {l s='Pedido' mod='creditslipmanager'}: <strong>{$csm_slip.reference|escape:'html':'UTF-8'}</strong> ·
    {l s='Cliente' mod='creditslipmanager'}: <strong>{$csm_slip.customer|escape:'html':'UTF-8'}</strong> ·
    {l s='Total devuelto' mod='creditslipmanager'}: <strong>{$csm_slip.total|escape:'html':'UTF-8'}</strong>
  </p>
  {if $csm_lock}<div class="alert alert-info">{$csm_lock|escape:'html':'UTF-8'}</div>{/if}
  <form method="post" action="{$csm_action|escape:'html':'UTF-8'}" id="csm_lines">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Producto' mod='creditslipmanager'}</th>
            <th>{l s='Cantidad' mod='creditslipmanager'}</th>
            <th class="text-right">{l s='Precio sin impuestos' mod='creditslipmanager'}</th>
            <th class="text-right">{l s='Impuesto cobrado' mod='creditslipmanager'}</th>
            <th class="text-right">{l s='Precio con impuestos' mod='creditslipmanager'}</th>
            <th class="text-right">{l s='Total sin impuestos' mod='creditslipmanager'}</th>
            <th class="text-right">{l s='Total con impuestos' mod='creditslipmanager'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$csm_slip.products item=product}
            <tr data-rate="{$product.rate|floatval}">
              <td>{$product.name|escape:'html':'UTF-8'}{if $product.reference}<br><small>{$product.reference|escape:'html':'UTF-8'}</small>{/if}</td>
              {if $csm_lock}
                <td>{$product.quantity|intval}</td>
                <td class="text-right">{$product.unit_excl|escape:'html':'UTF-8'}</td>
                <td class="text-right">{$product.rate_label|escape:'html':'UTF-8'} %</td>
                <td class="text-right">{$product.unit_incl|escape:'html':'UTF-8'}</td>
              {else}
                <td><input type="number" class="form-control" name="csm_quantity[{$product.id|intval}]" value="{$product.quantity|intval}" min="1" max="{$product.max|intval}"></td>
                <td><input type="text" inputmode="decimal" class="form-control csm-excl" name="csm_price[{$product.id|intval}]" value="{$product.price_excl|escape:'html':'UTF-8'}"></td>
                <td class="text-right">{$product.rate_label|escape:'html':'UTF-8'} %</td>
                <td><input type="text" inputmode="decimal" class="form-control csm-incl"></td>
              {/if}
              <td class="text-right">{$product.total_excl|escape:'html':'UTF-8'}</td>
              <td class="text-right">{$product.total_incl|escape:'html':'UTF-8'}</td>
            </tr>
          {/foreach}
        </tbody>
        <tfoot>
          <tr>
            <td colspan="5" class="text-right"><strong>{l s='Productos' mod='creditslipmanager'}</strong></td>
            <td class="text-right"><strong>{$csm_slip.products_excl|escape:'html':'UTF-8'}</strong></td>
            <td class="text-right"><strong>{$csm_slip.products_incl|escape:'html':'UTF-8'}</strong></td>
          </tr>
          {if $csm_slip.shipping}
            <tr>
              <td colspan="6" class="text-right"><strong>{l s='Transporte' mod='creditslipmanager'}</strong></td>
              <td class="text-right"><strong>{$csm_slip.shipping|escape:'html':'UTF-8'}</strong></td>
            </tr>
          {/if}
        </tfoot>
      </table>
    </div>
    {if !$csm_lock && $csm_slip.products}
      <div class="panel-footer">
        <button type="submit" name="csm_save_lines" value="1" class="btn btn-primary"><i class="icon-save"></i> {l s='Guardar corrección' mod='creditslipmanager'}</button>
        <button type="submit" name="csm_current_prices" value="1" class="btn btn-default" onclick="return confirm(this.getAttribute('data-confirm'));" data-confirm="{l s='¿Poner los precios actuales de los productos? Nunca se abona más de lo que se cobró.' mod='creditslipmanager'}"><i class="icon-refresh"></i> {l s='Usar precios actuales' mod='creditslipmanager'}</button>
      </div>
    {/if}
  </form>
</div>

<div class="row">
  <div class="col-lg-6">
    <form method="post" action="{$csm_action|escape:'html':'UTF-8'}">
      <div class="panel">
        <div class="panel-heading"><i class="icon-money"></i> {l s='Reembolso' mod='creditslipmanager'}</div>
        <div class="form-group">
          <label for="csm_reason">{l s='Motivo' mod='creditslipmanager'}</label>
          <select class="form-control" id="csm_reason" name="csm_reason">
            <option value="">{l s='Sin indicar' mod='creditslipmanager'}</option>
            {foreach from=$csm_reasons key=key item=label}<option value="{$key|escape:'html':'UTF-8'}"{if $csm_info.reason == $key} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="form-group">
          <label for="csm_method">{l s='Forma de devolución' mod='creditslipmanager'}</label>
          <select class="form-control" id="csm_method" name="csm_method">
            <option value="">{l s='Sin indicar' mod='creditslipmanager'}</option>
            {foreach from=$csm_methods key=key item=label}<option value="{$key|escape:'html':'UTF-8'}"{if $csm_info.method == $key} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="form-group">
          <label for="csm_status">{l s='Estado' mod='creditslipmanager'}</label>
          <select class="form-control" id="csm_status" name="csm_status">
            <option value="">{l s='Sin indicar' mod='creditslipmanager'}</option>
            {foreach from=$csm_statuses key=key item=label}<option value="{$key|escape:'html':'UTF-8'}"{if $csm_info.status == $key} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="form-group">
          <label for="csm_date_paid">{l s='Fecha de pago' mod='creditslipmanager'}</label>
          <input type="date" class="form-control" id="csm_date_paid" name="csm_date_paid" value="{$csm_info.date_paid|escape:'html':'UTF-8'}">
          <p class="help-block">{l s='Solo si está pagado. Vacía, se pone la de hoy.' mod='creditslipmanager'}</p>
        </div>
        <div class="form-group">
          <label for="csm_payment_ref">{l s='Referencia del pago' mod='creditslipmanager'}</label>
          <input type="text" class="form-control" id="csm_payment_ref" name="csm_payment_ref" maxlength="100" value="{$csm_info.payment_ref|escape:'html':'UTF-8'}">
        </div>
        <div class="form-group">
          <label for="csm_note">{l s='Nota interna' mod='creditslipmanager'}</label>
          <textarea class="form-control" id="csm_note" name="csm_note" rows="3">{$csm_info.note|escape:'html':'UTF-8'}</textarea>
        </div>
        {if $csm_withdrawal && $csm_withdrawal.can_close}
          <div class="checkbox">
            <label><input type="checkbox" name="csm_close_withdrawal" value="1"> {l s='Al marcarlo como pagado, cerrar también la solicitud de desistimiento (sin enviar email al cliente)' mod='creditslipmanager'}</label>
          </div>
        {/if}
        <div class="panel-footer">
          <button type="submit" name="csm_save_info" value="1" class="btn btn-primary"><i class="icon-save"></i> {l s='Guardar' mod='creditslipmanager'}</button>
        </div>
      </div>
    </form>
  </div>

  <div class="col-lg-6">
    <form method="post" action="{$csm_action|escape:'html':'UTF-8'}">
      <div class="panel">
        <div class="panel-heading"><i class="icon-envelope"></i> {l s='Enviar al cliente' mod='creditslipmanager'}</div>
        <p>{l s='Se envía un email con el abono en PDF a' mod='creditslipmanager'} <strong>{$csm_slip.email|escape:'html':'UTF-8'}</strong>.
          {if $csm_emailed}{l s='Último envío:' mod='creditslipmanager'} {$csm_emailed|escape:'html':'UTF-8'}.{else}{l s='Aún no se ha enviado.' mod='creditslipmanager'}{/if}</p>
        <button type="submit" name="csm_send_email" value="1" class="btn btn-default"><i class="icon-envelope"></i> {if $csm_emailed}{l s='Volver a enviar' mod='creditslipmanager'}{else}{l s='Enviar' mod='creditslipmanager'}{/if}</button>
      </div>
    </form>

    <form method="post" action="{$csm_action|escape:'html':'UTF-8'}">
      <div class="panel">
        <div class="panel-heading"><i class="icon-link"></i> {l s='Rectificativa de FacturaScripts' mod='creditslipmanager'}</div>
        {if $csm_info.fs_code}
          <p><strong>{$csm_info.fs_code|escape:'html':'UTF-8'}</strong>{if $csm_fs_date_label} · {$csm_fs_date_label|escape:'html':'UTF-8'}{/if}</p>
          <button type="submit" name="csm_fs_clear" value="1" class="btn btn-default">{l s='Quitar enlace' mod='creditslipmanager'}</button>
        {else}
          <div class="form-group">
            <label for="csm_fs_code">{l s='Número' mod='creditslipmanager'}</label>
            <input type="text" class="form-control" id="csm_fs_code" name="csm_fs_code" maxlength="64">
          </div>
          <div class="form-group">
            <label for="csm_fs_date">{l s='Fecha' mod='creditslipmanager'}</label>
            <input type="date" class="form-control" id="csm_fs_date" name="csm_fs_date">
          </div>
          <button type="submit" name="csm_fs_save" value="1" class="btn btn-default">{l s='Enlazar' mod='creditslipmanager'}</button>
          {if $csm_can_search}<button type="submit" name="csm_fs_search" value="1" class="btn btn-default"><i class="icon-search"></i> {l s='Buscar en FacturaScripts' mod='creditslipmanager'}</button>{/if}
        {/if}
      </div>
    </form>

    {if $csm_withdrawal}
      <div class="panel">
        <div class="panel-heading"><i class="icon-reply"></i> {l s='Desistimiento del cliente' mod='creditslipmanager'}</div>
        <p>{l s='Solicitud' mod='creditslipmanager'} #{$csm_withdrawal.id_desistimiento|intval}: <strong>{$csm_withdrawal.label|escape:'html':'UTF-8'}</strong></p>
        {if $csm_withdrawal.url}<a class="btn btn-default" href="{$csm_withdrawal.url|escape:'html':'UTF-8'}">{l s='Ver solicitud' mod='creditslipmanager'}</a>{/if}
      </div>
    {/if}
  </div>
</div>

{if $csm_prices}
  <div class="panel">
    <div class="panel-heading"><i class="icon-time"></i> {l s='Cambios de precio' mod='creditslipmanager'}</div>
    <table class="table">
      <thead>
        <tr>
          <th>{l s='Fecha' mod='creditslipmanager'}</th>
          <th>{l s='Producto' mod='creditslipmanager'}</th>
          <th class="text-right">{l s='Antes sin impuestos' mod='creditslipmanager'}</th>
          <th class="text-right">{l s='Después sin impuestos' mod='creditslipmanager'}</th>
          <th class="text-right">{l s='Antes con impuestos' mod='creditslipmanager'}</th>
          <th class="text-right">{l s='Después con impuestos' mod='creditslipmanager'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$csm_prices item=row}
          <tr>
            <td>{$row.date|escape:'html':'UTF-8'}</td>
            <td>{$row.product|escape:'html':'UTF-8'}</td>
            <td class="text-right">{$row.old_excl|escape:'html':'UTF-8'}</td>
            <td class="text-right">{$row.new_excl|escape:'html':'UTF-8'}</td>
            <td class="text-right">{$row.old_incl|escape:'html':'UTF-8'}</td>
            <td class="text-right">{$row.new_incl|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>
{/if}

{if $csm_actions}
  <div class="panel">
    <div class="panel-heading"><i class="icon-list"></i> {l s='Historial' mod='creditslipmanager'}</div>
    <table class="table">
      <tbody>
        {foreach from=$csm_actions item=row}
          <tr><td>{$row.date|escape:'html':'UTF-8'}</td><td>{$row.message|escape:'html':'UTF-8'}</td></tr>
        {/foreach}
      </tbody>
    </table>
  </div>
{/if}

{if !$csm_lock}
<script>
{literal}
  (function () {
    function read(input) {
      var text = input.value.replace(/\s/g, '');
      if (text.indexOf(',') > -1) {
        text = text.replace(/\./g, '').replace(',', '.');
      }
      return parseFloat(text);
    }
    function write(input, value, decimals) {
      input.value = isNaN(value) ? '' : String(parseFloat(value.toFixed(decimals))).replace('.', ',');
    }
    var rows = document.querySelectorAll('#csm_lines tr[data-rate]');
    Array.prototype.forEach.call(rows, function (row) {
      var factor = 1 + parseFloat(row.getAttribute('data-rate')) / 100;
      var excl = row.querySelector('.csm-excl');
      var incl = row.querySelector('.csm-incl');
      write(incl, read(excl) * factor, 2);
      excl.addEventListener('input', function () { write(incl, read(excl) * factor, 2); });
      incl.addEventListener('input', function () { write(excl, read(incl) / factor, 6); });
    });
  })();
{/literal}
</script>
{/if}
