// PM2 process file for VPS / Hostinger runners: `pm2 start ecosystem.config.cjs`
module.exports = {
  apps: [
    {
      name: "sitemirror",
      cwd: __dirname,
      script: "server.js",
      env: { NODE_ENV: "production" },
      max_memory_restart: "1800M",
      kill_timeout: 10000,
      time: true,
    },
  ],
};
