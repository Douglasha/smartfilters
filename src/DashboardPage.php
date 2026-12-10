<?php

namespace GlpiPlugin\Smartfilters;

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
            'category'          => isset($params['category']) ? (string) $params['category'] : '',
            'search'            => isset($params['search']) ? (string) $params['search'] : '',
            'sort'              => isset($params['sort']) ? (string) $params['sort'] : 'count',
            'show_without_form' => isset($params['show_without_form'])
                ? ((int) $params['show_without_form'] === 1 ? 1 : 0)
                : $defaultShowWithout,
        ];

        $data = FormTicketRepository::dashboard($selectedGroupIds, $filters);
        $refreshInterval = PluginConfig::getInt('refresh_interval', 60);

        self::styles();

        echo '<div id="sf-app" class="sf-dashboard container-fluid px-3 py-2" data-refresh="' . $refreshInterval . '">';

        self::headerBar($selectedGroupIds, $availableGroups, $isSuperAdmin, $refreshInterval);

        if ($availableGroups === []) {
            echo '<div class="card sf-card-surface shadow-sm mt-3"><div class="card-body text-center py-5">';
            echo '<i class="ti ti-users-minus fs-1 text-secondary d-block mb-2"></i>';
            echo '<h3 class="mb-1">Nenhum grupo vinculado ao seu usuário</h3>';
            echo '<p class="text-secondary mb-0">Para visualizar os chamados separados por formulário, seu usuário precisa pertencer a pelo menos um grupo técnico no GLPI.</p>';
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
        self::renderKpiBar($data['kpis']);
        echo '</div>';

        // Barra de Filtros Avançados
        self::filterToolbar(
            $data['categories'],
            $data['category'],
            $data['search'],
            $data['sort'],
            (bool) $data['show_without_form']
        );

        // Container de Cards Detalhados (Padrão — estilo Página Home)
        echo '<div id="sf-detailed-view">';
        echo '<div id="sf-detailed-body" class="row row-cards g-3">';
        self::renderDetailedCards($data['cards'], $data['scope']);
        echo '</div></div>';

        // Container de Cards Resumo (Estilo Catálogo de Serviços)
        echo '<div id="sf-catalog-view" class="d-none">';
        echo '<div id="sf-catalog-body" class="row row-cards g-3">';
        self::renderCatalogCards($data['cards'], $data['scope']);
        echo '</div></div>';

        // Modal "Ver todos os chamados" de um formulário
        echo '<div class="modal modal-blur fade" id="sf-tickets-modal" tabindex="-1" role="dialog" aria-hidden="true">';
        echo '<div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">';
        echo '<div class="modal-content sf-card-surface">';
        echo '<div class="modal-header d-flex justify-content-between align-items-center">';
        echo '<h5 class="modal-title fs-3 d-flex align-items-center gap-2" id="sf-modal-title">';
        echo '<i class="ti ti-forms text-primary"></i><span>Chamados do Formulário</span></h5>';
        echo '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        echo '</div>';
        echo '<div class="modal-body p-0" id="sf-modal-body">';
        echo '<div class="p-5 text-center text-secondary"><div class="spinner-border text-primary me-2" role="status"></div>Carregando chamados...</div>';
        echo '</div>';
        echo '<div class="modal-footer justify-content-between">';
        echo '<span class="text-secondary small"><i class="ti ti-info-circle me-1"></i>Clique no ID ou título para abrir o chamado em uma nova aba.</span>';
        echo '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>';
        echo '</div></div></div></div>';

        echo '</div>';

        self::scripts($selectedGroupIds, $availableGroups, $data, $refreshInterval);
    }

    /**
     * @param list<int> $selectedGroupIds
     * @param array<int, string> $availableGroups
     */
    private static function headerBar(
        array $selectedGroupIds,
        array $availableGroups,
        bool $isSuperAdmin,
        int $refreshInterval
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
            echo '<select id="sf-group-select" class="form-select form-select-sm" style="max-width: 260px;">';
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

        if ($refreshInterval > 0) {
            echo '<div class="badge bg-secondary-lt py-2 px-2 d-flex align-items-center gap-1" title="Tempo até a próxima atualização automática">';
            echo '<i class="ti ti-refresh"></i>';
            echo '<span class="d-none d-sm-inline">Atualiza em</span> <strong id="sf-countdown-val">' . $refreshInterval . 's</strong>';
            echo '</div>';

            echo '<button type="button" id="sf-btn-pause" class="btn btn-sm btn-icon btn-outline-secondary" title="Pausar / Retomar atualização automática">';
            echo '<i class="ti ti-player-pause" id="sf-pause-icon"></i></button>';
        }

        echo '<button type="button" id="sf-btn-refresh" class="btn btn-sm btn-icon btn-outline-primary" title="Atualizar agora">';
        echo '<i class="ti ti-refresh"></i></button>';

        echo '<div class="btn-group btn-group-sm" role="group" aria-label="Modo de exibição">';
        echo '<button type="button" id="sf-btn-view-detailed" class="btn btn-primary" title="Cards detalhados com tabela de chamados (estilo Home)">';
        echo '<i class="ti ti-layout-columns me-1"></i><span class="d-none d-md-inline">Cards Home</span></button>';
        echo '<button type="button" id="sf-btn-view-catalog" class="btn btn-outline-secondary" title="Grade compacta estilo Catálogo de Serviços">';
        echo '<i class="ti ti-layout-grid me-1"></i><span class="d-none d-md-inline">Catálogo</span></button>';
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
            'open'       => ['label' => 'Todos em aberto',     'icon' => 'ti-inbox',        'badge' => 'bg-blue-lt text-blue'],
            'processing' => ['label' => 'A serem processados', 'icon' => 'ti-checklist',    'badge' => 'bg-azure-lt text-azure'],
            'pending'    => ['label' => 'Pendentes',           'icon' => 'ti-clock-pause',  'badge' => 'bg-yellow-lt text-yellow'],
            'unassigned' => ['label' => 'Sem técnico',         'icon' => 'ti-user-off',     'badge' => 'bg-orange-lt text-orange'],
            'mine'       => ['label' => 'Meus chamados',       'icon' => 'ti-user-check',   'badge' => 'bg-teal-lt text-teal'],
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
    public static function renderKpiBar(array $kpis): void
    {
        $totalForms = (int) ($kpis['total_forms'] ?? 0);
        $totalTickets = (int) ($kpis['total_tickets'] ?? 0);
        $totalNew = (int) ($kpis['total_new'] ?? 0);
        $totalPending = (int) ($kpis['total_pending'] ?? 0);
        $totalUnassigned = (int) ($kpis['total_unassigned'] ?? 0);
        $totalOverdue = (int) ($kpis['total_overdue'] ?? 0);

        echo '<div class="row row-cards g-2">';

        self::kpiCard('Formulários ativos', (string) $totalForms, 'ti-forms', 'bg-indigo-lt text-indigo');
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
        bool $showWithoutForm
    ): void {
        echo '<div class="card sf-card-surface shadow-sm mb-3">';
        echo '<div class="card-body py-2 px-3">';
        echo '<div class="row g-2 align-items-center">';

        // Busca instantânea
        echo '<div class="col-12 col-md-5 col-xl-4">';
        echo '<div class="input-icon">';
        echo '<span class="input-icon-addon"><i class="ti ti-search"></i></span>';
        echo '<input type="search" id="sf-search-input" class="form-control form-control-sm" value="' . View::e($search) . '" placeholder="Pesquisar formulário, #ID, título, requerente ou técnico...">';
        echo '</div></div>';

        // Categoria do catálogo de formulários
        echo '<div class="col-6 col-md-3 col-xl-3">';
        echo '<select id="sf-category-select" class="form-select form-select-sm" title="Filtrar por categoria de formulário">';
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

        // Toggle Sem Formulário + Botão Limpar
        echo '<div class="col-12 col-md-2 col-xl-3 d-flex align-items-center justify-content-md-end gap-3">';
        echo '<label class="form-check form-switch m-0 small d-flex align-items-center gap-2 cursor-pointer">';
        echo '<input class="form-check-input m-0" type="checkbox" id="sf-without-form-toggle"' . ($showWithoutForm ? ' checked' : '') . '>';
        echo '<span class="form-check-label text-nowrap">Incluir "Geral"</span>';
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
    public static function renderDetailedCards(array $cards, string $scope): void
    {
        if ($cards === []) {
            self::renderEmptyState();
            return;
        }

        $cardsPerRow = PluginConfig::getInt('cards_per_row', 2);
        $ticketsPerCard = PluginConfig::getInt('tickets_per_card', 8);
        $ignorePendingSla = PluginConfig::getInt('ignore_pending_sla', 1) === 1;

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
            $isWithoutForm = $formKey === 'none';

            $visibleTickets = array_slice($card['tickets'], 0, $ticketsPerCard);
            $hasMore = $total > count($visibleTickets);
            $cardBorder = $overdue > 0 ? 'sf-card-overdue' : '';
            $accentClass = View::formAccentClass($formKey);
            $iconName = $isWithoutForm ? 'ti-ticket' : 'ti-forms';

            echo '<div class="' . $colClass . '">';
            echo '<div class="card sf-card-surface sf-form-card shadow-sm h-100 ' . $cardBorder . '">';

            // Cabeçalho do Card (estilo Home: título + contador azul escuro à direita)
            echo '<div class="card-header sf-form-card-header py-2 px-3 d-flex align-items-center justify-content-between gap-2">';
            echo '<div class="d-flex align-items-center gap-2 min-w-0">';
            echo '<span class="avatar avatar-sm rounded ' . $accentClass . ' flex-shrink-0"><i class="ti ' . $iconName . '"></i></span>';
            echo '<div class="min-w-0">';
            echo '<div class="sf-form-card-title text-uppercase fw-bold text-truncate" title="' . View::e($formName) . '">';
            echo View::e($formName);
            echo '</div>';
            echo '<div class="text-secondary sf-form-card-sub text-truncate">';
            echo '<i class="ti ti-folder me-1"></i>' . View::e($formCategory);
            echo '</div></div></div>';

            // Contador principal + alerta de SLA
            echo '<div class="d-flex align-items-center gap-1 flex-shrink-0">';
            if ($overdue > 0) {
                echo '<span class="badge bg-red text-white rounded-pill px-2" title="' . $overdue . ' chamado(s) com SLA vencida">';
                echo '<i class="ti ti-alert-circle me-1"></i>' . $overdue . '</span>';
            }
            echo '<button type="button" class="badge sf-count-pill rounded-pill border-0 sf-open-modal" data-form-key="' . View::e($formKey) . '" data-form-name="' . View::e($formName) . '" data-form-category="' . View::e($formCategory) . '" title="Clique para ver todos os ' . $total . ' chamados deste formulário">';
            echo $total;
            echo '</button>';
            echo '</div></div>';

            // Faixa de resumo rápido por status dentro do formulário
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

            // Tabela de Chamados (estilo Home: ID | REQUERENTE | STATUS / TÉCNICO | DESCRIÇÃO)
            echo '<div class="table-responsive sf-card-table-wrap">';
            echo '<table class="table table-vcenter table-hover card-table table-sm mb-0 sf-home-table">';
            echo '<thead><tr>';
            echo '<th style="width: 108px;">ID</th>';
            echo '<th style="width: 24%;">Requerente</th>';
            echo '<th style="width: 22%;">Situação / Técnico</th>';
            echo '<th>Descrição</th>';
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

                // Coluna ID (pílula com cor de prioridade, igual Home)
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

                // Coluna Descrição (título clicável + contagem acomp/tarefas + SLA)
                echo '<td class="align-top pt-2">';
                echo '<a href="' . View::e($url) . '" target="_blank" class="sf-ticket-link fw-semibold text-decoration-none d-block" title="Abrir chamado #' . $tid . '">';
                echo View::e($ticket['name']) . ' <span class="text-secondary fw-normal sf-tiny" title="Acompanhamentos - Tarefas">' . $countsText . '</span>';
                echo '</a>';
                if ($slaHtml !== '') {
                    echo '<div class="mt-1">' . $slaHtml . '</div>';
                }
                echo '</td>';

                echo '</tr>';
            }

            echo '</tbody></table></div>';

            // Rodapé do Card
            echo '<div class="card-footer py-2 px-3 d-flex align-items-center justify-content-between gap-2">';
            echo '<span class="text-secondary small">';
            if ($hasMore) {
                echo 'Exibindo <strong>' . count($visibleTickets) . '</strong> de <strong>' . $total . '</strong> chamados';
            } else {
                echo '<strong>' . $total . '</strong> chamado' . ($total > 1 ? 's' : '') . ' neste formulário';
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
     * Renderiza a visão compacta estilo "Catálogo de Serviços" (print 2).
     *
     * @param list<array<string, mixed>> $cards
     */
    public static function renderCatalogCards(array $cards, string $scope): void
    {
        if ($cards === []) {
            self::renderEmptyState();
            return;
        }

        foreach ($cards as $card) {
            $formKey = (string) $card['form_key'];
            $formName = (string) $card['form_name'];
            $formCategory = (string) $card['form_category'];
            $description = (string) ($card['description'] ?? '');
            $total = (int) $card['total'];
            $overdue = (int) $card['overdue'];
            $unassigned = (int) $card['unassigned'];
            $isWithoutForm = $formKey === 'none';

            $accentClass = View::formAccentClass($formKey);
            $iconName = $isWithoutForm ? 'ti-ticket' : 'ti-forms';
            $borderClass = $overdue > 0 ? 'border-danger' : '';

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
            echo '<div class="text-secondary small mt-1 text-truncate"><i class="ti ti-folder me-1"></i>' . View::e($formCategory) . '</div>';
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
        body.sf-dark-theme .card-footer {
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
        body.sf-dark-theme .form-select {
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
        int $refreshInterval
    ): void {
        $allSelected = count($selectedGroupIds) === count($availableGroups) && count($availableGroups) > 1;
        $initialState = [
            'groupIds'        => $allSelected ? [] : $selectedGroupIds,
            'allGroupIds'     => array_map('intval', array_keys($availableGroups)),
            'scope'           => (string) $data['scope'],
            'category'        => (string) $data['category'],
            'search'          => (string) $data['search'],
            'sort'            => (string) $data['sort'],
            'showWithoutForm' => (bool) $data['show_without_form'],
        ];
        $stateJson = json_encode(
            $initialState,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        );
        ?>
        <script>
        (function() {
            var state = <?= $stateJson ?>;
            var refreshInterval = <?= (int) $refreshInterval ?>;
            var timerSec = refreshInterval;
            var isPaused = false;
            var intervalHandle = null;
            var searchDebounce = null;
            var activeRequestId = 0;

            var groupSelect = document.getElementById("sf-group-select");
            var groupLabel = document.getElementById("sf-active-group-label");
            var categorySelect = document.getElementById("sf-category-select");
            var searchInput = document.getElementById("sf-search-input");
            var sortSelect = document.getElementById("sf-sort-select");
            var withoutFormToggle = document.getElementById("sf-without-form-toggle");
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
            updateClearButtonVisibility();

            function buildQueryParams(extra) {
                var params = new URLSearchParams();
                if (state.groupIds && state.groupIds.length > 0) {
                    params.set("group_ids", state.groupIds.join(","));
                }
                params.set("scope", state.scope);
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
                        params.set(k, extra[k]);
                    });
                }
                return params;
            }

            function syncBrowserUrl() {
                if (!window.history || !window.history.replaceState) return;
                var params = buildQueryParams();
                var newUrl = window.location.pathname + "?" + params.toString();
                window.history.replaceState(null, "", newUrl);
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

            // 2. Troca de abas de escopo (delegação de evento)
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

            // Suporte a tecla Enter em cards do modo Catálogo
            document.addEventListener("keydown", function(e) {
                if (e.key === "Enter" && document.activeElement && document.activeElement.classList.contains("sf-catalog-card")) {
                    e.preventDefault();
                    document.activeElement.click();
                }
            });

            // 3. Filtros de Grupo, Categoria, Ordenação, Toggle Geral e Busca
            if (groupSelect) {
                groupSelect.addEventListener("change", function() {
                    var val = groupSelect.value;
                    state.groupIds = val ? [parseInt(val, 10)] : [];
                    state.category = "";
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

            // 4. Modo de visualização: Cards Home vs Catálogo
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

            // 5. Tema Claro / Escuro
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

            // 6. Auto-Refresh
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

            // 7. Modal de listagem completa dos chamados de um formulário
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

                if (modalTitle) {
                    var catBadge = formCategory
                        ? ' <span class="badge bg-secondary-lt text-secondary fs-5 ms-1">' + escapeHtml(formCategory) + '</span>'
                        : '';
                    modalTitle.innerHTML = '<i class="ti ti-forms text-primary"></i><span>' + escapeHtml(formName || "Formulário") + '</span>' + catBadge;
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

                var params = buildQueryParams({ form_key: formKey });
                fetch("../ajax/tickets.php?" + params.toString(), { headers: { "X-Requested-With": "XMLHttpRequest" } })
                    .then(function(res) { return res.text(); })
                    .then(function(html) {
                        if (modalBody) {
                            modalBody.innerHTML = html;
                            bindModalSearch();
                        }
                    })
                    .catch(function(err) {
                        console.error("[smartfilters] Erro ao abrir lista do formulário:", err);
                        if (modalBody) {
                            modalBody.innerHTML = '<div class="alert alert-danger m-3">Não foi possível carregar os chamados deste formulário.</div>';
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
        })();
        </script>
        <?php
    }
}
