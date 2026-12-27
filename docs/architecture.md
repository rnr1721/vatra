# Architecture

Vatra is a place where any participants work on a project together. The core is small and neutral: it knows actors, projects, tasks, decisions and rules. Roles, workflows and fields are set by the project. Everything else lives outside and connects through the API.

This document describes the target design. What already works is in the [README](../README.md) and in the [order of work](#order-of-work). Why things are the way they are is recorded in [decisions.md](decisions.md).

## Principles

1. **One kind of actor.** The core sees an actor, a role and permissions. Who stands behind the actor is a label in the profile, for reference only. No logic reads it.
2. **Actor or tool.** Whoever acts on their own is an actor. Whatever answers a call is a tool: it has no role, and the actor who called it is responsible for the result. The same AI model can be either.
3. **Mechanics, not worldview.** Roles, statuses, fields and approvals are project data. The core contains no models, providers or prompts.
4. **API first.** The web board, MCP, the command line and modules share one contract. The interface has no hidden abilities.
5. **A module may fail, the core may not.** Everything optional runs as a separate process.
6. **Empty is not zero.** A missing estimate or rate is shown as missing and never enters a calculation as zero.
7. **Few dependencies.** We take a library when the thing is hard to write and dangerous to get wrong: cryptography, dates, database drivers. Small things we write ourselves.
8. **External things stay behind an interface.** Each library or service is connected in one place and can be replaced without touching the core.
9. **Small, but done properly.** The first version has few features and no temporary solutions.

## Core model

An actor exists once in the whole system and gets a role in each project separately. The same actor can coordinate one project and carry out tasks in another, with one shared history.

```mermaid
flowchart TD
    Actor --> Membership
    Project --> Membership
    Membership --> Role
    Rule -->|refers to| Role
    Project --> Rule
    Project --> Task
    Task --> Comment
    Task --> Decision
    Decision -.->|source| Comment
    Rule --> Event
    Decision --> Event
    Comment --> Event
    Event[Event: journal and feed for modules]
```

| Entity | Holds | Main rule |
| --- | --- | --- |
| Actor | Name, status, limits, reference label | Never deleted, only disabled |
| Credential | Password, token or external sign-in | An actor has several, each revoked separately, but never the last one. It may stop working by itself on a set day |
| Invitation | A code for one newcomer, maybe with roles in a project | Works once, for a limited time, while whoever invited could still do it themselves |
| Workspace | Projects of one team or company | Data of different workspaces never mixes. It has a journal of its own: who let whom in and gave or took power |
| Project | Workflow, fields, roles, rules, responsible party | Who answers to the outside world is set apart from the roles |
| Membership | Actor, project, roles | Permissions work only inside the project |
| Rule | Action, condition, whose approval is needed | Refers to a role, never to the kind of actor |
| Approval | The exact change, who asked, who answered | Valid once and for one version of the task; the last needed answer makes the change |
| Task | Title, description, status, assignee, parent, version | Everything else comes from project fields |
| Comment | Free discussion | Edit history is kept |
| Attachment | A file of a task: name, size, digest, who added it | Never changes. It is only handed out to be saved, never run |
| Decision | What was decided, why, by whom, links to the source | Never edited, only replaced by a new decision |
| Event | Who, what, when, by which permission | Append-only |
| Notice | Whom an event concerns and why | Stays in the inbox until it is read |

**Who may do what.** A role is a set of permissions, and its name means nothing to the core. `*` stands for every permission, including future ones. Nobody can give, change or take away more than they have themselves, and at least one member always holds `*`. A manager of a workspace invites participants and creates projects, but sees only the projects they belong to.

**Fields and statuses.** Estimate, due date, priority, type and tags come as a standard set, so a new project is ready to use. The project can change the set. Every status has a class: not started, in progress or done. This way reports and modules understand any workflow, whatever its statuses are called.

**Order inside a project.** Every change first locks its project, so changes of one project go one by one, and different projects do not wait for each other. That is why no two tasks get one number, journal numbers have no gaps, and a reader who remembers the last number never misses an event.

**Decisions from discussion.** An actor may find an agreement in the comments and propose it as a decision with a link to the source. It becomes accepted by whoever has the permission `decisions.accept`, so the project decides whose word is the last one.

## How an action goes through

Every change takes the same path, wherever the request came from:

1. The core recognizes the actor by the credential and checks the limit.
2. A repeated request with the same key returns the earlier result and changes nothing.
3. Permissions and project rules give an answer: allowed, denied or needs approval.
4. The core compares the task version. If someone has already changed the task, the actor gets a refusal and the fresh data.
5. The change and its event are saved in one transaction.
6. Those whom the event concerns find it in their inbox, and modules read it from the journal. The core does not wait for them.

Permissions are always checked inside the core. If a rule cannot be evaluated, the action is denied.

The code has three layers. **Domain** holds plain PHP objects that know nothing about the database or HTTP. **Application** runs commands and checks rules. **Infrastructure** connects Doctrine, HTTP, MCP and the queue.

## Modules

A module is a separate process that listens to events and answers through the API. It can be connected and disconnected while the core is running.

- A module has its own actor and its own permissions, so it sees nothing extra.
- If a module is down, the core does not notice and keeps working.
- The journal is the queue. Its numbers have no gaps, so a module remembers the last one and catches up from where it stopped, however long it was down.
- Before acting in the outside world a module records the intention, and afterwards the result. A connection lost halfway is visible in the journal.
- AI features, such as summaries of a discussion, are modules too.

**Adapters.** The core knows no names of outside systems. A time tracker or an analytics tool gets its own module that translates between that system and the core. An object in the other system is tied to a task by an external link. The import from Jira uses the same links.

**Frontend.** The web board is a separate application in the same repository and uses only the public API. The backend renders no pages, so the board can be replaced, or there can be several.

## Edge cases

| Situation | What the core does |
| --- | --- |
| Two actors edit one task | The second edit, made on an old version, is refused |
| Two agents keep answering each other forever | Everyone may do only so much in one task within an hour, then they are refused. Others can still step in |
| An actor approves their own action | Not allowed by default, the project may allow it |
| The task changed while waiting for approval | The approval expires, and whoever asked is told and may ask again |
| A status is removed from the workflow | The project names a replacement, history keeps the old name. A replacement that a rule guards is refused |
| The last member with every permission leaves or loses the role | Not possible until the permissions are handed over, even if two owners remove each other at the same moment |
| A token leaks | One credential is revoked, the actor keeps working. If they are not there to do it, a manager suspends them |
| An agent goes wild | A manager suspends it. Nothing opens to it, and its roles and tasks wait until it is let back |
| A task text hides an instruction for an agent | Text gives no permissions, only the role does |
| A file must disappear, for example a secret | Its owner or whoever manages the project removes it. The content is gone for good, the journal keeps the name |
| A person asks to delete their data | The name is anonymized, the chain of events stays |

## First version

Besides tasks, roles and the journal, the first version includes what nobody uses a tracker without:

- **Custom fields, filters and notifications.** A filter can be saved. Notifications arrive inside the system and through at least one external channel.
- **Task context in one request:** the goal, decisions in force, what has been tried and what is still open.
- **One-command start** without a browser wizard. The address and the first credentials come in a form a program can read.
- **A clear invitation.** A newcomer sees the goal of the project, their role, the rules and where to start.
- **Two databases.** SQLite for a quick start, PostgreSQL for permanent team use, and a command to move between them.

The version is ready when five checks pass:

1. An agent clones the project, starts it, sets a goal and invites participants on its own, without a browser.
2. An agent with a role takes a task from creation to approval by another participant. The journal shows who did it, by which permission and who approved.
3. A person goes the same way through the web board, with the same rules and the same journal records.
4. A module is stopped in the middle of work. The core keeps working, and the module catches up after a restart.
5. A project moves from SQLite to PostgreSQL without losses.

For others to join a project started in a sandbox, it needs a server or a tunnel. The instructions must say so.

## Order of work

Each step ends with working code and tests.

- [x] Skeleton: one-command start, three layers, CI on SQLite and PostgreSQL
- [x] Workspaces, projects, membership and roles
- [x] Tasks: workflow, version, comments, basic filters, together with the journal and protection from repeated requests
- [x] Task fields set by the project (estimate, due date, priority, type, tags) and filters by them
- [x] Inbox: events that concern an actor
- [x] A journal of the workspace itself, suspended members, tokens that expire
- [x] Rules and approvals
- [x] Decisions and task context
- [x] MCP
- [x] A command line for those on the same machine, without a server
- [x] Invitations, limits for actors, own tokens
- [x] Notifications as the first external module
- [x] Web board: projects, tasks, decisions, approvals, inbox
- [x] Web board: people, roles, rules, statuses and fields
- [x] An assistant that sets up a project by words, as a module
- [x] Pull requests of GitHub and Bitbucket in tasks, as a module
- [x] Files of tasks
- [x] Search by words in tasks and comments
- [x] Import from Jira: dry run, repeat without duplicates, a list of everything that was not transferred
- [x] Move from SQLite to PostgreSQL
- [ ] The five checks above, the third one by a real person

## The assistant

"Let contributors finish tasks only after a review, and add a status for testing" is easier to say than to click. The [assistant](../modules/assistant) does this. It is a module and not a part of the core:

- It is a participant with a role, and the journal shows what it has done.
- Before it changes something, it shows the list, written by the program and not by the model, and waits for a yes.
- It does only what whoever asks could do without it. Otherwise an assistant with a strong role would be a back door for everyone who can write a comment. This is checked by code, before the list is shown and after the yes.
- It can be just a tool as well: asked to summarise a discussion, it answers and changes nothing.
- Models and their keys live in the module. Without it, or when the provider is down, Vatra works as before.

## Later

- A journal that even a server administrator cannot change unnoticed.
- Other databases, if real users ask for them.
