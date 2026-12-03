<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Brazilian Portuguese strings for local_resourcestats.
 *
 * @package    local_resourcestats
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['badge_completed'] = 'Estudantes que concluíram';
$string['badge_lastuser'] = 'Último estudante que acessou';
$string['badge_passed'] = 'Estudantes aprovados';
$string['badge_totalviews'] = 'Total de acessos';
$string['badge_uniqueviews'] = 'Estudantes que acessaram';
$string['col_accesses'] = 'Acessos';
$string['col_activity'] = 'Atividade';
$string['col_completed'] = 'Concluíram';
$string['col_engagement'] = 'Engajamento';
$string['col_firstaccess'] = 'Primeiro acesso';
$string['col_lastaccess'] = 'Último acesso';
$string['col_passed'] = 'Aprovados';
$string['col_section'] = 'Seção';
$string['col_student'] = 'Estudante';
$string['col_total'] = 'Total';
$string['col_type'] = 'Tipo';
$string['col_unique_students'] = 'Estudantes únicos';
$string['completion_note'] = 'Concluíram / Aprovados: estudantes que atenderam às condições de conclusão da atividade, do total de estudantes que o curso rastreia para conclusão.';
$string['completion_state_completed'] = 'Concluído';
$string['completion_state_inactive'] = 'Matrícula inativa';
$string['completion_state_passed'] = 'Aprovado';
$string['configure_display'] = 'Configurar exibição';
$string['course_statistics'] = 'Estatísticas do curso';
$string['default'] = 'Padrão';
$string['deleted_students'] = '{$a} estudante(s) excluído(s)';
$string['engagement_note'] = 'Engajamento (%): percentual de estudantes inscritos que acessaram a atividade ao menos uma vez.';
$string['export_csv'] = 'Exportar CSV';
$string['export_excel'] = 'Exportar Excel';
$string['insight_low_completion'] = '1 atividade com conclusão abaixo de {$a}%:';
$string['insight_low_completion_plural'] = '{$a->count} atividades com conclusão abaixo de {$a->pct}%:';
$string['insight_low_engagement'] = '1 atividade com engajamento abaixo de {$a}%:';
$string['insight_low_engagement_plural'] = '{$a->count} atividades com engajamento abaixo de {$a->pct}%:';
$string['insight_no_alerts'] = 'Nenhum problema detectado.';
$string['insight_nocompletion_activity'] = '1 atividade que ninguém concluiu:';
$string['insight_nocompletion_activity_plural'] = '{$a} atividades que ninguém concluiu:';
$string['insight_pct_suffix'] = '({$a}%)';
$string['insight_show_more_activity'] = 'Mostrar mais 1 atividade';
$string['insight_show_more_activity_plural'] = 'Mostrar mais {$a} atividades';
$string['insight_unviewed_activity'] = '1 atividade ainda não acessada por nenhum estudante:';
$string['insight_unviewed_activity_plural'] = '{$a} atividades ainda não acessadas por nenhum estudante:';
$string['insight_zero_students'] = '1 estudante inscrito não acessou nenhuma atividade.';
$string['insight_zero_students_plural'] = '{$a} estudantes inscritos não acessaram nenhuma atividade.';
$string['insights'] = 'Alertas de engajamento';
$string['invalidformat'] = 'Este formato de exportação não está disponível.';
$string['lastviewedby'] = 'Última visualização por';
$string['lastviewtime'] = 'Data da última visualização';
$string['never'] = 'Nunca';
$string['neverviewed'] = 'Nunca visualizado';
$string['noactivities'] = 'Nenhuma atividade rastreável encontrada neste curso.';
$string['pluginname'] = 'Estatísticas de Recursos';
$string['preferences_desc'] = 'Escolha quais informações deseja ver abaixo de cada recurso/atividade na página do curso.';
$string['preferences_title'] = 'Exibição de estatísticas de recursos';
$string['privacy:metadata:local_resourcestats_user_views'] = 'Armazena a contagem de acessos e os registros de data/hora por estudante para cada módulo do curso.';
$string['privacy:metadata:local_resourcestats_user_views:cmid'] = 'O ID do módulo do curso.';
$string['privacy:metadata:local_resourcestats_user_views:courseid'] = 'O ID do curso, usado para apagar as linhas do curso depois que seus módulos deixam de existir.';
$string['privacy:metadata:local_resourcestats_user_views:firstviewtime'] = 'O registro de data e hora do primeiro acesso do estudante.';
$string['privacy:metadata:local_resourcestats_user_views:lastviewtime'] = 'O registro de data e hora do acesso mais recente do estudante.';
$string['privacy:metadata:local_resourcestats_user_views:userid'] = 'O ID do estudante que acessou o módulo.';
$string['privacy:metadata:local_resourcestats_user_views:viewcount'] = 'O número de vezes que este estudante acessou o módulo.';
$string['privacy:metadata:local_resourcestats_views'] = 'Armazena o total de visualizações e o último usuário que acessou um módulo específico do curso.';
$string['privacy:metadata:local_resourcestats_views:cmid'] = 'O ID do módulo do curso.';
$string['privacy:metadata:local_resourcestats_views:courseid'] = 'O ID do curso, usado para apagar as linhas do curso depois que seus módulos deixam de existir.';
$string['privacy:metadata:local_resourcestats_views:deletedcount'] = 'O número de estudantes distintos cuja contagem de visualizações foi incorporada a este agregado após exercerem o direito ao esquecimento.';
$string['privacy:metadata:local_resourcestats_views:deletedviews'] = 'A contagem de visualizações acumulada, transferida de estudantes que exerceram o direito ao esquecimento.';
$string['privacy:metadata:local_resourcestats_views:lastuserid'] = 'O ID do último usuário a visualizar o módulo.';
$string['privacy:metadata:local_resourcestats_views:lastviewtime'] = 'O registro de data e hora da última visualização.';
$string['privacy:metadata:local_resourcestats_views:totalviews'] = 'O total de visualizações registradas para o módulo, incluindo visualizações repetidas do mesmo estudante.';
$string['privacy:metadata:local_resourcestats_views:uniqueviews'] = 'O número de estudantes distintos que visualizaram o módulo.';
$string['privacy:metadata:preference:show_completed'] = 'Sua escolha de exibir ou não o badge de conclusão nos itens de módulo do curso.';
$string['privacy:metadata:preference:show_lastuser'] = 'Sua escolha de exibir ou não o badge do último estudante nos itens de módulo do curso.';
$string['privacy:metadata:preference:show_passed'] = 'Sua escolha de exibir ou não o badge de aprovação nos itens de módulo do curso.';
$string['privacy:metadata:preference:show_total'] = 'Sua escolha de exibir ou não a contagem total de acessos nos itens de módulo do curso.';
$string['privacy:metadata:preference:show_unique'] = 'Sua escolha de exibir ou não a contagem de estudantes únicos nos itens de módulo do curso.';
$string['resourcestats:view'] = 'Ver estatísticas de recursos';
$string['setting_insight_lowcompletion_pct'] = 'Limiar de conclusão baixa (%)';
$string['setting_insight_lowcompletion_pct_desc'] = 'Atividades concluídas por menos que esta porcentagem dos estudantes rastreados para conclusão são destacadas no painel de destaques das estatísticas do curso. Atividades sem rastreamento de conclusão nunca são destacadas. Aceita de 0 a 100; 0 desliga este alerta.';
$string['setting_insight_loweng_pct'] = 'Limiar de baixo engajamento (%)';
$string['setting_insight_loweng_pct_desc'] = 'Atividades acessadas por menos do que essa porcentagem de estudantes inscritos são sinalizadas como baixo engajamento no painel de destaques das estatísticas do curso. Aceita de 0 a 100; 0 desliga este alerta.';
$string['setting_show_completed'] = 'Exibir badge de conclusão';
$string['setting_show_completed_desc'] = 'Quando ativado, o badge de conclusão será exibido para todos os professores nos itens do curso. Ao salvar, as preferências pessoais de todos os professores são redefinidas; cada professor pode personalizar sua visualização depois.';
$string['setting_show_lastuser'] = 'Exibir badge do último estudante';
$string['setting_show_lastuser_desc'] = 'Quando ativado, o badge do último estudante que acessou será exibido para todos os professores nos itens do curso. Ao salvar, as preferências pessoais de todos os professores são redefinidas; cada professor pode personalizar sua visualização depois.';
$string['setting_show_passed'] = 'Exibir badge de aprovação';
$string['setting_show_passed_desc'] = 'Quando ativado, o badge de aprovação será exibido para todos os professores nos itens do curso. Ao salvar, as preferências pessoais de todos os professores são redefinidas; cada professor pode personalizar sua visualização depois.';
$string['setting_show_total'] = 'Exibir badge de acessos totais';
$string['setting_show_total_desc'] = 'Quando ativado, o badge de acessos totais será exibido para todos os professores nos itens do curso. Ao salvar, as preferências pessoais de todos os professores são redefinidas; cada professor pode personalizar sua visualização depois.';
$string['setting_show_unique'] = 'Exibir badge de estudantes únicos';
$string['setting_show_unique_desc'] = 'Quando ativado, o badge de estudantes únicos será exibido para todos os professores nos itens do curso. Ao salvar, as preferências pessoais de todos os professores são redefinidas; cada professor pode personalizar sua visualização depois.';
$string['statistics'] = 'Estatísticas';
$string['total_enrolled_students'] = '{$a} estudante(s) inscrito(s)';
$string['total_group_students'] = '{$a} deles no seu grupo';
$string['unique_students'] = '{$a} estudante(s) único(s)';
$string['view_details'] = 'Ver detalhes';
$string['views'] = 'Visualizações';
