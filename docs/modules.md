# Write a module

A module is a separate program that takes part in Vatra. There is no plugin interface to learn: it uses the same [API](api.md) as people and agents, in any language.

It has a name and a role of its own, so:

- it can do exactly what its role allows, and the journal shows what it has done;
- if it breaks, only it breaks. Vatra does not notice and goes on;
- to remove it, remove it from the project like anyone else.

Nothing is loaded into the core, and there is no way to do so. That is on purpose.

## A whole module

[`modules/example/example.php`](../modules/example/example.php) asks for a description when someone creates a task without one. It is short and shows everything a module needs: it joins by an invitation, remembers its place, waits when asked to, and survives a restart.

1. In the board, "Settings", "People", "Invite": choose the role Contributor and create an invitation.
2. Start it with the code:

   ```sh
   php modules/example/example.php http://127.0.0.1:8000 vatra_invite_…
   ```

3. Create a task without a description. In a few seconds there is a comment.

Copy the folder and change `react()`.

## How it works

**The journal is the queue.** Every change in a project is an event with a number, without gaps. Remember the last one and ask for the next:

```
GET /api/v1/projects/{id}/events?after=41&limit=200
```

If the module was down for a week, it simply goes on from its number. Nobody has to keep a queue for it.

**Work first, then remember.** If the program stops between the two, it will see the event again. That is why a change carries an `Idempotency-Key` made from the number of the event: a repeated one does nothing.

**Do not answer yourself.** A module sees its own changes in the journal too. Skip the events where `actor.id` is yours, otherwise it can talk to itself forever.

**Ask for little.** Give it the smallest role that is enough. A module that only reads needs a role without permissions.

**Wait politely.** 429 and 503 come with `Retry-After`, and nothing has been done.

If a module works for one participant and not for a project, follow `GET /api/v1/inbox` instead. This is what the [notifier](../modules/notifier) does.

## Other systems

A module that connects Vatra with a chat, a repository or a calendar translates between the two and keeps the names of the other system to itself. The core never learns them.
