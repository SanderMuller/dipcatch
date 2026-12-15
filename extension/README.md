# DipCatch browser extension

Tracks the page you are on with [DipCatch](https://dipcatch.eu). One code base builds the Chrome and the Firefox extension, with [WXT](https://wxt.dev).

## Build the store version

You need Node 22 or later and Yarn 1.22.22. The build runs on macOS and Linux.

```bash
npm install --global yarn@1.22.22
yarn install --frozen-lockfile

export WXT_DIPCATCH_URL=https://dipcatch.eu
export WXT_DIPCATCH_CLIENT_ID=01a27998-4b65-7c24-8030-d031b7abe669

yarn zip:firefox   # Firefox
yarn zip           # Chrome
```

The zips are written to `dist/`, next to a folder with the same files (`firefox-mv3/` or `chrome-mv3/`). A zip with other values is refused. The client id is a public OAuth client id, not a secret: every build carries it.

## Develop

Copy `.env.example` to an environment file and fill in the address and the client id of your own DipCatch. Then run `yarn dev` or `yarn dev:firefox`.

```bash
yarn lint
yarn compile
yarn test
```
