// Optional VPS deployment. Not used on Hostinger managed Web/Cloud Node.js Web Apps.
// Set secrets (CAPTURE_API_KEY, DATA_DIR, PREVIEW_ORIGIN, DASHBOARD_ORIGIN) in the shell
// or a protected PM2 environment before starting this file.
module.exports = {
  apps: [{
    name: 'sitemirror-capture',
    script: 'capture-service/src/server.mjs',
    cwd: process.cwd(),
    interpreter: 'node',
    instances: 1,
    autorestart: true,
    restart_delay: 2000,
    max_restarts: 20,
    kill_timeout: 10000,
    env: {
      NODE_ENV: 'production',
      EMBED_WORKER: 'true',
      API_BIND: '127.0.0.1',
      PORT: '4010',
      PREVIEW_PORT: '4011',
      CHROMIUM_KEEPALIVE: 'true',
      CHROMIUM_SANDBOX: 'auto',
    },
  }],
};
