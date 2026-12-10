<?php

include('../../../inc/includes.php');

use GlpiPlugin\Smartfilters\DashboardPage;
use GlpiPlugin\Smartfilters\FormTicketRepository;
use GlpiPlugin\Smartfilters\PluginConfig;
use GlpiPlugin\Smartfilters\Rights;

header('Content-Type: application/json; charset=UTF-8');

Session::checkLoginUser();
if (!Rights::canView()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Acesso negado']);
    exit;
}

$options = FormTicketRepository::filterOptions();

$requestedGroupIds = [];
if (!empty($_GET['group_ids'])) {
    $requestedGroupIds = is_array($_GET['group_ids'])
        ? array_map('intval', $_GET['group_ids'])
        : array_map('intval', explode(',', (string) $_GET['group_ids']));
}
$selectedGroupIds = FormTicketRepository::resolveAllowedGroupIds($requestedGroupIds, $options['groups']);

$filters = [
    'scope'             => isset($_GET['scope']) ? (string) $_GET['scope'] : PluginConfig::getString('default_scope', 'open'),
    'group_by'          => isset($_GET['group_by']) ? (string) $_GET['group_by'] : '',
    'category'          => isset($_GET['category']) ? (string) $_GET['category'] : '',
    'search'            => isset($_GET['search']) ? (string) $_GET['search'] : '',
    'sort'              => isset($_GET['sort']) ? (string) $_GET['sort'] : 'count',
    'show_without_form' => isset($_GET['show_without_form'])
        ? ((int) $_GET['show_without_form'] === 1 ? 1 : 0)
        : PluginConfig::getInt('show_without_form', 1),
];

try {
    $data = FormTicketRepository::dashboard($selectedGroupIds, $filters);

    ob_start();
    DashboardPage::renderScopeTabs($data['scope'], $data['scope_counts']);
    $tabsHtml = ob_get_clean();

    ob_start();
    DashboardPage::renderKpiBar($data['kpis'], $data['group_by']);
    $kpisHtml = ob_get_clean();

    ob_start();
    DashboardPage::renderDetailedCards($data['cards'], $data['scope'], $data['group_by']);
    $detailedHtml = ob_get_clean();

    ob_start();
    DashboardPage::renderCatalogCards($data['cards'], $data['scope'], $data['group_by']);
    $catalogHtml = ob_get_clean();

    echo json_encode([
        'success'      => true,
        'timestamp'    => date('H:i:s'),
        'group_by'     => $data['group_by'],
        'scope_counts' => $data['scope_counts'],
        'categories'   => $data['categories'],
        'kpis'         => $data['kpis'],
        'html'         => [
            'tabs'     => $tabsHtml,
            'kpis'     => $kpisHtml,
            'detailed' => $detailedHtml,
            'catalog'  => $catalogHtml,
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
