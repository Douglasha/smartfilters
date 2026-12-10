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

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'tickets_per_card'   => 8,
            'cards_per_row'      => 2,
            'refresh_interval'   => 60,
            'show_without_form'  => 1,
            'default_scope'      => 'open',
            'ignore_pending_sla' => 1,
            'solved_days'        => 30,
            'excluded_form_ids'  => '',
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

        Config::setConfigurationValues(self::CONTEXT, [
            'tickets_per_card'   => self::bounded($input['tickets_per_card'] ?? 8, 3, 50),
            'cards_per_row'      => $cardsPerRow,
            'refresh_interval'   => $refresh,
            'show_without_form'  => !empty($input['show_without_form']) ? 1 : 0,
            'default_scope'      => $scope,
            'ignore_pending_sla' => !empty($input['ignore_pending_sla']) ? 1 : 0,
            'solved_days'        => self::bounded($input['solved_days'] ?? 30, 1, 365),
            'excluded_form_ids'  => implode(',', $excluded),
        ]);
    }

    private static function bounded(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }
}
