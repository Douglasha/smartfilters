# Filtros por Formulário (`smartfilters`) para GLPI

Plugin de **filtros avançados** para o GLPI (compatível com **GLPI 11 Formulários Nativos** e fallback para **Formcreator** no GLPI 10) que organiza automaticamente os chamados do(s) grupo(s) do colaborador em **cards separados por tipo de formulário respondido**, seguindo o modelo visual da aba **Visão do grupo** da página Home e do **Catálogo de serviços**.

---

## Principais Recursos

- **Separação Automática por Formulário Respondido**: Agrupa os chamados em cards individuais por formulário (ex.: *Valor de coparticipação*, *Nota Avulsa*, *Reembolso*, *Manutenção Prestadores*, *Suporte Técnico e Service Desk*, etc.), exibindo a categoria do catálogo de serviços e contadores por status.
- **Card Dedicado "Chamados Observados"**: Exibe automaticamente um card destacado (ícone de olho) para chamados atribuídos a outros grupos em que o setor do colaborador está como **Observador**, informando o grupo responsável pelo atendimento sem duplicar chamados já atribuídos ao próprio grupo.
- **Modo Híbrido por Categoria ITIL (ideal para TI)**: Permite configurar grupos específicos (ex.: *TI*) para abrir automaticamente agrupados por **Categoria ITIL** em um nível da árvore (ex.: Nível 2 de `T.I > ST > ...` gerando cards para `BD`, `DV`, `IR`, `SI`, `ST`, `TR`), com suporte a nomes amigáveis opcionais e alternador rápido `Formulário | Categoria` no topo.
- **Troca Rápida de Categoria / Mover de Card (`⇄`) com Controle por Perfil**: Botão direto na linha do chamado (e no modal *Ver todos*) com atalhos por área para reclassificar a categoria ITIL sem sair do painel, liberado apenas para perfis com a permissão **Trocar categoria (⇄)** marcada em *Administração > Perfis*, gravando no histórico oficial do GLPI e movendo o chamado de card imediatamente.
- **Filtro Automático pelo Grupo do Colaborador**: Cada usuário visualiza automaticamente apenas os chamados atribuídos aos seus grupos técnicos no GLPI (com seletor para alternar entre grupos se participar de mais de um; **Super-Admin** pode alternar entre todos os grupos da entidade ativa).
- **Abas de Visão Estilo Página Home**:
  - **Todos em aberto** (Novos, Em atendimento, Planejados e Pendentes)
  - **A serem processados** (Novos, Em atendimento e Planejados)
  - **Pendentes**
  - **Sem técnico** (Fila geral sem técnico atribuído)
  - **Meus chamados** (Chamados atribuídos ao colaborador logado)
  - **Resolvidos / Fechados** (Janela configurável de dias)
- **Dois Modos de Visualização**:
  - **Cards Home (Padrão)**: Cards lado a lado com tabela de chamados contendo quadrado de cor da prioridade + `#ID`, Requerente, Situação/Técnico, Título clicável com contagem de acompanhamentos/tarefas e alerta de SLA.
  - **Catálogo Resumo**: Grade compacta inspirada no Catálogo de Serviços do GLPI 11 para setores com grande variedade de formulários.
- **Acesso Direto aos Chamados e Modal Completo**: Clique no `#ID` ou título para abrir o chamado diretamente no GLPI, ou clique em **Ver todos** / no card para abrir a lista completa daquele formulário com busca instantânea interna.
- **Filtros Inteligentes sem Recarregar a Página (AJAX)**: Busca por formulário, `#ID`, título, requerente ou técnico, filtro por categoria do catálogo, ordenação (maior volume, SLA mais urgente, A–Z), toggle para incluir/ocultar chamados "Sem Formulário (Geral)", tema claro/escuro e atualização automática configurável.
- **Integração Nativa com `unimedhub` e Perfis do GLPI**: Segue a mesma infraestrutura do plugin `tecmonitor`, com aba dedicada em *Administração > Perfis* (`Visualizar` e `Configurar`).

---

## Estrutura do Plugin

```text
smartfilters/
├── ajax/
│   ├── categories.php           # Endpoint JSON com categorias ITIL e atalhos de área
│   ├── change_category.php      # Endpoint POST para troca rápida da categoria ITIL do chamado
│   ├── data.php                 # Endpoint JSON para atualização assíncrona dos cards e filtros
│   └── tickets.php              # Endpoint HTML para listagem completa no modal de cada card
├── front/
│   ├── config.form.php          # Formulário de configuração do plugin
│   └── dashboard.php            # Tela principal de Filtros por Formulário
├── src/
│   ├── ConfigPage.php           # Renderização da página de configurações
│   ├── DashboardPage.php        # Renderização das abas, filtros, cards Home/Catálogo e scripts
│   ├── FormTicketRepository.php # Consultas SQL (GLPI 11 Formulários Nativos + Formcreator)
│   ├── Menu.php                 # Registro no menu do GLPI ou UnimedHub
│   ├── PluginConfig.php         # Persistência de configurações em glpi_configs
│   ├── Profile.php              # Aba de direitos em Administração > Perfis
│   ├── Rights.php               # Regras de autorização e grupos do usuário logado
│   └── View.php                 # Formatadores de badges, prioridades, datas e URLs
├── templates/
│   └── profile.html.twig        # Template Twig da matriz de permissões
├── CHANGELOG.md
├── composer.json                # Metadados e autoloader PSR-4
├── hook.php                     # Instalação e desinstalação de configurações e direitos
├── README.md
├── setup.php                    # Inicialização, hooks e requisitos do plugin
└── smartfilters.xml             # Manifesto XML do GLPI
```

---

## Instalação

1. Copie a pasta `smartfilters` para o diretório `plugins/` da sua instalação do GLPI (`plugins/smartfilters`).
2. Acesse o GLPI como **Super-Admin** e vá em **Configurar > Plugins**.
3. Localize **Filtros por Formulário**, clique em **Instalar** e depois em **Ativar**.
4. Acesse **Administração > Perfis**, abra os perfis dos setores desejados e, na aba **Filtros por Formulário**, conceda permissão de **Visualizar** (marque **Trocar categoria (⇄)** apenas para os perfis autorizados a reclassificar chamados, como a equipe de TI, e **Configurar** para administradores).
5. Acesse pelo menu **Ferramentas > Filtros por Formulário** (ou **Aplicações Unimed** quando o plugin `unimedhub` estiver ativo).

---

## Compatibilidade de Formulários

O repositório `FormTicketRepository` detecta automaticamente a estrutura do banco do GLPI:

1. **GLPI 11 (Formulários Nativos)**:
   - `glpi_forms_destinations_answerssets_formdestinationitems` → `glpi_forms_answerssets` → `glpi_forms_forms`
   - `glpi_items_tickets` (`Glpi\Form\AnswersSet` e `Glpi\Form\Form`) → `glpi_forms_forms`
   - Categorias do catálogo via `glpi_forms_categories`
2. **GLPI 10 / Formcreator (Fallback automático)**:
   - `glpi_items_tickets` (`PluginFormcreatorFormAnswer`) → `glpi_plugin_formcreator_formanswers` → `glpi_plugin_formcreator_forms`
   - Categorias via `glpi_plugin_formcreator_categories`

---

## Controle de Versão

Este projeto adota **Versionamento Semântico (SemVer)** (`MAJOR.MINOR.PATCH`) com registro em [CHANGELOG.md](CHANGELOG.md) e tags Git (`v1.0.0`, `v1.1.0`, etc.):

- **PATCH (`1.0.x`)**: correções de bugs e ajustes compatíveis.
- **MINOR (`1.x.0`)**: novas funcionalidades e filtros compatíveis com versões anteriores.
- **MAJOR (`x.0.0`)**: mudanças estruturais ou incompatíveis.

Ao publicar uma nova versão, atualize `PLUGIN_SMARTFILTERS_VERSION` em `setup.php`, `<versions>` em `smartfilters.xml`, o histórico em `CHANGELOG.md` e crie a tag correspondente (`git tag -a vX.Y.Z -m "Release vX.Y.Z"`).

---

## Autores

- **Douglas Amaral** (`@Douglasha`)
- **Gemini**
