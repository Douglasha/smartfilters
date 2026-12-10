<?php

include('../../../inc/includes.php');

use GlpiPlugin\Smartfilters\ConfigPage;
use GlpiPlugin\Smartfilters\PluginConfig;
use GlpiPlugin\Smartfilters\Rights;

Session::checkLoginUser();
if (!Rights::canConfigure()) {
    Html::displayErrorAndDie('Você não possui permissão para configurar este plugin.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    PluginConfig::save($_POST);
    Session::addMessageAfterRedirect('Configurações salvas com sucesso.', true, INFO);
    Html::redirect($_SERVER['PHP_SELF']);
}

$usesHub = Plugin::isPluginActive('unimedhub');
Html::header(
    'Filtros por Formulário',
    $_SERVER['PHP_SELF'],
    $usesHub ? 'unimedapps' : 'config',
    $usesHub ? 'GlpiPlugin\\Unimedhub\\Menu' : 'plugins',
    $usesHub ? 'smartfilters' : ''
);
ConfigPage::render();
Html::footer();
