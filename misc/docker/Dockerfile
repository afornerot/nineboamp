# Build stage pour l'agent Go (github.com/Bornholm/genai)
FROM golang:1.25-alpine AS agentbuild
# L'image golang:1.25-alpine n'est plus reconstruite en amont : ses paquets
# système (busybox, openssl, zlib, musl) portent des CVE. On les met à jour au
# build avant de compiler l'agent (le stage n'est pas embarqué dans l'image
# finale, mais son empreinte reste scannée).
RUN apk update && apk upgrade --no-cache
WORKDIR /src
COPY agent-go/go.mod agent-go/go.sum ./
RUN go mod download
COPY agent-go/ ./
RUN CGO_ENABLED=0 go build -trimpath -o /out/nineagent ./cmd/nineagent

FROM registry.terium.org/nine/nineapache:8.5

USER root

RUN echo "* * * * * php /app/bin/console app:cron >> /app/var/log/cron.log 2>&1" > /crontab \
 && chmod g+w /crontab

ADD --chown=root:root https://github.com/Bornholm/amoxtli/releases/download/v0.17.3/amoxtli_0.17.3_linux_amd64.tar.gz /tmp/amoxtli.tar.gz
RUN tar -xzf /tmp/amoxtli.tar.gz -C /tmp \
 && mv /tmp/amoxtli /usr/local/bin/amoxtli \
 && chmod +x /usr/local/bin/amoxtli \
 && rm -rf /tmp/amoxtli.tar.gz /tmp/LICENSE /tmp/README.md /tmp/docs

# Agent Go (binaire statique) — sert le port 8000 que PHP appelle
COPY --from=agentbuild --chown=root:root /out/nineagent /usr/local/bin/nineagent

WORKDIR /app
COPY --chown=apache:apache . .

USER root
# Outils du pipeline amoxtli (pdftotext, pandoc, .doc → texte via antiword,
# xlsx/xls → csv via openpyxl/xlrd)
RUN apk add --no-cache poppler-utils pandoc antiword python3 py3-pip build-base \
    && pip3 install --no-cache-dir --break-system-packages openpyxl xlrd
USER apache

RUN composer install --no-interaction --no-scripts
RUN php bin/console assets:install public

RUN mkdir -p /app/uploads \
    && mkdir -p /app/public/uploads/avatar \
    && mkdir -p /app/public/uploads/logo \
    && chmod g+w /app/uploads /app/public/uploads/avatar /app/public/uploads/logo \
    && cp -rf /app/public/medias/logo /app/public/uploads/logo \
    && cp -rf /app/public/medias/avatar /app/public/uploads/avatar

ENTRYPOINT ["/app/misc/script/entrypoint.sh"]
CMD ["/app/misc/script/reconfigure.sh","/etc/apache2/apache2.sh"]
