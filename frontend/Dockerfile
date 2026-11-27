# syntax=docker/dockerfile:1
# Image de la PWA : fichiers statiques servis par nginx.
# À construire depuis la racine du dépôt : la PWA lit les jetons et les icônes de design/.
#   docker build -f frontend/Dockerfile -t duel-benin-pwa .

FROM node:22-alpine AS build
WORKDIR /src
COPY frontend/package.json frontend/package-lock.json frontend/
RUN cd frontend && npm ci
COPY design/ design/
COPY frontend/ frontend/
RUN cd frontend && npm run build

FROM nginx:1.27-alpine
COPY infra/docker/pwa.nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /src/frontend/dist /usr/share/nginx/html
