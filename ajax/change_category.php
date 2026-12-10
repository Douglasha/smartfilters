<?php

include('../../../inc/includes.php');

use GlpiPlugin\Smartfilters\FormTicketRepository;
use GlpiPlugin\Smartfilters\PluginConfig;
use GlpiPlugin\Smartfilters\Rights;

header('Content-Type: application/json; charset=UTF-8');

Session::checkLoginUser();
if (!Rights::canView() || PluginConfig::getInt('allow_quick_category_change', 1) !== 1) {
    http_response_code(403);
    echo json_encode([
        'success'    => false,
        'error'      => 'A troca rápida de categoria não está habilitada ou você não tem permissão.',
        'csrf_token' => Session::getNewCSRFToken(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success'    => false,
        'error'      => 'Método não permitido.',
        'csrf_token' => Session::getNewCSRFToken(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$ticketId = isset($_POST['ticket_id']) ? (int) $_POST['ticket_id'] : 0;
$categoryId = isset($_POST['itilcategories_id']) ? (int) $_POST['itilcategories_id'] : 0;

if ($ticketId <= 0 || $categoryId <= 0) {
    http_response_code(400);
    echo json_encode([
        'success'    => false,
        'error'      => 'Informe um chamado e uma categoria ITIL válidos.',
        'csrf_token' => Session::getNewCSRFToken(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $ticket = new Ticket();
    if (!$ticket->getFromDB($ticketId) || (int) $ticket->fields['is_deleted'] === 1) {
        http_response_code(404);
        echo json_encode([
            'success'    => false,
            'error'      => 'Chamado não encontrado.',
            'csrf_token' => Session::getNewCSRFToken(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!Rights::isSuperAdmin()) {
        $options = FormTicketRepository::filterOptions();
        $allowedGroupIds = array_map('intval', array_keys($options['groups']));
        if (!FormTicketRepository::ticketBelongsToGroups($ticketId, $allowedGroupIds)) {
            http_response_code(403);
            echo json_encode([
                'success'    => false,
                'error'      => 'Este chamado não pertence aos seus grupos.',
                'csrf_token' => Session::getNewCSRFToken(),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    if (!Rights::isSuperAdmin() && !$ticket->canUpdateItem()) {
        http_response_code(403);
        echo json_encode([
            'success'    => false,
            'error'      => 'Seu perfil no GLPI não possui permissão para alterar este chamado.',
            'csrf_token' => Session::getNewCSRFToken(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $category = new ITILCategory();
    if (!$category->getFromDB($categoryId)) {
        http_response_code(404);
        echo json_encode([
            'success'    => false,
            'error'      => 'Categoria ITIL selecionada não encontrada.',
            'csrf_token' => Session::getNewCSRFToken(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $updated = $ticket->update([
        'id'                => $ticketId,
        'itilcategories_id' => $categoryId,
    ]);

    if ($updated === false) {
        http_response_code(500);
        echo json_encode([
            'success'    => false,
            'error'      => 'O GLPI não conseguiu atualizar a categoria do chamado.',
            'csrf_token' => Session::getNewCSRFToken(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $catLabel = (string) ($category->fields['completename'] ?? $category->fields['name'] ?? ('Categoria #' . $categoryId));
    $catLabel = html_entity_decode($catLabel, ENT_QUOTES, 'UTF-8');

    echo json_encode([
        'success'        => true,
        'ticket_id'      => $ticketId,
        'category_id'    => $categoryId,
        'category_label' => $catLabel,
        'message'        => 'Chamado #' . $ticketId . ' atualizado para "' . $catLabel . '".',
        'csrf_token'     => Session::getNewCSRFToken(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[smartfilters change_category] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success'    => false,
        'error'      => $e->getMessage(),
        'csrf_token' => Session::getNewCSRFToken(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
