# MCP server for Moodle (`webservice_mcpserver`)

A Moodle web service protocol that speaks the [Model Context Protocol](https://modelcontextprotocol.io).
AI assistants such as Claude can connect to your Moodle site, build course content and read course reports,
always as a real Moodle user and with that user's permissions.

It runs inside Moodle as a plugin: no extra server, no Node or Python process.

## What it does

Every function of the external service linked to a token becomes an MCP tool. The plugin ships a
predefined service, **MCP server**, with these tools:

**Building courses** (everything is created hidden from students)

| Tool | What it does |
| --- | --- |
| `core_course_get_categories` | List course categories |
| `core_course_search_courses` | Find courses |
| `create_course` | Create a course (hidden, completion tracking on) |
| `get_course_structure` | Sections and modules of a course, with the section numbers the other tools need |
| `create_section` | Add a section (unit, week or topic) |
| `create_page` | Add a Page (HTML content) |
| `create_url` | Add a link to an external site |
| `create_label` | Add a Text and media area on the course page |
| `create_file` | Add a File resource from base64 content |
| `create_assignment` | Add an Assignment (online text and/or files, due date, maximum grade) |
| `set_visibility` | Show or hide a course, a section (optionally with its contents) or a module |

**Reports** (counts by default; names only when asked for and allowed)

| Tool | Answers |
| --- | --- |
| `report_inactive_students` | How many students have not opened the course in N days, and how many never did |
| `report_activity_completion` | How many students completed each activity |
| `report_student_progress` | How many activities each student completed: averages, none, all |
| `report_course_completion` | How many students completed the course |
| `report_pending_submissions` | Per assignment: submitted, not submitted, waiting for a grade |
| `report_course_summary` | All of the above in one call |

You can add any other Moodle web service function to the service, or build your own service: the
protocol exposes whatever the token's service contains.

## Requirements

- Moodle 5.0 or later (developed on 5.3; tested on 5.0, 5.3 and main).
- HTTPS in production.
- Activity completion enabled in a course, for the completion reports to have data.

## Installation

1. Put the plugin in `webservice/mcpserver` (in Moodle 5.1 and later: `public/webservice/mcpserver`):

   ```bash
   git clone https://github.com/victeo/moodle-webservice_mcpserver.git public/webservice/mcpserver
   ```

2. Visit *Site administration > Notifications*, or run `php admin/cli/upgrade.php`.

## Setup

1. *Site administration > General > Advanced features*: enable **Web services**.
2. *Site administration > Server > Web services > Manage protocols*: enable **MCP server**.
3. *Site administration > Server > Web services > External services*: enable the **MCP server** service
   and add its **authorised users**.
4. Give those users the capability `webservice/mcpserver:use` at system level (for example by allowing it
   for the *Authenticated user* role, or with a dedicated role). Like `webservice/rest:use`, no role has it by
   default.
5. Create a token for each user (*Site administration > Server > Web services > Manage tokens*), for the
   **MCP server** service. Users can also create their own if they have `moodle/webservice:createtoken`.

Course reports need `webservice/mcpserver:viewreports` in the course (teachers, non-editing teachers and
managers have it by default). Listing students by name also needs `moodle/course:viewparticipants`.

## Connecting a client

Server URL: `https://your.moodle.site/webservice/mcpserver/server.php`
Authentication: `Authorization: Bearer <token>`
Transport: Streamable HTTP (JSON responses).

Claude Code:

```bash
claude mcp add --transport http moodle https://your.moodle.site/webservice/mcpserver/server.php \
  --header "Authorization: Bearer <token>"
```

Clients that take a JSON configuration:

```json
{
  "mcpServers": {
    "moodle": {
      "type": "http",
      "url": "https://your.moodle.site/webservice/mcpserver/server.php",
      "headers": { "Authorization": "Bearer <token>" }
    }
  }
}
```

For a client that cannot send headers, an administrator can allow the token in the URL
(`...server.php?wstoken=<token>`) in the plugin settings. Tokens in URLs can end up in logs: avoid it if you can.

## Security

- Calls run as the token's user. Moodle checks every capability as it does in the web interface: a teacher
  can only add content to, and read reports of, the courses they teach.
- Everything the creation tools make starts hidden. A person reviews it and publishes it (or asks the
  assistant to call `set_visibility`).
- The predefined service has no tool that deletes anything.
- Requests with an `Origin` header from another site are refused (DNS rebinding protection). Allow extra
  origins in the plugin settings if you use a browser-based client.
- Reports send course data, including student data when names are requested, to the AI client the user
  connected. Make sure that fits your institution's data protection rules before granting access.

## Server notes

- Nginx with PHP-FPM passes the `Authorization` header by default. Apache with PHP-FPM may drop it; add
  `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1` to the virtual host.
- The server answers `POST` only. It does not open server-to-client streams (`GET`), use sessions or accept
  JSON-RPC batches. It offers tools only (no resources or prompts).

## Development

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite webservice_mcpserver_testsuite
```

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).
