<?php

namespace GlpiPlugin\Smartfilters;

use Session;

final class ConfigPage
{
    public static function render(): void
    {
        echo '<div class="container-xl"><div class="page-header"><div class="row align-items-center"><div class="col">';
        echo '<h2 class="page-title"><i class="ti ti-forms me-2"></i>Filtros por Formulário - Configurações</h2>';
        echo '<div class="text-secondary mt-1">Personalize layout dos cards, atualização automática, agrupamento por Categoria ITIL para setores específicos (ex.: TI) e troca rápida de categoria.</div></div></div></div>';

        echo '<form method="post" action="config.form.php">';

        // Card 1: Comportamento Geral
        echo '<div class="card mt-3"><div class="card-header"><h3 class="card-title"><i class="ti ti-adjustments me-2"></i>Exibição e Comportamento Geral</h3></div>';
        echo '<div class="card-body"><div class="row g-3">';

        self::number(
            'Chamados exibidos por card',
            'tickets_per_card',
            PluginConfig::getInt('tickets_per_card', 8),
            3,
            50,
            'Quantidade inicial de chamados exibidos dentro de cada card (os demais ficam acessíveis no botão "Ver todos"). Padrão: 8.'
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

        echo '<div class="col-12 col-md-6"><label class="form-label">Exibir card "Sem Formulário / Sem Categoria"</label>';
        echo '<div class="form-check form-switch mt-2">';
        $checkedWithout = PluginConfig::getInt('show_without_form', 1) ? ' checked' : '';
        echo '<input class="form-check-input" type="checkbox" name="show_without_form" value="1" id="show_without_form"' . $checkedWithout . '>';
        echo '<label class="form-check-label" for="show_without_form">Mostrar por padrão o card agrupando chamados sem formulário (ou sem categoria ITIL no modo Categoria).</label>';
        echo '</div></div>';

        echo '<div class="col-12 col-md-6"><label class="form-label">Exibir card "Chamados Observados"</label>';
        echo '<div class="form-check form-switch mt-2">';
        $checkedObserved = PluginConfig::getInt('show_observed_card', 1) ? ' checked' : '';
        echo '<input class="form-check-input" type="checkbox" name="show_observed_card" value="1" id="show_observed_card"' . $checkedObserved . '>';
        echo '<label class="form-check-label" for="show_observed_card">Mostrar um card dedicado com chamados de outros setores em que o grupo do colaborador está vinculado como <strong>Observador</strong>.</label>';
        echo '</div></div>';

        echo '<div class="col-12 col-md-6"><label class="form-label">Pausar alerta de SLA em chamados pendentes</label>';
        echo '<div class="form-check form-switch mt-2">';
        $checkedPending = PluginConfig::getInt('ignore_pending_sla', 1) ? ' checked' : '';
        echo '<input class="form-check-input" type="checkbox" name="ignore_pending_sla" value="1" id="ignore_pending_sla"' . $checkedPending . '>';
        echo '<label class="form-check-label" for="ignore_pending_sla">Não destacar como SLA vencida enquanto o chamado estiver com status <strong>Pendente</strong>.</label>';
        echo '</div></div>';

        echo '</div></div></div>';

        // Card 2: Agrupamento por Categoria ITIL (Setores como TI) & Troca Rápida
        echo '<div class="card mt-3"><div class="card-header"><h3 class="card-title"><i class="ti ti-category-2 me-2"></i>Agrupamento por Categoria ITIL (ex.: Áreas da TI) e Troca Rápida</h3></div>';
        echo '<div class="card-body"><div class="row g-3">';

        $allGroups = FormTicketRepository::allTechnicalGroups();
        $categoryGroupIds = PluginConfig::getCategoryGroupIds();

        echo '<div class="col-12 col-md-7"><label class="form-label">Grupos que abrem agrupados por Categoria ITIL por padrão</label>';
        echo '<select class="form-select" name="category_group_ids[]" multiple size="7">';
        if ($allGroups === []) {
            echo '<option disabled>Nenhum grupo encontrado no GLPI.</option>';
        } else {
            foreach ($allGroups as $gid => $gname) {
                $selected = in_array($gid, $categoryGroupIds, true) ? ' selected' : '';
                echo '<option value="' . $gid . '"' . $selected . '>' . View::e($gname) . '</option>';
            }
        }
        echo '</select>';
        echo '<div class="form-hint">Os grupos selecionados aqui (ex.: <strong>TI</strong>) abrirão automaticamente separados por <strong>Categoria ITIL</strong> (mudando de card assim que a categoria do chamado for corrigida). Os demais grupos permanecem agrupados por <strong>Formulário</strong>. Segure Ctrl para selecionar múltiplos.</div></div>';

        echo '<div class="col-12 col-md-5">';
        echo '<label class="form-label">Nível da árvore de Categoria ITIL para os cards</label>';
        $catLevel = PluginConfig::getInt('category_level', 2);
        echo '<select class="form-select" name="category_level">';
        echo '<option value="1"' . ($catLevel === 1 ? ' selected' : '') . '>Nível 1 (Categoria raiz — ex.: "T.I")</option>';
        echo '<option value="2"' . ($catLevel === 2 ? ' selected' : '') . '>Nível 2 (Área — ex.: "T.I > ST" → card "ST")</option>';
        echo '<option value="3"' . ($catLevel === 3 ? ' selected' : '') . '>Nível 3 (Subárea — ex.: "T.I > ST > Sistemas")</option>';
        echo '<option value="4"' . ($catLevel === 4 ? ' selected' : '') . '>Nível 4</option>';
        echo '<option value="5"' . ($catLevel === 5 ? ' selected' : '') . '>Nível 5 (Categoria completa mais profunda)</option>';
        echo '</select>';
        echo '<div class="form-hint mb-3">Ex.: para categorias <code>T.I &gt; ST &gt; ...</code>, <code>T.I &gt; IR &gt; ...</code>, <code>T.I &gt; DV &gt; ...</code>, o <strong>Nível 2</strong> cria os cards <strong>BD, DV, IR, SI, ST, TR</strong> automaticamente.</div>';

        echo '<label class="form-label">Botão de troca rápida de categoria</label>';
        echo '<div class="form-check form-switch mt-1">';
        $checkedQuick = PluginConfig::getInt('allow_quick_category_change', 1) ? ' checked' : '';
        echo '<input class="form-check-input" type="checkbox" name="allow_quick_category_change" value="1" id="allow_quick_category_change"' . $checkedQuick . '>';
        echo '<label class="form-check-label" for="allow_quick_category_change">Habilitar o botão <strong>⇄</strong> para troca rápida da Categoria ITIL direto no card. A exibição é liberada por perfil em <strong>Administração &gt; Perfis &gt; Filtros por Formulário</strong> (permissão <em>Trocar categoria</em>).</label>';
        echo '</div></div>';

        $aliasesText = PluginConfig::getString('category_aliases', '');
        echo '<div class="col-12"><label class="form-label">Nomes amigáveis para siglas de categoria (opcional)</label>';
        echo '<textarea class="form-control font-monospace" name="category_aliases" rows="4" placeholder="BD=Banco de Dados (BD)&#10;DV=Desenvolvimento (DV)&#10;IR=Infraestrutura e Redes (IR)&#10;SI=Sistemas / Segurança (SI)&#10;ST=Suporte Técnico (ST)&#10;TR=Treinamento / Telecom (TR)">' . View::e($aliasesText) . '</textarea>';
        echo '<div class="form-hint">Uma regra por linha no formato <code>SIGLA=Nome do Card</code>. Deixe em branco para exibir exatamente o nome da categoria no GLPI.</div></div>';

        echo '</div></div></div>';

        // Card 3: Formulários Ocultados
        $allForms = FormTicketRepository::allForms();
        $excludedFormKeys = PluginConfig::getExcludedFormKeys();

        echo '<div class="card mt-3"><div class="card-header"><h3 class="card-title"><i class="ti ti-eye-off me-2"></i>Formulários Ocultados (Modo Formulário)</h3></div>';
        echo '<div class="card-body"><div class="row g-3">';
        echo '<div class="col-12"><label class="form-label">Formulários desconsiderados no painel (opcional)</label>';
        echo '<select class="form-select" name="excluded_form_ids[]" multiple size="6">';
        if ($allForms === []) {
            echo '<option disabled>Nenhum formulário encontrado no catálogo do GLPI.</option>';
        } else {
            foreach ($allForms as $fkey => $fname) {
                $selected = in_array($fkey, $excludedFormKeys, true) ? ' selected' : '';
                echo '<option value="' . View::e($fkey) . '"' . $selected . '>' . View::e($fname) . '</option>';
            }
        }
        echo '</select>';
        echo '<div class="form-hint">Selecione formulários internos ou de teste que <strong>não devem gerar cards</strong> no modo Formulário. Segure Ctrl para selecionar múltiplos.</div></div>';

        echo '</div></div><div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">';
        echo '<div class="d-flex align-items-center gap-2">';
        echo '<a href="dashboard.php" class="btn btn-outline-secondary"><i class="ti ti-arrow-left me-1"></i>Voltar ao Painel</a>';
        echo '<a href="https://github.com/Douglasha/smartfilters" target="_blank" rel="noopener" class="btn btn-ghost-secondary btn-sm" title="Repositório GitHub"><i class="ti ti-brand-github me-1"></i>GitHub</a>';
        echo '<a href="https://github.com/Douglasha/smartfilters/issues" target="_blank" rel="noopener" class="btn btn-ghost-secondary btn-sm" title="Reportar erro ou melhoria"><i class="ti ti-bug me-1"></i>Issues</a>';
        echo '<a href="https://github.com/Douglasha/smartfilters/blob/main/README.md" target="_blank" rel="noopener" class="btn btn-ghost-secondary btn-sm" title="Documentação"><i class="ti ti-book me-1"></i>Docs</a>';
        echo '</div>';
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
