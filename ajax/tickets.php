<?php

include('../../../inc/includes.php');

use GlpiPlugin\Smartfilters\FormTicketRepository;
use GlpiPlugin\Smartfilters\PluginConfig;
use GlpiPlugin\Smartfilters\Rights;
use GlpiPlugin\Smartfilters\View;

Session::checkLoginUser();
if (!Rights::canView()) {
    http_response_code(403);
    echo '<div class="alert alert-danger m-3">Acesso negado.</div>';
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

$formKey = isset($_GET['form_key']) ? trim((string) $_GET['form_key']) : '';
$groupBy = isset($_GET['group_by']) ? trim((string) $_GET['group_by']) : '';
$scope = isset($_GET['scope']) ? (string) $_GET['scope'] : PluginConfig::getString('default_scope', 'open');
$search = isset($_GET['search']) ? trim((string) $_GET['search']) : '';

if ($formKey === '') {
    echo '<div class="alert alert-warning m-3">Card não informado.</div>';
    exit;
}

try {
    $result = FormTicketRepository::formTickets($selectedGroupIds, $formKey, $scope, $search, $groupBy);
    $tickets = $result['tickets'];
    $card = $result['card'];
    $ignorePendingSla = PluginConfig::getInt('ignore_pending_sla', 1) === 1;
    $isObserved = ($formKey === 'observed');
    $allowQuickChange = Rights::canQuickChangeCategory() && !$isObserved;
    $isCategoryMode = ($groupBy === 'category') || str_starts_with($formKey, 'cat:');

    if ($tickets === []) {
        echo '<div class="p-5 text-center text-secondary">';
        echo '<i class="ti ti-circle-check fs-1 text-success d-block mb-2"></i>';
        echo '<p class="m-0">Nenhum chamado encontrado neste card com os filtros atuais.</p>';
        echo '</div>';
        exit;
    }

    if ($card !== null) {
        echo '<div class="px-3 py-2 bg-body-tertiary border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">';
        echo '<div class="d-flex flex-wrap align-items-center gap-2 small">';
        echo '<span class="badge bg-primary text-white">' . (int) $card['total'] . ' chamado' . ((int) $card['total'] > 1 ? 's' : '') . '</span>';
        if ((int) $card['status_new'] > 0) {
            echo '<span class="badge bg-green-lt text-green">' . (int) $card['status_new'] . ' novo' . ((int) $card['status_new'] > 1 ? 's' : '') . '</span>';
        }
        if ((int) $card['status_assign'] > 0) {
            echo '<span class="badge bg-blue-lt text-blue">' . (int) $card['status_assign'] . ' em atendimento</span>';
        }
        if ((int) $card['status_pending'] > 0) {
            echo '<span class="badge bg-yellow-lt text-yellow">' . (int) $card['status_pending'] . ' pendente' . ((int) $card['status_pending'] > 1 ? 's' : '') . '</span>';
        }
        if ((int) $card['overdue'] > 0) {
            echo '<span class="badge bg-red text-white">' . (int) $card['overdue'] . ' SLA vencida</span>';
        }
        echo '</div>';
        echo '<div class="input-icon" style="min-width: 240px;">';
        echo '<span class="input-icon-addon"><i class="ti ti-search"></i></span>';
        echo '<input type="text" class="form-control form-control-sm" id="sf-modal-search" placeholder="Filtrar nesta lista...">';
        echo '</div>';
        echo '</div>';
    }

    echo '<div class="table-responsive" style="max-height: 68vh;">';
    echo '<table class="table table-vcenter table-hover card-table mb-0" id="sf-modal-table">';
    echo '<thead class="sticky-top bg-surface"><tr>';
    echo '<th style="width: 115px;">ID</th>';
    echo '<th>Requerente</th>';
    echo '<th>Descrição / Título</th>';
    echo '<th>Status</th>';
    echo '<th>Técnico</th>';
    echo '<th>Abertura</th>';
    echo '<th>SLA</th>';
    echo '<th class="text-end" style="width: 150px;">Ações</th>';
    echo '</tr></thead>';
    echo '<tbody>';

    foreach ($tickets as $ticket) {
        $id = (int) $ticket['id'];
        $url = View::ticketUrl($id);
        $prioColor = View::priorityColor((int) $ticket['priority']);
        $prioLabel = View::priorityLabel((int) $ticket['priority']);
        $slaHtml = View::slaBadge($ticket['time_to_resolve'], (int) $ticket['status'], $ignorePendingSla);
        $countsBadge = '(' . (int) $ticket['followups_count'] . ' - ' . (int) $ticket['tasks_count'] . ')';
        $rowClass = !empty($ticket['is_overdue']) ? 'table-danger' : '';

        echo '<tr class="' . $rowClass . '">';

        echo '<td class="text-nowrap">';
        echo '<a href="' . View::e($url) . '" target="_blank" class="sf-id-pill text-reset text-decoration-none" title="Prioridade: ' . View::e($prioLabel) . '">';
        echo '<span class="sf-prio-dot" style="background-color: ' . View::e($prioColor) . ';"></span>';
        echo '<span>ID: ' . $id . '</span>';
        echo '</a></td>';

        echo '<td class="small">';
        echo '<div class="d-flex align-items-center gap-1"><i class="ti ti-user text-secondary"></i><span>' . View::e($ticket['requester']) . '</span></div>';
        echo '</td>';

        echo '<td>';
        echo '<a href="' . View::e($url) . '" target="_blank" class="font-weight-semibold text-primary text-decoration-none d-block">';
        echo View::e($ticket['name']) . ' <span class="text-secondary fw-normal small" title="Acompanhamentos - Tarefas">' . $countsBadge . '</span>';
        echo '</a>';
        if ($isObserved && !empty($ticket['group_label'])) {
            echo '<div class="mt-1"><span class="badge bg-purple-lt text-purple"><i class="ti ti-users-group me-1"></i>Grupo responsável: ' . View::e($ticket['group_label']) . '</span></div>';
        }
        if (!empty($ticket['itil_category']) && $ticket['itil_category'] !== 'Sem categoria') {
            echo '<div class="text-secondary small"><i class="ti ti-tag me-1"></i>' . View::e($ticket['itil_category']) . '</div>';
        }
        if (($isCategoryMode || $isObserved) && !empty($ticket['form_key']) && $ticket['form_key'] !== 'none') {
            echo '<div class="text-secondary small"><i class="ti ti-forms me-1"></i>Formulário: ' . View::e($ticket['form_name']) . '</div>';
        }
        echo '</td>';

        echo '<td class="text-nowrap">' . View::statusBadge((int) $ticket['status']) . '</td>';

        echo '<td class="small">';
        if (!empty($ticket['is_unassigned'])) {
            echo '<span class="badge bg-orange-lt text-orange"><i class="ti ti-user-off me-1"></i>Não atribuído</span>';
        } else {
            echo '<span class="text-reset">' . View::e($ticket['technician']) . '</span>';
        }
        echo '</td>';

        echo '<td class="small text-secondary text-nowrap" title="' . View::e(View::date($ticket['date_creation'])) . '">';
        echo View::e(View::relativeTime($ticket['date_creation']));
        echo '</td>';

        echo '<td class="text-nowrap">' . ($slaHtml !== '' ? $slaHtml : '<span class="text-secondary">—</span>') . '</td>';

        echo '<td class="text-end text-nowrap">';
        echo '<div class="d-inline-flex align-items-center gap-1">';
        if ($allowQuickChange) {
            echo '<button type="button" class="btn btn-sm btn-outline-secondary sf-quick-cat-trigger" title="Trocar categoria ITIL / mover de card" data-ticket-id="' . $id . '" data-ticket-name="' . View::e($ticket['name']) . '" data-current-cat-id="' . (int) ($ticket['itil_category_id'] ?? 0) . '" data-current-cat-name="' . View::e($ticket['itil_category']) . '" data-form-name="' . View::e($ticket['form_name'] ?? '') . '">';
            echo '<i class="ti ti-arrows-left-right"></i></button>';
        }
        echo '<a href="' . View::e($url) . '" target="_blank" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1">';
        echo '<i class="ti ti-external-link"></i><span>Abrir</span></a>';
        echo '</div></td>';

        echo '</tr>';
    }

    echo '</tbody></table></div>';
} catch (Throwable $e) {
    http_response_code(500);
    echo '<div class="alert alert-danger m-3"><i class="ti ti-alert-circle me-2"></i>Erro ao carregar chamados: ' . View::e($e->getMessage()) . '</div>';
}
