<?php

namespace GlpiPlugin\Smartfilters;

use Config;

final class PluginConfig
{
    public const CONTEXT = 'plugin:smartfilters';

    public const VALID_SCOPES = [
        'open',
        'processing',
        'pending',
        'unassigned',
        'mine',
        'solved',
    ];

    public const VALID_GROUP_BY = [
        'form',
        'category',
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'tickets_per_card'            => 8,
            'cards_per_row'               => 2,
            'refresh_interval'            => 60,
            'show_without_form'           => 1,
            'show_observed_card'          => 1,
            'default_scope'               => 'open',
            'ignore_pending_sla'          => 1,
            'solved_days'                 => 30,
            'excluded_form_ids'           => '',
            'category_group_ids'          => '',
            'category_level'              => 2,
            'category_aliases'            => '',
            'allow_quick_category_change' => 1,
        ];
    }

    public static function getInt(string $key, int $fallback = 0): int
    {
        $values = Config::getConfigurationValues(self::CONTEXT);
        return isset($values[$key]) ? (int) $values[$key] : $fallback;
    }

    public static function getString(string $key, string $fallback = ''): string
    {
        $values = Config::getConfigurationValues(self::CONTEXT);
        return isset($values[$key]) ? (string) $values[$key] : $fallback;
    }

    /** @return list<string> */
    public static function getExcludedFormKeys(): array
    {
        $raw = trim(self::getString('excluded_form_ids', ''));
        if ($raw === '') {
            return [];
        }
        $items = array_filter(
            array_map('trim', explode(',', $raw)),
            static fn(string $v): bool => $v !== ''
        );
        return array_values(array_unique($items));
    }

    /**
     * IDs dos grupos configurados para usar agrupamento padrão por Categoria ITIL.
     *
     * @return list<int>
     */
    public static function getCategoryGroupIds(): array
    {
        $raw = trim(self::getString('category_group_ids', ''));
        if ($raw === '') {
            return [];
        }
        return array_values(array_unique(array_filter(
            array_map('intval', explode(',', $raw)),
            static fn(int $id): bool => $id > 0
        )));
    }

    /**
     * Determina o modo de agrupamento padrão ('form' ou 'category') para os grupos selecionados.
     * Se todos os grupos selecionados (ao menos 1) estiverem marcados para Categoria ITIL, retorna 'category'.
     *
     * @param list<int> $selectedGroupIds
     */
    public static function defaultGroupByForGroups(array $selectedGroupIds): string
    {
        $catGroups = self::getCategoryGroupIds();
        if ($catGroups === [] || $selectedGroupIds === []) {
            return 'form';
        }
        foreach ($selectedGroupIds as $gid) {
            if (!in_array((int) $gid, $catGroups, true)) {
                return 'form';
            }
        }
        return 'category';
    }

    /**
     * Mapa de aliases amigáveis para categorias (chave em maiúsculas => rótulo exibido).
     * Formato configurado: uma linha por regra, ex.: ST=Suporte Técnico (ST)
     *
     * @return array<string, string>
     */
    public static function getCategoryAliases(): array
    {
        $raw = self::getString('category_aliases', '');
        if (trim($raw) === '') {
            return [];
        }

        $aliases = [];
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$code, $label] = explode('=', $line, 2);
            $code = mb_strtoupper(trim($code), 'UTF-8');
            $label = trim($label);
            if ($code !== '' && $label !== '') {
                $aliases[$code] = $label;
            }
        }
        return $aliases;
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input): void
    {
        $scope = (string) ($input['default_scope'] ?? 'open');
        if (!in_array($scope, self::VALID_SCOPES, true)) {
            $scope = 'open';
        }

        $cardsPerRow = (int) ($input['cards_per_row'] ?? 2);
        if (!in_array($cardsPerRow, [1, 2, 3], true)) {
            $cardsPerRow = 2;
        }

        $refresh = (int) ($input['refresh_interval'] ?? 60);
        if ($refresh > 0) {
            $refresh = self::bounded($refresh, 15, 300);
        } else {
            $refresh = 0;
        }

        $excluded = [];
        if (!empty($input['excluded_form_ids']) && is_array($input['excluded_form_ids'])) {
            $excluded = array_values(array_unique(array_filter(
                array_map(static fn($v): string => trim((string) $v), $input['excluded_form_ids']),
                static fn(string $v): bool => $v !== ''
            )));
        }

        $categoryGroups = [];
        if (!empty($input['category_group_ids']) && is_array($input['category_group_ids'])) {
            $categoryGroups = array_values(array_unique(array_filter(
                array_map('intval', $input['category_group_ids']),
                static fn(int $id): bool => $id > 0
            )));
        }

        $aliasesRaw = trim((string) ($input['category_aliases'] ?? ''));

        Config::setConfigurationValues(self::CONTEXT, [
            'tickets_per_card'            => self::bounded($input['tickets_per_card'] ?? 8, 3, 50),
            'cards_per_row'               => $cardsPerRow,
            'refresh_interval'            => $refresh,
            'show_without_form'           => !empty($input['show_without_form']) ? 1 : 0,
            'show_observed_card'          => !empty($input['show_observed_card']) ? 1 : 0,
            'default_scope'               => $scope,
            'ignore_pending_sla'          => !empty($input['ignore_pending_sla']) ? 1 : 0,
            'solved_days'                 => self::bounded($input['solved_days'] ?? 30, 1, 365),
            'excluded_form_ids'           => implode(',', $excluded),
            'category_group_ids'          => implode(',', $categoryGroups),
            'category_level'              => self::bounded($input['category_level'] ?? 2, 1, 5),
            'category_aliases'            => $aliasesRaw,
            'allow_quick_category_change' => !empty($input['allow_quick_category_change']) ? 1 : 0,
        ]);
    }

    private static function bounded(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }
}
