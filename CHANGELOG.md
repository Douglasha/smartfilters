# Changelog

Todas as alterações relevantes do plugin **Filtros por Formulário (`smartfilters`)** serão documentadas neste arquivo.

## [1.2.0] - 2026-12-10

### Adicionado
- **Card "Chamados Observados"**: card dedicado (ícone de olho e destaque roxo) exibindo chamados atribuídos a outros setores em que o grupo do colaborador está vinculado como **Observador** (`glpi_groups_tickets.type = 3`), sem duplicar chamados já atribuídos ao próprio grupo.
- **Identificação do Grupo Responsável**: nos chamados observados (tanto no card *Cards Home* quanto no modal *Ver todos*), exibe o nome do grupo atualmente responsável pelo atendimento e o formulário de origem.
- **Configuração opcional**: novo switch *"Exibir card Chamados Observados"* em *Configurações* (`show_observed_card`, ativado por padrão).
- **Metadados GitHub completos**: adicionadas tags `<issues>`, `<readme>` e `<download>` em `smartfilters.xml`, bloco `support` em `composer.json` e atalhos rápidos para GitHub / Issues / Documentação no rodapé da tela de configurações.

## [1.1.1] - 2026-12-10

### Alterado
- **Controle de Troca Rápida por Perfil**: adicionada permissão granular **`Trocar categoria (⇄)`** na aba *Filtros por Formulário* em *Administração > Perfis* (`Rights::RIGHT_QUICK_CHANGE_CATEGORY`). Perfis sem essa permissão (como setores que não precisam reclassificar categorias) não veem o botão `⇄` nos cards nem no modal *Ver todos* e têm os endpoints `ajax/categories.php` e `ajax/change_category.php` bloqueados automaticamente.

## [1.1.0] - 2026-12-10

### Adicionado
- **Agrupamento Híbrido (Formulário vs Categoria ITIL)**: novo alternador rápido no cabeçalho (`Formulário | Categoria`) e configuração por grupo em *Configurações* para que setores específicos (como **TI**, com áreas `BD`, `DV`, `IR`, `SI`, `ST`, `TR`) abram automaticamente agrupados pela **Categoria ITIL** do chamado, mantendo os demais setores no agrupamento por **Formulário**.
- **Configuração de Nível da Árvore e Aliases**: escolha do nível da árvore de `glpi_itilcategories` (ex.: Nível 2 em `T.I > ST > ...` gera o card `ST`) e mapeamento opcional de siglas para nomes amigáveis (`ST=Suporte Técnico (ST)`).
- **Botão de Troca Rápida de Categoria (`⇄`)**: permite alterar a Categoria ITIL do chamado diretamente pelo card ou pelo modal *Ver todos*, com atalhos rápidos por área (`BD`, `DV`, `IR`, `SI`, `ST`, `TR`), busca instantânea, gravação nativa via `Ticket::update()` (preservando histórico e permissões do GLPI) e movimentação automática de card sem recarregar a página.
- **Etiqueta de Formulário Original no Modo Categoria**: exibe de forma discreta o formulário originalmente respondido dentro de cada chamado mesmo quando agrupado por Categoria ITIL.
- Novos endpoints AJAX: `ajax/categories.php` e `ajax/change_category.php`.

## [1.0.0] - 2026-12-10

### Adicionado
- Estrutura completa do plugin compatível com GLPI 10.0+ / 11.x e PHP 8.2+, seguindo a infraestrutura do `tecmonitor` (PSR-4, `unimedhub`, direitos por perfil em Twig e `PluginConfig`).
- Repositório `FormTicketRepository` com detecção automática de **Formulários Nativos do GLPI 11** (`glpi_forms_forms`, `glpi_forms_answerssets`, `glpi_forms_destinations_answerssets_formdestinationitems`, `glpi_forms_categories`, `glpi_items_tickets`) e fallback para **Formcreator**.
- Filtro automático de chamados pelos grupos do colaborador logado (com alternância de grupos para membros de múltiplos grupos e Super-Admin).
- Abas de visão inspiradas na Página Home (*Todos em aberto*, *A serem processados*, *Pendentes*, *Sem técnico*, *Meus chamados* e *Resolvidos / Fechados*) com contadores dinâmicos.
- Dois modos de visualização: **Cards Home** (com tabela de chamados, cor de prioridade, requerente, técnico, contagem de acompanhamentos/tarefas e SLA) e **Catálogo Resumo**.
- Modal de listagem completa por formulário via AJAX com busca interna e links diretos para os chamados.
- Página de configurações para ajustar chamados por card, colunas por linha, visão padrão, intervalo de auto-refresh, exibição do card "Geral" e formulários ocultados.
