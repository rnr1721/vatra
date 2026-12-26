# Assistant

Mention it in a comment to a task, in any language:

> Let contributors finish tasks only after a review, and add a status for testing.

It answers with a list of what exactly it is going to do. You say "yes", and it is done. It can also summarise a discussion, find what has been agreed, or suggest how to split a task. That is only an answer, nothing changes.

It is a separate program and an ordinary participant with a role. Without it Vatra works as before.

## Start

You need PHP 8.3+ and a model.

1. Copy `config.example.json` to `config.json` and fill in `model`. The file holds a key, so close it: `chmod 600 config.json`. The key can also come from the environment as `ASSISTANT_API_KEY`.
2. In the board open "Settings", "People", "Invite" and create an invitation into the project. The role decides what the assistant can do at most: Contributor is enough to talk, create tasks and propose decisions, Owner lets it change settings.
3. Start it:

   ```sh
   php modules/assistant/assistant.php modules/assistant/config.json --join vatra_invite_…
   ```

Later the same without `--join`. To let it into one more project, run it once with another invitation. For cron there is `--once`.

| `provider` | |
| --- | --- |
| `anthropic`, `deepseek`, `fireworks`, `grok`, `novita`, `openai`, `openrouter` | The address is known |
| `openai-compatible`, `anthropic-compatible` | Anything else, give the whole address in `url`. For a model on your own machine: `http://127.0.0.1:11434/v1/chat/completions` |

The model must be able to use tools. Whatever is in `extra` goes to the provider as it is, for example `{"reasoning_effort": "high"}`.

## What it cannot do

A model can be talked into anything, so none of this depends on the model:

- **It changes nothing without a yes** from the same participant who asked. The list is written by the program from what will really be sent. "Yes, but…" is not a yes. A list lives for a day.
- **It is not a way around permissions.** It does only what whoever asks could do without it, and this is checked again after the yes. Roles and members it changes only for those who may do everything.
- **It is not a way around rules.** It does not move tasks and does not accept decisions: that is for participants themselves.
- **It does not mix projects.** What it knows from one never gets into another.
- **It does not talk forever.** After `answers_per_hour` answers in one task it falls silent for a while.

If something breaks halfway, it goes on from the same step. If a step is refused, it stops there and says which one.

## What leaves your server

The settings of the project, the task with its comments, and tasks the model wants to read are sent to the provider you have chosen. If this must not leave your network, use a model of your own.

## Check

`tests/run.php` runs it against a real Vatra with a model that says what the test wants:

```sh
./start > access.json &
php modules/assistant/tests/run.php access.json
```
