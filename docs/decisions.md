# Decision log

Accepted decisions are not rewritten. If we change our mind, we add a new row that refers to the old one.

| No. | Decision | Why |
| --- | --- | --- |
| 1 | PHP and Symfony | Dependencies are explicit, components are taken one by one, the lead developer owns the stack |
| 2 | An actor belongs to the system, a role to the project | One identity and one history across all projects |
| 3 | The kind of actor does not affect logic | Anyone can make a mistake, so trust is set by the role and the rules |
| 4 | Modules are separate processes | A broken module must not break the system |
| 5 | Statuses, roles and fields are data | A project changes its workflow without changing code |
| 6 | A decision is separate from comments and is never edited | A month later it is clear what was really decided |
| 7 | Every task has a version | For fast agents, simultaneous edits are an everyday case |
| 8 | The journal and the feed for modules come from one record | They cannot drift apart |
| 9 | SQLite by default, PostgreSQL for production | A start without database setup and reliable work under load; every extra database makes the tests longer |
| 10 | AI as a tool lives in modules, not in the core | Models and providers change faster than the core |
| 11 | Custom fields, filters and notifications are in the first version | Without them a team goes back to its old tracker |
| 12 | An external action is recorded twice: intention and result | An action without a record can be neither checked nor safely repeated |
| 13 | Symfony 7.4 LTS | Security fixes until November 2029 |
| 14 | Frontend and backend are separate, in one repository | The backend works with any frontend, and the API and the board change together |
| 15 | Outside systems are connected by adapters | The other system may change or disappear, the core stays the same |
| 16 | License: AGPL-3.0-or-later | Anyone may use and change the core, but a changed version offered over a network must stay open |
| 17 | Code, comments, commits and documentation are in English | The project is open to participants from anywhere |
| 18 | Development runs in Docker through `make`; `./start` needs only PHP and Composer | Everyone has the same versions, and a sandbox without Docker still works |
| 19 | A workspace manager sees only the projects they belong to | Managing a team and reading its work are different things; access to a project is given openly, inside it |
| 20 | Nobody gives, changes or takes away more permissions than they have, and one member always holds all of them | Otherwise anyone who manages members could quietly become an owner, or a project could be left without one |
| 21 | What an actor may not see answers "not found" | A refusal would confirm that a hidden project exists |
| 22 | Membership lets an actor read the project, permissions are about changes | Whoever works in a project needs its context; an empty list of permissions means "reads everything, changes nothing" |
| 23 | A wrong path answers `unknown_path`, a missing or invisible object answers `not_found` | A client must tell its own mistake from an empty result; which paths exist is public anyway |
| 24 | Creating workspaces is a right on the server level. The first actor has it, and only whoever runs the server gives it to others | The creator of a workspace can add actors with working tokens, and nobody else on the server would see them |
| 25 | The journal comes together with tasks, not after them | A task without history cannot be continued by someone who sees it for the first time |
| 26 | Changes of one project go one by one | Gapless numbers in the journal are worth more than parallel writes inside one project |
| 27 | A task is changed only with the version the actor has read | A silent overwrite is worse than a refusal, and the refusal carries the current state |
| 28 | An idempotency key is saved in one transaction with the change, and secrets are never saved with it | After a lost connection a repeat must be safe, and a token must not appear in the database |
| 29 | Tasks are never deleted, a deleted status hands its tasks over to another one | History refers to them |
| 30 | A member who leaves loses unfinished tasks and keeps finished ones | No work waits for someone who cannot open it, and finished work keeps its author |
| 31 | The API lists its own paths, and objects carry links | Someone who comes with only an address and a token must not guess |
| 32 | Lost access is restored from the server's console, not through the API | Whoever can run the console already has the database, so this opens nothing new |
| 33 | The key and the type of a field never change | Clients and history rely on them; a different type is a different field |
| 34 | Field values are rows with an index, not one JSON document in the task | Filters stay fast and work the same in both databases |
| 35 | When an option or a field goes away, every task that had it gets its own record in the journal | A mass change must be as visible as a single one |
| 36 | A rule looks at the change and at the roles, and applies to holders of `*` too | A hidden exception would make every approval doubtful; whoever needs an exception writes it in the rule |
| 37 | The approved change is made by the core at once, not by the requester later | What was approved is exactly what happens |
| 38 | Whose word is needed is worked out from the current rules and roles every time | An answer of someone who has lost the role must not count |
| 39 | An approving role is given only by those who have it or manage the rules | It is a power that the list of permissions does not show |
| 40 | A role, status, field or option named in a rule cannot be deleted | Otherwise the rule would silently stop protecting |
| 41 | A decision must have a reason | Without it a month later nobody knows whether it still makes sense |
| 42 | Who accepts decisions is a permission, not a rule | One question, "who has the last word", needs one simple answer; rules are for changes of tasks |
| 43 | The context of a task comes in one answer and says what did not fit | Someone who sees the task for the first time must not guess how many requests are enough |
| 44 | A tool of MCP is an inner request to the API as the same actor | One set of permissions, rules and errors; a second implementation would drift apart |
| 45 | A short list of tools and one general request | Every tool takes a place in the attention of a model, and nothing should be out of reach |
| 46 | The protocol is implemented here, without a library | Without sessions and streams it is one endpoint; the official clients are used to check it |
| 47 | In the context decisions in force and proposed ones are separate lists, the closest to the task first | A general decision must not hide one about the task itself, and a proposal must not be taken for a decision |
| 48 | A newcomer accepts an invitation in person | Nobody else sees their token, and nobody is added without agreeing |
| 49 | Requests are counted for each participant outside the database | In the database every reading would become a writing |
| 50 | If the counter breaks, work goes on without limits | It protects from a careless loop, not from an attacker, and must not stop everyone itself |
| 51 | There is no separate queue for modules, they read the journal by number | It already has the order, no gaps and no expiry; a second list could only differ from it |
| 52 | The core knows whom an event concerns, modules only deliver it | The rules depend on roles and tasks, and the ways of delivery change all the time |
| 53 | A request leaves the inbox of every approver once someone has answered it | Nobody should run to a closed door |
| 54 | The board is Vue and TypeScript, without other libraries in the browser | It is one screen; every library would have to be kept up to date by someone |
| 55 | The built board is kept in the repository, and CI checks that it matches the code | Running Vatra needs only PHP |
| 56 | The board follows the journal by number instead of a permanent connection | It misses nothing after a break, and works on any hosting |
| 57 | The flame colour means only "someone waits for you" | A colour that is everywhere says nothing |
| 58 | Everyone in a project sees its settings, even if they may not change them | A rule that stops someone must not be a secret |
| 59 | The code of an invitation stands after # in the link | A browser does not send that part, so the code stays out of the logs of servers and proxies |
| 60 | An invitation with roles is the word of whoever wrote it, and is checked again when it is used | Otherwise someone who has lost a permission could still give it away |
| 61 | The assistant is talked to in comments of a task | Everyone sees what was asked and answered, and the core and the board need nothing new |
| 62 | Permissions of whoever asks and the list of changes are checked by code, not by instructions to the model | A comment can talk a model into anything |
| 63 | The assistant does not move tasks | A rule looks at who makes the change, so it would let through what whoever asks may not do |
| 64 | The commands of `./vatra` are the tools of MCP, called without a server | One list to keep up to date, and the same permissions, rules and journal |
| 65 | An invitation that does not hold now is shown and not closed | Whoever wrote it may get the right back, so it must be possible to revoke it |
| 66 | Texts are searched in a prepared copy, made in PHP | SQLite does not know capital letters beyond Latin, and both databases must find the same |
| 67 | The first statuses and fields speak the language of whoever creates the project | They belong to the project, and people read them every day. Keys and classes are for programs |
| 68 | `wait` has a limit unless someone asks for forever, and an empty return has its own exit code | An agent that waits forever has hung, and nobody can tell it from one that works |
| 69 | Everything moves between databases as lines of JSON, and is compared after it has been read back | The same file serves both directions, and data that cannot leave is not yours |
| 70 | Markdown is read by our own small parser into a tree, never into HTML | Texts come from anyone. Without HTML there is nothing to clean, and no library to keep up to date |
| 71 | Whoever asked for approval is told when nobody will answer any more | They were told to wait for an answer, and an agent would do exactly that forever |
| 72 | A rule about what a task becomes holds for mass changes too, and nobody is asked there: such a change is refused | Until now whoever managed statuses could finish any task without the review a rule asks for. Rules about `changed` stay out of it, otherwise no status could ever be deleted |
| 73 | Endless exchanges are stopped by counting what one participant does in one task, not by following causes | A program would have to name the cause honestly. Counting needs nobody's help, works for any client and leaves the others free to step in |
| 74 | A member is suspended in a workspace, not on the whole server, and keeps roles and tasks | A manager answers only for their own workspace. Taking roles away and giving them back would lose something every time |
| 75 | Whoever is suspended is told so, although what is closed usually looks like it does not exist | They know the place exists. An agent that gets 404 would look for a mistake of its own, and with 403 `suspended` it can wait |
| 76 | A manager cannot see or revoke tokens of others | A token opens every workspace its owner belongs to. Suspending does the same for one workspace, at once and for all tokens |
| 77 | The last use of a token is written once an hour at most | It is enough to find a forgotten token, and reading does not turn into writing |
| 78 | The journal of a workspace is read only by its managers | It says who was invited and why someone was suspended |
| 79 | The module for repositories asks GitHub and Bitbucket and does not wait for webhooks | A webhook needs an address open to the world, and most start at home or in an office. Asking "has anything changed?" costs nothing with a token |
| 80 | Pull requests from forks are not heard until they are merged | In a public repository anyone could write into the project and in front of its agents. Merging is already the word of the team |
| 81 | A key in the title or the branch moves the task, a key in the description only mentions it | Descriptions name neighbours, and a wrong "Done" is worse than one more click |
| 82 | An import is an ordinary participant, and comments of others come under its own name with theirs in the text | The journal says who did what here. A record that someone wrote something in Vatra which they did not would be a lie, and the first one is the end of trust |
| 83 | A task can be created with a number of one's own, only greater than all before, by whoever manages the project | Branches, commits and people know the old keys. Going only forward keeps numbers unique without a search |
| 84 | What only some may see in the old tracker does not come unless asked for | Here everyone in a project reads everything, and nobody would notice until it is too late |
| 85 | What others rely on is a list in the repository, and a test compares it with what there is | A promise nobody checks is broken by accident. Only what is missing fails, so adding stays easy |
| 86 | Files lie on the disk, each under its own id, behind an interface with three methods | A database full of films is slow to copy. Without sharing equal files, removing one never touches another. S3 is one more class when someone needs it |
| 87 | A file is the body of a request, without a form | The shortest for a program, and it never has to be in memory whole |
| 88 | A file can only be read with a token and only be saved | Someone's HTML or SVG opened from our address could act in the name of whoever opens it |
| 89 | `app:export` carries the files too | It promises everything, and a move that loses contracts is not a move |
