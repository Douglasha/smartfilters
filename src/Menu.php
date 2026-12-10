<?php

namespace GlpiPlugin\Smartfilters;

use CommonGLPI;

final class Menu extends CommonGLPI
{
    public static $rightname = Rights::RIGHT_NAME;

    public static function getTypeName($nb = 0): string
    {
        return 'Filtros por Formulário';
    }

    public static function canView(): bool
    {
        return Rights::canView();
    }

    public static function getMenuContent(): array|false
    {
        if (!self::canView()) {
            return false;
        }

        $options = [
            'dashboard' => [
                'title' => 'Chamados por Formulário',
                'page'  => '/plugins/smartfilters/front/dashboard.php',
                'icon'  => 'ti ti-forms',
            ],
        ];
        if (Rights::canConfigure()) {
            $options['config'] = [
                'title' => 'Configuração',
                'page'  => '/plugins/smartfilters/front/config.form.php',
                'icon'  => 'ti ti-settings',
            ];
        }

        return [
            'title'   => self::getTypeName(),
            'page'    => '/plugins/smartfilters/front/dashboard.php',
            'icon'    => 'ti ti-forms',
            'options' => $options,
            'links'   => Rights::canConfigure()
                ? ['config' => '/plugins/smartfilters/front/config.form.php']
                : [],
        ];
    }
}
