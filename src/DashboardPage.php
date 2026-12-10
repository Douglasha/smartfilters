<?php

namespace GlpiPlugin\Smartfilters;

use Session;

final class DashboardPage
{
    /** @param array<string, mixed> $params */
    public static function render(array $params): void
    {
        $options = FormTicketRepository::filterOptions();
        $availableGroups = $options['groups'];
        $isSuperAdmin = Rights::isSuperAdmin();

        $requestedGroupIds = [];
        if (!empty($params['group_ids'])) {
            $requestedGroupIds = is_array($params['group_ids'])
                ? array_map('intval', $params['group_ids'])
                : array_map('intval', explode(',', (string) $params['group_ids']));
        }
        $selectedGroupIds = FormTicketRepository::resolveAllowedGroupIds($requestedGroupIds, $availableGroups);

        $defaultScope = PluginConfig::getString('default_scope', 'open');
        $defaultShowWithout = PluginConfig::getInt('show_without_form', 1);

        $filters = [
            'scope'             => isset($params['scope']) ? (string) $params['scope'] : $defaultScope,
            'group_by'          => isset($params['group_by']) ? (string) $params['group_by'] : '',
            'category'          => isset($params['category']) ? (string) $params['category'] : '',
            'search'            => isset($params['search']) ? (string) $params['search'] : '',
            'sort'              => isset($params['sort']) ? (string) $params['sort'] : 'count',
            'show_without_form' => isset($params['show_without_form'])
                ? ((int) $params['show_without_form'] === 1 ? 1 : 0)
                : $defaultShowWithout,
        ];

        $data = FormTicketRepository::dashboard($selectedGroupIds, $filters);
        $refreshInterval = PluginConfig::getInt('refresh_interval', 60);
        $allowQuickChange = Rights::canQuickChangeCategory();
        $groupBy = (string) $data['group_by'];

        self::styles();

        echo '<div id="sf-app" class="sf-dashboard container-fluid px-3 py-2" data-refresh="' . $refreshInterval . '">';

        self::headerBar($selectedGroupIds, $availableGroups, $isSuperAdmin, $refreshInterval, $groupBy);

        if ($availableGroups === []) {
            echo '<div class="card sf-card-surface shadow-sm mt-3"><div class="card-body text-center py-5">';
            echo '<i class="ti ti-users-minus fs-1 text-secondary d-block mb-2"></i>';
            echo '<h3 class="mb-1">Nenhum grupo vinculado ao seu usuário</h3>';
            echo '<p class="text-secondary mb-0">Para visualizar os chamados separados por formulário ou categoria, seu usuário precisa pertencer a pelo menos um grupo técnico no GLPI.</p>';
            echo '</div></div>';
            echo '</div>';
            return;
        }

        // Abas estilo página Home (Visão do Grupo)
        echo '<div id="sf-tabs-wrapper" class="mb-3">';
        self::renderScopeTabs($data['scope'], $data['scope_counts']);
        echo '</div>';

        // KPIs compactos
        echo '<div id="sf-kpi-wrapper" class="mb-3">';
        self::renderKpiBar($data['kpis'], $groupBy);
        echo '</div>';

        // Barra de Filtros Avançados
        self::filterToolbar(
            $data['categories'],
            $data['category'],
            $data['search'],
            $data['sort'],
            (bool) $data['show_without_form'],
            $groupBy
        );

        // Container de Cards Detalhados (Padrão — estilo Página Home)
        echo '<div id="sf-detailed-view">';
        echo '<div id="sf-detailed-body" class="row row-cards g-3">';
        self::renderDetailedCards($data['cards'], $data['scope'], $groupBy);
        echo '</div></div>';

        // Container de Cards Resumo (Estilo Catálogo de Serviços)
        echo '<div id="sf-catalog-view" class="d-none">';
        echo '<div id="sf-catalog-body" class="row row-cards g-3">';
        self::renderCatalogCards($data['cards'], $data['scope'], $groupBy);
        echo '</div></div>';

        // Modal "Ver todos os chamados" de um card
        echo '<div class="modal modal-blur fade" id="sf-tickets-modal" tabindex="-1" role="dialog" aria-hidden="true">';
        echo '<div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">';
        echo '<div class="modal-content sf-card-surface">';
        echo '<div class="modal-header d-flex justify-content-between align-items-center">';
        echo '<h5 class="modal-title fs-3 d-flex align-items-center gap-2" id="sf-modal-title">';
        echo '<i class="ti ti-forms text-primary"></i><span>Chamados do Card</span></h5>';
        echo '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        echo '</div>';
        echo '<div class="modal-body p-0" id="sf-modal-body">';
        echo '<div class="p-5 text-center text-secondary"><div class="spinner-border text-primary me-2" role="status"></div>Carregando chamados...</div>';
        echo '</div>';
        echo '<div class="modal-footer justify-content-between">';
        echo '<span class="text-secondary small"><i class="ti ti-info-circle me-1"></i>Clique no ID ou título para abrir o chamado em uma nova aba.</span>';
        echo '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>';
        echo '</div></div></div></div>';

        // Modal de Troca Rápida de Categoria ITIL / Mover de Card
        if ($allowQuickChange) {
            self::renderQuickChangeModal();
        }

        // Container de Toast de feedback
        echo '<div id="sf-toast-container" class="position-fixed bottom-0 end-0 p-3" style="z-index: 1090;"></div>';

        echo '</div>';

        self::scripts($selectedGroupIds, $availableGroups, $data, $refreshInterval, $allowQuickChange);
    }

    /**
     * @param list<int> $selectedGroupIds
     * @param array<int, string> $availableGroups
     */
    private static function headerBar(
        array $selectedGroupIds,
        array $availableGroups,
        bool $isSuperAdmin,
        int $refreshInterval,
        string $groupBy
    ): void {
        $allSelected = count($selectedGroupIds) === count($availableGroups) && count($availableGroups) > 1;
        $groupSubtitle = '';
        if ($availableGroups === []) {
            $groupSubtitle = 'Sem grupo vinculado';
        } elseif ($allSelected) {
            $groupSubtitle = $isSuperAdmin
                ? 'Todos os grupos (' . count($availableGroups) . ')'
                : 'Todos os meus grupos (' . count($availableGroups) . ')';
        } else {
            $names = [];
            foreach ($selectedGroupIds as $gid) {
                if (isset($availableGroups[$gid])) {
                    $names[] = $availableGroups[$gid];
                }
            }
            $groupSubtitle = implode(', ', $names);
        }

        $isCategoryMode = ($groupBy === 'category');

        echo '<div class="sf-header d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">';

        // Título e Identificação do Grupo
        echo '<div class="d-flex align-items-center gap-2">';
        echo '<span class="avatar avatar-md bg-primary text-white rounded"><i class="ti ti-forms fs-2"></i></span>';
        echo '<div>';
        echo '<h2 class="m-0 fs-3 font-weight-bold sf-title">Filtros por Formulário</h2>';
        echo '<div class="text-secondary small d-flex flex-wrap align-items-center gap-2">';
        echo '<span class="d-inline-flex align-items-center gap-1"><i class="ti ti-users-group"></i>';
        echo '<strong id="sf-active-group-label">' . View::e($groupSubtitle) . '</strong></span>';
        echo '<span class="badge bg-green-lt sf-live-badge" title="Última atualização"><span class="sf-pulse-dot"></span> <span id="sf-last-update">' . date('H:i:s') . '</span></span>';
        echo '</div></div></div>';

        // Controles do Cabeçalho
        echo '<div class="d-flex flex-wrap align-items-center gap-2">';

        if (count($availableGroups) > 1) {
            echo '<div class="d-flex align-items-center gap-1">';
            echo '<label for="sf-group-select" class="form-label m-0 small text-secondary">Grupo:</label>';
            echo '<select id="sf-group-select" class="form-select form-select-sm" style="max-width: 240px;">';
            $allLabel = $isSuperAdmin
                ? 'Todos os Grupos (' . count($availableGroups) . ')'
                : 'Todos os Meus Grupos (' . count($availableGroups) . ')';
            echo '<option value=""' . ($allSelected ? ' selected' : '') . '>' . View::e($allLabel) . '</option>';
            foreach ($availableGroups as $gid => $gname) {
                $sel = (!$allSelected && in_array($gid, $selectedGroupIds, true)) ? ' selected' : '';
                echo '<option value="' . $gid . '"' . $sel . '>' . View::e($gname) . '</option>';
            }
            echo '</select></div>';
        }

        // Alternador de agrupamento: Formulário vs Categoria ITIL
        echo '<div class="btn-group btn-group-sm" role="group" aria-label="Agrupamento dos cards" title="Escolher como os chamados são agrupados nos cards">';
        echo '<button type="button" id="sf-btn-group-form" class="btn ' . (!$isCategoryMode ? 'btn-indigo' : 'btn-outline-secondary') . '">';
        echo '<i class="ti ti-forms me-1"></i><span>Formulário</span></button>';
        echo '<button type="button" id="sf-btn-group-category" class="btn ' . ($isCategoryMode ? 'btn-indigo' : 'btn-outline-secondary') . '">';
        echo '<i class="ti ti-category-2 me-1"></i><span>Categoria</span></button>';
        echo '</div>';

        if ($refreshInterval > 0) {
            echo '<div class="badge bg-secondary-lt py-2 px-2 d-flex align-items-center gap-1" title="Tempo até a próxima atualização automática">';
            echo '<i class="ti ti-refresh"></i>';
            echo '<span class="d-none d-lg-inline">Atualiza em</span> <strong id="sf-countdown-val">' . $refreshInterval . 's</strong>';
            echo '</div>';

            echo '<button type="button" id="sf-btn-pause" class="btn btn-sm btn-icon btn-outline-secondary" title="Pausar / Retomar atualização automática">';
            echo '<i class="ti ti-player-pause" id="sf-pause-icon"></i></button>';
        }

        echo '<button type="button" id="sf-btn-refresh" class="btn btn-sm btn-icon btn-outline-primary" title="Atualizar agora">';
        echo '<i class="ti ti-refresh"></i></button>';

        echo '<div class="btn-group btn-group-sm" role="group" aria-label="Modo de exibição">';
        echo '<button type="button" id="sf-btn-view-detailed" class="btn btn-primary" title="Cards detalhados com tabela de chamados (estilo Home)">';
        echo '<i class="ti ti-layout-columns me-1"></i><span class="d-none d-xl-inline">Cards Home</span></button>';
        echo '<button type="button" id="sf-btn-view-catalog" class="btn btn-outline-secondary" title="Grade compacta estilo Catálogo de Serviços">';
        echo '<i class="ti ti-layout-grid me-1"></i><span class="d-none d-xl-inline">Catálogo</span></button>';
        echo '</div>';

        echo '<button type="button" id="sf-btn-theme" class="btn btn-sm btn-icon btn-outline-secondary" title="Alternar tema claro/escuro">';
        echo '<i class="ti ti-moon" id="sf-theme-icon"></i></button>';

        if (Rights::canConfigure()) {
            echo '<a href="config.form.php" class="btn btn-sm btn-icon btn-outline-secondary" title="Configurações do Plugin">';
            echo '<i class="ti ti-settings"></i></a>';
        }

        echo '</div></div>';
    }

    /**
     * Abas superiores inspiradas na página Home do GLPI.
     *
     * @param array<string, int> $counts
     */
    public static function renderScopeTabs(string $activeScope, array $counts): void
    {
        $tabs = [
            'open'       => ['label' => 'Todos em aberto',       'icon' => 'ti-inbox',        'badge' => 'bg-blue-lt text-blue'],
            'processing' => ['label' => 'A serem processados',   'icon' => 'ti-checklist',    'badge' => 'bg-azure-lt text-azure'],
            'pending'    => ['label' => 'Pendentes',             'icon' => 'ti-clock-pause',  'badge' => 'bg-yellow-lt text-yellow'],
            'unassigned' => ['label' => 'Sem técnico',           'icon' => 'ti-user-off',     'badge' => 'bg-orange-lt text-orange'],
            'mine'       => ['label' => 'Meus chamados',         'icon' => 'ti-user-check',   'badge' => 'bg-teal-lt text-teal'],
            'solved'     => ['label' => 'Resolvidos / Fechados', 'icon' => 'ti-circle-check', 'badge' => 'bg-secondary-lt text-secondary'],
        ];

        echo '<ul class="nav nav-tabs sf-scope-tabs flex-nowrap overflow-auto">';
        foreach ($tabs as $key => $meta) {
            $isActive = $activeScope === $key;
            $count = (int) ($counts[$key] ?? 0);
            $activeClass = $isActive ? ' active fw-bold' : '';
            $badgeClass = $isActive ? 'bg-primary text-white' : $meta['badge'];

            echo '<li class="nav-item">';
            echo '<a href="#" class="nav-link sf-scope-tab text-nowrap d-flex align-items-center gap-2' . $activeClass . '" data-scope="' . $key . '">';
            echo '<i class="ti ' . $meta['icon'] . '"></i>';
            echo '<span>' . View::e($meta['label']) . '</span>';
            echo '<span class="badge rounded-pill ' . $badgeClass . '">' . $count . '</span>';
            echo '</a></li>';
        }
        echo '</ul>';
    }

    /** @param array<string, int> $kpis */
    public static function renderKpiBar(array $kpis, string $groupBy = 'form'): void
    {
        $totalForms = (int) ($kpis['total_forms'] ?? 0);
        $totalTickets = (int) ($kpis['total_tickets'] ?? 0);
        $totalNew = (int) ($kpis['total_new'] ?? 0);
        $totalPending = (int) ($kpis['total_pending'] ?? 0);
        $totalUnassigned = (int) ($kpis['total_unassigned'] ?? 0);
        $totalOverdue = (int) ($kpis['total_overdue'] ?? 0);

        $firstLabel = $groupBy === 'category' ? 'Áreas / Categorias' : 'Formulários ativos';
        $firstIcon = $groupBy === 'category' ? 'ti-category-2' : 'ti-forms';

        echo '<div class="row row-cards g-2">';

        self::kpiCard($firstLabel, (string) $totalForms, $firstIcon, 'bg-indigo-lt text-indigo');
        self::kpiCard('Chamados exibidos', (string) $totalTickets, 'ti-ticket', 'bg-blue-lt text-blue');
        self::kpiCard('Novos', (string) $totalNew, 'ti-sparkles', 'bg-green-lt text-green');
        self::kpiCard('Pendentes', (string) $totalPending, 'ti-clock-pause', 'bg-yellow-lt text-yellow');
        self::kpiCard(
            'Sem técnico',
            (string) $totalUnassigned,
            'ti-user-off',
            $totalUnassigned > 0 ? 'bg-orange-lt text-orange' : 'bg-secondary-lt text-secondary',
            $totalUnassigned > 0 ? 'border-warning' : ''
        );
        self::kpiCard(
            'SLA vencida',
            (string) $totalOverdue,
            'ti-alert-circle',
            $totalOverdue > 0 ? 'bg-red-lt text-red' : 'bg-green-lt text-green',
            $totalOverdue > 0 ? 'border-danger' : ''
        );

        echo '</div>';
    }

    private static function kpiCard(
        string $label,
        string $value,
        string $icon,
        string $avatarClass,
        string $borderClass = ''
    ): void {
        echo '<div class="col-6 col-sm-4 col-xl-2">';
        echo '<div class="card card-sm sf-card-surface sf-kpi-card ' . $borderClass . '">';
        echo '<div class="card-body py-2 px-3"><div class="row align-items-center">';
        echo '<div class="col-auto"><span class="avatar avatar-sm rounded ' . $avatarClass . '"><i class="ti ' . $icon . ' fs-3"></i></span></div>';
        echo '<div class="col min-w-0">';
        echo '<div class="font-weight-bold fs-2 lh-1">' . View::e($value) . '</div>';
        echo '<div class="text-secondary small text-truncate mt-1">' . View::e($label) . '</div>';
        echo '</div></div></div></div></div>';
    }

    /** @param list<string> $categories */
    private static function filterToolbar(
        array $categories,
        string $selectedCategory,
        string $search,
        string $sort,
        bool $showWithoutForm,
        string $groupBy
    ): void {
        $fallbackLabel = $groupBy === 'category' ? 'Incluir "Sem Categoria"' : 'Incluir "Geral"';

        echo '<div class="card sf-card-surface shadow-sm mb-3">';
        echo '<div class="card-body py-2 px-3">';
        echo '<div class="row g-2 align-items-center">';

        // Busca instantânea
        echo '<div class="col-12 col-md-5 col-xl-4">';
        echo '<div class="input-icon">';
        echo '<span class="input-icon-addon"><i class="ti ti-search"></i></span>';
        echo '<input type="search" id="sf-search-input" class="form-control form-control-sm" value="' . View::e($search) . '" placeholder="Pesquisar formulário, categoria, #ID, título, requerente...">';
        echo '</div></div>';

        // Categoria / Tronco
        echo '<div class="col-6 col-md-3 col-xl-3">';
        echo '<select id="sf-category-select" class="form-select form-select-sm" title="Filtrar por categoria">';
        echo '<option value="">Todas as categorias (' . count($categories) . ')</option>';
        foreach ($categories as $cat) {
            $sel = $selectedCategory === $cat ? ' selected' : '';
            echo '<option value="' . View::e($cat) . '"' . $sel . '>' . View::e($cat) . '</option>';
        }
        echo '</select></div>';

        // Ordenação dos cards
        echo '<div class="col-6 col-md-2 col-xl-2">';
        echo '<select id="sf-sort-select" class="form-select form-select-sm" title="Ordenação dos cards">';
        echo '<option value="count"' . ($sort === 'count' ? ' selected' : '') . '>Maior volume</option>';
        echo '<option value="urgent"' . ($sort === 'urgent' ? ' selected' : '') . '>SLA mais urgente</option>';
        echo '<option value="alpha"' . ($sort === 'alpha' ? ' selected' : '') . '>Ordem alfabética (A-Z)</option>';
        echo '</select></div>';

        // Toggle Sem Formulário/Categoria + Botão Limpar
        echo '<div class="col-12 col-md-2 col-xl-3 d-flex align-items-center justify-content-md-end gap-3">';
        echo '<label class="form-check form-switch m-0 small d-flex align-items-center gap-2 cursor-pointer">';
        echo '<input class="form-check-input m-0" type="checkbox" id="sf-without-form-toggle"' . ($showWithoutForm ? ' checked' : '') . '>';
        echo '<span class="form-check-label text-nowrap" id="sf-without-form-label">' . View::e($fallbackLabel) . '</span>';
        echo '</label>';

        echo '<button type="button" id="sf-btn-clear" class="btn btn-sm btn-ghost-secondary text-nowrap d-none" title="Limpar filtros">';
        echo '<i class="ti ti-filter-off me-1"></i>Limpar</button>';
        echo '</div>';

        echo '</div></div></div>';
    }

    /**
     * Renderiza os cards detalhados no estilo "Visão do grupo" da Página Home do GLPI.
     *
     * @param list<array<string, mixed>> $cards
     */
    public static function renderDetailedCards(array $cards, string $scope, string $groupBy = 'form'): void
    {
        if ($cards === []) {
            self::renderEmptyState();
            return;
        }

        $cardsPerRow = PluginConfig::getInt('cards_per_row', 2);
        $ticketsPerCard = PluginConfig::getInt('tickets_per_card', 8);
        $ignorePendingSla = PluginConfig::getInt('ignore_pending_sla', 1) === 1;
        $allowQuickChange = Rights::canQuickChangeCategory();
        $isCategoryMode = ($groupBy === 'category');

        $colClass = match ($cardsPerRow) {
            1       => 'col-12',
            3       => 'col-12 col-lg-6 col-xxl-4',
            default => 'col-12 col-xl-6',
        };

        foreach ($cards as $card) {
            $formKey = (string) $card['form_key'];
            $formName = (string) $card['form_name'];
            $formCategory = (string) $card['form_category'];
            $total = (int) $card['total'];
            $overdue = (int) $card['overdue'];
            $unassigned = (int) $card['unassigned'];
            $isFallback = !empty($card['is_fallback']) || $formKey === 'none' || $formKey === 'cat:none';
            $isObserved = !empty($card['is_observed']) || $formKey === 'observed';

            $visibleTickets = array_slice($card['tickets'], 0, $ticketsPerCard);
            $hasMore = $total > count($visibleTickets);
            $cardBorder = $overdue > 0
                ? 'sf-card-overdue'
                : ($isObserved ? 'sf-card-observed' : '');
            $accentClass = View::formAccentClass($isObserved ? 'observed' : ($isFallback ? 'none' : $formKey));
            $iconName = $isObserved
                ? 'ti-eye'
                : ($isFallback
                    ? ($isCategoryMode ? 'ti-tag-off' : 'ti-ticket')
                    : ($isCategoryMode ? 'ti-category-2' : 'ti-forms'));
            $showQuickCol = $allowQuickChange && !$isObserved;

            echo '<div class="' . $colClass . '">';
            echo '<div class="card sf-card-surface sf-form-card shadow-sm h-100 ' . $cardBorder . '">';

            // Cabeçalho do Card
            echo '<div class="card-header sf-form-card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">';
            echo '<div class="d-flex align-items-center gap-2 min-w-0">';
            echo '<span class="avatar avatar-sm rounded ' . $accentClass . ' flex-shrink-0"><i class="ti ' . $iconName . '"></i></span>';
            echo '<div class="min-w-0">';
            echo '<div class="sf-form-card-title text-uppercase fw-bold text-truncate" title="' . View::e($formName) . '">';
            echo View::e($formName);
            echo '</div>';
            echo '<div class="text-secondary sf-form-card-sub text-truncate">';
            $subIcon = $isObserved ? 'ti-eye' : ($isCategoryMode ? 'ti-hierarchy-2' : 'ti-folder');
            echo '<i class="ti ' . $subIcon . ' me-1"></i>' . View::e($formCategory);
            echo '</div></div></div>';

            echo '<div class="d-flex align-items-center gap-1 flex-shrink-0">';
            if ($overdue > 0) {
                echo '<span class="badge bg-red text-white rounded-pill px-2" title="' . $overdue . ' chamado(s) com SLA vencida">';
                echo '<i class="ti ti-alert-circle me-1"></i>' . $overdue . '</span>';
            }
            echo '<button type="button" class="badge sf-count-pill rounded-pill border-0 sf-open-modal" data-form-key="' . View::e($formKey) . '" data-form-name="' . View::e($formName) . '" data-form-category="' . View::e($formCategory) . '" title="Clique para ver todos os ' . $total . ' chamados deste card">';
            echo $total;
            echo '</button>';
            echo '</div></div>';

            // Faixa de resumo rápido por status
            echo '<div class="px-3 py-1 sf-card-subbar border-bottom d-flex flex-wrap align-items-center gap-2 small">';
            if ((int) $card['status_new'] > 0) {
                echo '<span class="text-green"><i class="ti ti-circle-filled me-1" style="font-size: 0.5rem;"></i>' . (int) $card['status_new'] . ' novo' . ((int) $card['status_new'] > 1 ? 's' : '') . '</span>';
            }
            if ((int) $card['status_assign'] > 0) {
                echo '<span class="text-blue"><i class="ti ti-user-check me-1"></i>' . (int) $card['status_assign'] . ' em atendimento</span>';
            }
            if ((int) $card['status_pending'] > 0) {
                echo '<span class="text-yellow"><i class="ti ti-clock-pause me-1"></i>' . (int) $card['status_pending'] . ' pendente' . ((int) $card['status_pending'] > 1 ? 's' : '') . '</span>';
            }
            if ($unassigned > 0) {
                echo '<span class="text-orange"><i class="ti ti-user-off me-1"></i>' . $unassigned . ' sem técnico</span>';
            }
            if ($scope === 'solved') {
                echo '<span class="text-secondary"><i class="ti ti-circle-check me-1"></i>' . $total . ' encerrado' . ($total > 1 ? 's' : '') . '</span>';
            }
            echo '</div>';

            // Tabela de Chamados
            echo '<div class="table-responsive sf-card-table-wrap">';
            echo '<table class="table table-vcenter table-hover card-table table-sm mb-0 sf-home-table">';
            echo '<thead><tr>';
            echo '<th style="width: 106px;">ID</th>';
            echo '<th style="width: 23%;">Requerente</th>';
            echo '<th style="width: 22%;">Situação / Técnico</th>';
            echo '<th>Descrição</th>';
            if ($showQuickCol) {
                echo '<th class="text-end" style="width: 42px;" title="Trocar categoria ITIL / mover de card"></th>';
            }
            echo '</tr></thead>';
            echo '<tbody>';

            foreach ($visibleTickets as $ticket) {
                $tid = (int) $ticket['id'];
                $url = View::ticketUrl($tid);
                $prioColor = View::priorityColor((int) $ticket['priority']);
                $prioLabel = View::priorityLabel((int) $ticket['priority']);
                $countsText = '(' . (int) $ticket['followups_count'] . ' - ' . (int) $ticket['tasks_count'] . ')';
                $slaHtml = View::slaBadge($ticket['time_to_resolve'], (int) $ticket['status'], $ignorePendingSla);
                $rowClass = !empty($ticket['is_overdue']) ? 'sf-row-overdue' : '';

                echo '<tr class="' . $rowClass . '">';

                // Coluna ID
                echo '<td class="text-nowrap align-top pt-2">';
                echo '<a href="' . View::e($url) . '" target="_blank" class="sf-id-pill text-reset text-decoration-none" title="Abrir chamado #' . $tid . ' — Prioridade: ' . View::e($prioLabel) . '">';
                echo '<span class="sf-prio-dot" style="background-color: ' . View::e($prioColor) . ';"></span>';
                echo '<span>ID: ' . $tid . '</span>';
                echo '</a>';
                echo '<div class="text-secondary sf-tiny mt-1" title="Aberto em ' . View::e(View::date($ticket['date_creation'])) . '">';
                echo View::e(View::relativeTime($ticket['date_creation']));
                echo '</div>';
                echo '</td>';

                // Coluna Requerente
                echo '<td class="align-top pt-2 small">';
                echo '<div class="d-flex align-items-start gap-1">';
                echo '<i class="ti ti-user text-secondary mt-1 flex-shrink-0"></i>';
                echo '<span class="sf-clamp-2">' . View::e($ticket['requester']) . '</span>';
                echo '</div>';
                echo '</td>';

                // Coluna Status / Técnico
                echo '<td class="align-top pt-2 small">';
                echo '<div class="mb-1">' . View::statusBadge((int) $ticket['status']) . '</div>';
                if (!empty($ticket['is_unassigned'])) {
                    echo '<div class="text-orange sf-tiny fw-medium"><i class="ti ti-user-off me-1"></i>Não atribuído</div>';
                } else {
                    echo '<div class="text-secondary sf-tiny sf-clamp-1" title="Técnico: ' . View::e($ticket['technician']) . '">';
                    echo '<i class="ti ti-headset me-1"></i>' . View::e($ticket['technician']);
                    echo '</div>';
                }
                echo '</td>';

                // Coluna Descrição
                echo '<td class="align-top pt-2">';
                echo '<a href="' . View::e($url) . '" target="_blank" class="sf-ticket-link fw-semibold text-decoration-none d-block" title="Abrir chamado #' . $tid . '">';
                echo View::e($ticket['name']) . ' <span class="text-secondary fw-normal sf-tiny" title="Acompanhamentos - Tarefas">' . $countsText . '</span>';
                echo '</a>';

                if ($isObserved) {
                    echo '<div class="d-flex flex-wrap align-items-center gap-1 mt-1">';
                    if (!empty($ticket['group_label'])) {
                        echo '<span class="badge bg-purple-lt text-purple sf-meta-pill text-truncate" style="max-width: 240px;" title="Grupo responsável: ' . View::e($ticket['group_label']) . '"><i class="ti ti-users-group me-1"></i>' . View::e($ticket['group_label']) . '</span>';
                    }
                    if (!empty($ticket['form_key']) && $ticket['form_key'] !== 'none') {
                        echo '<span class="badge bg-azure-lt text-azure sf-meta-pill text-truncate" style="max-width: 190px;" title="Formulário: ' . View::e($ticket['form_name']) . '"><i class="ti ti-forms me-1"></i>' . View::e($ticket['form_name']) . '</span>';
                    }
                    if ($slaHtml !== '') {
                        echo $slaHtml;
                    }
                    echo '</div>';
                } elseif ($isCategoryMode) {
                    echo '<div class="d-flex flex-wrap align-items-center gap-1 mt-1">';
                    if (!empty($ticket['itil_category']) && $ticket['itil_category'] !== 'Sem categoria') {
                        echo '<span class="badge bg-secondary-lt text-secondary sf-meta-pill text-truncate" style="max-width: 240px;" title="Categoria ITIL: ' . View::e($ticket['itil_category']) . '"><i class="ti ti-tag me-1"></i>' . View::e($ticket['itil_category']) . '</span>';
                    }
                    if (!empty($ticket['form_key']) && $ticket['form_key'] !== 'none') {
                        echo '<span class="badge bg-azure-lt text-azure sf-meta-pill text-truncate" style="max-width: 190px;" title="Formulário original: ' . View::e($ticket['form_name']) . '"><i class="ti ti-forms me-1"></i>' . View::e($ticket['form_name']) . '</span>';
                    }
                    if ($slaHtml !== '') {
                        echo $slaHtml;
                    }
                    echo '</div>';
                } elseif ($slaHtml !== '') {
                    echo '<div class="mt-1">' . $slaHtml . '</div>';
                }
                echo '</td>';

                // Coluna Botão de Troca Rápida de Categoria
                if ($showQuickCol) {
                    echo '<td class="align-top pt-2 text-end">';
                    echo '<button type="button" class="btn btn-xs btn-icon btn-ghost-secondary sf-quick-cat-trigger" title="Trocar categoria ITIL / mover de card" data-ticket-id="' . $tid . '" data-ticket-name="' . View::e($ticket['name']) . '" data-current-cat-id="' . (int) ($ticket['itil_category_id'] ?? 0) . '" data-current-cat-name="' . View::e($ticket['itil_category']) . '" data-form-name="' . View::e($ticket['form_name'] ?? '') . '">';
                    echo '<i class="ti ti-arrows-left-right"></i></button>';
                    echo '</td>';
                }

                echo '</tr>';
            }

            echo '</tbody></table></div>';

            // Rodapé do Card
            echo '<div class="card-footer py-2 px-3 d-flex align-items-center justify-content-between gap-2">';
            echo '<span class="text-secondary small">';
            if ($hasMore) {
                echo 'Exibindo <strong>' . count($visibleTickets) . '</strong> de <strong>' . $total . '</strong> chamados';
            } else {
                $unit = $isObserved
                    ? 'observado' . ($total > 1 ? 's' : '') . ' pelo grupo'
                    : ($isCategoryMode ? 'nesta categoria' : 'neste formulário');
                echo '<strong>' . $total . '</strong> chamado' . ($total > 1 ? 's' : '') . ' ' . $unit;
            }
            echo '</span>';

            $btnLabel = $hasMore ? 'Ver todos (' . $total . ')' : 'Expandir lista';
            $btnClass = $hasMore ? 'btn-primary' : 'btn-outline-primary';
            echo '<button type="button" class="btn btn-xs ' . $btnClass . ' sf-open-modal d-inline-flex align-items-center gap-1" data-form-key="' . View::e($formKey) . '" data-form-name="' . View::e($formName) . '" data-form-category="' . View::e($formCategory) . '">';
            echo '<i class="ti ti-list-search"></i><span>' . $btnLabel . '</span>';
            echo '</button>';
            echo '</div>';

            echo '</div></div>';
        }
    }

    /**
     * Renderiza a visão compacta estilo "Catálogo de Serviços".
     *
     * @param list<array<string, mixed>> $cards
     */
    public static function renderCatalogCards(array $cards, string $scope, string $groupBy = 'form'): void
    {
        if ($cards === []) {
            self::renderEmptyState();
            return;
        }

        $isCategoryMode = ($groupBy === 'category');

        foreach ($cards as $card) {
            $formKey = (string) $card['form_key'];
            $formName = (string) $card['form_name'];
            $formCategory = (string) $card['form_category'];
            $description = (string) ($card['description'] ?? '');
            $total = (int) $card['total'];
            $overdue = (int) $card['overdue'];
            $unassigned = (int) $card['unassigned'];
            $isFallback = !empty($card['is_fallback']) || $formKey === 'none' || $formKey === 'cat:none';
            $isObserved = !empty($card['is_observed']) || $formKey === 'observed';

            $accentClass = View::formAccentClass($isObserved ? 'observed' : ($isFallback ? 'none' : $formKey));
            $iconName = $isObserved
                ? 'ti-eye'
                : ($isFallback
                    ? ($isCategoryMode ? 'ti-tag-off' : 'ti-ticket')
                    : ($isCategoryMode ? 'ti-category-2' : 'ti-forms'));
            $borderClass = $overdue > 0
                ? 'border-danger'
                : ($isObserved ? 'sf-card-observed' : '');

            echo '<div class="col-12 col-sm-6 col-lg-4 col-xl-3">';
            echo '<div class="card sf-card-surface sf-catalog-card shadow-sm h-100 sf-open-modal ' . $borderClass . '" role="button" tabindex="0" data-form-key="' . View::e($formKey) . '" data-form-name="' . View::e($formName) . '" data-form-category="' . View::e($formCategory) . '">';
            echo '<div class="card-body p-3 d-flex flex-column">';

            echo '<div class="d-flex align-items-start gap-3 mb-2">';
            echo '<span class="avatar avatar-lg rounded ' . $accentClass . ' flex-shrink-0"><i class="ti ' . $iconName . ' fs-1"></i></span>';
            echo '<div class="min-w-0 flex-fill">';
            echo '<div class="d-flex align-items-start justify-content-between gap-2">';
            echo '<h3 class="card-title m-0 fs-3 sf-clamp-2" title="' . View::e($formName) . '">' . View::e($formName) . '</h3>';
            echo '<span class="badge sf-count-pill rounded-pill flex-shrink-0">' . $total . '</span>';
            echo '</div>';
            $subIcon = $isObserved ? 'ti-eye' : ($isCategoryMode ? 'ti-hierarchy-2' : 'ti-folder');
            echo '<div class="text-secondary small mt-1 text-truncate"><i class="ti ' . $subIcon . ' me-1"></i>' . View::e($formCategory) . '</div>';
            echo '</div></div>';

            if ($description !== '') {
                echo '<p class="text-secondary small sf-clamp-2 mb-2">' . View::e($description) . '</p>';
            }

            echo '<div class="mt-auto pt-2 border-top d-flex flex-wrap align-items-center justify-content-between gap-1">';
            echo '<div class="d-flex flex-wrap gap-1">';
            if ((int) $card['status_new'] > 0) {
                echo '<span class="badge bg-green-lt text-green">' . (int) $card['status_new'] . ' novos</span>';
            }
            if ((int) $card['status_assign'] > 0) {
                echo '<span class="badge bg-blue-lt text-blue">' . (int) $card['status_assign'] . ' atend.</span>';
            }
            if ((int) $card['status_pending'] > 0) {
                echo '<span class="badge bg-yellow-lt text-yellow">' . (int) $card['status_pending'] . ' pend.</span>';
            }
            if ($unassigned > 0) {
                echo '<span class="badge bg-orange-lt text-orange">' . $unassigned . ' s/ téc.</span>';
            }
            if ($overdue > 0) {
                echo '<span class="badge bg-red text-white">' . $overdue . ' venc.</span>';
            }
            if ($scope === 'solved') {
                echo '<span class="badge bg-secondary-lt text-secondary">' . $total . ' encerrados</span>';
            }
            echo '</div>';
            echo '<span class="text-primary small fw-medium text-nowrap">Abrir <i class="ti ti-chevron-right"></i></span>';
            echo '</div>';

            echo '</div></div></div>';
        }
    }

    private static function renderQuickChangeModal(): void
    {
        echo '<div class="modal modal-blur fade" id="sf-quick-cat-modal" tabindex="-1" role="dialog" aria-hidden="true">';
        echo '<div class="modal-dialog modal-lg modal-dialog-centered" role="document">';
        echo '<div class="modal-content sf-card-surface">';
        echo '<div class="modal-header">';
        echo '<h5 class="modal-title d-flex align-items-center gap-2"><i class="ti ti-arrows-left-right text-primary"></i><span>Trocar Categoria / Mover de Card</span></h5>';
        echo '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        echo '</div>';

        echo '<div class="modal-body">';
        echo '<div class="mb-3 p-2 rounded border sf-quick-cat-summary">';
        echo '<div class="fw-bold" id="sf-qcat-ticket-title">Chamado #</div>';
        echo '<div class="small text-secondary mt-1 d-flex flex-wrap gap-3">';
        echo '<span><i class="ti ti-tag me-1"></i>Categoria atual: <strong id="sf-qcat-current">—</strong></span>';
        echo '<span id="sf-qcat-form-wrap" class="d-none"><i class="ti ti-forms me-1"></i>Formulário original: <strong id="sf-qcat-form">—</strong></span>';
        echo '</div></div>';

        // Atalhos rápidos por Área (ex.: BD, DV, IR, SI, ST, TR)
        echo '<div id="sf-qcat-areas-wrap" class="mb-2 d-none">';
        echo '<div class="small text-secondary mb-1">Atalho por área:</div>';
        echo '<div id="sf-qcat-areas" class="d-flex flex-wrap gap-1"></div>';
        echo '</div>';

        // Busca na árvore de categorias
        echo '<div class="input-icon mb-2">';
        echo '<span class="input-icon-addon"><i class="ti ti-search"></i></span>';
        echo '<input type="search" id="sf-qcat-search" class="form-control form-control-sm" placeholder="Filtrar categoria ITIL pelo nome ou sigla (ex.: IR, ST, DV)...">';
        echo '</div>';

        // Lista selecionável
        echo '<div id="sf-qcat-list" class="list-group sf-qcat-list border rounded" style="max-height: 290px; overflow-y: auto;">';
        echo '<div class="p-4 text-center text-secondary"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Carregando categorias...</div>';
        echo '</div>';

        echo '<div id="sf-qcat-error" class="alert alert-danger mt-2 mb-0 d-none small"></div>';
        echo '</div>';

        echo '<div class="modal-footer justify-content-between">';
        echo '<span class="text-secondary small"><i class="ti ti-history me-1"></i>A alteração é gravada no histórico oficial do chamado.</span>';
        echo '<div class="d-flex gap-2">';
        echo '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>';
        echo '<button type="button" class="btn btn-primary" id="sf-qcat-save" disabled><i class="ti ti-check me-1"></i>Salvar e Mover</button>';
        echo '</div></div>';
        echo '</div></div></div>';
    }

    private static function renderEmptyState(): void
    {
        echo '<div class="col-12">';
        echo '<div class="card sf-card-surface shadow-sm">';
        echo '<div class="card-body text-center py-5">';
        echo '<i class="ti ti-filter-check fs-1 text-secondary d-block mb-2"></i>';
        echo '<h3 class="mb-1">Nenhum chamado encontrado</h3>';
        echo '<p class="text-secondary mb-3">Não há chamados para os grupos e filtros selecionados nesta visão.</p>';
        echo '<button type="button" class="btn btn-outline-primary btn-sm sf-reset-filters-inline"><i class="ti ti-refresh me-1"></i>Limpar filtros</button>';
        echo '</div></div></div>';
    }

    private static function styles(): void
    {
        echo '<style>
        .sf-dashboard {
            transition: background-color 0.25s ease, color 0.25s ease;
        }
        .sf-pulse-dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background-color: #2fb344;
            margin-right: 4px;
            animation: sf-pulse 1.8s infinite;
        }
        @keyframes sf-pulse {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(47, 179, 68, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(47, 179, 68, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(47, 179, 68, 0); }
        }
        .sf-spin-icon {
            animation: sf-spin 1s linear infinite;
        }
        @keyframes sf-spin {
            100% { transform: rotate(360deg); }
        }
        .sf-scope-tabs {
            border-bottom: 1px solid var(--tblr-border-color, #dce1e7);
        }
        .sf-scope-tabs .nav-link {
            border-radius: 6px 6px 0 0;
            padding: 0.55rem 0.9rem;
            color: var(--tblr-secondary, #626976);
            transition: all 0.15s ease;
        }
        .sf-scope-tabs .nav-link.active {
            color: var(--tblr-primary, #206bc4);
            background-color: var(--tblr-bg-surface, #ffffff);
            border-color: var(--tblr-border-color, #dce1e7) var(--tblr-border-color, #dce1e7) transparent;
        }
        .sf-form-card {
            border-radius: 8px;
            overflow: hidden;
            transition: box-shadow 0.2s ease, border-color 0.2s ease;
        }
        .sf-form-card:hover {
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.08) !important;
        }
        .sf-form-card.sf-card-overdue {
            border-top: 3px solid #d63939;
        }
        .sf-card-observed {
            border-top: 3px solid #ae3ec9 !important;
        }
        .sf-form-card-header {
            background-color: rgba(32, 107, 196, 0.03);
        }
        .sf-form-card-title {
            font-size: 0.85rem;
            letter-spacing: 0.02em;
            color: #2c4a6b;
        }
        .sf-form-card-sub {
            font-size: 0.72rem;
        }
        .sf-count-pill {
            background-color: #1f4e79 !important;
            color: #ffffff !important;
            font-size: 0.82rem;
            font-weight: 700;
            min-width: 30px;
            padding: 0.3rem 0.6rem;
            cursor: pointer;
        }
        .sf-count-pill:hover {
            filter: brightness(1.15);
        }
        .sf-card-subbar {
            background-color: rgba(0, 0, 0, 0.015);
            font-size: 0.74rem;
        }
        .sf-home-table thead th {
            font-size: 0.68rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #6c7a91;
            font-weight: 600;
            padding-top: 0.45rem;
            padding-bottom: 0.45rem;
        }
        .sf-home-table tbody td {
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
            font-size: 0.82rem;
        }
        .sf-id-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 2px 7px 2px 3px;
            border: 1px solid #d9e2ec;
            border-radius: 4px;
            background-color: #ffffff;
            font-size: 0.76rem;
            font-weight: 600;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .sf-id-pill:hover {
            border-color: #206bc4;
            background-color: rgba(32, 107, 196, 0.06);
        }
        .sf-prio-dot {
            display: inline-block;
            width: 12px;
            height: 16px;
            border-radius: 2px;
            border: 1px solid rgba(0, 0, 0, 0.08);
            flex-shrink: 0;
        }
        .sf-ticket-link {
            color: #1b5c7a;
            line-height: 1.3;
        }
        .sf-ticket-link:hover {
            color: #0e3a50;
            text-decoration: underline !important;
        }
        .sf-status-badge {
            font-size: 0.7rem;
            padding: 0.2rem 0.45rem;
            font-weight: 600;
        }
        .sf-meta-pill {
            font-size: 0.68rem;
            font-weight: 500;
            padding: 0.18rem 0.45rem;
        }
        .sf-tiny {
            font-size: 0.72rem;
        }
        .sf-row-overdue {
            background-color: rgba(214, 57, 57, 0.045);
        }
        .sf-clamp-1 {
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .sf-clamp-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .sf-catalog-card {
            cursor: pointer;
            border-radius: 10px;
            transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
        }
        .sf-catalog-card:hover {
            transform: translateY(-2px);
            border-color: #206bc4;
            box-shadow: 0 8px 20px rgba(32, 107, 196, 0.12) !important;
        }
        .sf-loading-overlay {
            opacity: 0.55;
            pointer-events: none;
            transition: opacity 0.15s ease;
        }
        .sf-quick-cat-summary {
            background-color: rgba(32, 107, 196, 0.04);
        }
        #sf-quick-cat-modal {
            z-index: 1065;
        }
        .sf-qcat-item {
            cursor: pointer;
            padding: 0.48rem 0.75rem;
            font-size: 0.85rem;
        }
        .sf-qcat-item.active {
            background-color: #206bc4 !important;
            border-color: #206bc4 !important;
            color: #ffffff !important;
        }
        .sf-qcat-item.active .badge {
            background-color: rgba(255, 255, 255, 0.22) !important;
            color: #ffffff !important;
        }

        /* Tema Escuro (consistente com tecmonitor) */
        body.sf-dark-theme,
        body.sf-dark-theme .page-wrapper,
        body.sf-dark-theme .page-body {
            background-color: #0d1117 !important;
            color: #e6edf3 !important;
        }
        body.sf-dark-theme .sf-card-surface {
            background-color: #161b22 !important;
            border-color: #30363d !important;
            color: #e6edf3 !important;
        }
        body.sf-dark-theme .sf-form-card-header,
        body.sf-dark-theme .sf-card-subbar,
        body.sf-dark-theme .card-footer,
        body.sf-dark-theme .sf-quick-cat-summary {
            background-color: #1c2128 !important;
            border-color: #30363d !important;
        }
        body.sf-dark-theme .sf-form-card-title {
            color: #9ecbff !important;
        }
        body.sf-dark-theme .sf-ticket-link {
            color: #79c0ff !important;
        }
        body.sf-dark-theme .sf-id-pill {
            background-color: #0d1117 !important;
            border-color: #30363d !important;
            color: #e6edf3 !important;
        }
        body.sf-dark-theme .sf-scope-tabs {
            border-color: #30363d !important;
        }
        body.sf-dark-theme .sf-scope-tabs .nav-link.active {
            background-color: #161b22 !important;
            border-color: #30363d #30363d transparent !important;
            color: #79c0ff !important;
        }
        body.sf-dark-theme .table {
            color: #e6edf3 !important;
            --tblr-table-bg: #161b22;
            --tblr-table-hover-bg: #21262d;
        }
        body.sf-dark-theme .table th,
        body.sf-dark-theme .table td {
            border-color: #21262d !important;
        }
        body.sf-dark-theme .sf-row-overdue {
            background-color: rgba(214, 57, 57, 0.14) !important;
        }
        body.sf-dark-theme .form-control,
        body.sf-dark-theme .form-select,
        body.sf-dark-theme .list-group-item {
            background-color: #0d1117 !important;
            border-color: #30363d !important;
            color: #e6edf3 !important;
        }
        </style>';
    }

    /**
     * @param list<int> $selectedGroupIds
     * @param array<int, string> $availableGroups
     * @param array<string, mixed> $data
     */
    private static function scripts(
        array $selectedGroupIds,
        array $availableGroups,
        array $data,
        int $refreshInterval,
        bool $allowQuickChange
    ): void {
        $allSelected = count($selectedGroupIds) === count($availableGroups) && count($availableGroups) > 1;
        $initialState = [
            'groupIds'        => $allSelected ? [] : $selectedGroupIds,
            'allGroupIds'     => array_map('intval', array_keys($availableGroups)),
            'scope'           => (string) $data['scope'],
            'groupBy'         => (string) $data['group_by'],
            'groupByExplicit' => false,
            'category'        => (string) $data['category'],
            'search'          => (string) $data['search'],
            'sort'            => (string) $data['sort'],
            'showWithoutForm' => (bool) $data['show_without_form'],
        ];
        $stateJson = json_encode(
            $initialState,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        );
        $csrfJson = json_encode(
            $allowQuickChange ? Session::getNewCSRFToken() : '',
            JSON_HEX_TAG | JSON_HEX_AMP
        );
        ?>
        <script>
        (function() {
            var state = <?= $stateJson ?>;
            var csrfToken = <?= $csrfJson ?>;
            var refreshInterval = <?= (int) $refreshInterval ?>;
            var timerSec = refreshInterval;
            var isPaused = false;
            var intervalHandle = null;
            var searchDebounce = null;
            var activeRequestId = 0;

            var groupSelect = document.getElementById("sf-group-select");
            var groupLabel = document.getElementById("sf-active-group-label");
            var btnGroupForm = document.getElementById("sf-btn-group-form");
            var btnGroupCategory = document.getElementById("sf-btn-group-category");
            var categorySelect = document.getElementById("sf-category-select");
            var searchInput = document.getElementById("sf-search-input");
            var sortSelect = document.getElementById("sf-sort-select");
            var withoutFormToggle = document.getElementById("sf-without-form-toggle");
            var withoutFormLabel = document.getElementById("sf-without-form-label");
            var btnClear = document.getElementById("sf-btn-clear");
            var btnRefresh = document.getElementById("sf-btn-refresh");
            var btnPause = document.getElementById("sf-btn-pause");
            var pauseIcon = document.getElementById("sf-pause-icon");
            var countdownEl = document.getElementById("sf-countdown-val");
            var lastUpdateEl = document.getElementById("sf-last-update");
            var btnTheme = document.getElementById("sf-btn-theme");
            var themeIcon = document.getElementById("sf-theme-icon");
            var btnViewDetailed = document.getElementById("sf-btn-view-detailed");
            var btnViewCatalog = document.getElementById("sf-btn-view-catalog");
            var detailedView = document.getElementById("sf-detailed-view");
            var catalogView = document.getElementById("sf-catalog-view");

            // 1. Restaurar preferências locais (tema e modo de exibição)
            if (localStorage.getItem("smartfilters_theme") === "dark") {
                setTheme(true);
            }
            if (localStorage.getItem("smartfilters_view") === "catalog") {
                setView("catalog");
            }
            updateGroupByButtons();
            updateClearButtonVisibility();

            function buildQueryParams(extra) {
                var params = new URLSearchParams();
                if (state.groupIds && state.groupIds.length > 0) {
                    params.set("group_ids", state.groupIds.join(","));
                }
                params.set("scope", state.scope);
                if (state.groupByExplicit && state.groupBy) {
                    params.set("group_by", state.groupBy);
                } else if (extra && extra._includeGroupBy && state.groupBy) {
                    params.set("group_by", state.groupBy);
                }
                if (state.category) {
                    params.set("category", state.category);
                }
                if (state.search) {
                    params.set("search", state.search);
                }
                params.set("sort", state.sort);
                params.set("show_without_form", state.showWithoutForm ? "1" : "0");
                if (extra) {
                    Object.keys(extra).forEach(function(k) {
                        if (k.charAt(0) !== "_") {
                            params.set(k, extra[k]);
                        }
                    });
                }
                return params;
            }

            function syncBrowserUrl() {
                if (!window.history || !window.history.replaceState) return;
                var params = buildQueryParams({ _includeGroupBy: true });
                var newUrl = window.location.pathname + "?" + params.toString();
                window.history.replaceState(null, "", newUrl);
            }

            function updateGroupByButtons() {
                var isCat = state.groupBy === "category";
                if (btnGroupForm && btnGroupCategory) {
                    btnGroupForm.className = isCat ? "btn btn-outline-secondary" : "btn btn-indigo";
                    btnGroupCategory.className = isCat ? "btn btn-indigo" : "btn btn-outline-secondary";
                }
                if (withoutFormLabel) {
                    withoutFormLabel.textContent = isCat ? 'Incluir "Sem Categoria"' : 'Incluir "Geral"';
                }
            }

            function updateClearButtonVisibility() {
                if (!btnClear) return;
                var hasCustom = Boolean(state.category || state.search);
                btnClear.classList.toggle("d-none", !hasCustom);
            }

            function updateCategoryOptions(categories) {
                if (!categorySelect || !Array.isArray(categories)) return;
                var current = state.category;
                categorySelect.innerHTML = "";

                var optAll = document.createElement("option");
                optAll.value = "";
                optAll.textContent = "Todas as categorias (" + categories.length + ")";
                categorySelect.appendChild(optAll);

                var stillExists = false;
                categories.forEach(function(cat) {
                    var opt = document.createElement("option");
                    opt.value = cat;
                    opt.textContent = cat;
                    if (cat === current) {
                        opt.selected = true;
                        stillExists = true;
                    }
                    categorySelect.appendChild(opt);
                });

                if (current && !stillExists) {
                    var optKeep = document.createElement("option");
                    optKeep.value = current;
                    optKeep.textContent = current;
                    optKeep.selected = true;
                    categorySelect.appendChild(optKeep);
                }
            }

            function fetchData(showLoading) {
                var reqId = ++activeRequestId;
                var url = "../ajax/data.php?" + buildQueryParams().toString();

                if (btnRefresh) {
                    btnRefresh.classList.add("disabled");
                    var icon = btnRefresh.querySelector("i");
                    if (icon) icon.classList.add("sf-spin-icon");
                }
                if (showLoading) {
                    if (detailedView) detailedView.classList.add("sf-loading-overlay");
                    if (catalogView) catalogView.classList.add("sf-loading-overlay");
                }

                fetch(url, { headers: { "X-Requested-With": "XMLHttpRequest" } })
                    .then(function(res) { return res.json(); })
                    .then(function(res) {
                        if (reqId !== activeRequestId) return;
                        if (res.success && res.html) {
                            if (res.group_by) {
                                state.groupBy = res.group_by;
                                updateGroupByButtons();
                            }
                            var tabsWrapper = document.getElementById("sf-tabs-wrapper");
                            var kpiWrapper = document.getElementById("sf-kpi-wrapper");
                            var detailedBody = document.getElementById("sf-detailed-body");
                            var catalogBody = document.getElementById("sf-catalog-body");

                            if (tabsWrapper) tabsWrapper.innerHTML = res.html.tabs;
                            if (kpiWrapper) kpiWrapper.innerHTML = res.html.kpis;
                            if (detailedBody) detailedBody.innerHTML = res.html.detailed;
                            if (catalogBody) catalogBody.innerHTML = res.html.catalog;
                            if (lastUpdateEl && res.timestamp) lastUpdateEl.textContent = res.timestamp;
                            if (res.categories) updateCategoryOptions(res.categories);
                            syncBrowserUrl();
                            updateClearButtonVisibility();
                        }
                    })
                    .catch(function(err) {
                        console.error("[smartfilters] Erro ao atualizar dados:", err);
                    })
                    .finally(function() {
                        if (reqId !== activeRequestId) return;
                        timerSec = refreshInterval;
                        if (countdownEl && !isPaused && refreshInterval > 0) {
                            countdownEl.textContent = timerSec + "s";
                        }
                        if (btnRefresh) {
                            btnRefresh.classList.remove("disabled");
                            var icon = btnRefresh.querySelector("i");
                            if (icon) icon.classList.remove("sf-spin-icon");
                        }
                        if (detailedView) detailedView.classList.remove("sf-loading-overlay");
                        if (catalogView) catalogView.classList.remove("sf-loading-overlay");
                    });
            }

            // 2. Delegação de cliques (abas, modal de lista, troca rápida de categoria)
            var lastOpenedCardModal = null;

            document.addEventListener("click", function(e) {
                var tab = e.target.closest(".sf-scope-tab");
                if (tab) {
                    e.preventDefault();
                    var nextScope = tab.getAttribute("data-scope");
                    if (nextScope && nextScope !== state.scope) {
                        state.scope = nextScope;
                        fetchData(true);
                    }
                    return;
                }

                var resetBtn = e.target.closest(".sf-reset-filters-inline");
                if (resetBtn) {
                    e.preventDefault();
                    clearFilters();
                    return;
                }

                var quickCatTrigger = e.target.closest(".sf-quick-cat-trigger");
                if (quickCatTrigger) {
                    e.preventDefault();
                    e.stopPropagation();
                    openQuickCategoryModal(
                        parseInt(quickCatTrigger.getAttribute("data-ticket-id") || "0", 10),
                        quickCatTrigger.getAttribute("data-ticket-name") || "",
                        parseInt(quickCatTrigger.getAttribute("data-current-cat-id") || "0", 10),
                        quickCatTrigger.getAttribute("data-current-cat-name") || "",
                        quickCatTrigger.getAttribute("data-form-name") || ""
                    );
                    return;
                }

                var modalTrigger = e.target.closest(".sf-open-modal");
                if (modalTrigger) {
                    e.preventDefault();
                    openFormModal(
                        modalTrigger.getAttribute("data-form-key"),
                        modalTrigger.getAttribute("data-form-name"),
                        modalTrigger.getAttribute("data-form-category")
                    );
                }
            });

            document.addEventListener("keydown", function(e) {
                if (e.key === "Enter" && document.activeElement && document.activeElement.classList.contains("sf-catalog-card")) {
                    e.preventDefault();
                    document.activeElement.click();
                }
            });

            // 3. Alternador Formulário vs Categoria
            if (btnGroupForm) {
                btnGroupForm.addEventListener("click", function() {
                    if (state.groupBy !== "form") {
                        state.groupBy = "form";
                        state.groupByExplicit = true;
                        state.category = "";
                        updateGroupByButtons();
                        fetchData(true);
                    }
                });
            }
            if (btnGroupCategory) {
                btnGroupCategory.addEventListener("click", function() {
                    if (state.groupBy !== "category") {
                        state.groupBy = "category";
                        state.groupByExplicit = true;
                        state.category = "";
                        updateGroupByButtons();
                        fetchData(true);
                    }
                });
            }

            // 4. Filtros de Grupo, Categoria, Ordenação, Toggle e Busca
            if (groupSelect) {
                groupSelect.addEventListener("change", function() {
                    var val = groupSelect.value;
                    state.groupIds = val ? [parseInt(val, 10)] : [];
                    state.category = "";
                    state.groupByExplicit = false; // Permite adotar automaticamente o padrão configurado do novo grupo
                    categoriesCacheKey = null;     // Recarrega atalhos de área para o novo grupo
                    if (groupLabel) {
                        var selectedOpt = groupSelect.options[groupSelect.selectedIndex];
                        groupLabel.textContent = selectedOpt ? selectedOpt.textContent : "";
                    }
                    fetchData(true);
                });
            }

            if (categorySelect) {
                categorySelect.addEventListener("change", function() {
                    state.category = categorySelect.value || "";
                    fetchData(true);
                });
            }

            if (sortSelect) {
                sortSelect.addEventListener("change", function() {
                    state.sort = sortSelect.value || "count";
                    fetchData(true);
                });
            }

            if (withoutFormToggle) {
                withoutFormToggle.addEventListener("change", function() {
                    state.showWithoutForm = withoutFormToggle.checked;
                    fetchData(true);
                });
            }

            if (searchInput) {
                searchInput.addEventListener("input", function() {
                    state.search = searchInput.value.trim();
                    updateClearButtonVisibility();
                    if (searchDebounce) clearTimeout(searchDebounce);
                    searchDebounce = setTimeout(function() {
                        fetchData(true);
                    }, 320);
                });
            }

            function clearFilters() {
                state.category = "";
                state.search = "";
                if (categorySelect) categorySelect.value = "";
                if (searchInput) searchInput.value = "";
                fetchData(true);
            }

            if (btnClear) {
                btnClear.addEventListener("click", clearFilters);
            }

            if (btnRefresh) {
                btnRefresh.addEventListener("click", function() {
                    fetchData(true);
                });
            }

            // 5. Modo de visualização: Cards Home vs Catálogo
            function setView(mode) {
                var isCatalog = (mode === "catalog");
                if (detailedView) detailedView.classList.toggle("d-none", isCatalog);
                if (catalogView) catalogView.classList.toggle("d-none", !isCatalog);

                if (btnViewDetailed && btnViewCatalog) {
                    btnViewDetailed.className = isCatalog ? "btn btn-outline-secondary" : "btn btn-primary";
                    btnViewCatalog.className = isCatalog ? "btn btn-primary" : "btn btn-outline-secondary";
                }
                localStorage.setItem("smartfilters_view", isCatalog ? "catalog" : "detailed");
            }

            if (btnViewDetailed) {
                btnViewDetailed.addEventListener("click", function() { setView("detailed"); });
            }
            if (btnViewCatalog) {
                btnViewCatalog.addEventListener("click", function() { setView("catalog"); });
            }

            // 6. Tema Claro / Escuro
            function setTheme(isDark) {
                document.body.classList.toggle("sf-dark-theme", isDark);
                if (themeIcon) {
                    themeIcon.className = isDark ? "ti ti-sun text-warning" : "ti ti-moon";
                }
                localStorage.setItem("smartfilters_theme", isDark ? "dark" : "light");
            }

            if (btnTheme) {
                btnTheme.addEventListener("click", function() {
                    setTheme(!document.body.classList.contains("sf-dark-theme"));
                });
            }

            // 7. Auto-Refresh
            if (btnPause) {
                btnPause.addEventListener("click", function() {
                    isPaused = !isPaused;
                    if (isPaused) {
                        if (pauseIcon) pauseIcon.className = "ti ti-player-play";
                        btnPause.classList.add("btn-warning");
                        btnPause.classList.remove("btn-outline-secondary");
                        if (countdownEl) countdownEl.textContent = "Pausado";
                    } else {
                        if (pauseIcon) pauseIcon.className = "ti ti-player-pause";
                        btnPause.classList.remove("btn-warning");
                        btnPause.classList.add("btn-outline-secondary");
                        timerSec = refreshInterval;
                        if (countdownEl) countdownEl.textContent = timerSec + "s";
                    }
                });
            }

            if (refreshInterval > 0) {
                intervalHandle = setInterval(function() {
                    if (isPaused) return;
                    timerSec--;
                    if (timerSec <= 0) {
                        timerSec = refreshInterval;
                        fetchData(false);
                    }
                    if (countdownEl) {
                        countdownEl.textContent = timerSec + "s";
                    }
                }, 1000);
            }

            // 8. Modal de listagem completa dos chamados de um card
            var modalEl = document.getElementById("sf-tickets-modal");
            var modalTitle = document.getElementById("sf-modal-title");
            var modalBody = document.getElementById("sf-modal-body");
            var bsModal = null;

            function escapeHtml(str) {
                var div = document.createElement("div");
                div.textContent = str || "";
                return div.innerHTML;
            }

            function openFormModal(formKey, formName, formCategory) {
                if (!formKey || !modalEl) return;
                lastOpenedCardModal = { formKey: formKey, formName: formName, formCategory: formCategory };

                var iconCls = formKey === "observed"
                    ? "ti-eye text-purple"
                    : (state.groupBy === "category" ? "ti-category-2 text-primary" : "ti-forms text-primary");
                if (modalTitle) {
                    var catBadge = formCategory
                        ? ' <span class="badge bg-secondary-lt text-secondary fs-5 ms-1">' + escapeHtml(formCategory) + '</span>'
                        : '';
                    modalTitle.innerHTML = '<i class="ti ' + iconCls + '"></i><span>' + escapeHtml(formName || "Card") + '</span>' + catBadge;
                }
                if (modalBody) {
                    modalBody.innerHTML = '<div class="p-5 text-center text-secondary"><div class="spinner-border text-primary me-2" role="status"></div>Carregando chamados...</div>';
                }

                if (!bsModal && typeof bootstrap !== "undefined" && bootstrap.Modal) {
                    bsModal = new bootstrap.Modal(modalEl);
                }
                if (bsModal) {
                    bsModal.show();
                } else if (typeof $ !== "undefined" && $(modalEl).modal) {
                    $(modalEl).modal("show");
                }

                var params = buildQueryParams({ form_key: formKey, group_by: state.groupBy });
                fetch("../ajax/tickets.php?" + params.toString(), { headers: { "X-Requested-With": "XMLHttpRequest" } })
                    .then(function(res) { return res.text(); })
                    .then(function(html) {
                        if (modalBody) {
                            modalBody.innerHTML = html;
                            bindModalSearch();
                        }
                    })
                    .catch(function(err) {
                        console.error("[smartfilters] Erro ao abrir lista do card:", err);
                        if (modalBody) {
                            modalBody.innerHTML = '<div class="alert alert-danger m-3">Não foi possível carregar os chamados deste card.</div>';
                        }
                    });
            }

            function bindModalSearch() {
                var input = document.getElementById("sf-modal-search");
                var table = document.getElementById("sf-modal-table");
                if (!input || !table) return;

                input.addEventListener("input", function() {
                    var term = input.value.trim().toLowerCase();
                    var rows = table.querySelectorAll("tbody tr");
                    rows.forEach(function(row) {
                        var text = (row.textContent || "").toLowerCase();
                        row.style.display = (!term || text.indexOf(term) !== -1) ? "" : "none";
                    });
                });
            }

            // 9. Modal de Troca Rápida de Categoria ITIL / Mover de Card
            var qcatModalEl = document.getElementById("sf-quick-cat-modal");
            var qcatBsModal = null;
            var qcatTitleEl = document.getElementById("sf-qcat-ticket-title");
            var qcatCurrentEl = document.getElementById("sf-qcat-current");
            var qcatFormWrap = document.getElementById("sf-qcat-form-wrap");
            var qcatFormEl = document.getElementById("sf-qcat-form");
            var qcatAreasWrap = document.getElementById("sf-qcat-areas-wrap");
            var qcatAreasEl = document.getElementById("sf-qcat-areas");
            var qcatSearchEl = document.getElementById("sf-qcat-search");
            var qcatListEl = document.getElementById("sf-qcat-list");
            var qcatErrorEl = document.getElementById("sf-qcat-error");
            var qcatSaveBtn = document.getElementById("sf-qcat-save");

            var categoriesCache = null;
            var categoriesCacheKey = null;
            var qcatState = {
                ticketId: 0,
                currentCatId: 0,
                selectedCatId: 0,
                activeAreaPrefix: ""
            };

            function showToast(message, isError) {
                var container = document.getElementById("sf-toast-container");
                if (!container) return;
                var toast = document.createElement("div");
                toast.className = "alert " + (isError ? "alert-danger" : "alert-success") + " shadow d-flex align-items-center gap-2 mb-2 py-2 px-3";
                toast.style.minWidth = "280px";
                toast.innerHTML = '<i class="ti ' + (isError ? 'ti-alert-circle' : 'ti-circle-check') + ' fs-3"></i><span>' + escapeHtml(message) + '</span>';
                container.appendChild(toast);
                setTimeout(function() {
                    toast.style.transition = "opacity 0.3s ease";
                    toast.style.opacity = "0";
                    setTimeout(function() { toast.remove(); }, 320);
                }, 3800);
            }

            function openQuickCategoryModal(ticketId, ticketName, currentCatId, currentCatName, formName) {
                if (!qcatModalEl || !ticketId) return;

                qcatState.ticketId = ticketId;
                qcatState.currentCatId = currentCatId || 0;
                qcatState.selectedCatId = 0;
                qcatState.activeAreaPrefix = "";

                if (qcatTitleEl) qcatTitleEl.textContent = "#" + ticketId + " — " + ticketName;
                if (qcatCurrentEl) qcatCurrentEl.textContent = currentCatName || "Sem categoria";
                if (qcatFormWrap && qcatFormEl) {
                    if (formName && formName !== "Sem Formulário (Geral)") {
                        qcatFormEl.textContent = formName;
                        qcatFormWrap.classList.remove("d-none");
                    } else {
                        qcatFormWrap.classList.add("d-none");
                    }
                }
                if (qcatSearchEl) qcatSearchEl.value = "";
                if (qcatErrorEl) {
                    qcatErrorEl.classList.add("d-none");
                    qcatErrorEl.textContent = "";
                }
                if (qcatSaveBtn) qcatSaveBtn.disabled = true;

                if (!qcatBsModal && typeof bootstrap !== "undefined" && bootstrap.Modal) {
                    qcatBsModal = new bootstrap.Modal(qcatModalEl);
                }
                if (qcatBsModal) {
                    qcatBsModal.show();
                } else if (typeof $ !== "undefined" && $(qcatModalEl).modal) {
                    $(qcatModalEl).modal("show");
                }

                var cacheKey = (state.groupIds || []).join(",");
                if (categoriesCache && categoriesCacheKey === cacheKey) {
                    renderQuickCategoryAreas();
                    renderQuickCategoryList();
                } else {
                    if (qcatListEl) {
                        qcatListEl.innerHTML = '<div class="p-4 text-center text-secondary"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Carregando categorias...</div>';
                    }
                    var url = "../ajax/categories.php" + (cacheKey ? "?group_ids=" + encodeURIComponent(cacheKey) : "");
                    fetch(url, { headers: { "X-Requested-With": "XMLHttpRequest" } })
                        .then(function(res) { return res.json(); })
                        .then(function(res) {
                            if (res.csrf_token) csrfToken = res.csrf_token;
                            if (!res.success) {
                                throw new Error(res.error || "Erro ao carregar categorias");
                            }
                            categoriesCache = {
                                areas: res.areas || [],
                                categories: res.categories || []
                            };
                            categoriesCacheKey = cacheKey;
                            renderQuickCategoryAreas();
                            renderQuickCategoryList();
                        })
                        .catch(function(err) {
                            if (qcatListEl) {
                                qcatListEl.innerHTML = '<div class="p-3 text-danger small">' + escapeHtml(err.message) + '</div>';
                            }
                        });
                }
            }

            function renderQuickCategoryAreas() {
                if (!qcatAreasWrap || !qcatAreasEl || !categoriesCache) return;
                var areas = categoriesCache.areas || [];
                if (areas.length === 0) {
                    qcatAreasWrap.classList.add("d-none");
                    return;
                }
                qcatAreasWrap.classList.remove("d-none");
                qcatAreasEl.innerHTML = "";

                var allBtn = document.createElement("button");
                allBtn.type = "button";
                allBtn.className = "btn btn-xs " + (qcatState.activeAreaPrefix === "" ? "btn-primary" : "btn-outline-secondary");
                allBtn.textContent = "Todas";
                allBtn.addEventListener("click", function() {
                    qcatState.activeAreaPrefix = "";
                    renderQuickCategoryAreas();
                    renderQuickCategoryList();
                });
                qcatAreasEl.appendChild(allBtn);

                areas.forEach(function(area) {
                    var btn = document.createElement("button");
                    btn.type = "button";
                    var isActive = qcatState.activeAreaPrefix === area.prefix;
                    btn.className = "btn btn-xs " + (isActive ? "btn-primary" : "btn-outline-primary");
                    btn.textContent = area.label || area.code;
                    btn.title = area.prefix;
                    btn.addEventListener("click", function() {
                        qcatState.activeAreaPrefix = isActive ? "" : area.prefix;
                        if (!isActive && area.default_cat_id > 0 && area.default_cat_id !== qcatState.currentCatId) {
                            qcatState.selectedCatId = area.default_cat_id;
                            if (qcatSaveBtn) qcatSaveBtn.disabled = false;
                        }
                        renderQuickCategoryAreas();
                        renderQuickCategoryList();
                    });
                    qcatAreasEl.appendChild(btn);
                });
            }

            function renderQuickCategoryList() {
                if (!qcatListEl || !categoriesCache) return;
                var term = (qcatSearchEl ? qcatSearchEl.value.trim().toLowerCase() : "");
                var prefix = qcatState.activeAreaPrefix.toLowerCase();
                var list = categoriesCache.categories || [];

                var filtered = list.filter(function(c) {
                    if (prefix && (c.area_prefix || "").toLowerCase() !== prefix && (c.completename || "").toLowerCase().indexOf(prefix) !== 0) {
                        return false;
                    }
                    if (term) {
                        var hay = ((c.completename || "") + " " + (c.area_label || "") + " " + (c.area_code || "")).toLowerCase();
                        return hay.indexOf(term) !== -1;
                    }
                    return true;
                });

                if (filtered.length === 0) {
                    qcatListEl.innerHTML = '<div class="p-4 text-center text-secondary small">Nenhuma categoria encontrada para o filtro informado.</div>';
                    return;
                }

                var frag = document.createDocumentFragment();
                var maxItems = 180;
                filtered.slice(0, maxItems).forEach(function(cat) {
                    var item = document.createElement("button");
                    item.type = "button";
                    var isSelected = qcatState.selectedCatId === cat.id;
                    var isCurrent = qcatState.currentCatId === cat.id;
                    item.className = "list-group-item list-group-item-action sf-qcat-item d-flex align-items-center justify-content-between gap-2" + (isSelected ? " active" : "");

                    var left = document.createElement("span");
                    left.className = "text-truncate";
                    left.textContent = cat.completename;
                    item.appendChild(left);

                    var right = document.createElement("span");
                    right.className = "d-flex align-items-center gap-1 flex-shrink-0";
                    if (cat.area_code) {
                        var bArea = document.createElement("span");
                        bArea.className = "badge bg-indigo-lt text-indigo";
                        bArea.textContent = cat.area_code;
                        right.appendChild(bArea);
                    }
                    if (isCurrent) {
                        var bCur = document.createElement("span");
                        bCur.className = "badge bg-secondary-lt text-secondary";
                        bCur.textContent = "Atual";
                        right.appendChild(bCur);
                    }
                    item.appendChild(right);

                    item.addEventListener("click", function() {
                        qcatState.selectedCatId = cat.id;
                        if (qcatSaveBtn) {
                            qcatSaveBtn.disabled = (cat.id === qcatState.currentCatId);
                        }
                        renderQuickCategoryList();
                    });
                    frag.appendChild(item);
                });

                qcatListEl.innerHTML = "";
                qcatListEl.appendChild(frag);
            }

            if (qcatSearchEl) {
                qcatSearchEl.addEventListener("input", renderQuickCategoryList);
            }

            if (qcatSaveBtn) {
                qcatSaveBtn.addEventListener("click", function() {
                    if (!qcatState.ticketId || !qcatState.selectedCatId) return;

                    qcatSaveBtn.disabled = true;
                    var originalHtml = qcatSaveBtn.innerHTML;
                    qcatSaveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Salvando...';
                    if (qcatErrorEl) qcatErrorEl.classList.add("d-none");

                    var body = new URLSearchParams();
                    body.set("ticket_id", String(qcatState.ticketId));
                    body.set("itilcategories_id", String(qcatState.selectedCatId));
                    if (csrfToken) {
                        body.set("_glpi_csrf_token", csrfToken);
                    }

                    fetch("../ajax/change_category.php", {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
                            "X-Requested-With": "XMLHttpRequest",
                            "X-Glpi-Csrf-Token": csrfToken || ""
                        },
                        body: body.toString()
                    })
                        .then(function(res) { return res.json(); })
                        .then(function(res) {
                            if (res.csrf_token) csrfToken = res.csrf_token;
                            if (!res.success) {
                                throw new Error(res.error || "Não foi possível atualizar a categoria.");
                            }
                            if (qcatBsModal) {
                                qcatBsModal.hide();
                            } else if (typeof $ !== "undefined" && $(qcatModalEl).modal) {
                                $(qcatModalEl).modal("hide");
                            }
                            showToast(res.message || "Categoria atualizada com sucesso!", false);
                            fetchData(true);

                            // Se o modal "Ver todos" estiver aberto por baixo, recarrega também
                            if (modalEl && modalEl.classList.contains("show") && lastOpenedCardModal) {
                                openFormModal(
                                    lastOpenedCardModal.formKey,
                                    lastOpenedCardModal.formName,
                                    lastOpenedCardModal.formCategory
                                );
                            }
                        })
                        .catch(function(err) {
                            if (qcatErrorEl) {
                                qcatErrorEl.textContent = err.message || "Erro ao salvar categoria.";
                                qcatErrorEl.classList.remove("d-none");
                            }
                            qcatSaveBtn.disabled = false;
                        })
                        .finally(function() {
                            qcatSaveBtn.innerHTML = originalHtml;
                        });
                });
            }
        })();
        </script>
        <?php
    }
}
