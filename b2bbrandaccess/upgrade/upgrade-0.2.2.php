<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_2_2($module)
{
    return $module->registerB2BHooks();
}
