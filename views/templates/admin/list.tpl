<div class="panel">
  <div class="panel-heading"><i class="icon-file-text"></i> {l s='Abonos' mod='creditslipmanager'} <span class="badge">{$csm_total_rows|intval}</span></div>

  <form method="get" action="{$csm_form_url|escape:'html':'UTF-8'}">
    {foreach from=$csm_hidden key=name item=value}
      <input type="hidden" name="{$name|escape:'html':'UTF-8'}" value="{$value|escape:'html':'UTF-8'}">
    {/foreach}
    <div class="row">
      <div class="form-group col-lg-4 col-md-6">
        <label for="csm_q">{l s='Buscar' mod='creditslipmanager'}</label>
        <input type="text" class="form-control" id="csm_q" name="csm_q" value="{$csm_filters.csm_q|escape:'html':'UTF-8'}" placeholder="{l s='Pedido, abono, cliente, email o rectificativa' mod='creditslipmanager'}">
      </div>
      <div class="form-group col-lg-2 col-md-3">
        <label for="csm_from">{l s='Desde' mod='creditslipmanager'}</label>
        <input type="date" class="form-control" id="csm_from" name="csm_from" value="{$csm_filters.csm_from|escape:'html':'UTF-8'}">
      </div>
      <div class="form-group col-lg-2 col-md-3">
        <label for="csm_to">{l s='Hasta' mod='creditslipmanager'}</label>
        <input type="date" class="form-control" id="csm_to" name="csm_to" value="{$csm_filters.csm_to|escape:'html':'UTF-8'}">
      </div>
      <div class="form-group col-lg-2 col-md-3">
        <label for="csm_f_status">{l s='Estado' mod='creditslipmanager'}</label>
        <select class="form-control" id="csm_f_status" name="csm_f_status">
          <option value="">{l s='Todos' mod='creditslipmanager'}</option>
          {foreach from=$csm_statuses key=key item=label}<option value="{$key|escape:'html':'UTF-8'}"{if $csm_filters.csm_f_status == $key} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
          <option value="none"{if $csm_filters.csm_f_status == 'none'} selected="selected"{/if}>{l s='Sin indicar' mod='creditslipmanager'}</option>
        </select>
      </div>
      <div class="form-group col-lg-2 col-md-3">
        <label for="csm_f_fs">{l s='Rectificativa' mod='creditslipmanager'}</label>
        <select class="form-control" id="csm_f_fs" name="csm_f_fs">
          <option value="">{l s='Todas' mod='creditslipmanager'}</option>
          <option value="yes"{if $csm_filters.csm_f_fs == 'yes'} selected="selected"{/if}>{l s='Enlazada' mod='creditslipmanager'}</option>
          <option value="no"{if $csm_filters.csm_f_fs == 'no'} selected="selected"{/if}>{l s='Sin enlazar' mod='creditslipmanager'}</option>
        </select>
      </div>
      <div class="form-group col-lg-3 col-md-3">
        <label for="csm_f_reason">{l s='Motivo' mod='creditslipmanager'}</label>
        <select class="form-control" id="csm_f_reason" name="csm_f_reason">
          <option value="">{l s='Todos' mod='creditslipmanager'}</option>
          {foreach from=$csm_reasons key=key item=label}<option value="{$key|escape:'html':'UTF-8'}"{if $csm_filters.csm_f_reason == $key} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
          <option value="none"{if $csm_filters.csm_f_reason == 'none'} selected="selected"{/if}>{l s='Sin indicar' mod='creditslipmanager'}</option>
        </select>
      </div>
      <div class="form-group col-lg-3 col-md-3">
        <label for="csm_f_method">{l s='Forma de devolución' mod='creditslipmanager'}</label>
        <select class="form-control" id="csm_f_method" name="csm_f_method">
          <option value="">{l s='Todas' mod='creditslipmanager'}</option>
          {foreach from=$csm_methods key=key item=label}<option value="{$key|escape:'html':'UTF-8'}"{if $csm_filters.csm_f_method == $key} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>{/foreach}
          <option value="none"{if $csm_filters.csm_f_method == 'none'} selected="selected"{/if}>{l s='Sin indicar' mod='creditslipmanager'}</option>
        </select>
      </div>
    </div>
    <p>
      <button type="submit" class="btn btn-primary"><i class="icon-search"></i> {l s='Filtrar' mod='creditslipmanager'}</button>
      {if $csm_filtered}<a class="btn btn-default" href="{$csm_url|escape:'html':'UTF-8'}">{l s='Quitar filtros' mod='creditslipmanager'}</a>{/if}
      {if $csm_rows}
        <a class="btn btn-default" href="{$csm_export_url|escape:'html':'UTF-8'}"><i class="icon-download"></i> {l s='Exportar a Excel' mod='creditslipmanager'}</a>
        <a class="btn btn-default" href="{$csm_pdf_all_url|escape:'html':'UTF-8'}"><i class="icon-file-text"></i> {l s='PDF de todos los del filtro' mod='creditslipmanager'}</a>
      {/if}
    </p>
  </form>

  {if $csm_pending}
    <div class="alert alert-info">{l s='Pendiente de devolver:' mod='creditslipmanager'} <strong>{foreach from=$csm_pending item=amount name=pending}{$amount|escape:'html':'UTF-8'}{if !$smarty.foreach.pending.last} + {/if}{/foreach}</strong></div>
  {/if}

  {if $csm_rows}
    <form method="post" action="{$csm_action|escape:'html':'UTF-8'}" id="csm_list">
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th><input type="checkbox" id="csm_all" title="{l s='Marcar todos' mod='creditslipmanager'}"></th>
              <th>{l s='Abono' mod='creditslipmanager'}</th>
              <th>{l s='Fecha' mod='creditslipmanager'}</th>
              <th>{l s='Pedido' mod='creditslipmanager'}</th>
              <th>{l s='Cliente' mod='creditslipmanager'}</th>
              <th class="text-right">{l s='Total devuelto' mod='creditslipmanager'}</th>
              <th>{l s='Motivo' mod='creditslipmanager'}</th>
              <th>{l s='Devolución' mod='creditslipmanager'}</th>
              <th>{l s='Estado' mod='creditslipmanager'}</th>
              <th>{l s='Rectificativa' mod='creditslipmanager'}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {foreach from=$csm_rows item=row}
              <tr>
                <td><input type="checkbox" name="csm_ids[]" value="{$row.id|intval}"></td>
                <td><a href="{$row.url|escape:'html':'UTF-8'}">{$row.number|escape:'html':'UTF-8'}</a></td>
                <td>{$row.date|escape:'html':'UTF-8'}</td>
                <td><a href="{$row.order_url|escape:'html':'UTF-8'}">{$row.reference|escape:'html':'UTF-8'}</a>{if $row.reference != $row.id_order} (#{$row.id_order|intval}){/if}</td>
                <td>{$row.customer|escape:'html':'UTF-8'}</td>
                <td class="text-right">{$row.total|escape:'html':'UTF-8'}</td>
                <td>{if $row.reason}{$row.reason|escape:'html':'UTF-8'}{else}-{/if}</td>
                <td>{if $row.method}{$row.method|escape:'html':'UTF-8'}{else}-{/if}</td>
                <td>
                  {if $row.status}<span class="badge badge-{if $row.status == 'paid'}success{else}warning{/if}">{$row.status_label|escape:'html':'UTF-8'}</span>{if $row.date_paid} {$row.date_paid|escape:'html':'UTF-8'}{/if}{else}-{/if}
                </td>
                <td>{if $row.fs_code}{$row.fs_code|escape:'html':'UTF-8'}{else}-{/if}</td>
                <td class="text-right">
                  {if $row.emailed}<i class="icon-envelope" title="{l s='Enviado al cliente' mod='creditslipmanager'} {$row.emailed|escape:'html':'UTF-8'}"></i>{/if}
                  <a class="btn btn-default btn-sm" href="{$row.url|escape:'html':'UTF-8'}">{l s='Gestionar' mod='creditslipmanager'}</a>
                  <a class="btn btn-default btn-sm" href="{$row.pdf_url|escape:'html':'UTF-8'}">PDF</a>
                </td>
              </tr>
            {/foreach}
          </tbody>
        </table>
      </div>
      <div class="panel-footer">
        <button type="submit" name="csm_bulk_pdf" value="1" class="btn btn-default"><i class="icon-file-text"></i> {l s='PDF de los marcados' mod='creditslipmanager'}</button>
        <button type="submit" name="csm_bulk_paid" value="1" class="btn btn-default"><i class="icon-check"></i> {l s='Marcar como pagados hoy' mod='creditslipmanager'}</button>
        {if $csm_pages > 1}
          <span class="pull-right">
            {if $csm_prev_url}<a class="btn btn-default" href="{$csm_prev_url|escape:'html':'UTF-8'}">{l s='Anterior' mod='creditslipmanager'}</a>{/if}
            {l s='Página' mod='creditslipmanager'} {$csm_page|intval} / {$csm_pages|intval}
            {if $csm_next_url}<a class="btn btn-default" href="{$csm_next_url|escape:'html':'UTF-8'}">{l s='Siguiente' mod='creditslipmanager'}</a>{/if}
          </span>
        {/if}
      </div>
    </form>
    <script>
    {literal}
      document.getElementById('csm_all').addEventListener('change', function () {
        var boxes = document.querySelectorAll('#csm_list input[name="csm_ids[]"]');
        for (var i = 0; i < boxes.length; i++) {
          boxes[i].checked = this.checked;
        }
      });
    {/literal}
    </script>
  {else}
    <div class="alert alert-info">{if $csm_filtered}{l s='Ningún abono cumple el filtro.' mod='creditslipmanager'}{else}{l s='Todavía no hay abonos. Se crean desde el pedido, con el reembolso estándar o parcial de PrestaShop, y aparecen aquí solos.' mod='creditslipmanager'}{/if}</div>
  {/if}
</div>
