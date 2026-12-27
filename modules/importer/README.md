# Importer

Moves a project from another tracker into Vatra. Jira Cloud is supported now.

- **Keys stay.** `SHOP-71` is still `SHOP-71`, so branches, commits and links in texts lead to the same task.
- **It looks first.** Without `--go` it only says what will come, what will change and what will stay behind.
- **It can be run again.** Only new tasks, comments and files are added. So import, try it for a week next to Jira, and run it once more on the day you move.
- **It only reads** the other side.

## Start

You need PHP 8.3+ with openssl. With only Docker put this before every command below:

```sh
docker run --rm -it --network host -v "$PWD":/app -w /app php:8.4-cli
```

1. In Vatra create a project with **the same key** as in Jira, and leave it empty.
2. Invite your people into it. Whoever has the same name as in Jira gets their unfinished tasks.
3. Create an [API token](https://id.atlassian.com/manage-profile/security/api-tokens) of Atlassian. It sees what you see in Jira.
4. Copy `config.example.json` to `config.json` and fill it in. The file holds a token, so close it: `chmod 600 config.json`. The token can also come from the environment as `JIRA_TOKEN`.
5. In the board open "Settings", "People", "Invite" and create an invitation into the project with the role **Owner**: the import adds statuses and fields.
6. Look:

   ```sh
   php modules/importer/importer.php modules/importer/config.json --join vatra_invite_…
   ```

7. When you like what it says, the same with `--go` and without `--join`.
8. After the move remove "Import" from the project and revoke the token of Atlassian.

If it stops halfway, run the same again. Two thousand tasks with four thousand comments took two minutes and a half without a limit. With the usual one of 600 requests a minute expect about a quarter of an hour. To lift it for the import, find its id with `php backend/bin/console app:actors` and run there `app:limit <actor id> 0`.

| In the config | |
| --- | --- |
| `people` | For those whose names differ: `{"Name in Jira": "Name in Vatra"}` |
| `project` | The key in Vatra, only if the import is in several projects |
| `source.only` | A part of the project in JQL, for example `created >= -365d` |
| `source.restricted_too` | `true` to take tasks with a security level and comments for some roles too. In Vatra everyone in the project will read them. A file from such a comment is recognised by its name in the comment, so look at the files of such tasks yourself |
| `language` | Of what the import writes into tasks: `en`, `uk` or `ru` |

## What becomes what

| In Jira | In Vatra |
| --- | --- |
| Title, description | The same, with lists, tables and code as Markdown |
| Status | A status with the same name, or a new one of the same kind |
| Type, priority, labels, due date | Fields. An empty project takes the options of Jira |
| Original estimate, story points | "Estimate" in hours, and a field "Story points" |
| Epic, parent | The task it stands under |
| Assignee | The same person, if the task is not finished. For finished ones a line in the text, so nobody is called to old work |
| Comments | Comments of the import, each with the name, the time and a link. Very long discussions come several in one |
| Files | Files of the task. Those larger than Vatra allows stay as links to Jira |
| Reporter, components, versions, sprint, resolution, environment, links | Lines under the description |

The import does not pretend to be other people. The journal says honestly that the import has written this today, and the text says who said it and when.

What stays in Jira: the history of changes, work logs, watchers, and fields of your own. The first run counts them.

After the import you may want to delete the standard statuses you do not use. The field "Jira" keeps the old key: the next run finds by it what is already here, so delete it only when you have moved for good.

## Another place

Write a class like [`src/Jira.php`](src/Jira.php) that gives tasks and comments in the words of [`src/Source.php`](src/Source.php), and name it in `open()`. Looking, repeating and everything about Vatra is already done.

Jira Data Center is not supported yet: it has another search and other texts.

## Check

```sh
php modules/importer/tests/adf.php
./start > access.json &
php modules/importer/tests/run.php access.json
```
