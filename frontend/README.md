# Web board

Vue 3 and TypeScript, built by Vite. In the browser there is nothing but Vue.

Two rules:

1. The board uses only the public API, like any other client. The backend has no special routes for it.
2. The backend renders no pages and works fully without this folder. It only hands over the built files from `backend/public/app`.

## Work on it

With Docker: `make start`, then `make board-dev` and open the address it prints. After the work `make board` builds the copy that goes into the repository.

With Node 22:

```sh
npm ci
npm run dev      # Vatra is expected at http://127.0.0.1:8000, or set VATRA
npm run build    # checks the types and builds
```

The check in a real browser needs Chrome and a Vatra that has just been started with an empty database:

```sh
./start > access.json &
node frontend/tests/board.mjs access.json
```

## Where things are

- `src/api.ts` the only door to Vatra
- `src/store.ts` what is on the screen and how it follows the journal
- `src/markdown.ts` turns a text into a tree, `src/Rich.ts` shows it. Neither ever makes HTML. Check it alone with `node tests/markdown.mjs`
- `src/i18n.ts` texts; a missing translation does not pass the type check
- `src/styles.css` colours and layout. The flame colour means "someone waits for you" and nothing else.

The typeface is Commissioner by Kostas Bartsokas, its license is in `src/fonts/LICENSE`.
