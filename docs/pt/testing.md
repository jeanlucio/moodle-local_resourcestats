# 🧪 Testes Automatizados

O Resource Stats inclui **187 casos de teste PHPUnit** e uma suíte Behat com **11 cenários**, executados em todo push de CI na matriz completa (Moodle 4.5 → 5.x, PostgreSQL e MariaDB).

### PHPUnit — Testes Unitários e de Integração

| Arquivo de teste | Casos | O que é coberto |
|-------------------|------:|------------------|
| `admin/setting_configcheckbox_reset_pref_test.php` | 3 | Comportamento de escrita da configuração admin: salvar um campo não relacionado não toca em nenhuma preferência de professor; um padrão de site genuinamente alterado limpa a preferência de todos os professores para que o novo padrão valha imediatamente; uma preferência de outra chave nunca é tocada |
| `backup/restore_test.php` | 4 | Backup e restauração de um curso com visualizações gravadas pelo evento real: com dados de usuário no backup e na restauração, as duas tabelas voltam sob o módulo e o curso restaurados, com as mesmas contagens, datas, estudantes e último acesso, e o curso de origem mantém suas linhas; o próprio XML do backup só tem as estatísticas quando inclui dados de usuário; um backup sem dados de usuário, e um backup com dados de usuário restaurado sem eles, não restauram estatística nenhuma |
| `course_stats/controller_test.php` | 31 | Controller da visão geral do curso: estado vazio sem atividades rastreáveis; flag de não-visualizada e cálculo do percentual de engajamento; proteção contra divisão por zero sem estudantes inscritos; professores editores e sem edição excluídos dos totais e dos visitantes engajados, mesmo com visualização gravada antes de o plugin contar só estudantes; a contagem de queries de `get_students()` não escala com o número de matrículas; nome de seção derivado do formato do curso; ordenação por nome da atividade asc/desc e por total de acessos desc, com fallback para ordenação inválida; um professor restrito a grupo vê apenas os totais do seu próprio grupo em nível de curso e por atividade (tanto no cenário do curso inteiro quanto no de uma atividade que sobrescreve o modo de grupo do curso), um professor sem grupo vê totais zerados por atividade, um professor com `moodle/site:accessallgroups` sempre vê todo mundo; a exportação CSV/Excel respeita a mesma restrição de grupo (em nível de curso e por sobrescrita de atividade) e carrega os dados reais de acesso de cada estudante (quantidade de acessos, primeiro/último acesso formatados), não só o nome, e a célula de conclusão de uma matrícula inativa; a exportação lista só estudantes e entrega as linhas como generator, para o download transmiti-las aos poucos; a exportação sem atividades rastreáveis retorna um arquivo vazio bem formado; a paginação aparece quando as atividades ultrapassam uma página (50) |
| `course_stats/insights_test.php` | 22 | Motor de alertas de engajamento: nenhum alerta para uma lista de atividades vazia ou quando tudo está bem engajado; uma única atividade não visualizada produz um alerta singular, várias são agrupadas em um único alerta plural; uma atividade não visualizada nunca também é sinalizada como baixo engajamento (as duas categorias são mutuamente exclusivas); uma atividade estritamente abaixo do limiar configurado dispara um aviso, uma exatamente no limiar não dispara; texto singular/plural para estudantes sem nenhum acesso; a contagem de "sem acesso" de um chamador restrito a grupo considera apenas os estudantes visíveis a ele, nunca vazando a atividade de outro grupo; uma lista de atividades no limite máximo visível mostra tudo sem nada recolhido, uma atividade além desse limite usa o rótulo singular "mostrar mais 1", e várias além dele usam a forma plural |
| `db_upgrade_test.php` | 6 | Os passos de upgrade: a limpeza congelada de linhas órfãs apaga as linhas de módulos inexistentes e mantém as demais; cruzar o savepoint 2026090700 limpa e roda no caminho todos os passos seguintes; um `$oldversion` já depois de todos os savepoints é um no-op; o passo 2026120301, rodado sobre uma cópia reconstruída do schema para o qual foi escrito, remove uma linha com `userid` `NULL`, torna `userid` NOT NULL e deixa no lugar a chave única e os índices de `userid`/`lastuserid`; o passo 2026120302, sobre o schema anterior a ele, preenche `courseid` nas duas tabelas a partir de `course_modules`, apaga as linhas de módulos que não existem mais e deixa a coluna NOT NULL e indexada; esse passo, interrompido depois de criar a coluna e rodado duas vezes, termina com as mesmas linhas e o mesmo schema |
| `hook_listener_test.php` | 15 | Injeção dos badges na página do curso: um professor com `moodle/site:accessallgroups` vê os totais combinados do curso inteiro e o nome real do último visitante; um professor restrito a grupo vê apenas os totais do seu próprio grupo e nunca o nome de um estudante de outro grupo; um professor sem grupo vê um badge zerado; os badges são renderizados corretamente em várias atividades que compartilham o mesmo agrupamento (cache de memoização compartilhado); seis guardas de no-op — uma página que não é de visão de curso, o próprio curso do site, um chamador sem `local/resourcestats:view`, as três preferências de exibição desligadas, e um curso sem atividades rastreáveis — além de labels/subsections serem excluídos do rastreamento e ainda assim aparecerem no array `excludedcmids` repassado ao módulo AMD |
| `lib_test.php` | 7 | Os dois callbacks de extensão de navegação: `extend_navigation_course()` adiciona o link "Estatísticas do curso" para o professor editor e para o professor sem edição (os dois têm `local/resourcestats:view` por padrão) e não adiciona para um estudante; `extend_settings_navigation()` adiciona a aba "Estatísticas" aninhada sob o próprio nó de configurações do módulo para um gestor, não adiciona para um estudante, não adiciona para um label (sem página de visualização própria), e é no-op para um contexto não-módulo — exercitado através de uma árvore `settings_navigation` real, o único jeito pelo qual o core de fato chama esse hook |
| `local/completion_stats_test.php` | 16 | O helper de conclusão: quais estados contam como concluído em cada forma de configurar a atividade — conclusão manual conta só "concluído", conclusão automática que exige nota de aprovação exclui o estado reprovado, conclusão automática que aceita qualquer nota o inclui, e atividade com regra de conclusão própria o exclui de novo — cada uma espelhando a regra do próprio core, com um caso provando que o agregado concorda estudante a estudante com `cm_completion_details::is_overall_complete()`; o denominador conta os estudantes que o curso rastreia para conclusão e não o professor; atividade sem rastreamento fica ausente do resultado em vez de aparecer como zero; conclusão desligada no curso esconde os números mesmo com as atividades mantendo sua própria configuração; professor restrito a grupo tem contagem e denominador apenas do próprio grupo; a leitura por usuário, o conjunto de rastreados (curso inteiro e por grupo, deixando de fora matrículas suspensas, vencidas e por método desativado, como o core) e as células de concluído e aprovado por estudante para cada situação, incluindo um estudante com matrícula inativa |
| `local/export_format_test.php` | 2 | A allow-list de formatos de exportação: CSV e Excel são aceitos; PDF, HTML, JSON e ODS são recusados mesmo habilitados no site, porque os nomes de atividade decodificados virariam markup vivo e o TCPDF buscaria as imagens pelo servidor |
| `local/group_visibility_test.php` | 3 | Memoização do helper compartilhado de restrição por grupo: um cache fornecido pelo chamador é reaproveitado entre duas atividades do mesmo agrupamento (a segunda consulta custa zero queries extras), as mesmas duas chamadas *sem* cache compartilhado consultam cada uma independentemente (o comportamento anterior à correção, mantido funcionando para um chamador de atividade única); a própria query de matrícula com escopo de grupo também é reaproveitada entre atividades que resolvem para os mesmos IDs de grupo |
| `local/text_test.php` | 6 | O helper de texto puro devolve o nome gravado como foi digitado (markup removido, entidades decodificadas), e as páginas do curso e da atividade escapam os nomes uma única vez, cada um nos dois valores de `formatstringstriptags` |
| `observer_test.php` | 22 | Lógica de rastreamento de eventos de visualização: só estudantes são rastreados: visitantes, professores editores e sem edição, um administrador matriculado como professor (sem o "pode tudo" implícito) e um usuário com o papel de estudante na categoria, sem matrícula, são todos ignorados; o primeiro acesso de um estudante cria as duas linhas de estatística com timestamps de primeiro/último acesso iguais e não-nulos; cada acesso repetido incrementa `viewcount`/`totalviews`, atualiza `lastviewtime` e nunca altera `firstviewtime`; `uniqueviews` só aumenta na primeira visualização de cada estudante; dois estudantes são rastreados de forma independente sem interferência mútua; apagar um módulo pela API real `course_delete_module()` remove apenas as linhas de estatística daquele módulo, sem afetar os demais; apagar um curso inteiro pela API real `delete_course()` remove as linhas de estatística de todos os módulos que ele continha e não toca nas linhas de outro curso nem em linhas sem relação; uma restauração que apaga o conteúdo do curso (`restore_dbops::delete_course_content()`, que não dispara evento por módulo nem hook) também remove as linhas daquele curso, encontradas pelo ID do curso gravado, já que os módulos não existem mais |
| `preferences/controller_test.php` | 4 | O controller do formulário de preferências de exibição: submeter as três caixas marcadas salva as três como ativadas; submeter com uma caixa ausente da requisição (uma caixa desmarcada de verdade) salva como desativada em vez de deixar intocada; o contexto do template reflete as preferências salvas mais as URLs de ação/retorno corretas e um sesskey válido; a URL da página carrega a URL de retorno informada |
| `privacy/provider_test.php` | 19 | Cobertura completa da Privacy API: descoberta de contexto para um usuário e a listagem reversa de usuários por contexto; exportação de dados para um único contexto aprovado e corretamente através de todos os contextos aprovados de uma vez, com uma proteção de contagem de queries provando que a abordagem em lote não escala com o número de contextos; a exclusão por usuário transfere o `viewcount` apagado para as colunas agregadas do módulo, não afeta as linhas de outros estudantes, e atualiza corretamente cada módulo afetado quando o estudante acessou mais de um; a exclusão em lote atinge apenas os usuários aprovados, acumulando o `viewcount` combinado deles; exportação das três preferências de exibição por usuário; `get_metadata()` declara todas as colunas reais das duas tabelas de armazenamento (verificado contra `$DB->get_columns()`, não um subconjunto escolhido a dedo) mais as três preferências; cinco guardas separadas de "contexto não-módulo" em `get_users_in_context`, `export_user_data`, `delete_data_for_all_users_in_context`, `delete_data_for_user` e `delete_data_for_users` são cada uma comprovada como no-op |
| `uninstall_test.php` | 2 | O hook de pré-desinstalação (`xmldb_local_resourcestats_uninstall()`) apaga apenas as preferências de usuário prefixadas com `local_resourcestats_*` deste plugin, sem tocar em uma preferência não relacionada nem na chave de preferência de outro plugin com formato idêntico; rodá-lo sem nada para casar é um no-op inofensivo |
| `view_stats/controller_test.php` | 25 | Página de estatísticas por atividade: estado vazio sem registros de acesso; estudantes ordenados por quantidade de acessos decrescente; totais somam corretamente entre todos os estudantes; visualizações apagadas por LGPD/GDPR, um estudante com exclusão leve do Moodle (`user.deleted = 1`) e um usuário desmatriculado são detectados e combinados em uma única linha de excluídos; um usuário matriculado sem a capability de estudante não aparece na lista, e as visualizações antigas de um professor sem edição não aparecem nem contam como excluídas; uma matrícula suspensa ou vencida continua listada, com "Matrícula inativa" na célula de conclusão; ordenação por nome completo asc/desc e por último acesso desc, com fallback para ordenação inválida; a contagem de queries de `build_student_rows()` não escala com o número de matrículas; a paginação aparece quando os estudantes inscritos ultrapassam uma página (50); a exportação CSV/Excel carrega os dados reais de acesso de cada estudante (quantidade de acessos, primeiro/último acesso formatados), não só o nome, e retorna um arquivo vazio bem formado para uma atividade sem estudantes inscritos; um professor restrito a grupo vê apenas o seu próprio grupo (sem contar erroneamente o outro grupo como uma linha excluída/apagada), um professor sem grupo não vê nenhum estudante, um professor sem `accessallgroups` nunca vê os totais de LGPD/GDPR do curso inteiro (que não podem ser atribuídos a um grupo específico), e um professor com `accessallgroups` sempre vê todo mundo, sem ser afetado |
| **Total Geral** | **187** | |

```bash
vendor/bin/phpunit --testsuite local_resourcestats
```

**Cobertura de linhas por classe** (`moodle-coverage`, PHPUnit + Xdebug):

| Classe | Cobertura de linhas |
|--------|:--------------------:|
| `admin\setting_configcheckbox_reset_pref` | 100% |
| `course_stats\controller` | 97% |
| `course_stats\insights` | 99% |
| `hook_listener` | 99% |
| `local\completion_stats` | 97% |
| `local\group_visibility` | 100% |
| `observer` | 98% |
| `preferences\controller` | 100% |
| `privacy\provider` | 100% |
| `view_stats\controller` | 99% |
| **Geral** | **98%** |

### Arquivos de Funções Globais

`lib.php` e `db/upgrade.php` definem apenas funções globais, não classes, então o
detalhamento por classe acima não tem a quem atribuí-los. Ambos são instrumentados e
entram no cálculo do percentual **Geral**; medidos isoladamente:

| Arquivo | Cobertura de linhas |
|---------|:--------------------:|
| `lib.php` | 97% (30/31) |
| `db/upgrade.php` | 100% (4/4) |

A única linha não coberta do `lib.php` é o fallback de nível superior
`$settingsnav->add_node($node)`, usado apenas quando o próprio nó `modulesettings` de um
módulo está ausente da árvore de navegação de configurações — o
`settings_navigation::load_module_settings()` do Moodle sempre cria esse nó para um contexto
de módulo de curso real, então esse ramo é defensivo e não é alcançável pela API pública de
navegação em um teste.

### Behat — Testes de Aceitação

O PHPUnit cobre a lógica de negócio do plugin; estes cenários exercitam a interface
renderizada de ponta a ponta — coisas que um teste unitário não enxerga, como os badges
injetados via AMD na página do curso, uma submissão real do formulário de preferências, e o
disclosure nativo `<details>`/`<summary>`.

| Arquivo de feature | Cenários | O que é coberto |
|----------------------|----------:|------------------|
| `local_resourcestats_teacher.feature` | 5 | Um professor ativa os badges de exibição pelo formulário real de preferências e os vê renderizados ao lado da atividade certa na página do curso; a visão geral de estatísticas do curso mostra o nome da atividade, o total de estudantes inscritos e o percentual de engajamento; o badge de conclusão conta apenas quem concluiu e aparece somente na atividade que rastreia conclusão; a página de estatísticas do curso reporta o mesmo número de conclusão por atividade; o badge de último estudante, único de largura variável, é renderizado depois dos numéricos |
| `local_resourcestats_insights.feature` | 1 | Mais de cinco atividades não visualizadas recolhem atrás do disclosure "mostrar mais", e clicar nele revela o resto — a correção do "muro de texto" sem JS, comprovada ao vivo no navegador, não apenas em nível de PHPUnit |
| `local_resourcestats_export.feature` | 2 | Os links de exportação CSV/Excel estão presentes tanto na visão geral do curso quanto na página de detalhe por atividade |
| `local_resourcestats_access.feature` | 3 | O link de navegação "Estatísticas do curso" é visível para o professor editor e para o professor sem edição, e ausente para um estudante |
| **Total** | **11** | |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@local_resourcestats --profile=chrome
```
