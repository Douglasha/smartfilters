<?php

use GlpiPlugin\Smartfilters\Menu;
use GlpiPlugin\Smartfilters\Profile as SmartfiltersProfile;
use GlpiPlugin\Smartfilters\Rights;

define('PLUGIN_SMARTFILTERS_VERSION', '1.0.0');
define('PLUGIN_SMARTFILTERS_MIN_GLPI_VERSION', '10.0.0');
define('PLUGIN_SMARTFILTERS_MAX_GLPI_VERSION', '12.0.0');

function plugin_init_smartfilters(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['smartfilters'] = true;
    $PLUGIN_HOOKS['config_page']['smartfilters'] = 'front/config.form.php';
    $PLUGIN_HOOKS['change_profile']['smartfilters'] = [SmartfiltersProfile::class, 'initProfile'];

    Plugin::registerClass(SmartfiltersProfile::class, [
        'addtabon' => Profile::class,
    ]);

    $usesHub = Plugin::isPluginActive('unimedhub');
    if ($usesHub) {
        $PLUGIN_HOOKS['unimedhub_modules']['smartfilters'] = [
            'class' => Menu::class,
            'order' => 50,
        ];
    }

    if (Rights::canView()) {
        $menuSection = $usesHub ? 'unimedapps' : 'tools';
        $PLUGIN_HOOKS['menu_toadd']['smartfilters'] = [
            $menuSection => Menu::class,
        ];
    }
}

function plugin_version_smartfilters(): array
{
    return [
        'name'         => 'Filtros por Formulário',
        'version'      => PLUGIN_SMARTFILTERS_VERSION,
        'author'       => 'Douglas Amaral & Gemini',
        'license'      => 'GPLv3+',
        'homepage'     => 'https://github.com/Douglasha/smartfilters',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_SMARTFILTERS_MIN_GLPI_VERSION,
                'max' => PLUGIN_SMARTFILTERS_MAX_GLPI_VERSION,
            ],
            'php' => [
                'min' => '8.2.0',
            ],
        ],
    ];
}

function plugin_smartfilters_check_prerequisites(): bool
{
    if (version_compare(PHP_VERSION, '8.2.0', '<')) {
        echo 'O plugin Filtros por Formulário requer PHP 8.2 ou superior.';
        return false;
    }
    return true;
}

function plugin_smartfilters_check_config(bool $verbose = false): bool
{
    return true;
}
