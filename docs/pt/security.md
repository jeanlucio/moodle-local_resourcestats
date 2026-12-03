# 🔐 Segurança e Conformidade

* Capability própria de leitura, `local/resourcestats:view` (marcada como risco a dados
  pessoais), dada por padrão a professores editores, professores sem edição e gestores, como
  nos relatórios de curso só de leitura do core; o administrador pode concedê-la ou retirá-la
  sem mexer em quem edita o curso
* Só estudantes são registrados: usuários matriculados com
  `moodle/course:isincompletionreports`, a capability usada pelos relatórios de conclusão do
  core. Visualizações de professores, gestores e visitantes nunca são registradas
* As exportações aceitam só os formatos CSV e Excel oferecidos nas páginas
* Proteção com `require_sesskey()` em todas as ações POST
* Labels e subsections são excluídos (nunca disparam evento de visualização)
* Sensível a grupos: toda superfície de exibição (badges na página do curso, visão
  geral do curso, tabela por atividade e exportação CSV/Excel) aplica a mesma
  restrição de grupos separados, limitada ao próprio grupo do professor quando ele
  não possui `moodle/site:accessallgroups` — inclusive quando uma atividade
  específica sobrescreve o modo de grupo do curso
* Exclusão de instância e de curso são observadas: apagar um módulo, um curso inteiro
  ou o conteúdo de um curso substituído por uma restauração remove imediatamente suas
  linhas de estatística, e só as daquele curso, sem deixar dado de estudante fora do
  alcance da Privacy API
* Backup e restauração levam as estatísticas só com os dados de usuário, como a conclusão das
  atividades: um backup feito para reaproveitar o curso sem os usuários não traz nenhuma, e a
  cópia começa do zero

### 🗑️ Modelo de Exclusão LGPD/GDPR

A linha de acesso por estudante (`local_resourcestats_user_views`) é **deletada**, não
anonimizada in loco, em pedidos de exclusão. O `viewcount` do estudante é transferido para
as colunas agregadas do módulo (`deletedviews`, `deletedcount`) antes da remoção da linha,
mantendo os totais do curso significativos sem reter nenhum dado identificável. Por isso a
coluna `userid` é NOT NULL e indexada, o que mantém rápidas as consultas por usuário da
Privacy API.

### 🔒 Privacy API

Implementação completa: declaração de metadados (as duas tabelas de armazenamento e as
três preferências de exibição por usuário), descoberta de contexto, exportação e exclusão
de dados tanto individual quanto em lote. Todo ponto de entrada que recebe um contexto
valida o nível do contexto antes de tocar em qualquer dado.

### ⚠️ Compatibilidade com Formatos de Curso

O Resource Stats funciona com qualquer formato de curso que utilize a renderização padrão
de atividades do Moodle (`[data-region="activity-card"]`), o que inclui os formatos
nativos **Tópicos**, **Semanas** e **Atividade Única**.

Formatos de terceiros que substituem o HTML padrão dos módulos por um layout próprio
(como formatos visuais de trilha ou quadro) podem não exibir os badges na página do
curso. A página de estatísticas e a coleta de dados não são afetadas — apenas a exibição
dos badges.
