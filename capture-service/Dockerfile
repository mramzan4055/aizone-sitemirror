FROM node:24-bookworm-slim
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --omit=dev && npx playwright install --with-deps chromium && mv /root/.cache/ms-playwright /opt/ms-playwright
ENV PLAYWRIGHT_BROWSERS_PATH=/opt/ms-playwright
RUN groupadd -r sitemirror && useradd -r -g sitemirror -m sitemirror && mkdir -p /app/data && chown -R sitemirror:sitemirror /app /opt/ms-playwright
COPY --chown=sitemirror:sitemirror src ./src
COPY --chown=sitemirror:sitemirror migrations ./migrations
USER sitemirror
ENV DATA_DIR=/app/data API_BIND=0.0.0.0 CHROMIUM_SANDBOX=true
EXPOSE 4010 4011
CMD ["node", "src/server.mjs"]
