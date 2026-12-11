FROM --platform=$BUILDPLATFORM node:lts-slim AS precache

RUN npm i -g pnpm

# Install node packages
WORKDIR /tmp/_node
COPY package.json ./
COPY pnpm-lock.yaml ./
COPY pnpm-workspace.yaml ./
RUN pnpm install

FROM node:lts-slim AS precache-prod

RUN npm i -g pnpm

# Install prod node packages
WORKDIR /tmp/_node_prod
COPY package.json ./
COPY pnpm-lock.yaml ./
COPY pnpm-workspace.yaml ./
RUN pnpm install --production

FROM --platform=$BUILDPLATFORM node:lts-slim AS build

WORKDIR /srv/app
COPY --from=precache /tmp/_node /srv/app
COPY ./ /srv/app

RUN npm run build

FROM node:lts-slim AS prod

RUN apt update && apt upgrade -y && apt install -y tzdata

ENV APP_PORT=8080
ENV NODE_ENV=prod

WORKDIR /srv/app
COPY --from=build /srv/app/dist/src /srv/app/openapi.yaml /srv/app/
COPY --from=precache-prod /tmp/_node_prod /srv/app

CMD ["node", "server.js"]
