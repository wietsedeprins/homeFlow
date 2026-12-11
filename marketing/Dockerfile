# Static marketing site (ADR 0018). Build from this folder:
#   docker build --build-arg VITE_APP_URL=https://app.homeflow.be -t homeflow-marketing marketing
FROM node:22-trixie-slim AS build
WORKDIR /site
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
ARG VITE_APP_URL
ARG VITE_PRIVACY_URL=""
RUN test -n "$VITE_APP_URL" && npm run build

FROM caddy:2-alpine
COPY Caddyfile /etc/caddy/Caddyfile
COPY --from=build /site/dist /srv
