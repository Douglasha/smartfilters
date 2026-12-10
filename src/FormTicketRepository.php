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
            $groupTypes = PluginConfig::getInt('show_observed_card', 1) === 1 ? '2, 3' : '2';
            $groupSql = "SELECT DISTINCT g.id, COALESCE(NULLIF(g.completename, ''), g.name) AS label
                FROM glpi_groups g
                INNER JOIN glpi_groups_tickets gt ON gt.groups_id = g.id AND gt.type IN ({$groupTypes})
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
     * Lista todos os grupos técnicos do GLPI para uso na tela de configurações.
     *
     * @return array<int, string>
     */
    public static function allTechnicalGroups(): array
    {
        global $DB;

        $where = [];
        if ($DB->fieldExists('glpi_groups', 'is_assign')) {
            $where[] = 'g.is_assign = 1';
        }
        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "SELECT g.id, COALESCE(NULLIF(g.completename, ''), g.name) AS label
            FROM glpi_groups g
            {$whereSql}
            ORDER BY label ASC";

        $groups = [];
        foreach (self::fetch($sql) as $row) {
            $groups[(int) $row['id']] = (string) $row['label'];
        }
        return $groups;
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
     * Verifica se um chamado pertence a pelo menos um dos grupos permitidos ao usuário.
     *
     * @param list<int> $allowedGroupIds
     */
    public static function ticketBelongsToGroups(int $ticketId, array $allowedGroupIds): bool
    {
        if ($ticketId <= 0 || $allowedGroupIds === []) {
            return false;
        }
        $groupList = implode(',', array_map('intval', $allowedGroupIds));
        $sql = "SELECT 1 AS ok
            FROM glpi_groups_tickets gt
            WHERE gt.tickets_id = {$ticketId}
              AND gt.type = 2
              AND gt.groups_id IN ({$groupList})
            LIMIT 1";
        return self::fetch($sql) !== [];
    }

    /**
     * Lista categorias ITIL disponíveis para o modal de troca rápida,
     * já anotadas com a área/card correspondente ao nível configurado.
     *
     * @param list<int> $groupIds
     * @return array{areas: list<array{code: string, label: string, prefix: string, default_cat_id: int}>, categories: list<array{id: int, name: string, completename: string, area_code: string, area_label: string, in_group: bool}>}
     */
    public static function itilCategoriesForQuickChange(array $groupIds = []): array
    {
        global $DB;

        $level = PluginConfig::getInt('category_level', 2);
        $aliases = PluginConfig::getCategoryAliases();

        // Identifica quais raízes/categorias já são usadas pelos grupos selecionados
        // para priorizar as áreas do setor no topo do modal
        $groupUsedPrefixes = [];
        $groupIds = array_values(array_unique(array_filter(
            array_map('intval', $groupIds),
            static fn(int $id): bool => $id > 0
        )));
        if ($groupIds !== []) {
            $gList = implode(',', $groupIds);
            $entities = self::entitySql('t');
            $usedSql = "SELECT DISTINCT COALESCE(NULLIF(c.completename, ''), c.name) AS completename
                FROM glpi_tickets t
                INNER JOIN glpi_itilcategories c ON c.id = t.itilcategories_id
                WHERE t.is_deleted = 0
                  AND {$entities}
                  AND EXISTS (
                      SELECT 1 FROM glpi_groups_tickets gt
                      WHERE gt.tickets_id = t.id AND gt.type = 2 AND gt.groups_id IN ({$gList})
                  )
                LIMIT 500";
            foreach (self::fetch($usedSql) as $uRow) {
                $parts = self::splitCategoryPath((string) $uRow['completename']);
                if ($parts !== []) {
                    $groupUsedPrefixes[mb_strtolower($parts[0], 'UTF-8')] = true;
                }
            }
        }

        $where = [];
        $entityIds = self::activeEntityIds();
        if ($entityIds !== []) {
            $eList = implode(',', $entityIds);
            if ($DB->fieldExists('glpi_itilcategories', 'is_recursive')) {
                $where[] = "(c.entities_id IN ({$eList}) OR (c.is_recursive = 1 AND c.entities_id = 0))";
            } else {
                $where[] = "c.entities_id IN ({$eList})";
            }
        }
        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "SELECT c.id, c.name, COALESCE(NULLIF(c.completename, ''), c.name) AS completename
            FROM glpi_itilcategories c
            {$whereSql}
            ORDER BY completename ASC";

        $categories = [];
        $areasByKey = [];

        foreach (self::fetch($sql) as $row) {
            $id = (int) $row['id'];
            $name = html_entity_decode(trim((string) $row['name']), ENT_QUOTES, 'UTF-8');
            $completename = html_entity_decode(trim((string) $row['completename']), ENT_QUOTES, 'UTF-8');
            if ($completename === '') {
                continue;
            }

            $parts = self::splitCategoryPath($completename);
            $rootKey = $parts !== [] ? mb_strtolower($parts[0], 'UTF-8') : '';
            $inGroup = $groupUsedPrefixes === [] || isset($groupUsedPrefixes[$rootKey]);

            $resolved = self::resolveCategoryCard($id, $completename, $level, $aliases);
            $areaCode = (string) $resolved['code'];
            $areaLabel = (string) $resolved['name'];
            $areaPrefix = (string) $resolved['path_prefix'];

            $categories[] = [
                'id'           => $id,
                'name'         => $name,
                'completename' => $completename,
                'area_code'    => $areaCode,
                'area_label'   => $areaLabel,
                'area_prefix'  => $areaPrefix,
                'in_group'     => $inGroup,
            ];

            // Monta atalhos rápidos de área apenas para categorias do mesmo tronco do grupo
            if ($inGroup && $areaCode !== '' && count($parts) >= $level) {
                $areaKey = mb_strtolower($areaPrefix, 'UTF-8');
                if (!isset($areasByKey[$areaKey])) {
                    $areasByKey[$areaKey] = [
                        'code'           => $areaCode,
                        'label'          => $areaLabel,
                        'prefix'         => $areaPrefix,
                        'default_cat_id' => count($parts) === $level ? $id : 0,
                    ];
                } elseif (count($parts) === $level && $areasByKey[$areaKey]['default_cat_id'] === 0) {
                    $areasByKey[$areaKey]['default_cat_id'] = $id;
                }
            }
        }

        // Prioriza categorias do tronco do grupo no topo da lista
        usort($categories, static function (array $a, array $b): int {
            $cmpGroup = ($b['in_group'] ? 1 : 0) <=> ($a['in_group'] ? 1 : 0);
            if ($cmpGroup !== 0) {
                return $cmpGroup;
            }
            return strcasecmp($a['completename'], $b['completename']);
        });

        $areas = array_values($areasByKey);
        usort($areas, static fn(array $a, array $b): int => strcasecmp($a['code'], $b['code']));

        return [
            'areas'      => $areas,
            'categories' => $categories,
        ];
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
     * categorias disponíveis, lista de cards agrupados por Formulário ou Categoria ITIL e resumo KPI.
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
        $requestedGroupBy = trim((string) ($filters['group_by'] ?? ''));
        $groupBy = in_array($requestedGroupBy, PluginConfig::VALID_GROUP_BY, true)
            ? $requestedGroupBy
            : PluginConfig::defaultGroupByForGroups($groupIds);

        $categoryFilter = trim((string) ($filters['category'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));
        $sort = self::sanitizeSort((string) ($filters['sort'] ?? 'count'));
        $showWithoutForm = isset($filters['show_without_form'])
            ? ((int) $filters['show_without_form'] === 1)
            : (PluginConfig::getInt('show_without_form', 1) === 1);

        if ($groupIds === []) {
            return self::emptyDashboard($scope, $groupBy, $categoryFilter, $search, $sort, $showWithoutForm);
        }

        $showObservedCard = PluginConfig::getInt('show_observed_card', 1) === 1;
        $counts = self::scopeCounts($groupIds, $showObservedCard);
        $tickets = self::fetchTicketsForScope($groupIds, $scope);
        $observedTickets = $showObservedCard
            ? self::fetchObservedTicketsForScope($groupIds, $scope)
            : [];

        if ($tickets === [] && $observedTickets === []) {
            return [
                'scope'             => $scope,
                'group_by'          => $groupBy,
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

        $allTicketIds = array_values(array_unique(array_merge(
            array_map(static fn(array $t): int => (int) $t['id'], $tickets),
            array_map(static fn(array $t): int => (int) $t['id'], $observedTickets)
        )));
        $formMap = self::resolveFormsForTickets($allTicketIds);
        $requestersMap = self::fetchTicketUsersMap($allTicketIds, 1);
        $techniciansMap = self::fetchTicketUsersMap($allTicketIds, 2);
        $groupsMap = self::fetchTicketGroupsMap($allTicketIds, 2);
        $followupsMap = self::fetchFollowupCounts($allTicketIds);
        $tasksMap = self::fetchTaskCounts($allTicketIds);

        $excludedFormKeys = PluginConfig::getExcludedFormKeys();
        $ignorePendingSla = PluginConfig::getInt('ignore_pending_sla', 1) === 1;
        $categoryLevel = PluginConfig::getInt('category_level', 2);
        $categoryAliases = PluginConfig::getCategoryAliases();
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
            $itilCatId = (int) ($row['itilcategories_id'] ?? 0);
            $itilCatName = html_entity_decode(trim((string) ($row['category_name'] ?? '')), ENT_QUOTES, 'UTF-8');
            if ($itilCatName === '') {
                $itilCatName = 'Sem categoria';
            }

            $formInfo = $formMap[$ticketId] ?? [
                'key'         => 'none',
                'id'          => 0,
                'source'      => 'none',
                'name'        => 'Sem Formulário (Geral)',
                'category'    => 'Chamados sem formulário',
                'description' => 'Chamados abertos diretamente no GLPI, e-mail ou telefone sem vínculo a formulário.',
            ];

            if ($groupBy === 'category') {
                $cardInfo = self::resolveCategoryCard($itilCatId, $itilCatName, $categoryLevel, $categoryAliases);
                $cardKey = (string) $cardInfo['key'];
                $isFallbackCard = ($cardKey === 'cat:none');

                if ($isFallbackCard && !$showWithoutForm) {
                    continue;
                }
            } else {
                $cardKey = (string) $formInfo['key'];
                $isFallbackCard = ($cardKey === 'none');

                if ($isFallbackCard && !$showWithoutForm) {
                    continue;
                }
                if ($excludedFormKeys !== [] && in_array($cardKey, $excludedFormKeys, true)) {
                    continue;
                }
                $cardInfo = [
                    'key'         => $cardKey,
                    'id'          => (int) $formInfo['id'],
                    'source'      => (string) $formInfo['source'],
                    'name'        => (string) $formInfo['name'],
                    'category'    => (string) $formInfo['category'],
                    'description' => (string) ($formInfo['description'] ?? ''),
                    'code'        => '',
                    'path_prefix' => '',
                ];
            }

            $cardCategory = (string) $cardInfo['category'];
            if ($cardCategory !== '') {
                $categoriesSet[$cardCategory] = $cardCategory;
            }

            if ($categoryFilter !== '' && $cardCategory !== $categoryFilter) {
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
                    . (string) $cardInfo['name'] . ' '
                    . $cardCategory . ' '
                    . (string) $formInfo['name'] . ' '
                    . $requesterLabel . ' '
                    . $techLabel . ' '
                    . $itilCatName,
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
                'id'               => $ticketId,
                'name'             => (string) $row['name'],
                'status'           => $status,
                'priority'         => (int) $row['priority'],
                'date_creation'    => (string) $row['date_creation'],
                'date_mod'         => (string) ($row['date_mod'] ?? ''),
                'time_to_resolve'  => $row['time_to_resolve'] !== null ? (string) $row['time_to_resolve'] : null,
                'itil_category_id' => $itilCatId,
                'itil_category'    => $itilCatName,
                'requester'        => $requesterLabel,
                'technician'       => $techLabel,
                'is_unassigned'    => $isUnassigned,
                'group_label'      => $groupLabel,
                'followups_count'  => $followupsMap[$ticketId] ?? 0,
                'tasks_count'      => $tasksMap[$ticketId] ?? 0,
                'is_overdue'       => $isOverdue,
                'is_warning'       => $isWarning,
                'form_key'         => (string) $formInfo['key'],
                'form_name'        => (string) $formInfo['name'],
                'form_category'    => (string) $formInfo['category'],
                'card_key'         => $cardKey,
            ];

            if (!isset($cardsByKey[$cardKey])) {
                $cardsByKey[$cardKey] = [
                    'form_key'        => $cardKey,
                    'form_id'         => (int) $cardInfo['id'],
                    'source'          => (string) $cardInfo['source'],
                    'form_name'       => (string) $cardInfo['name'],
                    'form_category'   => $cardCategory,
                    'description'     => (string) ($cardInfo['description'] ?? ''),
                    'code'            => (string) ($cardInfo['code'] ?? ''),
                    'is_fallback'     => $isFallbackCard,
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

            $cardsByKey[$cardKey]['total']++;
            if ($status === 1) {
                $cardsByKey[$cardKey]['status_new']++;
                $totalNew++;
            } elseif ($status === 2 || $status === 3) {
                $cardsByKey[$cardKey]['status_assign']++;
            } elseif ($status === 4) {
                $cardsByKey[$cardKey]['status_pending']++;
                $totalPending++;
            }
            if ($isUnassigned) {
                $cardsByKey[$cardKey]['unassigned']++;
                $totalUnassigned++;
            }
            if ($isOverdue) {
                $cardsByKey[$cardKey]['overdue']++;
                $totalOverdue++;
            } elseif ($isWarning) {
                $cardsByKey[$cardKey]['warning']++;
            }

            if ((string) $row['date_creation'] < $cardsByKey[$cardKey]['oldest_creation']) {
                $cardsByKey[$cardKey]['oldest_creation'] = (string) $row['date_creation'];
            }

            $cardsByKey[$cardKey]['tickets'][] = $ticketData;
            $totalTickets++;
        }

        // Card dedicado "Chamados Observados" (chamados de outros setores onde o grupo está como Observador)
        if ($observedTickets !== []) {
            $obsCategory = 'Observados pelo grupo';
            $categoriesSet[$obsCategory] = $obsCategory;

            if ($categoryFilter === '' || $categoryFilter === $obsCategory) {
                $obsCard = [
                    'form_key'        => 'observed',
                    'form_id'         => 0,
                    'source'          => 'observed',
                    'form_name'       => 'Chamados Observados',
                    'form_category'   => $obsCategory,
                    'description'     => 'Chamados atribuídos a outros grupos em que o seu setor acompanha como observador.',
                    'code'            => 'OBS',
                    'is_fallback'     => false,
                    'is_observed'     => true,
                    'total'           => 0,
                    'status_new'      => 0,
                    'status_assign'   => 0,
                    'status_pending'  => 0,
                    'unassigned'      => 0,
                    'overdue'         => 0,
                    'warning'         => 0,
                    'oldest_creation' => '',
                    'tickets'         => [],
                ];

                foreach ($observedTickets as $row) {
                    $ticketId = (int) $row['id'];
                    $itilCatId = (int) ($row['itilcategories_id'] ?? 0);
                    $itilCatName = html_entity_decode(trim((string) ($row['category_name'] ?? '')), ENT_QUOTES, 'UTF-8');
                    if ($itilCatName === '') {
                        $itilCatName = 'Sem categoria';
                    }

                    $formInfo = $formMap[$ticketId] ?? [
                        'key'         => 'none',
                        'id'          => 0,
                        'source'      => 'none',
                        'name'        => 'Sem Formulário (Geral)',
                        'category'    => 'Chamados sem formulário',
                        'description' => '',
                    ];

                    $requesters = $requestersMap[$ticketId] ?? [];
                    $technicians = $techniciansMap[$ticketId] ?? [];
                    $ticketGroups = $groupsMap[$ticketId] ?? [];

                    $requesterLabel = $requesters !== [] ? implode(', ', $requesters) : 'Sem requerente';
                    $techLabel = $technicians !== [] ? implode(', ', $technicians) : 'Não atribuído';
                    $groupLabel = $ticketGroups !== [] ? implode(', ', $ticketGroups) : 'Sem grupo atribuído';

                    if ($searchLower !== '') {
                        $haystack = mb_strtolower(
                            '#' . $ticketId . ' '
                            . (string) $row['name'] . ' '
                            . 'chamados observados '
                            . $obsCategory . ' '
                            . (string) $formInfo['name'] . ' '
                            . $requesterLabel . ' '
                            . $techLabel . ' '
                            . $groupLabel . ' '
                            . $itilCatName,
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

                    $obsCard['total']++;
                    if ($status === 1) {
                        $obsCard['status_new']++;
                        $totalNew++;
                    } elseif ($status === 2 || $status === 3) {
                        $obsCard['status_assign']++;
                    } elseif ($status === 4) {
                        $obsCard['status_pending']++;
                        $totalPending++;
                    }
                    if ($isUnassigned) {
                        $obsCard['unassigned']++;
                        $totalUnassigned++;
                    }
                    if ($isOverdue) {
                        $obsCard['overdue']++;
                        $totalOverdue++;
                    } elseif ($isWarning) {
                        $obsCard['warning']++;
                    }
                    if ($obsCard['oldest_creation'] === '' || (string) $row['date_creation'] < $obsCard['oldest_creation']) {
                        $obsCard['oldest_creation'] = (string) $row['date_creation'];
                    }

                    $obsCard['tickets'][] = [
                        'id'               => $ticketId,
                        'name'             => (string) $row['name'],
                        'status'           => $status,
                        'priority'         => (int) $row['priority'],
                        'date_creation'    => (string) $row['date_creation'],
                        'date_mod'         => (string) ($row['date_mod'] ?? ''),
                        'time_to_resolve'  => $row['time_to_resolve'] !== null ? (string) $row['time_to_resolve'] : null,
                        'itil_category_id' => $itilCatId,
                        'itil_category'    => $itilCatName,
                        'requester'        => $requesterLabel,
                        'technician'       => $techLabel,
                        'is_unassigned'    => $isUnassigned,
                        'group_label'      => $groupLabel,
                        'followups_count'  => $followupsMap[$ticketId] ?? 0,
                        'tasks_count'      => $tasksMap[$ticketId] ?? 0,
                        'is_overdue'       => $isOverdue,
                        'is_warning'       => $isWarning,
                        'form_key'         => (string) $formInfo['key'],
                        'form_name'        => (string) $formInfo['name'],
                        'form_category'    => (string) $formInfo['category'],
                        'card_key'         => 'observed',
                        'is_observed'      => true,
                    ];
                    $totalTickets++;
                }

                if ($obsCard['total'] > 0) {
                    $cardsByKey['observed'] = $obsCard;
                }
            }
        }

        // Ordenar chamados dentro de cada card (SLA vencida primeiro, depois mais recente)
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

        // Ordenação dos cards
        $cards = array_values($cardsByKey);
        usort($cards, static function (array $a, array $b) use ($sort): int {
            if ($sort !== 'alpha') {
                // Ordem de prioridade visual: 0 = cards regulares, 1 = Chamados Observados, 2 = Sem Formulário/Categoria
                $rank = static function (array $item): int {
                    if (!empty($item['is_fallback'])) {
                        return 2;
                    }
                    if (!empty($item['is_observed'])) {
                        return 1;
                    }
                    return 0;
                };
                $cmpRank = $rank($a) <=> $rank($b);
                if ($cmpRank !== 0 && $sort !== 'urgent') {
                    return $cmpRank;
                }
                if ($sort === 'urgent') {
                    $aFall = !empty($a['is_fallback']) ? 1 : 0;
                    $bFall = !empty($b['is_fallback']) ? 1 : 0;
                    if ($aFall !== $bFall) {
                        return $aFall <=> $bFall;
                    }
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

            $cmpTotal = $b['total'] <=> $a['total'];
            if ($cmpTotal !== 0) {
                return $cmpTotal;
            }
            return strcasecmp($a['form_name'], $b['form_name']);
        });

        asort($categoriesSet, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'scope'             => $scope,
            'group_by'          => $groupBy,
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
     * Retorna todos os chamados de um card específico (formulário ou categoria) para o modal "Ver todos".
     *
     * @param list<int> $groupIds
     * @return array{card: ?array<string, mixed>, tickets: list<array<string, mixed>>}
     */
    public static function formTickets(
        array $groupIds,
        string $cardKey,
        string $scope = 'open',
        string $search = '',
        string $groupBy = ''
    ): array {
        $isFallback = in_array($cardKey, ['none', 'cat:none'], true);
        $data = self::dashboard($groupIds, [
            'scope'             => $scope,
            'group_by'          => $groupBy,
            'search'            => $search,
            'show_without_form' => $isFallback ? 1 : PluginConfig::getInt('show_without_form', 1),
        ]);

        foreach ($data['cards'] as $card) {
            if ($card['form_key'] === $cardKey) {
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
     * Resolve o card de Categoria ITIL com base na árvore (completename), nível configurado e aliases.
     *
     * @param array<string, string> $aliases
     * @return array{key: string, id: int, source: string, name: string, category: string, description: string, code: string, path_prefix: string}
     */
    private static function resolveCategoryCard(
        int $itilCategoryId,
        string $completename,
        int $level,
        array $aliases
    ): array {
        if ($itilCategoryId <= 0 || $completename === '' || $completename === 'Sem categoria') {
            return [
                'key'         => 'cat:none',
                'id'          => 0,
                'source'      => 'category',
                'name'        => 'Sem Categoria',
                'category'    => 'Chamados sem categoria ITIL',
                'description' => 'Chamados ainda sem categoria ITIL definida. Use o botão de troca rápida para classificá-los.',
                'code'        => '',
                'path_prefix' => '',
            ];
        }

        $parts = self::splitCategoryPath($completename);
        if ($parts === []) {
            return [
                'key'         => 'cat:none',
                'id'          => 0,
                'source'      => 'category',
                'name'        => 'Sem Categoria',
                'category'    => 'Chamados sem categoria ITIL',
                'description' => '',
                'code'        => '',
                'path_prefix' => '',
            ];
        }

        $targetIndex = min(max(1, $level), count($parts)) - 1;
        $segment = $parts[$targetIndex];
        $pathSlice = array_slice($parts, 0, $targetIndex + 1);
        $pathPrefix = implode(' > ', $pathSlice);
        $parentPath = $targetIndex > 0
            ? implode(' > ', array_slice($parts, 0, $targetIndex))
            : 'Categoria ITIL';

        $upperSegment = mb_strtoupper($segment, 'UTF-8');
        $upperPrefix = mb_strtoupper($pathPrefix, 'UTF-8');
        $displayName = $aliases[$upperPrefix] ?? $aliases[$upperSegment] ?? $segment;

        return [
            'key'         => 'cat:' . md5(mb_strtolower($pathPrefix, 'UTF-8')),
            'id'          => $itilCategoryId,
            'source'      => 'category',
            'name'        => $displayName,
            'category'    => $parentPath,
            'description' => 'Chamados classificados na categoria ' . $pathPrefix . '.',
            'code'        => $segment,
            'path_prefix' => $pathPrefix,
        ];
    }

    /** @return list<string> */
    private static function splitCategoryPath(string $completename): array
    {
        $decoded = html_entity_decode(trim($completename), ENT_QUOTES, 'UTF-8');
        if ($decoded === '') {
            return [];
        }
        $parts = preg_split('/\s*>\s*/', $decoded) ?: [];
        return array_values(array_filter(
            array_map('trim', $parts),
            static fn(string $p): bool => $p !== ''
        ));
    }

    /**
     * Calcula os contadores rápidos das abas (estilo página Home).
     *
     * @param list<int> $groupIds
     * @return array<string, int>
     */
    private static function scopeCounts(array $groupIds, bool $includeObserved = true): array
    {
        $groupList = implode(',', $groupIds);
        $entities = self::entitySql('t');
        $currentUserId = Rights::currentUserId();
        $solvedDays = PluginConfig::getInt('solved_days', 30);
        $solvedSince = date('Y-m-d 00:00:00', strtotime("-{$solvedDays} days"));
        $groupTypes = $includeObserved ? '2, 3' : '2';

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
                  WHERE gt.tickets_id = t.id AND gt.type IN ({$groupTypes}) AND gt.groups_id IN ({$groupList})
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
                  WHERE gt.tickets_id = t.id AND gt.type IN ({$groupTypes}) AND gt.groups_id IN ({$groupList})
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
     * Busca os chamados atribuídos ao(s) grupo(s) conforme o escopo selecionado.
     *
     * @param list<int> $groupIds
     * @return list<array<string, mixed>>
     */
    private static function fetchTicketsForScope(array $groupIds, string $scope): array
    {
        $groupList = implode(',', $groupIds);
        $entities = self::entitySql('t');

        $where = array_merge([
            't.is_deleted = 0',
            $entities,
            "EXISTS (
                SELECT 1 FROM glpi_groups_tickets gt
                WHERE gt.tickets_id = t.id AND gt.type = 2 AND gt.groups_id IN ({$groupList})
            )",
        ], self::scopeWhereClauses($scope));

        $sql = "SELECT
                t.id,
                t.name,
                t.status,
                t.priority,
                t.date_creation,
                t.date_mod,
                t.time_to_resolve,
                t.itilcategories_id,
                COALESCE(NULLIF(c.completename, ''), c.name, 'Sem categoria') AS category_name
            FROM glpi_tickets t
            LEFT JOIN glpi_itilcategories c ON c.id = t.itilcategories_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY t.date_creation DESC
            LIMIT 2500";

        return self::fetch($sql);
    }

    /**
     * Busca chamados em que o(s) grupo(s) do colaborador estão como Observador (type = 3)
     * e NÃO estão como grupo atribuído (type = 2), evitando duplicidade com os cards principais.
     *
     * @param list<int> $groupIds
     * @return list<array<string, mixed>>
     */
    private static function fetchObservedTicketsForScope(array $groupIds, string $scope): array
    {
        $groupList = implode(',', $groupIds);
        $entities = self::entitySql('t');

        $where = array_merge([
            't.is_deleted = 0',
            $entities,
            "EXISTS (
                SELECT 1 FROM glpi_groups_tickets gt
                WHERE gt.tickets_id = t.id AND gt.type = 3 AND gt.groups_id IN ({$groupList})
            )",
            "NOT EXISTS (
                SELECT 1 FROM glpi_groups_tickets gt_assign
                WHERE gt_assign.tickets_id = t.id AND gt_assign.type = 2 AND gt_assign.groups_id IN ({$groupList})
            )",
        ], self::scopeWhereClauses($scope));

        $sql = "SELECT
                t.id,
                t.name,
                t.status,
                t.priority,
                t.date_creation,
                t.date_mod,
                t.time_to_resolve,
                t.itilcategories_id,
                COALESCE(NULLIF(c.completename, ''), c.name, 'Sem categoria') AS category_name
            FROM glpi_tickets t
            LEFT JOIN glpi_itilcategories c ON c.id = t.itilcategories_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY t.date_creation DESC
            LIMIT 1000";

        return self::fetch($sql);
    }

    /** @return list<string> */
    private static function scopeWhereClauses(string $scope): array
    {
        $currentUserId = Rights::currentUserId();

        if ($scope === 'processing') {
            return ['t.status IN (1, 2, 3)'];
        }
        if ($scope === 'pending') {
            return ['t.status = 4'];
        }
        if ($scope === 'unassigned') {
            return [
                't.status NOT IN (5, 6)',
                'NOT EXISTS (
                    SELECT 1 FROM glpi_tickets_users tu
                    WHERE tu.tickets_id = t.id AND tu.type = 2
                )',
            ];
        }
        if ($scope === 'mine') {
            return [
                't.status NOT IN (5, 6)',
                "EXISTS (
                    SELECT 1 FROM glpi_tickets_users tu
                    WHERE tu.tickets_id = t.id AND tu.type = 2 AND tu.users_id = {$currentUserId}
                )",
            ];
        }
        if ($scope === 'solved') {
            $solvedDays = PluginConfig::getInt('solved_days', 30);
            $solvedSince = date('Y-m-d 00:00:00', strtotime("-{$solvedDays} days"));
            return [
                't.status IN (5, 6)',
                "COALESCE(t.solvedate, t.closedate, t.date_mod) >= '{$solvedSince}'",
            ];
        }
        return ['t.status NOT IN (5, 6)'];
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
        string $groupBy,
        string $category,
        string $search,
        string $sort,
        bool $showWithoutForm
    ): array {
        return [
            'scope'             => $scope,
            'group_by'          => $groupBy,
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

    /** @return list<int> */
    private static function activeEntityIds(): array
    {
        $ids = $_SESSION['glpiactiveentities'] ?? [];
        if (!is_array($ids)) {
            return [];
        }
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn(int $id): bool => $id >= 0
        )));
    }

    private static function entitySql(string $alias): string
    {
        $ids = self::activeEntityIds();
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
