<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_3_0($module)
{
    // El precio actual automático nunca llegó a funcionar: se deja apagado para que
    // no empiece a cambiar abonos solo por actualizar
    Configuration::updateValue('CREDITSLIP_USE_CURRENT_PRICES', 0);

    $ok = $module->installTables();
    $ok = $module->installConfiguration() && $ok;
    $module->removeOldFiles();
    $ok = $module->removeOldTab() && $ok;

    return $module->registerModuleHooks() && $ok;
}
