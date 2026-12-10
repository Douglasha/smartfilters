<?php

include('../../../inc/includes.php');

use GlpiPlugin\Smartfilters\FormTicketRepository;
use GlpiPlugin\Smartfilters\PluginConfig;
use GlpiPlugin\Smartfilters\Rights;

header('Content-Type: application/json; charset=UTF-8');

Session::checkLoginUser();
if (!Rights::canView() || PluginConfig::getInt('allow_quick_category_change', 1) !== 1) {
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

try {
    $result = FormTicketRepository::itilCategoriesForQuickChange($selectedGroupIds);
    echo json_encode([
        'success'    => true,
        'areas'      => $result['areas'],
        'categories' => $result['categories'],
        'csrf_token' => Session::getNewCSRFToken(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
