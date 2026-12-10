<?php

namespace GlpiPlugin\Smartfilters;

use RuntimeException;

final class FormTicketRepository
{
    /**
     * Retorna os grupos acessíveis ao usuário atual.
     * Super-Admin vê todos os grupos que possuem chamados na entidade ativa;
     * demais colaboradores veem apenas os grupos aos quais pertencem.
     *
     * @return array{groups: array<int, string>}
     */
    public static function filterOptions(): array
    {
        $groups = [];

        if (Rights::isSuperAdmin()) {
            $entities = self::entitySql('t');
            $groupSql = "SELECT DISTINCT g.id, COALESCE(NULLIF(g.completename, ''), g.name) AS label
                FROM glpi_groups g
                INNER JOIN glpi_groups_tickets gt ON gt.groups_id = g.id AND gt.type = 2
                INNER JOIN glpi_tickets t ON t.id = gt.tickets_id AND t.is_deleted = 0
                WHERE {$entities}
                ORDER BY label ASC";
        } else {
            $userGroupIds = Rights::currentUserGroupIds();
            if ($userGroupIds === []) {
                return ['groups' => []];
            }
            $list = implode(',', $userGroupIds);
            $groupSql = "SELECT DISTINCT g.id, COALESCE(NULLIF(g.completename, ''), g.name) AS label
                FROM glpi_groups g
                WHERE g.id IN ({$list})
                ORDER BY label ASC";
        }

        foreach (self::fetch($groupSql) as $row) {
            $groups[(int) $row['id']] = (string) $row['label'];
        }

        return ['groups' => $groups];
    }

    /**
     * Sanitiza os grupos selecionados respeitando sempre a restrição do usuário logado.
     *
     * @param list<int> $requestedGroupIds
     * @param array<int, string> $availableGroups
     * @return list<int>
     */
    public static function resolveAllowedGroupIds(array $requestedGroupIds, array $availableGroups): array
    {
        $allowedIds = array_map('intval', array_keys($availableGroups));
        if ($allowedIds === []) {
            return [];
        }

        $requested = array_values(array_unique(array_filter(
            array_map('intval', $requestedGroupIds),
            static fn(int $id): bool => $id > 0
        )));

        if ($requested === []) {
            return $allowedIds;
        }

        $filtered = array_values(array_intersect($requested, $allowedIds));
        return $filtered !== [] ? $filtered : $allowedIds;
    }

    /**
     * Lista todos os formulários cadastrados no GLPI (nativos GLPI 11 e/ou Formcreator)
     * para uso na tela de configurações.
     *
     * @return array<string, string> mapa form_key => "Categoria > Nome do Formulário"
     */
    public static function allForms(): array
    {
        global $DB;

        $forms = [];

        if ($DB->tableExists('glpi_forms_forms')) {
            $hasCat = $DB->tableExists('glpi_forms_categories')
                && $DB->fieldExists('glpi_forms_forms', 'forms_categories_id');
            $hasDeleted = $DB->fieldExists('glpi_forms_forms', 'is_deleted');

            $catSelect = $hasCat
                ? "COALESCE(NULLIF(fc.completename, ''), fc.name, '') AS category_name"
                : "'' AS category_name";
            $catJoin = $hasCat
                ? 'LEFT JOIN glpi_forms_categories fc ON fc.id = f.forms_categories_id'
                : '';
            $deletedWhere = $hasDeleted ? 'WHERE f.is_deleted = 0' : '';

            $sql = "SELECT f.id, f.name, {$catSelect}
                FROM glpi_forms_forms f
                {$catJoin}
                {$deletedWhere}
                ORDER BY category_name ASC, f.name ASC";

            foreach (self::fetch($sql) as $row) {
                $id = (int) $row['id'];
                $cat = trim((string) $row['category_name']);
                $label = trim((string) $row['name']);
                if ($label === '') {
                    $label = 'Formulário #' . $id;
                }
                $forms['native:' . $id] = $cat !== '' ? "{$cat} > {$label}" : $label;
            }
        }

        if ($DB->tableExists('glpi_plugin_formcreator_forms')) {
            $hasCat = $DB->tableExists('glpi_plugin_formcreator_categories')
                && $DB->fieldExists('glpi_plugin_formcreator_forms', 'plugin_formcreator_categories_id');
            $hasDeleted = $DB->fieldExists('glpi_plugin_formcreator_forms', 'is_deleted');

            $catSelect = $hasCat
                ? "COALESCE(NULLIF(fc.completename, ''), fc.name, '') AS category_name"
                : "'' AS category_name";
            $catJoin = $hasCat
                ? 'LEFT JOIN glpi_plugin_formcreator_categories fc ON fc.id = f.plugin_formcreator_categories_id'
                : '';
            $deletedWhere = $hasDeleted ? 'WHERE f.is_deleted = 0' : '';

            $sql = "SELECT f.id, f.name, {$catSelect}
                FROM glpi_plugin_formcreator_forms f
                {$catJoin}
                {$deletedWhere}
                ORDER BY category_name ASC, f.name ASC";

            foreach (self::fetch($sql) as $row) {
                $id = (int) $row['id'];
                $cat = trim((string) $row['category_name']);
                $label = trim((string) $row['name']);
                if ($label === '') {
                    $label = 'Formcreator #' . $id;
                }
                $forms['fc:' . $id] = ($cat !== '' ? "{$cat} > {$label}" : $label) . ' [Formcreator]';
            }
        }

        return $forms;
    }

    /**
     * Retorna os dados consolidados do painel: contadores por aba/escopo,
     * categorias disponíveis, lista de cards agrupados por formulário e resumo KPI.
     *
     * @param list<int> $groupIds
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public static function dashboard(array $groupIds, array $filters = []): array
    {
        $groupIds = array_values(array_unique(array_filter(
            array_map('intval', $groupIds),
            static fn(int $id): bool => $id > 0
        )));

        $scope = self::sanitizeScope((string) ($filters['scope'] ?? PluginConfig::getString('default_scope', 'open')));
        $categoryFilter = trim((string) ($filters['category'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));
        $sort = self::sanitizeSort((string) ($filters['sort'] ?? 'count'));
        $showWithoutForm = isset($filters['show_without_form'])
            ? ((int) $filters['show_without_form'] === 1)
            : (PluginConfig::getInt('show_without_form', 1) === 1);

        if ($groupIds === []) {
            return self::emptyDashboard($scope, $categoryFilter, $search, $sort, $showWithoutForm);
        }

        $counts = self::scopeCounts($groupIds);
        $tickets = self::fetchTicketsForScope($groupIds, $scope);

        if ($tickets === []) {
            return [
                'scope'             => $scope,
                'category'          => $categoryFilter,
                'search'            => $search,
                'sort'              => $sort,
                'show_without_form' => $showWithoutForm,
                'scope_counts'      => $counts,
                'categories'        => [],
                'kpis'              => self::emptyKpis(),
                'cards'             => [],
            ];
        }

        $ticketIds = array_map(static fn(array $t): int => (int) $t['id'], $tickets);
        $formMap = self::resolveFormsForTickets($ticketIds);
        $requestersMap = self::fetchTicketUsersMap($ticketIds, 1);
        $techniciansMap = self::fetchTicketUsersMap($ticketIds, 2);
        $groupsMap = self::fetchTicketGroupsMap($ticketIds, 2);
        $followupsMap = self::fetchFollowupCounts($ticketIds);
        $tasksMap = self::fetchTaskCounts($ticketIds);

        $excludedFormKeys = PluginConfig::getExcludedFormKeys();
        $ignorePendingSla = PluginConfig::getInt('ignore_pending_sla', 1) === 1;
        $now = time();

        $categoriesSet = [];
        $cardsByKey = [];
        $searchLower = mb_strtolower($search, 'UTF-8');

        $totalTickets = 0;
        $totalOverdue = 0;
        $totalUnassigned = 0;
        $totalPending = 0;
        $totalNew = 0;

        foreach ($tickets as $row) {
            $ticketId = (int) $row['id'];
            $formInfo = $formMap[$ticketId] ?? [
                'key'         => 'none',
                'id'          => 0,
                'source'      => 'none',
                'name'        => 'Sem Formulário (Geral)',
                'category'    => 'Chamados sem formulário',
                'description' => 'Chamados abertos diretamente no GLPI, e-mail ou telefone sem vínculo a formulário.',
            ];

            $formKey = (string) $formInfo['key'];

            if ($formKey === 'none' && !$showWithoutForm) {
                continue;
            }
            if ($excludedFormKeys !== [] && in_array($formKey, $excludedFormKeys, true)) {
                continue;
            }

            $formCat = (string) $formInfo['category'];
            if ($formCat !== '') {
                $categoriesSet[$formCat] = $formCat;
            }

            if ($categoryFilter !== '' && $formCat !== $categoryFilter) {
                continue;
            }

            $requesters = $requestersMap[$ticketId] ?? [];
            $technicians = $techniciansMap[$ticketId] ?? [];
            $ticketGroups = $groupsMap[$ticketId] ?? [];

            $requesterLabel = $requesters !== [] ? implode(', ', $requesters) : 'Sem requerente';
            $techLabel = $technicians !== [] ? implode(', ', $technicians) : 'Não atribuído';
            $groupLabel = $ticketGroups !== [] ? implode(', ', $ticketGroups) : '';

            if ($searchLower !== '') {
                $haystack = mb_strtolower(
                    '#' . $ticketId . ' '
                    . (string) $row['name'] . ' '
                    . (string) $formInfo['name'] . ' '
                    . $formCat . ' '
                    . $requesterLabel . ' '
                    . $techLabel . ' '
                    . (string) $row['category_name'],
                    'UTF-8'
                );
                if (!str_contains($haystack, $searchLower)) {
                    continue;
                }
            }

            $status = (int) $row['status'];
            $isOverdue = false;
            $isWarning = false;
            $ttrTs = !empty($row['time_to_resolve']) ? strtotime((string) $row['time_to_resolve']) : false;
            if (
                $ttrTs !== false
                && !in_array($status, [5, 6], true)
                && !($status === 4 && $ignorePendingSla)
            ) {
                $diff = $ttrTs - $now;
                if ($diff < 0) {
                    $isOverdue = true;
                } elseif ($diff <= 7200) {
                    $isWarning = true;
                }
            }

            $isUnassigned = ($technicians === []);

            $ticketData = [
                'id'              => $ticketId,
                'name'            => (string) $row['name'],
                'status'          => $status,
                'priority'        => (int) $row['priority'],
                'date_creation'   => (string) $row['date_creation'],
                'date_mod'        => (string) ($row['date_mod'] ?? ''),
                'time_to_resolve' => $row['time_to_resolve'] !== null ? (string) $row['time_to_resolve'] : null,
                'itil_category'   => (string) $row['category_name'],
                'requester'       => $requesterLabel,
                'technician'      => $techLabel,
                'is_unassigned'   => $isUnassigned,
                'group_label'     => $groupLabel,
                'followups_count' => $followupsMap[$ticketId] ?? 0,
                'tasks_count'     => $tasksMap[$ticketId] ?? 0,
                'is_overdue'      => $isOverdue,
                'is_warning'      => $isWarning,
                'form_key'        => $formKey,
                'form_name'       => (string) $formInfo['name'],
                'form_category'   => $formCat,
            ];

            if (!isset($cardsByKey[$formKey])) {
                $cardsByKey[$formKey] = [
                    'form_key'        => $formKey,
                    'form_id'         => (int) $formInfo['id'],
                    'source'          => (string) $formInfo['source'],
                    'form_name'       => (string) $formInfo['name'],
                    'form_category'   => $formCat,
                    'description'     => (string) ($formInfo['description'] ?? ''),
                    'total'           => 0,
                    'status_new'      => 0,
                    'status_assign'   => 0,
                    'status_pending'  => 0,
                    'unassigned'      => 0,
                    'overdue'         => 0,
                    'warning'         => 0,
                    'oldest_creation' => (string) $row['date_creation'],
                    'tickets'         => [],
                ];
            }

            $cardsByKey[$formKey]['total']++;
            if ($status === 1) {
                $cardsByKey[$formKey]['status_new']++;
                $totalNew++;
            } elseif ($status === 2 || $status === 3) {
                $cardsByKey[$formKey]['status_assign']++;
            } elseif ($status === 4) {
                $cardsByKey[$formKey]['status_pending']++;
                $totalPending++;
            }
            if ($isUnassigned) {
                $cardsByKey[$formKey]['unassigned']++;
                $totalUnassigned++;
            }
            if ($isOverdue) {
                $cardsByKey[$formKey]['overdue']++;
                $totalOverdue++;
            } elseif ($isWarning) {
                $cardsByKey[$formKey]['warning']++;
            }

            if ((string) $row['date_creation'] < $cardsByKey[$formKey]['oldest_creation']) {
                $cardsByKey[$formKey]['oldest_creation'] = (string) $row['date_creation'];
            }

            $cardsByKey[$formKey]['tickets'][] = $ticketData;
            $totalTickets++;
        }

        // Ordenar chamados dentro de cada card (SLA vencida primeiro, depois mais recente/prioritário)
        foreach ($cardsByKey as &$card) {
            usort($card['tickets'], static function (array $a, array $b): int {
                $cmpOver = ($b['is_overdue'] ? 1 : 0) <=> ($a['is_overdue'] ? 1 : 0);
                if ($cmpOver !== 0) {
                    return $cmpOver;
                }
                $cmpMod = strcmp((string) $b['date_creation'], (string) $a['date_creation']);
                if ($cmpMod !== 0) {
                    return $cmpMod;
                }
                return $b['id'] <=> $a['id'];
            });
        }
        unset($card);

        // Ordenação dos cards de formulário
        $cards = array_values($cardsByKey);
        usort($cards, static function (array $a, array $b) use ($sort): int {
            // Card "Sem Formulário" fica por último na ordenação padrão
            if ($sort !== 'alpha') {
                $aNone = $a['form_key'] === 'none' ? 1 : 0;
                $bNone = $b['form_key'] === 'none' ? 1 : 0;
                if ($aNone !== $bNone) {
                    return $aNone <=> $bNone;
                }
            }

            if ($sort === 'alpha') {
                return strcasecmp($a['form_name'], $b['form_name']);
            }
            if ($sort === 'urgent') {
                $cmpOver = $b['overdue'] <=> $a['overdue'];
                if ($cmpOver !== 0) {
                    return $cmpOver;
                }
                $cmpWarn = $b['warning'] <=> $a['warning'];
                if ($cmpWarn !== 0) {
                    return $cmpWarn;
                }
                $cmpCount = $b['total'] <=> $a['total'];
                if ($cmpCount !== 0) {
                    return $cmpCount;
                }
                return strcasecmp($a['form_name'], $b['form_name']);
            }

            // Default: 'count' (maior volume primeiro)
            $cmpTotal = $b['total'] <=> $a['total'];
            if ($cmpTotal !== 0) {
                return $cmpTotal;
            }
            return strcasecmp($a['form_name'], $b['form_name']);
        });

        asort($categoriesSet, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'scope'             => $scope,
            'category'          => $categoryFilter,
            'search'            => $search,
            'sort'              => $sort,
            'show_without_form' => $showWithoutForm,
            'scope_counts'      => $counts,
            'categories'        => array_values($categoriesSet),
            'kpis'              => [
                'total_tickets'    => $totalTickets,
                'total_forms'      => count($cards),
                'total_new'        => $totalNew,
                'total_pending'    => $totalPending,
                'total_unassigned' => $totalUnassigned,
                'total_overdue'    => $totalOverdue,
            ],
            'cards'             => $cards,
        ];
    }

    /**
     * Retorna todos os chamados de um formulário específico (para o modal "Ver todos").
     *
     * @param list<int> $groupIds
     * @return array{card: ?array<string, mixed>, tickets: list<array<string, mixed>>}
     */
    public static function formTickets(
        array $groupIds,
        string $formKey,
        string $scope = 'open',
        string $search = ''
    ): array {
        $data = self::dashboard($groupIds, [
            'scope'             => $scope,
            'search'            => $search,
            'show_without_form' => $formKey === 'none' ? 1 : PluginConfig::getInt('show_without_form', 1),
        ]);

        foreach ($data['cards'] as $card) {
            if ($card['form_key'] === $formKey) {
                return [
                    'card'    => $card,
                    'tickets' => $card['tickets'],
                ];
            }
        }

        return [
            'card'    => null,
            'tickets' => [],
        ];
    }

    /**
     * Calcula os contadores rápidos das abas (estilo página Home).
     *
     * @param list<int> $groupIds
     * @return array<string, int>
     */
    private static function scopeCounts(array $groupIds): array
    {
        $groupList = implode(',', $groupIds);
        $entities = self::entitySql('t');
        $currentUserId = Rights::currentUserId();
        $solvedDays = PluginConfig::getInt('solved_days', 30);
        $solvedSince = date('Y-m-d 00:00:00', strtotime("-{$solvedDays} days"));

        $openSql = "SELECT
                COUNT(*) AS total_open,
                SUM(CASE WHEN t.status IN (1, 2, 3) THEN 1 ELSE 0 END) AS total_processing,
                SUM(CASE WHEN t.status = 4 THEN 1 ELSE 0 END) AS total_pending,
                SUM(CASE WHEN NOT EXISTS (
                    SELECT 1 FROM glpi_tickets_users tu
                    WHERE tu.tickets_id = t.id AND tu.type = 2
                ) THEN 1 ELSE 0 END) AS total_unassigned,
                SUM(CASE WHEN EXISTS (
                    SELECT 1 FROM glpi_tickets_users tu
                    WHERE tu.tickets_id = t.id AND tu.type = 2 AND tu.users_id = {$currentUserId}
                ) THEN 1 ELSE 0 END) AS total_mine
            FROM glpi_tickets t
            WHERE t.is_deleted = 0
              AND t.status NOT IN (5, 6)
              AND {$entities}
              AND EXISTS (
                  SELECT 1 FROM glpi_groups_tickets gt
                  WHERE gt.tickets_id = t.id AND gt.type = 2 AND gt.groups_id IN ({$groupList})
              )";

        $openRow = self::fetch($openSql)[0] ?? [];

        $solvedSql = "SELECT COUNT(*) AS total_solved
            FROM glpi_tickets t
            WHERE t.is_deleted = 0
              AND t.status IN (5, 6)
              AND COALESCE(t.solvedate, t.closedate, t.date_mod) >= '{$solvedSince}'
              AND {$entities}
              AND EXISTS (
                  SELECT 1 FROM glpi_groups_tickets gt
                  WHERE gt.tickets_id = t.id AND gt.type = 2 AND gt.groups_id IN ({$groupList})
              )";

        $solvedRow = self::fetch($solvedSql)[0] ?? [];

        return [
            'open'       => (int) ($openRow['total_open'] ?? 0),
            'processing' => (int) ($openRow['total_processing'] ?? 0),
            'pending'    => (int) ($openRow['total_pending'] ?? 0),
            'unassigned' => (int) ($openRow['total_unassigned'] ?? 0),
            'mine'       => (int) ($openRow['total_mine'] ?? 0),
            'solved'     => (int) ($solvedRow['total_solved'] ?? 0),
        ];
    }

    /**
     * Busca os chamados do(s) grupo(s) conforme o escopo selecionado.
     *
     * @param list<int> $groupIds
     * @return list<array<string, mixed>>
     */
    private static function fetchTicketsForScope(array $groupIds, string $scope): array
    {
        $groupList = implode(',', $groupIds);
        $entities = self::entitySql('t');
        $currentUserId = Rights::currentUserId();

        $where = [
            't.is_deleted = 0',
            $entities,
            "EXISTS (
                SELECT 1 FROM glpi_groups_tickets gt
                WHERE gt.tickets_id = t.id AND gt.type = 2 AND gt.groups_id IN ({$groupList})
            )",
        ];

        if ($scope === 'processing') {
            $where[] = 't.status IN (1, 2, 3)';
        } elseif ($scope === 'pending') {
            $where[] = 't.status = 4';
        } elseif ($scope === 'unassigned') {
            $where[] = 't.status NOT IN (5, 6)';
            $where[] = 'NOT EXISTS (
                SELECT 1 FROM glpi_tickets_users tu
                WHERE tu.tickets_id = t.id AND tu.type = 2
            )';
        } elseif ($scope === 'mine') {
            $where[] = 't.status NOT IN (5, 6)';
            $where[] = "EXISTS (
                SELECT 1 FROM glpi_tickets_users tu
                WHERE tu.tickets_id = t.id AND tu.type = 2 AND tu.users_id = {$currentUserId}
            )";
        } elseif ($scope === 'solved') {
            $solvedDays = PluginConfig::getInt('solved_days', 30);
            $solvedSince = date('Y-m-d 00:00:00', strtotime("-{$solvedDays} days"));
            $where[] = 't.status IN (5, 6)';
            $where[] = "COALESCE(t.solvedate, t.closedate, t.date_mod) >= '{$solvedSince}'";
        } else {
            // 'open'
            $where[] = 't.status NOT IN (5, 6)';
        }

        $sql = "SELECT
                t.id,
                t.name,
                t.status,
                t.priority,
                t.date_creation,
                t.date_mod,
                t.time_to_resolve,
                COALESCE(NULLIF(c.completename, ''), c.name, 'Sem categoria') AS category_name
            FROM glpi_tickets t
            LEFT JOIN glpi_itilcategories c ON c.id = t.itilcategories_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY t.date_creation DESC
            LIMIT 2500";

        return self::fetch($sql);
    }

    /**
     * Mapeia cada ticket_id para o formulário de origem (GLPI 11 nativo ou Formcreator).
     * Suporta todas as tabelas de associação oficiais do GLPI 11 e fallback Formcreator.
     *
     * @param list<int> $ticketIds
     * @return array<int, array{key: string, id: int, source: string, name: string, category: string, description: string}>
     */
    private static function resolveFormsForTickets(array $ticketIds): array
    {
        global $DB;

        if ($ticketIds === []) {
            return [];
        }

        $idList = implode(',', $ticketIds);
        $map = [];

        // 1. GLPI 11 — Formulários Nativos (glpi_forms_forms)
        if ($DB->tableExists('glpi_forms_forms')) {
            $hasCat = $DB->tableExists('glpi_forms_categories')
                && $DB->fieldExists('glpi_forms_forms', 'forms_categories_id');
            $hasDesc = $DB->fieldExists('glpi_forms_forms', 'description');

            $catSelect = $hasCat
                ? "COALESCE(NULLIF(fc.completename, ''), fc.name, 'Geral') AS form_category"
                : "'Geral' AS form_category";
            $catJoin = $hasCat
                ? 'LEFT JOIN glpi_forms_categories fc ON fc.id = f.forms_categories_id'
                : '';
            $descSelect = $hasDesc ? "COALESCE(f.description, '') AS form_description" : "'' AS form_description";

            // 1a. Vínculo principal GLPI 11: glpi_forms_destinations_answerssets_formdestinationitems
            if (
                $DB->tableExists('glpi_forms_answerssets')
                && $DB->tableExists('glpi_forms_destinations_answerssets_formdestinationitems')
            ) {
                $sql = "SELECT
                        d.items_id AS ticket_id,
                        f.id AS form_id,
                        f.name AS form_name,
                        {$catSelect},
                        {$descSelect}
                    FROM glpi_forms_destinations_answerssets_formdestinationitems d
                    INNER JOIN glpi_forms_answerssets a ON a.id = d.forms_answerssets_id
                    INNER JOIN glpi_forms_forms f ON f.id = a.forms_forms_id
                    {$catJoin}
                    WHERE d.itemtype = 'Ticket'
                      AND d.items_id IN ({$idList})";

                foreach (self::fetch($sql) as $row) {
                    $tid = (int) $row['ticket_id'];
                    if (!isset($map[$tid])) {
                        $map[$tid] = self::buildFormEntry($row, 'native');
                    }
                }
            }

            // 1b. Vínculo via glpi_items_tickets (itemtype = 'Glpi\\Form\\AnswersSet')
            $remaining = array_values(array_diff($ticketIds, array_keys($map)));
            if (
                $remaining !== []
                && $DB->tableExists('glpi_forms_answerssets')
                && $DB->tableExists('glpi_items_tickets')
            ) {
                $remList = implode(',', $remaining);
                $answersSetType = $DB->escape('Glpi\\Form\\AnswersSet');
                $sql = "SELECT
                        it.tickets_id AS ticket_id,
                        f.id AS form_id,
                        f.name AS form_name,
                        {$catSelect},
                        {$descSelect}
                    FROM glpi_items_tickets it
                    INNER JOIN glpi_forms_answerssets a ON a.id = it.items_id
                    INNER JOIN glpi_forms_forms f ON f.id = a.forms_forms_id
                    {$catJoin}
                    WHERE it.itemtype = '{$answersSetType}'
                      AND it.tickets_id IN ({$remList})";

                foreach (self::fetch($sql) as $row) {
                    $tid = (int) $row['ticket_id'];
                    if (!isset($map[$tid])) {
                        $map[$tid] = self::buildFormEntry($row, 'native');
                    }
                }
            }

            // 1c. Vínculo direto via glpi_items_tickets (itemtype = 'Glpi\\Form\\Form')
            $remaining = array_values(array_diff($ticketIds, array_keys($map)));
            if ($remaining !== [] && $DB->tableExists('glpi_items_tickets')) {
                $remList = implode(',', $remaining);
                $formItemType = $DB->escape('Glpi\\Form\\Form');
                $sql = "SELECT
                        it.tickets_id AS ticket_id,
                        f.id AS form_id,
                        f.name AS form_name,
                        {$catSelect},
                        {$descSelect}
                    FROM glpi_items_tickets it
                    INNER JOIN glpi_forms_forms f ON f.id = it.items_id
                    {$catJoin}
                    WHERE it.itemtype = '{$formItemType}'
                      AND it.tickets_id IN ({$remList})";

                foreach (self::fetch($sql) as $row) {
                    $tid = (int) $row['ticket_id'];
                    if (!isset($map[$tid])) {
                        $map[$tid] = self::buildFormEntry($row, 'native');
                    }
                }
            }
        }

        // 2. Fallback para GLPI 10 / Plugin Formcreator (se presente)
        $remaining = array_values(array_diff($ticketIds, array_keys($map)));
        if (
            $remaining !== []
            && $DB->tableExists('glpi_plugin_formcreator_forms')
            && $DB->tableExists('glpi_plugin_formcreator_formanswers')
            && $DB->tableExists('glpi_items_tickets')
        ) {
            $hasCat = $DB->tableExists('glpi_plugin_formcreator_categories')
                && $DB->fieldExists('glpi_plugin_formcreator_forms', 'plugin_formcreator_categories_id');
            $hasDesc = $DB->fieldExists('glpi_plugin_formcreator_forms', 'description');

            $catSelect = $hasCat
                ? "COALESCE(NULLIF(fc.completename, ''), fc.name, 'Geral') AS form_category"
                : "'Geral' AS form_category";
            $catJoin = $hasCat
                ? 'LEFT JOIN glpi_plugin_formcreator_categories fc ON fc.id = f.plugin_formcreator_categories_id'
                : '';
            $descSelect = $hasDesc ? "COALESCE(f.description, '') AS form_description" : "'' AS form_description";

            $remList = implode(',', $remaining);
            $sql = "SELECT
                    it.tickets_id AS ticket_id,
                    f.id AS form_id,
                    f.name AS form_name,
                    {$catSelect},
                    {$descSelect}
                FROM glpi_items_tickets it
                INNER JOIN glpi_plugin_formcreator_formanswers fa ON fa.id = it.items_id
                INNER JOIN glpi_plugin_formcreator_forms f ON f.id = fa.plugin_formcreator_forms_id
                {$catJoin}
                WHERE it.itemtype = 'PluginFormcreatorFormAnswer'
                  AND it.tickets_id IN ({$remList})";

            foreach (self::fetch($sql) as $row) {
                $tid = (int) $row['ticket_id'];
                if (!isset($map[$tid])) {
                    $map[$tid] = self::buildFormEntry($row, 'fc');
                }
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{key: string, id: int, source: string, name: string, category: string, description: string}
     */
    private static function buildFormEntry(array $row, string $source): array
    {
        $fid = (int) $row['form_id'];
        $name = trim((string) ($row['form_name'] ?? ''));
        if ($name === '') {
            $name = 'Formulário #' . $fid;
        }
        $cat = trim((string) ($row['form_category'] ?? ''));
        if ($cat === '') {
            $cat = 'Geral';
        }
        $desc = trim(strip_tags((string) ($row['form_description'] ?? '')));

        return [
            'key'         => $source . ':' . $fid,
            'id'          => $fid,
            'source'      => $source,
            'name'        => $name,
            'category'    => $cat,
            'description' => $desc,
        ];
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, list<string>>
     */
    private static function fetchTicketUsersMap(array $ticketIds, int $type): array
    {
        if ($ticketIds === []) {
            return [];
        }
        $idList = implode(',', $ticketIds);
        $sql = "SELECT
                tu.tickets_id,
                COALESCE(
                    NULLIF(TRIM(CONCAT_WS(' ', NULLIF(u.firstname, ''), NULLIF(u.realname, ''))), ''),
                    NULLIF(u.name, ''),
                    NULLIF(tu.alternative_email, ''),
                    'Usuário'
                ) AS fullname
            FROM glpi_tickets_users tu
            LEFT JOIN glpi_users u ON u.id = tu.users_id
            WHERE tu.tickets_id IN ({$idList})
              AND tu.type = {$type}
            ORDER BY tu.id ASC";

        $map = [];
        foreach (self::fetch($sql) as $row) {
            $tid = (int) $row['tickets_id'];
            $name = trim((string) $row['fullname']);
            if ($name !== '' && (!isset($map[$tid]) || !in_array($name, $map[$tid], true))) {
                $map[$tid][] = $name;
            }
        }
        return $map;
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, list<string>>
     */
    private static function fetchTicketGroupsMap(array $ticketIds, int $type): array
    {
        if ($ticketIds === []) {
            return [];
        }
        $idList = implode(',', $ticketIds);
        $sql = "SELECT
                gt.tickets_id,
                COALESCE(NULLIF(g.name, ''), g.completename, '') AS group_name
            FROM glpi_groups_tickets gt
            INNER JOIN glpi_groups g ON g.id = gt.groups_id
            WHERE gt.tickets_id IN ({$idList})
              AND gt.type = {$type}
            ORDER BY g.name ASC";

        $map = [];
        foreach (self::fetch($sql) as $row) {
            $tid = (int) $row['tickets_id'];
            $name = trim((string) $row['group_name']);
            if ($name !== '' && (!isset($map[$tid]) || !in_array($name, $map[$tid], true))) {
                $map[$tid][] = $name;
            }
        }
        return $map;
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, int>
     */
    private static function fetchFollowupCounts(array $ticketIds): array
    {
        global $DB;

        if ($ticketIds === [] || !$DB->tableExists('glpi_itilfollowups')) {
            return [];
        }
        $idList = implode(',', $ticketIds);
        $sql = "SELECT items_id AS ticket_id, COUNT(*) AS cnt
            FROM glpi_itilfollowups
            WHERE itemtype = 'Ticket'
              AND items_id IN ({$idList})
            GROUP BY items_id";

        $map = [];
        foreach (self::fetch($sql) as $row) {
            $map[(int) $row['ticket_id']] = (int) $row['cnt'];
        }
        return $map;
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, int>
     */
    private static function fetchTaskCounts(array $ticketIds): array
    {
        global $DB;

        if ($ticketIds === [] || !$DB->tableExists('glpi_tickettasks')) {
            return [];
        }
        $idList = implode(',', $ticketIds);
        $sql = "SELECT tickets_id AS ticket_id, COUNT(*) AS cnt
            FROM glpi_tickettasks
            WHERE tickets_id IN ({$idList})
            GROUP BY tickets_id";

        $map = [];
        foreach (self::fetch($sql) as $row) {
            $map[(int) $row['ticket_id']] = (int) $row['cnt'];
        }
        return $map;
    }

    private static function sanitizeScope(string $scope): string
    {
        return in_array($scope, PluginConfig::VALID_SCOPES, true) ? $scope : 'open';
    }

    private static function sanitizeSort(string $sort): string
    {
        return in_array($sort, ['count', 'urgent', 'alpha'], true) ? $sort : 'count';
    }

    /** @return array<string, int> */
    private static function emptyKpis(): array
    {
        return [
            'total_tickets'    => 0,
            'total_forms'      => 0,
            'total_new'        => 0,
            'total_pending'    => 0,
            'total_unassigned' => 0,
            'total_overdue'    => 0,
        ];
    }

    /** @return array<string, mixed> */
    private static function emptyDashboard(
        string $scope,
        string $category,
        string $search,
        string $sort,
        bool $showWithoutForm
    ): array {
        return [
            'scope'             => $scope,
            'category'          => $category,
            'search'            => $search,
            'sort'              => $sort,
            'show_without_form' => $showWithoutForm,
            'scope_counts'      => [
                'open'       => 0,
                'processing' => 0,
                'pending'    => 0,
                'unassigned' => 0,
                'mine'       => 0,
                'solved'     => 0,
            ],
            'categories'        => [],
            'kpis'              => self::emptyKpis(),
            'cards'             => [],
        ];
    }

    private static function entitySql(string $alias): string
    {
        $ids = $_SESSION['glpiactiveentities'] ?? [];
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn(int $id): bool => $id >= 0
        )));
        if ($ids === []) {
            return '1 = 1';
        }
        return "{$alias}.entities_id IN (" . implode(',', $ids) . ")";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function fetch(string $sql): array
    {
        global $DB;
        $result = $DB->doQuery($sql);
        if ($result === false) {
            $dbError = method_exists($DB, 'error') ? (string) $DB->error() : '';
            error_log('[smartfilters SQL error] ' . $dbError . ' | SQL: ' . $sql);
            throw new RuntimeException('Erro na consulta do banco: ' . ($dbError !== '' ? $dbError : 'Falha desconhecida'));
        }
        $rows = [];
        while ($row = $DB->fetchAssoc($result)) {
            $rows[] = $row;
        }
        return $rows;
    }
}
