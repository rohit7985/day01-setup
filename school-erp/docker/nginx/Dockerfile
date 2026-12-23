# syntax=docker/dockerfile:1
# Static web app plus reverse proxy to php-fpm. Built from the school-erp folder.
FROM node:22-alpine AS web
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
# Types are checked in CI; the tests they cover need files that are not in this image.
RUN npx vite build

FROM nginxinc/nginx-unprivileged:1.29-alpine
# Security fixes published after the base image was built.
USER root
RUN apk upgrade --no-cache
USER 101
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/security-headers.conf docker/nginx/api-upstream.conf /etc/nginx/
COPY --from=web /app/dist /usr/share/nginx/html
EXPOSE 8080
HEALTHCHECK --interval=15s --timeout=3s CMD wget -qO- http://127.0.0.1:8080/healthz || exit 1
