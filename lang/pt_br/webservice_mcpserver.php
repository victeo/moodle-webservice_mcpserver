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
 * Strings in Brazilian Portuguese.
 *
 * @package    webservice_mcpserver
 * @category   string
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedorigins'] = 'Origens permitidas';
$string['allowedorigins_desc'] = 'Clientes MCP que rodam no navegador enviam o cabeçalho Origin. Pedidos vindos de outras origens que não este site são recusados, para proteger contra DNS rebinding. Liste aqui origens extras, uma por linha (por exemplo https://inspector.exemplo.org). Clientes que rodam em servidor não enviam Origin e não são afetados.';
$string['allowurltoken'] = 'Aceitar o token na URL';
$string['allowurltoken_desc'] = 'Aceita também o token no parâmetro wstoken da URL do servidor, para clientes MCP que não conseguem enviar o cabeçalho Authorization. Tokens em URLs podem ficar gravados em logs e no histórico do navegador: ative só se precisar.';
$string['defaultinstructions'] = 'Servidor MCP do Moodle. O conteúdo que você cria nasce oculto para os alunos: monte tudo e publique com set_visibility depois que uma pessoa revisar. Chame get_course_structure antes de adicionar conteúdo, para saber os números das seções. Os relatórios devolvem contagens; peça nomes só quando precisar.';
$string['endpoint'] = 'URL do servidor';
$string['endpoint_desc'] = 'Aponte os clientes MCP para {$a} e envie um token de web service como "Authorization: Bearer <token>". Ative o serviço "MCP server" em Administração do site > Servidor > Web services > Serviços externos, adicione os usuários autorizados e crie um token para cada um.';
$string['instructions'] = 'Instruções para a IA';
$string['instructions_desc'] = 'Texto enviado aos clientes MCP quando se conectam, explicando ao modelo como trabalhar neste site. Deixe vazio para usar o padrão.';
$string['invalidparameters'] = 'Parâmetros inválidos: {$a}';
$string['mcpserver:use'] = 'Usar o protocolo do servidor MCP';
$string['mcpserver:viewreports'] = 'Ver relatórios de curso pelo servidor MCP';
$string['pluginname'] = 'Servidor MCP';
$string['privacy:metadata'] = 'O plugin Servidor MCP não guarda dados pessoais. Os relatórios enviam dados do curso para o cliente MCP do usuário que os pede.';
