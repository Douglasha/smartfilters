<?php

use GlpiPlugin\Smartfilters\PluginConfig;
use GlpiPlugin\Smartfilters\Profile as SmartfiltersProfile;

function plugin_smartfilters_install(): bool
{
    $existing = Config::getConfigurationValues(PluginConfig::CONTEXT);
    Config::setConfigurationValues(PluginConfig::CONTEXT, $existing + PluginConfig::defaults());
    SmartfiltersProfile::installRights();
    return true;
}

function plugin_smartfilters_uninstall(): bool
{
    Config::deleteConfigurationValues(
        PluginConfig::CONTEXT,
        array_keys(Config::getConfigurationValues(PluginConfig::CONTEXT))
    );
    SmartfiltersProfile::uninstallRights();
    return true;
}
