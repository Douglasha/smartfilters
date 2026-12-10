# Changelog

Todas as alterações relevantes do plugin **Filtros por Formulário (`smartfilters`)** serão documentadas neste arquivo.

## [1.0.0] - 2026-12-10

### Adicionado
- Estrutura completa do plugin compatível com GLPI 10.0+ / 11.x e PHP 8.2+, seguindo a infraestrutura do `tecmonitor` (PSR-4, `unimedhub`, direitos por perfil em Twig e `PluginConfig`).
- Repositório `FormTicketRepository` com detecção automática de **Formulários Nativos do GLPI 11** (`glpi_forms_forms`, `glpi_forms_answerssets`, `glpi_forms_destinations_answerssets_formdestinationitems`, `glpi_forms_categories`, `glpi_items_tickets`) e fallback para **Formcreator**.
- Filtro automático de chamados pelos grupos do colaborador logado (com alternância de grupos para membros de múltiplos grupos e Super-Admin).
- Abas de visão inspiradas na Página Home (*Todos em aberto*, *A serem processados*, *Pendentes*, *Sem técnico*, *Meus chamados* e *Resolvidos / Fechados*) com contadores dinâmicos.
- Dois modos de visualização: **Cards Home** (com tabela de chamados, cor de prioridade, requerente, técnico, contagem de acompanhamentos/tarefas e SLA) e **Catálogo Resumo**.
- Modal de listagem completa por formulário via AJAX com busca interna e links diretos para os chamados.
- Página de configurações para ajustar chamados por card, colunas por linha, visão padrão, intervalo de auto-refresh, exibição do card "Geral" e formulários ocultados.
