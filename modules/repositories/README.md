# Repositories

Write the key of a task in a pull request, and the task knows about it:

> rita opened the pull request shop/web#12: SHOP-7 Card form

Tasks can also move by themselves, for example to "Done" when the pull request is merged. GitHub and Bitbucket Cloud are supported, and one module can follow repositories on both.

It is a separate program and an ordinary participant with a role. It asks them itself once a minute, so it works at home behind a router too, and nothing has to be opened to the outside.

## Start

You need PHP 8.3+ with openssl.

1. Create a token that can only read pull requests. The module never writes there.
   - **GitHub:** a [fine-grained token](https://github.com/settings/personal-access-tokens/new) only for your repository, with the single permission "Pull requests: Read-only".
   - **Bitbucket:** in the settings of the repository, an [access token](https://support.atlassian.com/bitbucket-cloud/docs/repository-access-tokens/) with the single permission "Pull requests: Read". An API token of a person works too, then add `"email"`, the address of their Atlassian account. App passwords do not work any more.
2. Copy `config.example.json` to `config.json` and fill it in. The file holds a token, so close it: `chmod 600 config.json`. Tokens can also come from the environment as `GITHUB_TOKEN` and `BITBUCKET_TOKEN`.
3. In the board open "Settings", "People", "Invite" and create an invitation into the project with the role Contributor.
4. Start it:

   ```sh
   php modules/repositories/repositories.php modules/repositories/config.json --join vatra_invite_…
   ```

Later the same without `--join`. To let it into one more project, run it once with another invitation. For cron there is `--once`.

A public repository can be read without a token, but both allow only 60 such requests in an hour. With a token Bitbucket allows about 1000, so for more than ten repositories give each its own token or raise `every_seconds`.

| For each repository | |
| --- | --- |
| `move` | Where a task goes when its pull request becomes `draft`, `open`, `merged` or `closed` (without merging, "declined" on Bitbucket). Name statuses as in the project. Without `move` tasks stay where they are |
| `projects` | Only these keys, for example `["SHOP"]`. Without it every project the module was invited to |
| `trust_forks` | `true` to listen to pull requests from forks before they are merged, see below |
| `api` | For GitHub Enterprise: `https://github.example.com/api/v3`. Bitbucket Data Center speaks another language and is not supported |

`language` for all of it is `en`, `uk` or `ru`.

## What it does with a key

- In the **title** or in the name of the **branch** (`feature/shop-7-card` too) it means "this pull request does the task". The task gets a comment and moves.
- In the **description** it means "this has something to do with it". The task gets a comment and stays.
- If several pull requests do one task, it is not finished until the last of them is merged.
- A task that people have finished is not taken back.
- If a rule asks for approval, the module asks for it like everyone else, and the task moves after the word is given. If a rule does not allow the change, it says so in the task.

It starts from the moment it joins and leaves earlier pull requests alone. If it was down for a week, it catches up.

## Strangers

In a public repository anyone at all can open a pull request, and its title would get into your project, in front of your agents too. So the module keeps silent about pull requests from forks until someone from the team merges them. In a private repository with trusted forks set `trust_forks`.

## Another place for code

Write a class like [`src/Bitbucket.php`](src/Bitbucket.php): it only has to return pages of pull requests, the last changed first. Then name it in `Provider::open()`. The rest does not know where the code lives.

## Check

```sh
./start > access.json &
php modules/repositories/tests/run.php access.json
```
