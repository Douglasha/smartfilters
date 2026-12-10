<?php

namespace GlpiPlugin\Smartfilters;

use Html;
use Ticket;

final class View
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public static function rootDoc(): string
    {
        global $CFG_GLPI;
        return isset($CFG_GLPI['root_doc']) ? rtrim((string) $CFG_GLPI['root_doc'], '/') : '';
    }

    public static function ticketUrl(int $ticketId): string
    {
        return self::rootDoc() . '/front/ticket.form.php?id=' . $ticketId;
    }

    public static function date(?string $date): string
    {
        return empty($date) ? '—' : (string) Html::convDateTime($date);
    }

    public static function duration(?int $seconds): string
    {
        if ($seconds === null || $seconds <= 0) {
            return '—';
        }
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return $days . 'd ' . $hours . 'h';
        }
        if ($hours > 0) {
            return $hours . 'h' . ($minutes > 0 ? ' ' . $minutes . 'm' : '');
        }
        return max(1, $minutes) . 'min';
    }

    public static function relativeTime(?string $date): string
    {
        if (empty($date)) {
            return '—';
        }
        $ts = strtotime($date);
        if ($ts === false) {
            return '—';
        }
        $diff = max(0, time() - $ts);
        if ($diff < 60) {
            return 'agora';
        }
        return 'há ' . self::duration($diff);
    }

    public static function priorityColor(int $priority): string
    {
        global $CFG_GLPI;
        $key = 'priority_' . $priority;
        if (!empty($CFG_GLPI[$key]) && is_string($CFG_GLPI[$key])) {
            return $CFG_GLPI[$key];
        }

        return match ($priority) {
            1       => '#d0ebff', // Muito baixa
            2       => '#b2f2bb', // Baixa
            3       => '#fff3bf', // Média
            4       => '#ffc078', // Alta
            5       => '#ffa8a8', // Muito alta
            6       => '#fa5252', // Crítica
            default => '#e9ecef',
        };
    }

    public static function priorityLabel(int $priority): string
    {
        if (class_exists(Ticket::class) && method_exists(Ticket::class, 'getPriorityName')) {
            $name = Ticket::getPriorityName($priority);
            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return match ($priority) {
            1       => 'Muito baixa',
            2       => 'Baixa',
            3       => 'Média',
            4       => 'Alta',
            5       => 'Muito alta',
            6       => 'Crítica',
            default => 'Padrão',
        };
    }

    public static function statusBadge(int $status): string
    {
        return match ($status) {
            1 => '<span class="badge bg-green-lt text-green sf-status-badge"><i class="ti ti-circle-filled me-1" style="font-size: 0.55rem;"></i>Novo</span>',
            2 => '<span class="badge bg-blue-lt text-blue sf-status-badge"><i class="ti ti-user-check me-1"></i>Em atendimento</span>',
            3 => '<span class="badge bg-cyan-lt text-cyan sf-status-badge"><i class="ti ti-calendar-event me-1"></i>Planejado</span>',
            4 => '<span class="badge bg-yellow-lt text-yellow sf-status-badge"><i class="ti ti-clock-pause me-1"></i>Pendente</span>',
            5 => '<span class="badge bg-purple-lt text-purple sf-status-badge"><i class="ti ti-circle-check me-1"></i>Solucionado</span>',
            6 => '<span class="badge bg-secondary-lt text-secondary sf-status-badge"><i class="ti ti-lock me-1"></i>Fechado</span>',
            default => '<span class="badge bg-secondary-lt sf-status-badge">Status #' . $status . '</span>',
        };
    }

    public static function slaBadge(?string $timeToResolve, int $status, bool $ignorePendingSla = true): string
    {
        if (empty($timeToResolve) || in_array($status, [5, 6], true)) {
            return '';
        }
        if ($status === 4 && $ignorePendingSla) {
            return '<span class="badge bg-secondary-lt text-secondary" title="SLA pausada enquanto chamado está pendente"><i class="ti ti-player-pause me-1"></i>Pausada</span>';
        }

        $ttr = strtotime($timeToResolve);
        if ($ttr === false) {
            return '';
        }

        $diff = $ttr - time();
        if ($diff < 0) {
            return '<span class="badge bg-red text-white" title="Prazo SLA vencido em ' . self::e(self::date($timeToResolve)) . '"><i class="ti ti-alert-circle me-1"></i>Vencido há ' . self::duration(abs($diff)) . '</span>';
        }
        if ($diff <= 7200) {
            return '<span class="badge bg-orange text-white" title="Prazo SLA: ' . self::e(self::date($timeToResolve)) . '"><i class="ti ti-clock-exclamation me-1"></i>' . self::duration($diff) . '</span>';
        }

        return '<span class="badge bg-green-lt text-green" title="Prazo SLA: ' . self::e(self::date($timeToResolve)) . '"><i class="ti ti-clock me-1"></i>' . self::duration($diff) . '</span>';
    }

    public static function formAccentClass(string $formKey): string
    {
        if ($formKey === 'observed') {
            return 'bg-purple-lt text-purple';
        }
        if ($formKey === 'none') {
            return 'bg-secondary-lt text-secondary';
        }
        $palette = [
            'bg-blue-lt text-blue',
            'bg-teal-lt text-teal',
            'bg-indigo-lt text-indigo',
            'bg-purple-lt text-purple',
            'bg-azure-lt text-azure',
            'bg-cyan-lt text-cyan',
            'bg-green-lt text-green',
            'bg-orange-lt text-orange',
        ];
        $hash = abs(crc32($formKey));
        return $palette[$hash % count($palette)];
    }

    public static function scopeLabel(string $scope): string
    {
        return match ($scope) {
            'open'       => 'Todos em aberto',
            'processing' => 'A serem processados',
            'pending'    => 'Pendentes',
            'unassigned' => 'Sem técnico',
            'mine'       => 'Meus chamados',
            'solved'     => 'Resolvidos / Fechados',
            default      => 'Todos em aberto',
        };
    }
}
