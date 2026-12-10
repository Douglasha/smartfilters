<?php

namespace GlpiPlugin\Smartfilters;

use Session;

final class ConfigPage
{
    public static function render(): void
    {
        echo '<div class="container-xl"><div class="page-header"><div class="row align-items-center"><div class="col">';
        echo '<h2 class="page-title"><i class="ti ti-forms me-2"></i>Filtros por Formulário - Configurações</h2>';
        echo '<div class="text-secondary mt-1">Personalize a quantidade de chamados por card, layout das colunas, atualização automática e formulários ocultos.</div></div></div></div>';

        echo '<form method="post" action="config.form.php"><div class="card mt-3"><div class="card-body"><div class="row g-3">';

        self::number(
            'Chamados exibidos por card',
            'tickets_per_card',
            PluginConfig::getInt('tickets_per_card', 8),
            3,
            50,
            'Quantidade inicial de chamados exibidos dentro de cada card de formulário (os demais ficam acessíveis no botão "Ver todos"). Padrão: 8.'
        );

        echo '<div class="col-12 col-md-6"><label class="form-label">Cards por linha (Modo Detalhado)</label>';
        $cardsPerRow = PluginConfig::getInt('cards_per_row', 2);
        echo '<select class="form-select" name="cards_per_row">';
        echo '<option value="1"' . ($cardsPerRow === 1 ? ' selected' : '') . '>1 card por linha (Largura total)</option>';
        echo '<option value="2"' . ($cardsPerRow === 2 ? ' selected' : '') . '>2 cards por linha (Padrão — estilo Página Home)</option>';
        echo '<option value="3"' . ($cardsPerRow === 3 ? ' selected' : '') . '>3 cards por linha (Compacto para telas grandes)</option>';
        echo '</select>';
        echo '<div class="form-hint">Define o número de cards lado a lado em monitores desktop no modo detalhado.</div></div>';

        echo '<div class="col-12 col-md-6"><label class="form-label">Visão / Aba padrão ao abrir o painel</label>';
        $defaultScope = PluginConfig::getString('default_scope', 'open');
        echo '<select class="form-select" name="default_scope">';
        foreach (PluginConfig::VALID_SCOPES as $scope) {
            $selected = $defaultScope === $scope ? ' selected' : '';
            echo '<option value="' . View::e($scope) . '"' . $selected . '>' . View::e(View::scopeLabel($scope)) . '</option>';
        }
        echo '</select>';
        echo '<div class="form-hint">Aba selecionada automaticamente quando o colaborador abre o plugin.</div></div>';

        self::number(
            'Intervalo de atualização automática (segundos)',
            'refresh_interval',
            PluginConfig::getInt('refresh_interval', 60),
            0,
            300,
            'Tempo em segundos para recarregar os cards automaticamente via AJAX (use 0 para desativar). Padrão: 60s.'
        );

        self::number(
            'Janela de dias para aba "Resolvidos / Fechados"',
            'solved_days',
            PluginConfig::getInt('solved_days', 30),
            1,
            365,
            'Quantidade de dias retroativos considerados ao consultar chamados solucionados ou fechados. Padrão: 30 dias.'
        );

        echo '<div class="col-12 col-md-6"><label class="form-label">Exibir card "Sem Formulário (Geral)"</label>';
        echo '<div class="form-check form-switch mt-2">';
        $checkedWithout = PluginConfig::getInt('show_without_form', 1) ? ' checked' : '';
        echo '<input class="form-check-input" type="checkbox" name="show_without_form" value="1" id="show_without_form"' . $checkedWithout . '>';
        echo '<label class="form-check-label" for="show_without_form">Mostrar por padrão um card agrupando chamados abertos sem formulário (e-mail, telefone ou abertura direta).</label>';
        echo '</div></div>';

        echo '<div class="col-12 col-md-6"><label class="form-label">Pausar alerta de SLA em chamados pendentes</label>';
        echo '<div class="form-check form-switch mt-2">';
        $checkedPending = PluginConfig::getInt('ignore_pending_sla', 1) ? ' checked' : '';
        echo '<input class="form-check-input" type="checkbox" name="ignore_pending_sla" value="1" id="ignore_pending_sla"' . $checkedPending . '>';
        echo '<label class="form-check-label" for="ignore_pending_sla">Não destacar como SLA vencida enquanto o chamado estiver com status <strong>Pendente</strong>.</label>';
        echo '</div></div>';

        $allForms = FormTicketRepository::allForms();
        $excludedFormKeys = PluginConfig::getExcludedFormKeys();

        echo '<div class="col-12"><label class="form-label">Formulários ocultados do painel (opcional)</label>';
        echo '<select class="form-select" name="excluded_form_ids[]" multiple size="7">';
        if ($allForms === []) {
            echo '<option disabled>Nenhum formulário encontrado no catálogo do GLPI.</option>';
        } else {
            foreach ($allForms as $fkey => $fname) {
                $selected = in_array($fkey, $excludedFormKeys, true) ? ' selected' : '';
                echo '<option value="' . View::e($fkey) . '"' . $selected . '>' . View::e($fname) . '</option>';
            }
        }
        echo '</select>';
        echo '<div class="form-hint">Selecione formulários internos ou de teste que <strong>não devem gerar cards</strong> no painel. Segure Ctrl para selecionar múltiplos.</div></div>';

        echo '</div></div><div class="card-footer d-flex justify-content-between align-items-center">';
        echo '<a href="dashboard.php" class="btn btn-outline-secondary"><i class="ti ti-arrow-left me-1"></i>Voltar ao Painel</a>';
        echo '<button class="btn btn-primary" name="save" value="1"><i class="ti ti-device-floppy me-1"></i>Salvar Configurações</button>';
        echo '<input type="hidden" name="_glpi_csrf_token" value="' . View::e(Session::getNewCSRFToken()) . '">';
        echo '</div></div></form></div>';
    }

    private static function number(string $label, string $name, int $value, int $min, int $max, string $hint): void
    {
        echo '<div class="col-12 col-md-6"><label class="form-label">' . View::e($label) . '</label>';
        echo '<input class="form-control" type="number" name="' . View::e($name) . '" value="' . $value . '" min="' . $min . '" max="' . $max . '">';
        echo '<div class="form-hint">' . View::e($hint) . '</div></div>';
    }
}
